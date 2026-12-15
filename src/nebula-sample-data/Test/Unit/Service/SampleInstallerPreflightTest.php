<?php

declare(strict_types=1);

namespace Nebula\SampleData\Test\Unit\Service;

use Magento\Framework\Module\ModuleListInterface;
use Nebula\SampleData\Exception\NotReadyException;
use Nebula\SampleData\Service\SampleInstaller;
use Nebula\Seed\Model\Profile\ProfileLoader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

class SampleInstallerPreflightTest extends TestCase
{
    public function testDeployIsRefusedBeforeAnythingRunsWhenARequiredModuleIsDisabled(): void
    {
        $loader = $this->createMock(ProfileLoader::class);
        $loader->expects(self::never())->method('load');
        $installer = $this->installer(['Nebula_Seed', 'Nebula_LandingPage'], ['Nebula_Seed'], $loader);

        self::assertSame(['Nebula_LandingPage'], $installer->missingModules());
        $this->expectException(NotReadyException::class);
        $this->expectExceptionMessage('module:enable Nebula_LandingPage');
        $installer->install(new BufferedOutput());
    }

    public function testNoModuleIsMissingWhenAllAreEnabled(): void
    {
        $installer = $this->installer(['Nebula_Seed', 'Nebula_LandingPage'], ['Nebula_Seed', 'Nebula_LandingPage']);

        self::assertSame([], $installer->missingModules());
    }

    public function testAnUnloadableProfileIsARefusal(): void
    {
        $loader = $this->createStub(ProfileLoader::class);
        $loader->method('load')->willThrowException(new \InvalidArgumentException('Profile "nebula-sample" not found.'));
        $installer = $this->installer(['Nebula_Seed'], ['Nebula_Seed'], $loader);

        $this->expectException(NotReadyException::class);
        $this->expectExceptionMessage('Profile "nebula-sample" not found.');
        $installer->install(new BufferedOutput());
    }

    /**
     * @param string[] $required
     * @param string[] $enabled
     */
    private function installer(array $required, array $enabled, ?ProfileLoader $loader = null): SampleInstaller
    {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('has')->willReturnCallback(static fn (string $name): bool => in_array($name, $enabled, true));

        $args = [];
        foreach ((new \ReflectionClass(SampleInstaller::class))->getConstructor()->getParameters() as $parameter) {
            $type = (string) $parameter->getType();
            $args[$parameter->getName()] = match (true) {
                $parameter->getName() === 'requiredModules' => $required,
                $type === ModuleListInterface::class => $moduleList,
                $type === ProfileLoader::class && $loader !== null => $loader,
                default => $this->createStub($type),
            };
        }

        return new SampleInstaller(...$args);
    }
}
