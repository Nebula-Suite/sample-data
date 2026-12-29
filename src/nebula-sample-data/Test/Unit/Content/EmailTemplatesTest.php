<?php

declare(strict_types=1);

namespace Nebula\SampleData\Test\Unit\Content;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EmailTemplatesTest extends TestCase
{
    /**
     * Magento 2.4.9 strict template variables drop objects passed to a layout or block
     * directive, so only database ids may be handed on.
     */
    #[DataProvider('templates')]
    public function testLayoutAndBlockDirectivesPassOnlyIds(string $file): void
    {
        preg_match_all('/{{(?:layout|block)\s.*?}}/s', (string) file_get_contents($file), $directives);
        preg_match_all('/=\s*"?\$([\w.]+)/', implode("\n", $directives[0]), $variables);
        $objects = array_values(array_filter(
            $variables[1],
            static fn (string $name): bool => !str_ends_with($name, '_id')
        ));

        $this->assertSame([], $objects, basename($file) . ' passes objects to a directive');
    }

    /** @return iterable<string, array{string}> */
    public static function templates(): iterable
    {
        foreach ((array) glob(dirname(__DIR__, 3) . '/content/email/*.html') as $file) {
            yield basename($file) => [$file];
        }
    }
}
