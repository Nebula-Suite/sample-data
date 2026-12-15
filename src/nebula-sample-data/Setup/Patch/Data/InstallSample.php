<?php

declare(strict_types=1);

namespace Nebula\SampleData\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\NonTransactionableInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Nebula\SampleData\Service\SampleInstaller;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Applies the sample during setup:upgrade. Set NEBULA_SAMPLE_SKIP=1 or the config value
 * nebula_sample/general/skip to leave it out, then run nebula:sample:install when wanted.
 * Non transactional: the engine places orders and reindexes, which cannot run inside the
 * transaction setup:upgrade wraps around a patch, and one nested rollback would poison it.
 */
class InstallSample implements DataPatchInterface, NonTransactionableInterface, PatchRevertableInterface
{
    public function __construct(
        private readonly SampleInstaller $installer,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return $this
     */
    public function apply(): self
    {
        if ($this->installer->isSkipped()) {
            $this->logger->info('Nebula sample data skipped. Run bin/magento nebula:sample:install to apply it.');

            return $this;
        }

        $this->installer->install($this->output());

        return $this;
    }

    /**
     * @return void
     */
    public function revert(): void
    {
        $this->installer->remove($this->output());
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }

    private function output(): OutputInterface
    {
        return new ConsoleOutput();
    }
}
