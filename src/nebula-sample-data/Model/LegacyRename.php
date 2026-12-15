<?php

declare(strict_types=1);

namespace Nebula\SampleData\Model;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Nebula\Seed\Model\Tracking\EntityTracker;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * First install phase: carries names an older sample version seeded over to their current name, so
 * the generators find the tracked set and option instead of creating new ones next to them. The
 * engine matches attribute sets on name and select options on admin label, so a renamed set or
 * brand would otherwise come back as a second set and an unknown option.
 */
class LegacyRename
{
    /** @var array<string, string> old attribute set name => current name */
    private const SETS = ['Hollin Yard' => 'Brandt'];

    /** @var array<string, array<string, string>> attribute code => [old admin label => current label] */
    private const OPTIONS = ['brand' => ['Hollin' => 'Brandt']];

    /**
     * @param ResourceConnection $resource
     * @param EavConfig $eavConfig
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly EavConfig $eavConfig
    ) {
    }

    /**
     * @param OutputInterface $output
     * @return int number of renames applied
     */
    public function apply(OutputInterface $output): int
    {
        $connection = $this->resource->getConnection();
        $applied = 0;
        $connection->beginTransaction();
        try {
            foreach (self::SETS as $old => $new) {
                $applied += $this->renameSet($connection, $old, $new, $output);
            }
            foreach (self::OPTIONS as $code => $labels) {
                foreach ($labels as $old => $new) {
                    $applied += $this->renameOption($connection, $code, $old, $new, $output);
                }
            }
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return $applied;
    }

    /**
     * Renames the tracked set and its tracker key. A set under the new name that an earlier failed
     * re-run created is dropped first, but only while no product uses it.
     *
     * @param AdapterInterface $connection
     * @param string $old
     * @param string $new
     * @param OutputInterface $output
     * @return int 1 when renamed, else 0
     */
    private function renameSet(AdapterInterface $connection, string $old, string $new, OutputInterface $output): int
    {
        $oldId = $this->trackedId($connection, EntityTracker::TYPE_ATTRIBUTE_SET, $old);
        if ($oldId === null) {
            return 0;
        }
        $oldId = (int) $oldId;

        $setTable = $this->resource->getTableName('eav_attribute_set');
        $entityTypeId = (int) $this->eavConfig->getEntityType(Product::ENTITY)->getId();
        $clash = $connection->fetchOne(
            $connection->select()->from($setTable, 'attribute_set_id')
                ->where('entity_type_id = ?', $entityTypeId)
                ->where('attribute_set_name = ?', $new)
        );
        if ($clash !== false) {
            $newId = (int) $this->trackedId($connection, EntityTracker::TYPE_ATTRIBUTE_SET, $new);
            if ($newId !== (int) $clash || $this->setInUse($connection, $newId)) {
                $output->writeln(sprintf(
                    '  <comment>Attribute set "%s" exists next to "%s"; left both as they are.</comment>',
                    $new,
                    $old
                ));
                return 0;
            }
            $connection->delete($setTable, ['attribute_set_id = ?' => $newId]);
            $this->deleteTracked($connection, EntityTracker::TYPE_ATTRIBUTE_SET, $new);
        }

        $connection->update($setTable, ['attribute_set_name' => $new], ['attribute_set_id = ?' => $oldId]);
        $this->retrack($connection, EntityTracker::TYPE_ATTRIBUTE_SET, $old, $new);
        $output->writeln(sprintf('  Attribute set "%s" renamed to "%s".', $old, $new));

        return 1;
    }

    /**
     * Relabels the option on a tracked select attribute, in every store where it still has the old label.
     *
     * @param AdapterInterface $connection
     * @param string $code
     * @param string $old
     * @param string $new
     * @param OutputInterface $output
     * @return int 1 when relabelled, else 0
     */
    private function renameOption(
        AdapterInterface $connection,
        string $code,
        string $old,
        string $new,
        OutputInterface $output
    ): int {
        if ($this->trackedId($connection, EntityTracker::TYPE_ATTRIBUTE, $code) === null) {
            return 0;
        }
        $attributeId = (int) $this->eavConfig->getAttribute(Product::ENTITY, $code)->getId();
        if ($attributeId === 0) {
            return 0;
        }

        $optionId = $this->adminOptionId($connection, $attributeId, $old);
        if ($optionId === null) {
            return 0;
        }
        if ($this->adminOptionId($connection, $attributeId, $new) !== null) {
            $output->writeln(sprintf(
                '  <comment>Option "%s" of %s exists next to "%s"; left both as they are.</comment>',
                $new,
                $code,
                $old
            ));
            return 0;
        }

        $connection->update(
            $this->resource->getTableName('eav_attribute_option_value'),
            ['value' => $new],
            ['option_id = ?' => $optionId, 'value = ?' => $old]
        );
        $output->writeln(sprintf('  Option "%s" of %s renamed to "%s".', $old, $code, $new));

        return 1;
    }

    /**
     * @param AdapterInterface $connection
     * @param int $attributeId
     * @param string $label
     * @return int|null
     */
    private function adminOptionId(AdapterInterface $connection, int $attributeId, string $label): ?int
    {
        $id = $connection->fetchOne(
            $connection->select()
                ->from(['v' => $this->resource->getTableName('eav_attribute_option_value')], 'option_id')
                ->join(['o' => $this->resource->getTableName('eav_attribute_option')], 'o.option_id = v.option_id', [])
                ->where('o.attribute_id = ?', $attributeId)
                ->where('v.store_id = 0')
                ->where('v.value = ?', $label)
        );

        return $id === false ? null : (int) $id;
    }

    /**
     * @param AdapterInterface $connection
     * @param int $setId
     * @return bool
     */
    private function setInUse(AdapterInterface $connection, int $setId): bool
    {
        return $connection->fetchOne(
            $connection->select()->from($this->resource->getTableName('catalog_product_entity'), 'entity_id')
                ->where('attribute_set_id = ?', $setId)
                ->limit(1)
        ) !== false;
    }

    /**
     * @param AdapterInterface $connection
     * @param string $type
     * @param string $key
     * @return string|null the tracked entity id, an attribute code for attributes
     */
    private function trackedId(AdapterInterface $connection, string $type, string $key): ?string
    {
        $id = $connection->fetchOne(
            $connection->select()->from($this->resource->getTableName(EntityTracker::TABLE), 'entity_id')
                ->where('profile = ?', ProfileMaterializer::PROFILE)
                ->where('entity_type = ?', $type)
                ->where('natural_key = ?', $key)
                ->limit(1)
        );

        return $id === false ? null : (string) $id;
    }

    /**
     * @param AdapterInterface $connection
     * @param string $type
     * @param string $old
     * @param string $new
     * @return void
     */
    private function retrack(AdapterInterface $connection, string $type, string $old, string $new): void
    {
        $connection->update(
            $this->resource->getTableName(EntityTracker::TABLE),
            ['natural_key' => $new],
            ['profile = ?' => ProfileMaterializer::PROFILE, 'entity_type = ?' => $type, 'natural_key = ?' => $old]
        );
    }

    /**
     * @param AdapterInterface $connection
     * @param string $type
     * @param string $key
     * @return void
     */
    private function deleteTracked(AdapterInterface $connection, string $type, string $key): void
    {
        $connection->delete(
            $this->resource->getTableName(EntityTracker::TABLE),
            ['profile = ?' => ProfileMaterializer::PROFILE, 'entity_type = ?' => $type, 'natural_key = ?' => $key]
        );
    }
}
