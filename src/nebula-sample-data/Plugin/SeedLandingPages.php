<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterfaceFactory;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\SampleData\Model\ContentSource;
use Nebula\SampleData\Model\ProfileMaterializer;
use Nebula\SampleData\Model\RefreshMode;
use Nebula\SampleData\Model\Translations;
use Nebula\Seed\Model\Generator\CmsGenerator;
use Nebula\Seed\Model\Run\RunContext;
use Nebula\Seed\Model\Tracking\EntityTracker;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates the free landing pages from content/landing-pages. The engine has no landing page phase,
 * so this runs after its CMS phase. Pages match on url key and are tracked for teardown. Each
 * translated language gets its own page under the same url key, assigned to that language's views.
 */
class SeedLandingPages
{
    public const TYPE = 'landing_page';

    public function __construct(
        private readonly ContentSource $content,
        private readonly Translations $translations,
        private readonly LandingPageRepositoryInterface $repository,
        private readonly LandingPageInterfaceFactory $factory,
        private readonly EntityTracker $tracker,
        private readonly RefreshMode $refreshMode
    ) {
    }

    /**
     * @param CmsGenerator $subject
     * @param mixed $result
     * @param RunContext $context
     * @param OutputInterface $output
     * @return mixed
     */
    public function afterGenerate(CmsGenerator $subject, mixed $result, RunContext $context, OutputInterface $output): mixed
    {
        $profile = $context->profile->getCode();
        if ($profile !== ProfileMaterializer::PROFILE || $this->refreshMode->isActive()) {
            return $result;
        }

        $created = 0;
        $viewLocales = $context->getStore()?->viewLocales ?? [];
        foreach ((array) $this->content->json('landing-pages/landing-pages.json')['pages'] as $definition) {
            $urlKey = (string) $definition['url_key'];
            $base = [
                'title' => (string) $definition['title'],
                'meta_title' => (string) $definition['meta_title'],
                'meta_description' => (string) $definition['meta_description'],
                'content' => $this->content->html('landing-pages/' . $definition['content_file']),
            ];
            $translations = $this->translations->fields('landing.' . $urlKey, array_keys($base));
            foreach (Translations::variants($viewLocales, $translations) as $variant) {
                $naturalKey = $variant['locale'] === '' ? $urlKey : $urlKey . ':' . $variant['locale'];
                $trackedId = $this->tracker->findEntityId($profile, self::TYPE, $naturalKey);
                if ($trackedId !== null) {
                    if ($variant['locale'] === '') {
                        $this->narrowAllViews((int) $trackedId, $variant['stores']);
                    }
                    continue;
                }
                if ($this->claimed($urlKey, $variant['stores'])) {
                    continue;
                }
                $fields = $variant['fields'] + $base;

                /** @var LandingPageInterface $page */
                $page = $this->factory->create();
                $page->setTitle($fields['title'])
                    ->setUrlKey($urlKey)
                    ->setIsActive((bool) $definition['is_active'])
                    ->setContent($this->content->withPlainMedia($fields['content']))
                    ->setLayout(LandingPageInterface::LAYOUT_DEFAULT)
                    ->setDisplayMode(LandingPageInterface::DISPLAY_MODE_CONTENT)
                    ->setRobots('INDEX,FOLLOW')
                    ->setCanonicalMode(LandingPageInterface::CANONICAL_SELF)
                    ->setMetaTitle($fields['meta_title'])
                    ->setMetaDescription($fields['meta_description'])
                    ->setStoreIds($variant['stores']);
                $saved = $this->repository->save($page);
                $this->tracker->record($context->runId, $profile, self::TYPE, (string) $saved->getPageId(), $naturalKey);
                $created++;
            }
        }
        $output->writeln(sprintf('  <info>Landing pages: %d created.</info>', $created));

        return $result;
    }

    /**
     * Moves a base page an older sample put on all views onto the views without a translation,
     * so the translated pages created next can claim the same url key in their own views.
     *
     * @param int $pageId
     * @param int[] $stores
     * @return void
     */
    private function narrowAllViews(int $pageId, array $stores): void
    {
        try {
            $page = $this->repository->getById($pageId);
        } catch (NoSuchEntityException) {
            return;
        }
        if (array_map('intval', $page->getStoreIds()) !== [0] || in_array(0, $stores, true)) {
            return;
        }
        $this->repository->save($page->setStoreIds($stores));
    }

    /**
     * @param string $urlKey
     * @param int[] $stores
     * @return bool whether a page already claims the url key in one of these views
     */
    private function claimed(string $urlKey, array $stores): bool
    {
        foreach ($stores as $storeId) {
            if ($this->repository->getByUrlKey($urlKey, $storeId) !== null) {
                return true;
            }
        }

        return false;
    }
}
