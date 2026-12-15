<?php

declare(strict_types=1);

namespace Nebula\SampleData\Test\Unit\Setup\Patch\Data;

use Nebula\SampleData\Service\SampleInstaller;
use Nebula\SampleData\Setup\Patch\Data\InstallSample;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Output\BufferedOutput;

class InstallSampleTest extends TestCase
{
    public function testApplyInstallsNothingAndPointsAtTheDeployCommand(): void
    {
        $installer = $this->createMock(SampleInstaller::class);
        $installer->expects(self::never())->method('install');
        $installer->expects(self::never())->method('remove');
        $installer->expects(self::never())->method('refreshContent');
        $installer->expects(self::never())->method('markInstalled');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with(InstallSample::HINT);
        $output = new BufferedOutput();

        $patch = new InstallSample($installer, $logger, $output);

        self::assertSame($patch, $patch->apply());
        $printed = $output->fetch();
        self::assertStringNotContainsString("\n", trim($printed), 'one line');
        self::assertStringContainsString('bin/magento nebula:sample-data:deploy', $printed);
    }

    public function testRevertLeavesAShopWithoutTheSampleAlone(): void
    {
        $installer = $this->createMock(SampleInstaller::class);
        $installer->method('isInstalled')->willReturn(false);
        $installer->expects(self::never())->method('remove');

        (new InstallSample($installer, $this->createStub(LoggerInterface::class), new BufferedOutput()))->revert();
    }

    public function testRevertRemovesTheSampleWhenTheInstalledFlagIsSet(): void
    {
        $output = new BufferedOutput();
        $installer = $this->createMock(SampleInstaller::class);
        $installer->method('isInstalled')->willReturn(true);
        $installer->expects(self::once())->method('remove')->with($output);

        (new InstallSample($installer, $this->createStub(LoggerInterface::class), $output))->revert();
    }

    public function testPatchHasNoDependenciesOrAliases(): void
    {
        $patch = new InstallSample($this->createStub(SampleInstaller::class), $this->createStub(LoggerInterface::class));

        self::assertSame([], InstallSample::getDependencies());
        self::assertSame([], $patch->getAliases());
    }
}
