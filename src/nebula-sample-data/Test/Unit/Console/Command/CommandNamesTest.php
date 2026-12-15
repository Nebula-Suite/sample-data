<?php

declare(strict_types=1);

namespace Nebula\SampleData\Test\Unit\Console\Command;

use Nebula\SampleData\Console\Command\Deploy;
use Nebula\SampleData\Console\Command\Remove;
use Nebula\SampleData\Console\Command\Verify;
use Nebula\SampleData\Service\SampleInstaller;
use Nebula\SampleData\Service\SampleVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;

class CommandNamesTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function commands(): array
    {
        return [
            'deploy' => [Deploy::class, 'nebula:sample-data:deploy', 'nebula:sample:install'],
            'remove' => [Remove::class, 'nebula:sample-data:remove', 'nebula:sample:remove'],
            'verify' => [Verify::class, 'nebula:sample-data:verify', 'nebula:sample:verify'],
        ];
    }

    #[DataProvider('commands')]
    public function testCommandHasTheNewNameAndTheOldOneAsAlias(string $class, string $name, string $legacy): void
    {
        $command = $this->command($class);

        self::assertSame($name, $command->getName());
        self::assertSame([$legacy], $command->getAliases());
    }

    #[DataProvider('commands')]
    public function testBothNamesResolveToTheSameCommand(string $class, string $name, string $legacy): void
    {
        $application = new Application();
        $command = $this->command($class);
        $application->addCommands([$command]);

        self::assertSame($command, $application->find($name));
        self::assertSame($command, $application->find($legacy));
    }

    public function testVerifyKeepsItsReportOption(): void
    {
        $option = $this->command(Verify::class)->getDefinition()->getOption('report');

        self::assertSame('r', $option->getShortcut());
        self::assertFalse($option->acceptValue());
    }

    public function testDeployAndRemoveTakeNoOptions(): void
    {
        self::assertSame([], $this->command(Deploy::class)->getDefinition()->getOptions());
        self::assertSame([], $this->command(Remove::class)->getDefinition()->getOptions());
    }

    /**
     * @param class-string<Command> $class
     */
    private function command(string $class): Command
    {
        return $class === Verify::class
            ? new Verify($this->createStub(SampleVerifier::class))
            : new $class($this->createStub(SampleInstaller::class));
    }
}
