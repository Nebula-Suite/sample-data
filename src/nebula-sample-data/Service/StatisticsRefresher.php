<?php

declare(strict_types=1);

namespace Nebula\SampleData\Service;

use Magento\Framework\ObjectManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Rebuilds the report aggregates ("Refresh Statistics" in the admin). Without it the dashboard
 * and the sales reports stay empty after orders are seeded.
 */
class StatisticsRefresher
{
    private const REPORTS = [
        \Magento\Sales\Model\ResourceModel\Report\Order::class,
        \Magento\Sales\Model\ResourceModel\Report\Shipping::class,
        \Magento\Sales\Model\ResourceModel\Report\Invoiced::class,
        \Magento\Sales\Model\ResourceModel\Report\Refunded::class,
        \Magento\Sales\Model\ResourceModel\Report\Bestsellers::class,
        \Magento\Tax\Model\ResourceModel\Report\Tax::class,
        \Magento\SalesRule\Model\ResourceModel\Report\Rule::class,
        \Magento\Reports\Model\ResourceModel\Order\Createdat::class,
    ];

    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return int number of aggregates refreshed
     */
    public function refresh(): int
    {
        $done = 0;
        foreach (self::REPORTS as $class) {
            if (!class_exists($class)) {
                continue;
            }
            try {
                $this->objectManager->create($class)->aggregate();
                $done++;
            } catch (\Throwable $e) {
                $this->logger->warning(sprintf('Nebula sample: statistics %s skipped: %s', $class, $e->getMessage()));
            }
        }

        return $done;
    }
}
