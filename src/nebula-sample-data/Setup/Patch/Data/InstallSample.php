<?php

declare(strict_types=1);

namespace Nebula\SampleData\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\NonTransactionableInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Nebula\SampleData\Console\Command\Deploy;
use Nebula\SampleData\Service\SampleInstaller;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Up to 1.1 this patch installed the sample during setup:upgrade. Now setup:upgrade installs
 * nothing: the sample is deployed only by bin/magento nebula:sample-data:deploy. The class stays so
 * shops where the patch already ran keep a coherent patch_list, and so module:uninstall still reverts.
 *
 * apply() logs and prints a one-line hint. revert() removes the sample only when the installed flag
 * (nebula_sample/general/installed) says it is on the shop, so uninstalling the module from a shop
 * that never deployed the sample touches nothing.
 * Non transactional: revert() runs the engine's teardown, which reindexes and cannot run inside the
 * transaction Magento wraps around a patch.
 */
class InstallSample implements DataPatchInterface, NonTransactionableInterface, PatchRevertableInterface
{
    public const HINT = 'Nebula sample data is not installed by setup:upgrade. Run bin/magento '
        . Deploy::NAME . ' to deploy it.';

    public function __construct(
        private readonly SampleInstaller $installer,
        private readonly LoggerInterface $logger,
        private readonly ?OutputInterface $output = null
    ) {
    }

    /**
     * @return $this
     */
    public function apply(): self
    {
        $this->logger->info(self::HINT);
        $this->output()->writeln(self::HINT);

        return $this;
    }

    /**
     * @return void
     */
    public function revert(): void
    {
        if (!$this->installer->isInstalled()) {
            $this->logger->info('Nebula sample data is not on this shop; nothing to revert.');

            return;
        }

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
        return $this->output ?? new ConsoleOutput();
    }
}
