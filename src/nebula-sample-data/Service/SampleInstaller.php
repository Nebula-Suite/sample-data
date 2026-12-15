<?php

declare(strict_types=1);

namespace Nebula\SampleData\Service;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Nebula\SampleData\Model\LegacyRename;
use Nebula\SampleData\Model\ProfileMaterializer;
use Nebula\SampleData\Model\RefreshMode;
use Nebula\SampleData\Model\RefreshStore;
use Nebula\SampleData\Model\RetiredContent;
use Psr\Log\LoggerInterface;
use Nebula\Seed\Model\Cleaner;
use Nebula\Seed\Model\Generator\GeneratorPool;
use Nebula\Seed\Model\Profile\Profile;
use Nebula\Seed\Model\Profile\ProfileLoader;
use Nebula\Seed\Model\Profile\ProfileValidator;
use Nebula\Seed\Model\Run\CacheCleaner;
use Nebula\Seed\Model\Run\ProfileLock;
use Nebula\Seed\Model\Run\Reindexer;
use Nebula\Seed\Model\Run\RunContextFactory;
use Nebula\Seed\Model\Tracking\EntityTracker;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Applies and removes the nebula-sample profile by calling the engine's services directly, so it
 * works from a data patch as well as from the console. Unlike seed:generate it has no production
 * mode refusal (installing the sample is the merchant's explicit choice) and it runs the reindex,
 * cache clean and statistics refresh itself.
 */
class SampleInstaller
{
    public const SKIP_ENV = 'NEBULA_SAMPLE_SKIP';
    public const SKIP_CONFIG = 'nebula_sample/general/skip';
    public const INSTALLED_CONFIG = 'nebula_sample/general/installed';
    private const CONTENT_PHASE = 'cms';

    private bool $installed = false;

    public function __construct(
        private readonly ProfileLoader $profileLoader,
        private readonly ProfileValidator $profileValidator,
        private readonly RunContextFactory $runContextFactory,
        private readonly GeneratorPool $generatorPool,
        private readonly Cleaner $cleaner,
        private readonly ProfileLock $profileLock,
        private readonly Reindexer $reindexer,
        private readonly CacheCleaner $cacheCleaner,
        private readonly ProfileMaterializer $materializer,
        private readonly StatisticsRefresher $statistics,
        private readonly LegacyRename $legacyRename,
        private readonly RetiredContent $retiredContent,
        private readonly State $appState,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly WriterInterface $configWriter,
        private readonly LoggerInterface $logger,
        private readonly RefreshMode $refreshMode,
        private readonly EntityTracker $tracker,
        private readonly ResourceConnection $resource,
        private readonly RefreshStore $refreshStore
    ) {
    }

    /**
     * Whether the environment or the configuration asks to leave the sample out.
     *
     * @return bool
     */
    public function isSkipped(): bool
    {
        $env = getenv(self::SKIP_ENV);
        if ($env !== false && $env !== '' && $env !== '0') {
            return true;
        }

        return (bool) $this->scopeConfig->getValue(self::SKIP_CONFIG);
    }

    /**
     * @param OutputInterface $output
     * @return void
     * @throws LocalizedException when the profile is invalid
     */
    public function install(OutputInterface $output): void
    {
        $this->setArea();
        $profile = $this->profileLoader->load(ProfileMaterializer::PROFILE);
        $errors = $this->profileValidator->validate($profile);
        if ($errors !== []) {
            throw new LocalizedException(__('Sample profile is invalid: %1', implode('; ', $errors)));
        }

        $this->installed = true;
        $this->profileLock->run(ProfileMaterializer::PROFILE, function () use ($profile, $output): int {
            $output->writeln('Phase: <comment>rename</comment>');
            $this->legacyRename->apply($output);
            $this->retiredContent->apply($output);
            $context = $this->runContextFactory->create($profile, (int) ($profile->getSeed() ?? 1), null);
            foreach ($this->generatorPool->getGenerators() as $generator) {
                $output->writeln('Phase: <comment>' . $generator->label() . '</comment>');
                $generator->generate($context, $output);
            }

            return 0;
        });

        $output->writeln('Phase: <comment>reindex</comment>');
        $this->reindexer->reindex($output);
        $this->cacheCleaner->clean($output);
        $output->writeln(sprintf('Phase: <comment>statistics</comment> (%d aggregates)', $this->statistics->refresh()));
        $this->configWriter->save(self::INSTALLED_CONFIG, '1');
    }

    /**
     * Records that the sample is on this shop. install() sets it, remove() clears it. A patch_list
     * row cannot serve: Magento records the patch when it returned early on skip, and remove() leaves it.
     *
     * @return void
     */
    public function markInstalled(): void
    {
        $this->configWriter->save(self::INSTALLED_CONFIG, '1');
    }

    /**
     * Whether install() already ran in this process, so an upgrade does not refresh what it just wrote.
     *
     * @return bool
     */
    public function hasInstalled(): bool
    {
        return $this->installed;
    }

    /**
     * Brings the sample's CMS pages and blocks up to the shipped content. The engine
     * rewrites only rows still on the shop that the merchant never edited. Rows the merchant deleted and
     * rows new in a later release are not created; the first install and nebula:sample:install do that. Nothing else is
     * touched, so this stays cheap enough to run on every setup:upgrade.
     *
     * Best effort: a failure is logged and never aborts setup:upgrade.
     *
     * @param OutputInterface $output
     * @return void
     */
    public function refreshContent(OutputInterface $output): void
    {
        try {
            $this->doRefreshContent($output);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula sample content refresh failed: ' . $e->getMessage());
        }
    }

    private function doRefreshContent(OutputInterface $output): void
    {
        $this->setArea();
        $profile = $this->profileLoader->load(ProfileMaterializer::PROFILE);
        $errors = $this->profileValidator->validate($profile);
        if ($errors !== []) {
            throw new LocalizedException(__('Sample profile is invalid: %1', implode('; ', $errors)));
        }

        $profile = $this->withExistingContentOnly($profile);
        $this->refreshMode->set(true);
        try {
            $this->profileLock->run(ProfileMaterializer::PROFILE, function () use ($profile, $output): int {
                $context = $this->runContextFactory->create($profile, (int) ($profile->getSeed() ?? 1), null);
                $store = $this->refreshStore->context($profile);
                if ($store !== null) {
                    $context->setStore($store);
                }
                foreach ($this->generatorPool->getGenerators() as $generator) {
                    if ($generator->label() === self::CONTENT_PHASE) {
                        $generator->generate($context, $output);
                    }
                }

                return 0;
            });
        } finally {
            $this->refreshMode->set(false);
        }
        $this->cacheCleaner->clean($output);
    }

    /**
     * The profile without the CMS pages and blocks the shop no longer has, so a refresh never
     * recreates what a merchant deleted. The same holds for each translated row (natural key
     * "<identifier>:<locale>"). A row counts as present when the seed tracker holds it and
     * the page or block still exists.
     *
     * @param Profile $profile
     * @return Profile
     */
    private function withExistingContentOnly(Profile $profile): Profile
    {
        $data = $profile->toArray();
        $cms = (array) ($data['cms'] ?? []);
        $connection = $this->resource->getConnection();
        foreach (['pages' => [EntityTracker::TYPE_CMS_PAGE, 'cms_page', 'page_id'],
                  'blocks' => [EntityTracker::TYPE_CMS_BLOCK, 'cms_block', 'block_id']] as $key => [$type, $table, $column]) {
            $present = [];
            foreach ($this->tracker->entriesOfType($profile->getCode(), $type) as $entry) {
                $exists = $connection->fetchOne(
                    $connection->select()
                        ->from($this->resource->getTableName($table), $column)
                        ->where($column . ' = ?', (int) $entry['entity_id'])
                );
                if ($exists) {
                    $present[$entry['natural_key']] = true;
                }
            }
            $rows = [];
            foreach ((array) ($cms[$key] ?? []) as $row) {
                $identifier = (string) (((array) $row)['identifier'] ?? '');
                if (!isset($present[$identifier])) {
                    continue;
                }
                if (isset($row['translations'])) {
                    $row['translations'] = array_filter(
                        (array) $row['translations'],
                        static fn (string $locale): bool => isset($present[$identifier . ':' . $locale]),
                        ARRAY_FILTER_USE_KEY
                    );
                }
                $rows[] = $row;
            }
            $cms[$key] = $rows;
        }
        $data['cms'] = $cms;

        return new Profile($data, $profile->getDirectory());
    }

    /**
     * @param OutputInterface $output
     * @return void
     */
    public function remove(OutputInterface $output): void
    {
        $this->setArea();
        $this->profileLock->run(ProfileMaterializer::PROFILE, function () use ($output): int {
            $this->cleaner->clean(ProfileMaterializer::PROFILE, null, $output);

            return 0;
        });
        $this->materializer->removeFiles();
        $this->configWriter->delete(self::INSTALLED_CONFIG);
        $this->reindexer->reindex($output);
        $this->cacheCleaner->clean($output);
        $this->statistics->refresh();
    }

    private function setArea(): void
    {
        try {
            $this->appState->setAreaCode(Area::AREA_CRONTAB);
        } catch (LocalizedException) {
            return;
        }
    }
}
