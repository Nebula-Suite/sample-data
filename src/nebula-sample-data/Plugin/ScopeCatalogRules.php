<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\CatalogRule\Api\CatalogRuleRepositoryInterface;
use Magento\CatalogRule\Model\Rule;
use Magento\CatalogRule\Model\Rule\Condition\Combine;
use Magento\CatalogRule\Model\Rule\Condition\Product;
use Nebula\SampleData\Model\ProfileMaterializer;
use Psr\Log\LoggerInterface;
use Nebula\Seed\Model\Generator\MarketingGenerator;
use Nebula\Seed\Model\Run\RunContext;
use Nebula\Seed\Model\Tracking\EntityTracker;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The engine creates catalog rules without conditions, so a rule discounts the whole catalog and
 * every price renders struck through. A rule entry with a `category` (url path) is narrowed to
 * that category here; the seed reindex that follows applies it.
 */
class ScopeCatalogRules
{
    public function __construct(
        private readonly EntityTracker $tracker,
        private readonly CatalogRuleRepositoryInterface $repository,
        private readonly CategoryCollectionFactory $categories,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param MarketingGenerator $subject
     * @param mixed $result
     * @param RunContext $context
     * @param OutputInterface $output
     * @return mixed
     */
    public function afterGenerate(MarketingGenerator $subject, mixed $result, RunContext $context, OutputInterface $output): mixed
    {
        $profile = $context->profile->getCode();
        if ($profile !== ProfileMaterializer::PROFILE) {
            return $result;
        }

        $rules = (array) (((array) ($context->profile->get('extras', [])['marketing'] ?? []))['catalog_rules'] ?? []);
        foreach ($rules as $data) {
            $data = (array) $data;
            $path = (string) ($data['category'] ?? '');
            $ruleId = $this->tracker->findEntityId($profile, EntityTracker::TYPE_CATALOG_RULE, (string) ($data['name'] ?? ''));
            $categoryId = $path === '' ? null : $this->categoryId($path);
            if ($ruleId === null || $categoryId === null) {
                if ($path !== '') {
                    $this->logger->warning(sprintf(
                        'Catalog rule "%s" stays unscoped and discounts the whole catalog: %s.',
                        (string) ($data['name'] ?? ''),
                        $ruleId === null ? 'rule not found' : sprintf('category "%s" not found', $path)
                    ));
                }
                continue;
            }

            /** @var Rule $rule */
            $rule = $this->repository->get((int) $ruleId);
            $rule->getConditions()->setConditions([])->loadArray([
                'type' => Combine::class,
                'aggregator' => 'all',
                'value' => '1',
                'conditions' => [[
                    'type' => Product::class,
                    'attribute' => 'category_ids',
                    'operator' => '==',
                    'value' => (string) $categoryId,
                ]],
            ]);
            $this->repository->save($rule);
            $output->writeln(sprintf('  <info>Catalog rule "%s" limited to %s.</info>', $rule->getName(), $path));
        }

        return $result;
    }

    /**
     * @param string $path Category url path, such as garden-site/decking.
     * @return int|null
     */
    private function categoryId(string $path): ?int
    {
        $id = $this->categories->create()
            ->addAttributeToFilter('url_path', $path)
            ->setPageSize(1)
            ->getFirstItem()
            ->getId();

        return $id === null ? null : (int) $id;
    }
}
