<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelInterfaceFactory;
use Nebula\ProductLabel\Api\V1\LabelRepositoryInterface;
use Nebula\SampleData\Model\ContentSource;
use Nebula\SampleData\Model\ProfileMaterializer;
use Nebula\SampleData\Model\RefreshMode;
use Nebula\SampleData\Model\Translations;
use Nebula\Seed\Model\Generator\CmsGenerator;
use Nebula\Seed\Model\Run\RunContext;
use Nebula\Seed\Model\Tracking\EntityTracker;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates the product labels from content/labels. The content names positions and colours in
 * neutral words, which are mapped onto the label module's vocabulary here. Runs after the CMS phase,
 * when the catalog exists. Each translated language gets its own label, assigned to that language's views.
 */
class SeedLabels
{
    public const TYPE = 'product_label';

    private const POSITIONS = [
        'top-left' => LabelInterface::POSITION_TOP_START,
        'top-right' => LabelInterface::POSITION_TOP_END,
        'bottom-left' => LabelInterface::POSITION_BOTTOM_START,
        'bottom-right' => LabelInterface::POSITION_BOTTOM_END,
    ];
    private const TONES = ['bestseller' => 'primary', 'new' => 'success', 'sale' => 'error', 'out-of-stock' => 'dark'];
    private const SOURCES = [
        'new' => LabelInterface::SOURCE_NEW,
        'sale' => LabelInterface::SOURCE_SALE,
        'out-of-stock' => LabelInterface::SOURCE_OUT_OF_STOCK,
    ];
    private const SURFACES = ['listing' => LabelInterface::SURFACE_LISTING, 'product' => LabelInterface::SURFACE_PDP];

    public function __construct(
        private readonly ContentSource $content,
        private readonly Translations $translations,
        private readonly LabelRepositoryInterface $repository,
        private readonly LabelInterfaceFactory $factory,
        private readonly ProductRepositoryInterface $productRepository,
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
        foreach ((array) $this->content->json('labels/labels.json')['labels'] as $definition) {
            $code = (string) $definition['code'];
            $translations = $this->translations->fields('label.' . $code, ['text']);
            foreach (Translations::variants($viewLocales, $translations) as $variant) {
                $naturalKey = $variant['locale'] === '' ? $code : $code . ':' . $variant['locale'];
                $trackedId = $this->tracker->findEntityId($profile, self::TYPE, $naturalKey);
                if ($trackedId !== null) {
                    if ($variant['locale'] === '') {
                        $this->narrowAllViews((int) $trackedId, $variant['stores']);
                    }
                    continue;
                }
                $text = $variant['fields']['text'] ?? (string) $definition['text'];
                $name = ucfirst(str_replace('-', ' ', $code)) . ($variant['locale'] === '' ? '' : ' (' . $variant['locale'] . ')');

                $label = $this->factory->create();
                $label->setName($name)
                    ->setIsActive((bool) $definition['is_active'])
                    ->setType(LabelInterface::TYPE_TEXT)
                    ->setText((string) preg_replace('/\{\{(\w+)\}\}/', '{$1}', $text))
                    ->setTone(self::TONES[$code] ?? 'dark')
                    ->setPosition(self::POSITIONS[$definition['position']] ?? LabelInterface::POSITION_TOP_START)
                    ->setSurfaces($this->surfaces((array) $definition['show_on']))
                    ->setSource(self::SOURCES[$code] ?? LabelInterface::SOURCE_MANUAL)
                    ->setStoreIds($variant['stores']);
                if (($definition['condition']['field'] ?? '') === 'discount_percent') {
                    $label->setSaleMinPercent((int) $definition['condition']['value']);
                }
                if ($definition['type'] === 'manual') {
                    $label->setProductIds($this->productIds((array) ($definition['assign_skus'] ?? [])));
                }

                $saved = $this->repository->save($label);
                $this->tracker->record($context->runId, $profile, self::TYPE, (string) $saved->getLabelId(), $naturalKey);
                $created++;
            }
        }
        $output->writeln(sprintf('  <info>Product labels: %d created.</info>', $created));

        return $result;
    }

    /**
     * Moves a base label an older sample put on all views onto the views without a translation,
     * so a translated view shows only its own label.
     *
     * @param int $labelId
     * @param int[] $stores
     * @return void
     */
    private function narrowAllViews(int $labelId, array $stores): void
    {
        try {
            $label = $this->repository->getById($labelId);
        } catch (NoSuchEntityException) {
            return;
        }
        if (array_map('intval', $label->getStoreIds()) !== [0] || in_array(0, $stores, true)) {
            return;
        }
        $this->repository->save($label->setStoreIds($stores));
    }

    /**
     * @param string[] $showOn
     * @return string[]
     */
    private function surfaces(array $showOn): array
    {
        return array_values(array_map(static fn (string $surface): string => self::SURFACES[$surface], $showOn));
    }

    /**
     * @param string[] $skus
     * @return int[]
     */
    private function productIds(array $skus): array
    {
        $ids = [];
        foreach ($skus as $sku) {
            try {
                $ids[] = (int) $this->productRepository->get($sku)->getId();
            } catch (NoSuchEntityException) {
                continue;
            }
        }

        return $ids;
    }
}
