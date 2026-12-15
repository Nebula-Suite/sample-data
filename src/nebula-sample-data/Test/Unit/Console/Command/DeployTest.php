<?php

declare(strict_types=1);

namespace Nebula\SampleData\Test\Unit\Console\Command;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Nebula\SampleData\Console\Command\Deploy;
use Nebula\SampleData\Exception\NotReadyException;
use Nebula\SampleData\Service\SampleInstaller;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class DeployTest extends TestCase
{
    public function testDeployRunsTheInstaller(): void
    {
        $installer = $this->createMock(SampleInstaller::class);
        $installer->expects(self::once())->method('install');
        $tester = new CommandTester(new Deploy($installer));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('Sample data deployed.', $tester->getDisplay());
    }

    public function testRefusalSaysWhatToFix(): void
    {
        $installer = $this->createStub(SampleInstaller::class);
        $installer->method('install')->willThrowException(new NotReadyException(
            new Phrase('the sample needs these modules enabled: %1.', ['Nebula_LandingPage'])
        ));
        $tester = new CommandTester(new Deploy($installer));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertStringContainsString('Sample data was not deployed', $display);
        self::assertStringContainsString('Nebula_LandingPage', $display);
    }

    public function testFailureMidwayNamesTheCauseAndTheWayBack(): void
    {
        $installer = $this->createStub(SampleInstaller::class);
        $installer->method('install')->willThrowException(new \RuntimeException('order placement failed'));
        $tester = new CommandTester(new Deploy($installer));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertStringContainsString('Sample data deploy failed: order placement failed (RuntimeException)', $display);
        self::assertStringContainsString('nebula:sample-data:deploy again', $display);
        self::assertStringContainsString('nebula:sample-data:remove', $display);
    }

    public function testLocalizedFailureMidwayIsNotReportedAsNothingWritten(): void
    {
        // Generators throw LocalizedException after rows exist; only NotReadyException means nothing was written.
        $installer = $this->createStub(SampleInstaller::class);
        $installer->method('install')->willThrowException(
            new LocalizedException(new Phrase('Could not save the product.'))
        );
        $tester = new CommandTester(new Deploy($installer));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertStringNotContainsString('was not deployed', $display);
        self::assertStringContainsString('Sample data deploy failed: Could not save the product.', $display);
        self::assertStringContainsString('nebula:sample-data:remove', $display);
    }
}
