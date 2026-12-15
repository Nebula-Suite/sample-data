<?php

declare(strict_types=1);

namespace Nebula\SampleData\Service;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Serialize\Serializer\Json;
use Nebula\SampleData\Model\ProfileMaterializer;

/**
 * The sample's own acceptance gate (see etc/sample-verify.json) and a count report of what the
 * sample owns, read from the engine's tracking table.
 */
class SampleVerifier
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly ComponentRegistrar $registrar,
        private readonly Json $json
    ) {
    }

    /**
     * @return array<int, array{name: string, actual: string, expected: string, ok: bool}>
     */
    public function check(): array
    {
        $manifest = $this->manifest();
        $connection = $this->resource->getConnection();
        $results = [];

        foreach ($manifest['checks'] as $check) {
            $table = $this->resource->getTableName((string) $check['table']);
            if (!$connection->isTableExists($table)) {
                $results[] = ['name' => $check['grid'], 'actual' => 'no table', 'expected' => '>= ' . $check['min'], 'ok' => false];
                continue;
            }
            $select = $connection->select()->from($table, ['n' => new \Zend_Db_Expr('COUNT(*)')]);
            if (!empty($check['where'])) {
                $select->where((string) $check['where']);
            }
            $count = (int) $connection->fetchOne($select);
            $results[] = ['name' => $check['grid'], 'actual' => (string) $count, 'expected' => '>= ' . $check['min'], 'ok' => $count >= (int) $check['min']];
        }

        $range = $manifest['orders_per_customer'];
        $perCustomer = array_values($this->ordersPerCustomer());
        $min = $perCustomer === [] ? 0 : min($perCustomer);
        $max = $perCustomer === [] ? 0 : max($perCustomer);
        $results[] = [
            'name' => 'Orders per sample customer',
            'actual' => sprintf('%d to %d (%d customers)', $min, $max, count($perCustomer)),
            'expected' => sprintf('%d to %d', $range['min'], $range['max']),
            'ok' => $perCustomer !== [] && $min >= $range['min'] && $max <= $range['max'],
        ];

        $statuses = $this->ordersPerStatus();
        $missing = array_values(array_diff($manifest['statuses'], array_keys($statuses)));
        $results[] = [
            'name' => 'Order statuses present',
            'actual' => $missing === [] ? 'all' : 'missing ' . implode(', ', $missing),
            'expected' => implode(', ', $manifest['statuses']),
            'ok' => $missing === [],
        ];

        return $results;
    }

    /**
     * @return array<string, array<string, int>> section => label => count
     */
    public function report(): array
    {
        $connection = $this->resource->getConnection();
        $tracked = $connection->fetchPairs(
            $connection->select()
                ->from($this->resource->getTableName('nebula_seed_entity'), ['entity_type', 'n' => new \Zend_Db_Expr('COUNT(*)')])
                ->where('profile = ?', ProfileMaterializer::PROFILE)
                ->group('entity_type')
        );
        ksort($tracked);

        $perCustomer = array_values($this->ordersPerCustomer());
        $types = $connection->fetchPairs(
            $connection->select()
                ->from(['p' => $this->resource->getTableName('catalog_product_entity')], ['type_id', 'n' => new \Zend_Db_Expr('COUNT(*)')])
                ->join(['t' => $this->resource->getTableName('nebula_seed_entity')], 't.natural_key = p.sku AND t.entity_type = \'product\' AND t.profile = \'' . ProfileMaterializer::PROFILE . '\'', [])
                ->group('type_id')
        );
        ksort($types);

        $tables = [
            'invoices' => 'sales_invoice', 'shipments' => 'sales_shipment', 'credit memos' => 'sales_creditmemo',
            'wishlists' => 'wishlist', 'wishlist items' => 'wishlist_item', 'reviews' => 'review',
            'cms pages' => 'cms_page', 'cms blocks' => 'cms_block', 'email templates' => 'email_template',
            'product labels' => 'nebula_product_label', 'landing pages' => 'nebula_landing_page',
            'media gallery assets' => 'media_gallery_asset', 'customers (all)' => 'customer_entity',
            'products (all)' => 'catalog_product_entity',
        ];
        $totals = [];
        foreach ($tables as $label => $table) {
            $totals[$label] = (int) $connection->fetchOne($connection->select()->from($this->resource->getTableName($table), [new \Zend_Db_Expr('COUNT(*)')]));
        }
        $totals['custom url rewrites'] = (int) $connection->fetchOne(
            $connection->select()->from($this->resource->getTableName('url_rewrite'), [new \Zend_Db_Expr('COUNT(*)')])->where('entity_type = ?', 'custom')
        );

        return [
            'tracked by the sample' => array_map('intval', $tracked),
            'sample products by type' => array_map('intval', $types),
            'orders per status' => $this->ordersPerStatus(),
            'orders per customer' => [
                'customers' => count($perCustomer),
                'min' => $perCustomer === [] ? 0 : min($perCustomer),
                'max' => $perCustomer === [] ? 0 : max($perCustomer),
                'orders' => array_sum($perCustomer),
            ],
            'shop totals' => $totals,
        ];
    }

    /**
     * @return array<string, int> status => orders of sample customers
     */
    public function ordersPerStatus(): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('sales_order'), ['status', 'n' => new \Zend_Db_Expr('COUNT(*)')])
            ->where('customer_id IN (?)', $this->customerIds() ?: [0])
            ->group('status');

        return array_map('intval', $connection->fetchPairs($select));
    }

    /**
     * @return array<int, int> customer id => orders
     */
    private function ordersPerCustomer(): array
    {
        $connection = $this->resource->getConnection();
        $ids = $this->customerIds();
        $counts = array_fill_keys($ids, 0);
        $select = $connection->select()
            ->from($this->resource->getTableName('sales_order'), ['customer_id', 'n' => new \Zend_Db_Expr('COUNT(*)')])
            ->where('customer_id IN (?)', $ids ?: [0])
            ->group('customer_id');
        foreach ($connection->fetchPairs($select) as $id => $n) {
            $counts[(int) $id] = (int) $n;
        }

        return $counts;
    }

    /**
     * @return int[]
     */
    private function customerIds(): array
    {
        $connection = $this->resource->getConnection();

        return array_map('intval', $connection->fetchCol(
            $connection->select()
                ->from($this->resource->getTableName('nebula_seed_entity'), ['entity_id'])
                ->where('profile = ?', ProfileMaterializer::PROFILE)
                ->where('entity_type = ?', 'customer')
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        $path = (string) $this->registrar->getPath(ComponentRegistrar::MODULE, 'Nebula_SampleData') . '/etc/sample-verify.json';

        return (array) $this->json->unserialize((string) file_get_contents($path));
    }
}
