<?php

declare(strict_types=1);

namespace Nebula\SampleData\Console\Command;

use Nebula\SampleData\Service\SampleVerifier;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Checks the shop against the sample's acceptance file. Exits non zero when a check fails.
 */
class Verify extends Command
{
    public const NAME = 'nebula:sample-data:verify';
    /** The 1.1 name, kept as an alias so scripts that call it still work. */
    public const LEGACY_NAME = 'nebula:sample:verify';

    public function __construct(private readonly SampleVerifier $verifier, ?string $name = null)
    {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName(self::NAME);
        $this->setAliases([self::LEGACY_NAME]);
        $this->setDescription('Check the sample data against its acceptance file.');
        $this->addOption('report', 'r', InputOption::VALUE_NONE, 'Also print counts per entity type, order status and product type.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $failures = 0;
        foreach ($this->verifier->check() as $result) {
            $failures += $result['ok'] ? 0 : 1;
            $output->writeln(sprintf(
                '%s  %-50s %-26s expected %s',
                $result['ok'] ? '<info>ok</info>  ' : '<error>FAIL</error>',
                $result['name'],
                $result['actual'],
                $result['expected']
            ));
        }

        if ($input->getOption('report')) {
            foreach ($this->verifier->report() as $section => $counts) {
                $output->writeln('');
                $output->writeln('<comment>' . $section . '</comment>');
                foreach ($counts as $label => $count) {
                    $output->writeln(sprintf('  %-28s %d', $label, $count));
                }
            }
        }

        if ($failures > 0) {
            $output->writeln(sprintf('<error>%d check(s) failed.</error>', $failures));

            return Command::FAILURE;
        }
        $output->writeln('<info>All sample checks passed.</info>');

        return Command::SUCCESS;
    }
}
