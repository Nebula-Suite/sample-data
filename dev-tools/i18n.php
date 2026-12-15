<?php
declare(strict_types=1);

/**
 * Static translations of the sample content (src/nebula-sample-data/content/i18n/<locale>.json).
 *
 *   php dev-tools/i18n.php source            English source strings as one flat key map
 *   php dev-tools/i18n.php todo <locale>     keys that are missing or stale, with their English text
 *   php dev-tools/i18n.php stamp <locale>    record the current source hash on every translated entry
 *   php dev-tools/i18n.php check [locale]    fail on a missing, stale, unknown or malformed entry
 *
 * Every entry stores the hash of the English text it was translated from, so an English edit
 * flags the translation as stale until it is reviewed and stamped again.
 */

const CONTENT = __DIR__ . '/../src/nebula-sample-data/content';
const CONFIG = __DIR__ . '/../src/nebula-sample-data/seed/nebula-sample/config.json';
const LOCALES = ['nl_NL', 'de_DE', 'pl_PL'];
/** Config paths whose value is shop text. JSON menu values are split per row field. */
const CONFIG_TEXT = [
    'general/store_information/hours',
    'design/head/default_description',
    'design/footer/copyright',
    'nebula_storefront/catalog/in_stock_text',
    'nebula_storefront/catalog/review_form_disclosure_label',
    'nebula_storefront/newsletter_band/heading',
    'nebula_storefront/newsletter_band/text',
    'nebula_storefront/appearance/footer_tagline',
    'nebula_storefront/appearance/footer_centre_text',
    'siteation_storeinfo_usps/header/usps',
    'siteation_storeinfo_menus/about/menu_heading',
    'siteation_storeinfo_menus/about/menu',
    'siteation_storeinfo_menus/services/menu_heading',
    'siteation_storeinfo_menus/services/menu',
    'siteation_storeinfo_menus/custom_1/menu_heading',
    'siteation_storeinfo_menus/custom_1/menu',
    'siteation_storeinfo_menus/legal/menu',
    'nebula_storefront/contact/eyebrow',
    'nebula_storefront/contact/heading',
    'nebula_storefront/contact/intro',
    'nebula_storefront/components/header_search_placeholder',
];
/** Fixed words of the generated product description (ContentSource::description). */
const STRINGS = ['Brand', 'Range', 'Options', 'Size', 'Model', 'Technical detail', 'Specification'];

/**
 * @param string $file path relative to src/nebula-sample-data/content/
 * @return array<string, mixed>
 */
function readJson(string $file): array
{
    return json_decode((string) file_get_contents(CONTENT . '/' . $file), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * @return array<string, string> key => English text
 */
function source(): array
{
    $out = [];
    $catalog = readJson('catalog/products.json')['products'];
    foreach ($catalog as $product) {
        $out['product.' . $product['sku'] . '.name'] = $product['name'];
        $out['product.' . $product['sku'] . '.short_description'] = $product['short_description'];
    }
    foreach (readJson('catalog/categories.json')['categories'] as $top) {
        foreach (['name', 'description'] as $field) {
            if (!empty($top[$field]) && !($field === 'description' && !empty($top['intro_block']))) {
                $out['category.' . $top['url_key'] . '.' . $field] = $top[$field];
            }
        }
        foreach ($top['children'] ?? [] as $child) {
            $out['category.' . $top['url_key'] . '/' . $child['url_key'] . '.name'] = $child['name'];
            if (!empty($child['description'])) {
                $out['category.' . $top['url_key'] . '/' . $child['url_key'] . '.description'] = $child['description'];
            }
        }
    }
    foreach (readJson('catalog/details.json')['attributes'] as $attribute) {
        $out['attribute.' . $attribute['code'] . '.label'] = $attribute['label'];
        foreach ($attribute['options'] as $option) {
            $out['option.' . $attribute['code'] . '.' . $option] = (string) $option;
        }
    }
    foreach (['brand' => 'Brand', 'unit_of_sale' => 'Unit of sale', 'finish' => 'Finish', 'pack_quantity' => 'Pack Quantity', 'length_mm' => 'Length'] as $code => $label) {
        $out['attribute.' . $code . '.label'] = $label;
    }
    $variantOptions = [];
    foreach ($catalog as $product) {
        foreach ($product['variants'] ?? [] as $variant) {
            foreach ($variant['attributes'] as $code => $value) {
                $variantOptions['option.' . $code . '.' . $value] = (string) $value;
            }
        }
        foreach ($product['facts'] ?? [] as $code => $value) {
            if (in_array($code, ['unit_of_sale', 'finish'], true)) {
                $variantOptions['option.' . $code . '.' . $value] = (string) $value;
            }
        }
    }
    $out += $variantOptions;
    foreach (STRINGS as $string) {
        $out['string.' . $string] = $string;
    }
    foreach (readJson('cms/pages.json')['pages'] as $page) {
        foreach (['title', 'content_heading', 'meta_title', 'meta_description'] as $field) {
            if (($page[$field] ?? '') !== '') {
                $out['page.' . $page['identifier'] . '.' . $field] = $page[$field];
            }
        }
        $out['page.' . $page['identifier'] . '.content'] = (string) file_get_contents(CONTENT . '/cms/' . $page['content_file']);
    }
    foreach (readJson('cms/blocks.json')['blocks'] as $block) {
        $out['block.' . $block['identifier'] . '.title'] = $block['title'];
        $out['block.' . $block['identifier'] . '.content'] = (string) file_get_contents(CONTENT . '/cms/' . $block['content_file']);
    }
    foreach (readJson('landing-pages/landing-pages.json')['pages'] as $page) {
        foreach (['title', 'meta_title', 'meta_description'] as $field) {
            $out['landing.' . $page['url_key'] . '.' . $field] = $page[$field];
        }
        $out['landing.' . $page['url_key'] . '.content'] = (string) file_get_contents(CONTENT . '/landing-pages/' . $page['content_file']);
    }
    foreach (readJson('labels/labels.json')['labels'] as $label) {
        $out['label.' . $label['code'] . '.text'] = $label['text'];
    }
    $values = json_decode((string) file_get_contents(CONFIG), true, 512, JSON_THROW_ON_ERROR)['values'];
    foreach (CONFIG_TEXT as $path) {
        $rows = str_starts_with($values[$path], '{') ? json_decode($values[$path], true) : null;
        if (!is_array($rows)) {
            $out['config.' . $path] = $values[$path];
            continue;
        }
        foreach ($rows as $row => $fields) {
            foreach (['text', 'content'] as $field) {
                if (isset($fields[$field])) {
                    $out['config.' . $path . '#' . $row . '.' . $field] = $fields[$field];
                }
            }
        }
    }

    return $out;
}

/**
 * @param string $text
 * @return string
 */
function hashOf(string $text): string
{
    return substr(hash('sha256', $text), 0, 16);
}

/**
 * @param string $locale
 * @return array<string, array{source_hash?: string, text: string}>
 */
function translations(string $locale): array
{
    $file = CONTENT . '/i18n/' . $locale . '.json';

    return is_file($file) ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['entries'] : [];
}

/**
 * The markup a translation must keep: tags with their attributes stripped of text, directives and placeholders.
 *
 * @param string $text
 * @return string[]
 */
function skeleton(string $text): array
{
    preg_match_all('/<\/?[a-z][a-z0-9]*|\{\{[^}]*\}\}|%\d*\$?[sd]|\{\d+\}/i', $text, $matches);
    $marks = array_map('strtolower', $matches[0]);
    preg_match_all('/\b(?:href|src|class|id|data-[a-z-]+)="[^"]*"/i', $text, $attributes);

    return array_merge($marks, $attributes[0]);
}

$command = $argv[1] ?? 'check';
$source = source();

if ($command === 'source') {
    echo json_encode($source, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

if ($command === 'todo' || $command === 'stamp') {
    $locale = $argv[2] ?? '';
    if (!in_array($locale, LOCALES, true)) {
        fwrite(STDERR, "Locale must be one of " . implode(', ', LOCALES) . "\n");
        exit(2);
    }
    $entries = translations($locale);
    if ($command === 'todo') {
        $todo = [];
        foreach ($source as $key => $text) {
            if (!isset($entries[$key]) || ($entries[$key]['source_hash'] ?? '') !== hashOf($text)) {
                $todo[$key] = $text;
            }
        }
        echo json_encode($todo, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
        exit(0);
    }
    foreach ($entries as $key => $entry) {
        if (isset($source[$key])) {
            $entries[$key] = ['source_hash' => hashOf($source[$key]), 'text' => $entry['text']];
        }
    }
    ksort($entries);
    file_put_contents(
        CONTENT . '/i18n/' . $locale . '.json',
        json_encode(['locale' => $locale, 'entries' => $entries], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
    );
    exit(0);
}

$errors = [];
foreach (isset($argv[2]) ? [$argv[2]] : LOCALES as $locale) {
    $entries = translations($locale);
    foreach ($source as $key => $text) {
        $entry = $entries[$key] ?? null;
        if ($entry === null) {
            $errors[] = "$locale $key: missing";
            continue;
        }
        if (($entry['source_hash'] ?? '') !== hashOf($text)) {
            $errors[] = "$locale $key: stale, the English text changed since it was translated";
        }
        $want = skeleton($text);
        $got = skeleton($entry['text']);
        sort($want);
        sort($got);
        if ($want !== $got) {
            $errors[] = "$locale $key: markup, directives or placeholders differ from the English text";
        }
        if (trim($entry['text']) === '') {
            $errors[] = "$locale $key: empty";
        }
    }
    foreach (array_diff_key($entries, $source) as $key => $unused) {
        $errors[] = "$locale $key: no English source";
    }
}
foreach ($errors as $error) {
    echo $error, "\n";
}
echo $errors === [] ? "i18n ok\n" : count($errors) . " i18n errors\n";
exit($errors === [] ? 0 : 1);
