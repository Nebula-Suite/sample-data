<?php

declare(strict_types=1);

namespace Nebula\SampleData\Setup;

use Magento\Framework\Setup\InstallDataInterface;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\SampleData\Service\SampleInstaller;
use Symfony\Component\Console\Output\ConsoleOutput;

/**
 * Runs on every setup:upgrade. setup:upgrade never installs the sample (nebula:sample-data:deploy
 * does), and a deploy writes the content of the release it ran from, so a later sample release would
 * not reach a shop that has the sample. This refreshes the sample's CMS content the merchant never
 * edited. It does nothing when the sample is not installed, or when NEBULA_SAMPLE_SKIP=1 or the
 * config value nebula_sample/general/skip asks setup:upgrade to leave the sample alone. Installed
 * means the flag nebula_sample/general/installed, set by deploy and cleared by remove.
 */
class RecurringData implements InstallDataInterface
{
    public function __construct(private readonly SampleInstaller $installer)
    {
    }

    /**
     * @param ModuleDataSetupInterface $setup
     * @param ModuleContextInterface $context
     * @return void
     */
    public function install(ModuleDataSetupInterface $setup, ModuleContextInterface $context): void
    {
        if ($this->installer->isSkipped() || $this->installer->hasInstalled()) {
            return;
        }

        $connection = $setup->getConnection();
        $flagged = $connection->fetchOne(
            $connection->select()
                ->from($setup->getTable('core_config_data'), 'value')
                ->where('path = ?', SampleInstaller::INSTALLED_CONFIG)
                ->where('scope = ?', 'default')
        );
        if (!$flagged) {
            // Shops installed before the flag existed: the sample's home page is the proof.
            $legacy = $connection->fetchOne(
                $connection->select()
                    ->from($setup->getTable('cms_page'), 'page_id')
                    ->where('identifier = ?', 'sample-home')
            );
            if (!$legacy) {
                return;
            }
            $this->installer->markInstalled();
        }

        $this->installer->refreshContent(new ConsoleOutput());
    }
}
