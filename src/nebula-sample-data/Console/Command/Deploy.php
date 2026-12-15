<?php

declare(strict_types=1);

namespace Nebula\SampleData\Console\Command;

use Nebula\SampleData\Exception\NotReadyException;
use Nebula\SampleData\Service\SampleInstaller;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Deploys the Brandt Supply sample data. setup:upgrade does not install it; this command does.
 * Safe to run again: rows that exist are kept.
 */
class Deploy extends Command
{
    public const NAME = 'nebula:sample-data:deploy';
    /** The 1.1 name, kept as an alias so scripts that call it still work. */
    public const LEGACY_NAME = 'nebula:sample:install';

    public function __construct(private readonly SampleInstaller $installer, ?string $name = null)
    {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName(self::NAME);
        $this->setAliases([self::LEGACY_NAME]);
        $this->setDescription('Deploy the Nebula sample data (catalog, customers, orders, content). Already applied rows are kept.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->installer->install($output);
        } catch (NotReadyException $e) {
            // Preflight and profile problems: the message says what to fix, nothing was written.
            $output->writeln('<error>Sample data was not deployed: ' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        } catch (\Throwable $e) {
            $output->writeln(sprintf(
                '<error>Sample data deploy failed: %s (%s)</error>',
                $e->getMessage(),
                $e::class
            ));
            $output->writeln(
                'Run ' . self::NAME . ' again once the cause is fixed: rows that already exist are kept. '
                . 'To take out what was written so far, run ' . Remove::NAME . '.'
            );
            if ($output->isVerbose()) {
                $output->writeln($e->getTraceAsString());
            } else {
                $output->writeln('Add -v for the stack trace.');
            }

            return Command::FAILURE;
        }
        $output->writeln('<info>Sample data deployed.</info>');

        return Command::SUCCESS;
    }
}
