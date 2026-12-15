<?php

declare(strict_types=1);

namespace Nebula\SampleData\Console\Command;

use Nebula\SampleData\Service\SampleInstaller;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Applies the Brandt Supply sample data. Safe to run again.
 */
class Install extends Command
{
    public function __construct(private readonly SampleInstaller $installer, ?string $name = null)
    {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:sample:install');
        $this->setDescription('Apply the Nebula sample data (catalog, customers, orders, content). Already applied rows are kept.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->installer->install($output);
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
        $output->writeln('<info>Sample data installed.</info>');

        return Command::SUCCESS;
    }
}
