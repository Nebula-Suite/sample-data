<?php

declare(strict_types=1);

namespace Nebula\SampleData\Test\Unit\Plugin;

use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Nebula\SampleData\Model\ShippedEmailBodies;
use Nebula\SampleData\Plugin\ApplyEmailBodies;
use Nebula\Seed\Model\Generator\EmailTemplateGenerator;
use Nebula\Seed\Model\Profile\Profile;
use Nebula\Seed\Model\Random\SeededRandom;
use Nebula\Seed\Model\Run\RunContext;
use Nebula\Seed\Model\Tracking\ContentHash;
use Nebula\Seed\Model\Tracking\EntityTracker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

class ApplyEmailBodiesTest extends TestCase
{
    private const CONTENT = __DIR__ . '/../../../content/email';

    private const NEW_BODY = "<p>Corrected text.</p>\n";

    public function testEveryBodyShippedNowIsKnown(): void
    {
        $shipped = new ShippedEmailBodies();
        foreach (glob(self::CONTENT . '/*.html') as $file) {
            self::assertTrue(
                $shipped->has($shipped->wrap((string) file_get_contents($file))),
                basename($file) . ' changed: add its hash to ShippedEmailBodies.'
            );
        }
    }

    public function testAnUntouchedShippedBodyIsUpdated(): void
    {
        $text = $this->currentShippedText();

        [$saved, $output] = $this->deploy($text);

        self::assertSame((new ShippedEmailBodies())->wrap(self::NEW_BODY), $saved);
        self::assertSame('', $output);
    }

    public function testAShippedBodySavedInTheAdminIsStillUpdated(): void
    {
        [$saved] = $this->deploy(str_replace("\n", "\r\n", $this->currentShippedText()));

        self::assertSame((new ShippedEmailBodies())->wrap(self::NEW_BODY), $saved);
    }

    public function testAnEditedBodyStaysAndIsNamed(): void
    {
        [$saved, $output] = $this->deploy($this->currentShippedText() . '<p>Our own line.</p>');

        self::assertNull($saved);
        self::assertStringContainsString('sample_welcome was edited', $output);
    }

    public function testThePlaceholderTheEngineCreatedIsFilled(): void
    {
        $placeholder = '<h1>sample_welcome</h1>';

        [$saved] = $this->deploy($placeholder, ContentHash::of(['subject' => 'Welcome', 'text' => $placeholder]));

        self::assertSame((new ShippedEmailBodies())->wrap(self::NEW_BODY), $saved);
    }

    public function testASecondDeployChangesNothing(): void
    {
        [$saved, $output] = $this->deploy((new ShippedEmailBodies())->wrap(self::NEW_BODY));

        self::assertNull($saved);
        self::assertSame('', $output);
    }

    public function testADeletedTemplateIsNotRecreated(): void
    {
        [$saved] = $this->deploy('', null, false);

        self::assertNull($saved);
    }

    private function currentShippedText(): string
    {
        return (new ShippedEmailBodies())->wrap((string) file_get_contents(self::CONTENT . '/welcome.html'));
    }

    /**
     * @param string $current the template text in the database
     * @param string|null $recorded the hash the engine recorded for the template
     * @param bool $exists
     * @return array{0: string|null, 1: string} the saved text, null when nothing was saved, and the output
     */
    private function deploy(string $current, ?string $recorded = null, bool $exists = true): array
    {
        $text = $current;
        $template = $this->createStub(Template::class);
        $template->method('getId')->willReturn($exists ? '5' : null);
        $template->method('__call')->willReturnCallback(
            static function (string $method, array $arguments) use (&$text, $template): mixed {
                if ($method === 'setTemplateText') {
                    $text = $arguments[0];
                    return $template;
                }
                return $method === 'getTemplateText' ? $text : null;
            }
        );
        $template->method('getData')->willReturnCallback(
            static fn (string $key): string => $key === 'template_subject' ? 'Welcome' : $current
        );

        $factory = $this->createStub(TemplateFactory::class);
        $factory->method('create')->willReturn($template);

        $saved = null;
        $resource = $this->createStub(TemplateResource::class);
        $resource->method('save')->willReturnCallback(function () use (&$saved, &$text, $resource) {
            $saved = $text;
            return $resource;
        });

        $tracker = $this->createStub(EntityTracker::class);
        $tracker->method('findEntityId')->willReturn('5');
        $tracker->method('contentHash')->willReturn($recorded);

        $profile = new Profile([
            'code' => 'nebula-sample',
            'extras' => ['email_templates' => [['label' => 'sample_welcome', 'body' => self::NEW_BODY]]],
        ], '/srv/seed/nebula-sample');
        $output = new BufferedOutput();
        $plugin = new ApplyEmailBodies($factory, $resource, $tracker, new ShippedEmailBodies());
        $plugin->afterGenerate(
            $this->createStub(EmailTemplateGenerator::class),
            null,
            new RunContext('run-1', 1, $profile, '2026-01-01', new SeededRandom(1)),
            $output
        );

        return [$saved, $output->fetch()];
    }
}
