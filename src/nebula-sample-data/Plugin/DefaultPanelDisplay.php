<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Nebula\Seed\Model\Generator\ConfigGenerator;
use Nebula\Seed\Model\Run\RunContext;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Opens the header account menu and mini cart as the side panel on the sample. The engine rewrites
 * every config.json value on each run, so this is written separately and only while default scope
 * has no value yet, which keeps a merchant's own choice.
 */
class DefaultPanelDisplay
{
    private const PATH = 'nebula_storefront/components/header_panel_display';
    private const VALUE = 'side';

    public function __construct(
        private readonly WriterInterface $configWriter,
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param ConfigGenerator $subject
     * @param mixed $result
     * @param RunContext $context
     * @param OutputInterface $output
     * @return mixed
     */
    public function afterGenerate(ConfigGenerator $subject, mixed $result, RunContext $context, OutputInterface $output): mixed
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('core_config_data'), 'config_id')
            ->where('scope = ?', 'default')
            ->where('scope_id = ?', 0)
            ->where('path = ?', self::PATH);
        if ($connection->fetchOne($select) === false) {
            $this->configWriter->save(self::PATH, self::VALUE);
        }

        return $result;
    }
}
