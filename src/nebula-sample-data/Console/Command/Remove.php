<?php

declare(strict_types=1);

namespace Nebula\SampleData\Console\Command;

use Nebula\SampleData\Service\SampleInstaller;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes exactly what the sample created. Rows the merchant added are left alone.
 */
class Remove extends Command
{
    public const NAME = 'nebula:sample-data:remove';
    /** The 1.1 name, kept as an alias so scripts that call it still work. */
    public const LEGACY_NAME = 'nebula:sample:remove';

    public function __construct(private readonly SampleInstaller $installer, ?string $name = null)
    {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName(self::NAME);
        $this->setAliases([self::LEGACY_NAME]);
        $this->setDescription('Remove the Nebula sample data. Run this before composer remove nebula/sample.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->installer->remove($output);
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
        $output->writeln('<info>Sample data removed.</info>');

        return Command::SUCCESS;
    }
}
