<?php

declare(strict_types=1);

namespace Nebula\SampleData\Service;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\ModuleListInterface;
use Nebula\SampleData\Exception\NotReadyException;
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
use Nebula\Seed\Model\Run\ProfileLockedException;
use Nebula\Seed\Model\Run\Reindexer;
use Nebula\Seed\Model\Run\RunContextFactory;
use Nebula\Seed\Model\Tracking\EntityTracker;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Applies and removes the nebula-sample profile by calling the engine's services directly. The
 * console commands (nebula:sample-data:deploy, :remove) and the setup hooks (RecurringData's content
 * refresh, InstallSample's revert) share it. Unlike seed:generate it has no production mode refusal
 * (deploying the sample is the merchant's explicit choice) and it runs the reindex, cache clean and
 * statistics refresh itself.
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
        private readonly RefreshStore $refreshStore,
        private readonly ModuleListInterface $moduleList,
        private readonly array $requiredModules = []
    ) {
    }

    /**
     * Whether the environment (NEBULA_SAMPLE_SKIP) or the configuration (nebula_sample/general/skip)
     * asks setup:upgrade to leave the sample alone. Since setup:upgrade no longer installs the sample,
     * this only stops RecurringData from refreshing the sample content on a shop that has it. The
     * deploy and remove commands do not read it: running them is the explicit choice.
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
     * The required modules (etc/di.xml, argument requiredModules) that are not enabled. A module
     * that is installed but disabled leaves its part of the profile with no generator or table.
     *
     * @return string[]
     */
    public function missingModules(): array
    {
        return array_values(array_filter(
            $this->requiredModules,
            fn (string $module): bool => !$this->moduleList->has($module)
        ));
    }

    /**
     * Whether the sample is on this shop: the flag nebula_sample/general/installed, set by install()
     * and cleared by remove(). Read from the table, not the config cache, so it is right in setup.
     *
     * @return bool
     */
    public function isInstalled(): bool
    {
        $connection = $this->resource->getConnection();

        return (bool) $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('core_config_data'), 'value')
                ->where('path = ?', self::INSTALLED_CONFIG)
                ->where('scope = ?', 'default')
                ->where('scope_id = ?', 0)
        );
    }

    /**
     * Deploys the sample. Checks first that the required modules are enabled and the profile is
     * valid, and refuses with NotReadyException before writing anything when not.
     *
     * @param OutputInterface $output
     * @return void
     * @throws NotReadyException when a required module is disabled, the profile does not load or
     *     is invalid, or another run holds the profile; nothing has been written then
     */
    public function install(OutputInterface $output): void
    {
        $missing = $this->missingModules();
        if ($missing !== []) {
            throw new NotReadyException(__(
                'the sample needs these modules enabled: %1. Run bin/magento module:enable %2 and bin/magento setup:upgrade, then deploy again.',
                implode(', ', $missing),
                implode(' ', $missing)
            ));
        }

        $this->setArea();
        try {
            $profile = $this->profileLoader->load(ProfileMaterializer::PROFILE);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            throw new NotReadyException(__('the sample profile could not be loaded: %1', $e->getMessage()), $e);
        }
        $errors = $this->profileValidator->validate($profile);
        if ($errors !== []) {
            throw new NotReadyException(__('the sample profile is invalid: %1', implode('; ', $errors)));
        }

        $this->installed = true;
        try {
            $this->runInstall($profile, $output);
        } catch (ProfileLockedException $e) {
            $this->installed = false;
            throw new NotReadyException(__('%1', $e->getMessage()), $e);
        }
    }

    private function runInstall(Profile $profile, OutputInterface $output): void
    {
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
     * row cannot serve: Magento records InstallSample as applied on every shop that ran setup:upgrade
     * with the module (it installs nothing after 1.1), and remove() leaves it.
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
     * rows new in a later release are not created; nebula:sample-data:deploy does that. Nothing else is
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
