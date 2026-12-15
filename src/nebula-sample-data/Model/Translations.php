<?php

declare(strict_types=1);

namespace Nebula\SampleData\Model;

/**
 * Reads the static translations in content/i18n/<locale>.json (made and checked with
 * dev-tools/i18n.php) and shapes them into what the seed profile and the sample plugins consume.
 * Keys follow the English source: product.<sku>.<field>, category.<path>.<field>, page.<id>.<field>,
 * config.<path> or config.<path>#<row>.<field> for JSON menu rows, and so on.
 */
class Translations
{
    /** @var array<string, array<string, string>>|null locale => key => text */
    private ?array $entries = null;

    public function __construct(private readonly ContentSource $content)
    {
    }

    /**
     * @return string[] locales that have a translation file
     */
    public function locales(): array
    {
        return array_keys($this->all());
    }

    /**
     * @param string $locale
     * @return array<string, string> key => translated text, empty for a locale without a file
     */
    public function entries(string $locale): array
    {
        return $this->all()[$locale] ?? [];
    }

    /**
     * The seed's i18n section: per locale product, category and attribute text.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function seedI18n(): array
    {
        $paths = $this->content->categoryPaths();
        $i18n = [];
        foreach ($this->all() as $locale => $words) {
            $products = [];
            foreach ($this->content->products() as $product) {
                $sku = (string) $product['sku'];
                $category = $paths[$product['category']] ?? ContentSource::ROOT;
                $products[$sku] = array_filter([
                    'name' => $words['product.' . $sku . '.name'] ?? '',
                    'short_description' => $words['product.' . $sku . '.short_description'] ?? '',
                    'description' => $this->content->description($product, $category, $words),
                ], 'strlen');
            }

            $categories = [];
            $attributes = [];
            foreach ($words as $key => $text) {
                if (preg_match('/^category\.(.+)\.(name|description)$/', $key, $match)) {
                    $categories[$match[1]][$match[2]] = $text;
                } elseif (preg_match('/^attribute\.([a-z0-9_]+)\.label$/', $key, $match)) {
                    $attributes[$match[1]]['label'] = $text;
                } elseif (preg_match('/^option\.([a-z0-9_]+)\.(.+)$/s', $key, $match)) {
                    $attributes[$match[1]]['options'][$match[2]] = $text;
                }
            }

            $i18n[$locale] = ['products' => $products, 'categories' => $categories, 'attributes' => $attributes];
        }

        return $i18n;
    }

    /**
     * Adds a `translations` map to every page and block of the cms section.
     *
     * @param array{pages: array<int, array<string, mixed>>, blocks: array<int, array<string, mixed>>} $cms
     * @return array{pages: array<int, array<string, mixed>>, blocks: array<int, array<string, mixed>>}
     */
    public function withCms(array $cms): array
    {
        $fields = ['pages' => ['title', 'content_heading', 'meta_title', 'meta_description', 'content'], 'blocks' => ['title', 'content']];
        $prefix = ['pages' => 'page.', 'blocks' => 'block.'];
        foreach ($fields as $kind => $names) {
            foreach ($cms[$kind] as $index => $entry) {
                $translations = $this->fields($prefix[$kind] . $entry['identifier'], $names);
                foreach ($translations as $locale => $values) {
                    if (isset($values['content'])) {
                        $translations[$locale]['content'] = $this->content->withMedia($values['content']);
                    }
                }
                if ($translations !== []) {
                    $cms[$kind][$index]['translations'] = $translations;
                }
            }
        }

        return $cms;
    }

    /**
     * Translated config values per store view code. JSON menu values keep their rows and urls and
     * take the translated text or content of each row.
     *
     * @param array<string, string> $values the profile's config values
     * @param array<string, string> $viewLocales view code => locale
     * @return array<string, array<string, string>> view code => config path => value
     */
    public function configViews(array $values, array $viewLocales): array
    {
        $views = [];
        foreach ($viewLocales as $code => $locale) {
            $translated = [];
            foreach ($this->entries($locale) as $key => $text) {
                if (!preg_match('/^config\.([^#]+)(?:#(\w+)\.(\w+))?$/', $key, $match) || !isset($values[$match[1]])) {
                    continue;
                }
                $path = $match[1];
                if (!isset($match[2])) {
                    $translated[$path] = $text;
                    continue;
                }
                $rows = $translated[$path] ?? json_decode($values[$path], true, 512, JSON_THROW_ON_ERROR);
                $rows[$match[2]][$match[3]] = $text;
                $translated[$path] = $rows;
            }
            foreach ($translated as $path => $value) {
                $translated[$path] = is_array($value)
                    ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                    : $value;
            }
            if ($translated !== []) {
                $views[$code] = $translated;
            }
        }

        return $views;
    }

    /**
     * Translated fields of one content entry per locale, for entries the seed does not translate itself.
     *
     * @param string $prefix key prefix, such as "landing.<url_key>" or "label.<code>"
     * @param string[] $names field names
     * @return array<string, array<string, string>> locale => field => text, only locales with a value
     */
    public function fields(string $prefix, array $names): array
    {
        $result = [];
        foreach ($this->all() as $locale => $words) {
            foreach ($names as $name) {
                if (($words[$prefix . '.' . $name] ?? '') !== '') {
                    $result[$locale][$name] = $words[$prefix . '.' . $name];
                }
            }
        }

        return $result;
    }

    /**
     * Splits one entry over the run views the way the seed's CMS phase does: one variant per
     * translated locale, assigned to that locale's views, and the base variant (locale '') for every
     * other view. Without views (no store section) the base variant keeps all store views.
     *
     * @param array<int, string> $viewLocales store view id => locale, from the run's store context
     * @param array<string, array<string, string>> $translations locale => field => text (fields())
     * @return array<int, array{locale: string, fields: array<string, string>, stores: int[]}> base variant first, locale ''
     */
    public static function variants(array $viewLocales, array $translations): array
    {
        if ($viewLocales === []) {
            return [['locale' => '', 'fields' => [], 'stores' => [0]]];
        }

        $byLocale = [];
        foreach ($viewLocales as $viewId => $locale) {
            $byLocale[$locale][] = (int) $viewId;
        }
        $base = ['locale' => '', 'fields' => [], 'stores' => []];
        $variants = [];
        foreach ($byLocale as $locale => $viewIds) {
            if (($translations[$locale] ?? []) === []) {
                $base['stores'] = array_merge($base['stores'], $viewIds);
                continue;
            }
            $variants[] = ['locale' => (string) $locale, 'fields' => $translations[$locale], 'stores' => $viewIds];
        }
        if ($base['stores'] !== []) {
            array_unshift($variants, $base);
        }

        return $variants;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function all(): array
    {
        if ($this->entries === null) {
            $this->entries = [];
            foreach (glob($this->content->dir() . '/i18n/*.json') ?: [] as $file) {
                $data = $this->content->json('i18n/' . basename($file));
                $this->entries[(string) $data['locale']] = array_map(
                    static fn (array $entry): string => (string) $entry['text'],
                    (array) $data['entries']
                );
            }
            ksort($this->entries);
        }

        return $this->entries;
    }
}
