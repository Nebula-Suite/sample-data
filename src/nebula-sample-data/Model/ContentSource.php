<?php

declare(strict_types=1);

namespace Nebula\SampleData\Model;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Reads the engine neutral content set (content/) and shapes it into the sections a magento2-seed
 * profile and the sample plugins consume. content/ is the only place the sample's text and catalog
 * live; nothing here repeats it.
 */
class ContentSource
{
    public const ROOT = 'Default Category';
    public const MEDIA_DIR = 'wysiwyg/sample';
    public const BLOCK_PREFIX = 'sample-';

    private const PRODUCT_COLUMNS = [
        'sku', 'store_view_code', 'attribute_set_code', 'product_type', 'categories', 'product_websites', 'name',
        'description', 'short_description', 'weight', 'product_online', 'tax_class_name', 'visibility', 'price',
        'special_price', 'news_from_date', 'url_key', 'qty', 'is_in_stock', 'manage_stock', 'additional_attributes',
        'base_image', 'small_image', 'thumbnail_image', 'additional_images', 'configurable_variations', 'configurable_variation_labels',
        'bundle_price_type', 'bundle_sku_type', 'bundle_price_view', 'bundle_weight_type', 'bundle_values',
        'associated_skus',
    ];
    private const EMAIL_CONFIG_PATHS = [
        'sales_email_order_template' => 'sales_email/order/template',
        'sales_email_invoice_template' => 'sales_email/invoice/template',
        'sales_email_shipment_template' => 'sales_email/shipment/template',
        'sales_email_creditmemo_template' => 'sales_email/creditmemo/template',
        'customer_create_account_email_template' => 'customer/create_account/email_template',
        'customer_password_forgot_email_template' => 'customer/password/forgot_email_template',
    ];
    private const ATTRIBUTE_SET = 'Brandt';
    private const NOT_VISIBLE = 'Not Visible Individually';
    private const BUNDLE_OPTIONS = ['Core project product', 'Coordinating project product'];
    private const VISIBLE = 'Catalog, Search';
    /** Key fact attribute => seed input; select facts are filterable, free values are not. */
    private const FACTS = [
        'unit_of_sale' => 'select',
        'pack_quantity' => 'text',
        'length_mm' => 'text',
        'finish' => 'select',
    ];
    private const FACT_LABELS = ['unit_of_sale' => 'Unit of sale', 'length_mm' => 'Length'];

    public function __construct(
        private readonly ComponentRegistrar $registrar,
        private readonly Json $json
    ) {
    }

    /**
     * @return string absolute path of the content directory
     */
    public function dir(): string
    {
        $module = (string) $this->registrar->getPath(ComponentRegistrar::MODULE, 'Nebula_SampleData');

        return $module . '/content';
    }

    /**
     * @return string absolute path of the shipped images
     */
    public function assetsDir(): string
    {
        return (string) $this->registrar->getPath(ComponentRegistrar::MODULE, 'Nebula_SampleData') . '/assets';
    }

    /**
     * @param string $relative path inside content/
     * @return array<string, mixed>
     */
    public function json(string $relative): array
    {
        $raw = file_get_contents($this->dir() . '/' . $relative);
        if ($raw === false) {
            throw new \RuntimeException(sprintf('Sample content file %s is missing.', $relative));
        }

        return (array) $this->json->unserialize($raw);
    }

    /**
     * @param string $relative path inside content/
     * @return string
     */
    public function html(string $relative): string
    {
        $raw = file_get_contents($this->dir() . '/' . $relative);
        if ($raw === false) {
            throw new \RuntimeException(sprintf('Sample content file %s is missing.', $relative));
        }

        return $raw;
    }

    /**
     * Points /media/sample/<slot>.webp references at the media library folder the sample fills.
     *
     * @param string $html
     * @return string
     */
    public function withMedia(string $html): string
    {
        return (string) preg_replace(
            '#(["\'])/media/sample/([a-z0-9-]+\.webp)\1#',
            '$1{{media url="' . self::MEDIA_DIR . '/$2"}}$1',
            $html
        );
    }

    /**
     * Point sample image references at the media library as a plain path. For consumers that print
     * content verbatim, such as the free landing page renderer, which does not filter directives.
     *
     * @param string $html
     * @return string
     */
    public function withPlainMedia(string $html): string
    {
        return str_replace('/media/sample/', '/media/' . self::MEDIA_DIR . '/', $html);
    }

    /**
     * cms.json section: pages and blocks with their HTML bodies loaded.
     *
     * @return array{pages: array<int, array<string, mixed>>, blocks: array<int, array<string, mixed>>}
     */
    public function cms(): array
    {
        $result = ['pages' => [], 'blocks' => []];
        foreach (['pages' => 'cms/pages.json', 'blocks' => 'cms/blocks.json'] as $key => $file) {
            foreach ((array) $this->json($file)[$key] as $entry) {
                $entry['content'] = $this->withMedia($this->html('cms/' . $entry['content_file']));
                unset($entry['content_file']);
                $result[$key][] = $entry;
            }
        }

        return $result;
    }

    /**
     * extras.email_templates entries with the template body attached.
     *
     * @return array<int, array<string, string>>
     */
    public function emailTemplates(): array
    {
        $templates = [];
        foreach ((array) $this->json('email/templates.json')['templates'] as $template) {
            $templates[] = [
                'label' => (string) $template['code'],
                'orig' => (string) $template['replaces'],
                'subject' => (string) $template['subject'],
                'config_path' => self::EMAIL_CONFIG_PATHS[$template['replaces']] ?? '',
                'body' => $this->html('email/' . $template['content_file']),
            ];
        }

        return $templates;
    }

    /**
     * categories.json section.
     *
     * @return array<int, array<string, mixed>>
     */
    public function categories(): array
    {
        $tree = [];
        foreach ((array) $this->json('catalog/categories.json')['categories'] as $top) {
            $node = $this->categoryNode($top);
            if (!empty($top['intro_block'])) {
                $node['description'] = '{{block id="' . $top['intro_block'] . '"}}';
            }
            foreach ((array) ($top['children'] ?? []) as $child) {
                $node['children'][] = $this->categoryNode($child);
            }
            $tree[] = $node;
        }

        return $tree;
    }

    /**
     * @param array<string, mixed> $source
     * @return array<string, mixed>
     */
    private function categoryNode(array $source): array
    {
        $node = ['name' => (string) $source['name'], 'url_key' => (string) $source['url_key']];
        if (!empty($source['description']) && empty($source['intro_block'])) {
            $node['description'] = (string) $source['description'];
        }

        return $node;
    }

    /**
     * Select attributes the catalog uses, with every option the products need. The product details
     * (details.json) are filterable and follow brand in the sidebar, in their declared order. A detail
     * that variants already own as an attribute shares that definition. Price is turned on for search
     * results too.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        $options = ['brand' => []];
        foreach ($this->products() as $product) {
            $options['brand'][$product['brand']] = true;
            foreach ((array) ($product['variants'] ?? []) as $variant) {
                foreach ((array) $variant['attributes'] as $code => $value) {
                    $options[$code][$value] = true;
                }
            }
        }

        $details = $this->details();
        foreach ($details as $detail) {
            if (isset($options[$detail['code']])) {
                foreach ($detail['options'] as $option) {
                    $options[$detail['code']][$option] = true;
                }
            }
        }

        $definitions = [];
        foreach ($options as $code => $values) {
            $definitions[] = [
                'code' => $code,
                'label' => self::FACT_LABELS[$code] ?? ucwords(str_replace('_', ' ', $code)),
                'input' => 'select',
                'options' => array_keys($values),
                'filterable' => 1,
                'extend' => true,
            ];
        }
        foreach ($details as $index => $detail) {
            if (isset($options[$detail['code']])) {
                continue;
            }
            $detail['options'] = $this->withFactOptions($detail['code'], $detail['options']);
            $definitions[] = [
                'code' => $detail['code'],
                'label' => $detail['label'],
                'input' => 'select',
                'options' => $detail['options'],
                'filterable' => 1,
                'position' => 10 * ($index + 1),
                'extend' => true,
            ];
        }
        foreach (self::FACTS as $code => $input) {
            if ($input !== 'select') {
                $definitions[] = [
                    'code' => $code,
                    'label' => self::FACT_LABELS[$code] ?? ucwords(str_replace('_', ' ', $code)),
                    'input' => $input,
                    'filterable' => 0,
                ];
            }
        }

        $setCodes = array_column($definitions, 'code');
        // Core installs price as filterable on categories only, so search results lack the price filter.
        $definitions[] = ['code' => 'price', 'filterable' => 1, 'filterable_in_search' => 1];

        return [
            'definitions' => $definitions,
            'set' => [
                'name' => self::ATTRIBUTE_SET,
                'based_on' => 'Default',
                'attributes' => $setCodes,
            ],
        ];
    }

    /**
     * details.json attributes, each checked against the values the products give it.
     *
     * @return array<int, array{code: string, label: string, options: string[]}>
     */
    public function details(): array
    {
        $details = [];
        foreach ((array) $this->json('catalog/details.json')['attributes'] as $attribute) {
            $details[(string) $attribute['code']] = [
                'code' => (string) $attribute['code'],
                'label' => (string) $attribute['label'],
                'options' => array_map('strval', (array) $attribute['options']),
            ];
        }
        foreach ($this->products() as $product) {
            foreach ((array) ($product['details'] ?? []) as $code => $value) {
                if (!in_array((string) $value, $details[$code]['options'] ?? [], true)) {
                    throw new \UnexpectedValueException(sprintf(
                        'Product %s: "%s" is not an option of detail "%s" in details.json.',
                        $product['sku'],
                        $value,
                        $code
                    ));
                }
            }
        }

        return array_values($details);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function products(): array
    {
        return (array) $this->json('catalog/products.json')['products'];
    }

    /**
     * Category path (url keys) to the Magento category path with names, root first.
     *
     * @return array<string, string>
     */
    public function categoryPaths(): array
    {
        $paths = [];
        foreach ((array) $this->json('catalog/categories.json')['categories'] as $top) {
            $paths[$top['url_key']] = self::ROOT . '/' . $top['name'];
            foreach ((array) ($top['children'] ?? []) as $child) {
                $paths[$top['url_key'] . '/' . $child['url_key']] = self::ROOT . '/' . $top['name'] . '/' . $child['name'];
            }
        }

        return $paths;
    }

    /**
     * products.json positions: the hand sorted category, bestsellers first.
     *
     * @return array<string, string[]>
     */
    public function positions(): array
    {
        $key = (string) ($this->json('catalog/showcase.json')['hand_sorted_category'] ?? '');
        $paths = $this->categoryPaths();
        if ($key === '' || !isset($paths[$key])) {
            return [];
        }

        $bestsellers = (array) $this->json('catalog/showcase.json')['bestseller'];
        $skus = [];
        foreach ($this->products() as $product) {
            if ($product['category'] === $key) {
                $skus[] = (string) $product['sku'];
            }
        }
        usort($skus, static fn (string $a, string $b): int => [!in_array($a, $bestsellers, true), $b] <=> [!in_array($b, $bestsellers, true), $a]);

        return [$paths[$key] => $skus];
    }

    /**
     * Magento import CSV for the whole catalog, including configurable children and bundle or
     * grouped members. Images are all the shipped files of each product, the first being the base image.
     *
     * @param string $newFrom news_from_date for products flagged new, Y-m-d
     * @return string
     */
    public function productsCsv(string $newFrom): string
    {
        $paths = $this->categoryPaths();
        $new = array_flip((array) $this->json('catalog/showcase.json')['new']);
        $rows = [];

        foreach ($this->products() as $product) {
            $category = $paths[$product['category']] ?? self::ROOT;
            $images = array_map('basename', (array) ($product['images'] ?? []));
            $image = $images[0] ?? '';
            $base = [
                'sku' => $product['sku'],
                'attribute_set_code' => self::ATTRIBUTE_SET,
                'categories' => $category,
                'product_websites' => 'base',
                'name' => $product['name'],
                'description' => $this->description($product, $category),
                'short_description' => $product['short_description'],
                'weight' => '1',
                'product_online' => '1',
                'tax_class_name' => 'Taxable Goods',
                'visibility' => self::VISIBLE,
                'url_key' => $this->slug((string) $product['name']),
                'manage_stock' => '1',
                'additional_attributes' => $this->additionalAttributes($product),
                'base_image' => $image,
                'small_image' => $image,
                'thumbnail_image' => $image,
                'additional_images' => implode(',', $images),
            ];
            if (isset($new[$product['sku']]) || !empty($product['new'])) {
                $base['news_from_date'] = $newFrom;
            }

            $type = (string) $product['type'];
            if ($type === 'simple' || $type === 'virtual') {
                $rows[] = $base + $this->stock($product) + [
                    'product_type' => $type,
                    'price' => $this->money($product['price']),
                    'special_price' => isset($product['special_price']) ? $this->money($product['special_price']) : '',
                ];
                continue;
            }

            if ($type === 'configurable') {
                $rows[] = $this->configurable($base, $product);
                foreach ($product['variants'] as $variant) {
                    $rows[] = $this->variantRow($base, $product, $variant);
                }
                continue;
            }

            $rows[] = $this->composite($base, $product, $type);
            foreach ((array) $product['components'] as $component) {
                $rows[] = $this->componentRow($component, $product);
            }
        }

        return $this->toCsv($rows);
    }

    /**
     * Product page description: the lead sentence, then a bullet list built from the product's own
     * data (brand, range, size or options, model), so the details card has something to list.
     * With a locale's translations the lead, labels, range and option values are translated; the
     * size test reads the English text, since the translated size no longer says "Standard".
     *
     * @param array<string, mixed> $product
     * @param string $category Magento category path with names
     * @param array<string, string> $words translations of one locale (Translations::entries), empty for English
     * @return string
     */
    public function description(array $product, string $category, array $words = []): string
    {
        $word = static fn (string $key, string $english): string => $words[$key] ?? $english;
        $size = $this->specification((string) $product['short_description'], 'Specification')[1];
        [$lead, $shownSize] = $this->specification(
            $word('product.' . $product['sku'] . '.short_description', (string) $product['short_description']),
            $word('string.Specification', 'Specification')
        );

        $options = [];
        foreach ((array) ($product['variants'] ?? []) as $variant) {
            $values = [];
            foreach ((array) $variant['attributes'] as $code => $value) {
                $values[] = $word('option.' . $code . '.' . $value, (string) $value);
            }
            $options[] = implode(' ', $values);
        }

        $range = $category === self::ROOT ? '' : substr($category, (int) strrpos($category, '/') + 1);
        $items = [
            'Brand' => (string) $product['brand'],
            'Range' => $range === '' ? '' : $word('category.' . $product['category'] . '.name', $range),
            'Options' => implode(', ', $options),
            'Size' => $options === [] && $size !== 'Standard' ? $shownSize : '',
            'Model' => (string) $product['sku'],
        ];

        $list = '';
        foreach (array_filter($items, 'strlen') as $label => $value) {
            $list .= '<li><strong>' . $word('string.' . $label, $label) . ':</strong> ' . htmlspecialchars($value, ENT_QUOTES) . '</li>';
        }

        return '<p>' . htmlspecialchars($lead, ENT_QUOTES) . '</p><h3>' . $word('string.Technical detail', 'Technical detail') . '</h3><ul>' . $list . '</ul>';
    }

    /**
     * Splits a short description into its lead and the value of its closing "<label>: X." sentence.
     *
     * @param string $text
     * @param string $label
     * @return array{0: string, 1: string} lead, size ('' when the text has none)
     */
    private function specification(string $text, string $label): array
    {
        if (preg_match('/^(.*?)\s*' . preg_quote($label, '/') . ': (.+?)\.?$/su', $text, $match)) {
            return [$match[1], $match[2]];
        }

        return [$text, ''];
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $product
     * @return array<string, string>
     */
    private function configurable(array $base, array $product): array
    {
        $variations = [];
        $axes = [];
        foreach ($product['variants'] as $variant) {
            $parts = ['sku=' . $variant['sku']];
            foreach ($variant['attributes'] as $code => $value) {
                $parts[] = $code . '=' . $value;
                $axes[$code] = true;
            }
            $variations[] = implode(',', $parts);
        }

        return $base + [
            'product_type' => 'configurable',
            'price' => '',
            'special_price' => '',
            'qty' => '0',
            'is_in_stock' => '1',
            'configurable_variations' => implode('|', $variations),
            'configurable_variation_labels' => implode(',', array_map(
                static fn (string $code): string => $code . '=' . ucwords(str_replace('_', ' ', $code)),
                array_keys($axes)
            )),
        ];
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $product
     * @param array<string, mixed> $variant
     * @return array<string, string>
     */
    private function variantRow(array $base, array $product, array $variant): array
    {
        $attributes = [$this->additionalAttributes($product)];
        foreach ($variant['attributes'] as $code => $value) {
            $attributes[] = $code . '=' . $value;
        }

        return [
            'sku' => $variant['sku'],
            'attribute_set_code' => self::ATTRIBUTE_SET,
            'product_type' => 'simple',
            'categories' => '',
            'product_websites' => 'base',
            'name' => $product['name'] . ' ' . implode(' ', array_map('strval', $variant['attributes'])),
            'weight' => '1',
            'product_online' => '1',
            'tax_class_name' => 'Taxable Goods',
            'visibility' => self::NOT_VISIBLE,
            'price' => $this->money($variant['price']),
            'url_key' => $this->slug($product['name'] . ' ' . implode(' ', $variant['attributes'])),
            'qty' => (string) $variant['qty'],
            'is_in_stock' => (int) $variant['qty'] > 0 ? '1' : '0',
            'manage_stock' => '1',
            'additional_attributes' => implode(',', $attributes),
        ];
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $product
     * @param string $type bundle or grouped
     * @return array<string, string>
     */
    private function composite(array $base, array $product, string $type): array
    {
        $skus = array_column((array) $product['components'], 'sku');
        if ($type === 'grouped') {
            return $base + [
                'product_type' => 'grouped',
                'price' => '',
                'special_price' => '',
                'qty' => '0',
                'is_in_stock' => '1',
                'associated_skus' => implode(',', array_map(static fn (string $sku): string => $sku . '=1', $skus)),
            ];
        }

        $values = [];
        foreach ($skus as $index => $sku) {
            $values[] = sprintf('name=%s,type=select,required=1,sku=%s,price=0,default=%d,default_qty=1,price_type=fixed', self::BUNDLE_OPTIONS[$index] ?? 'Project product ' . ($index + 1), $sku, $index === 0 ? 1 : 0);
        }

        return $base + [
            'product_type' => 'bundle',
            'price' => '',
            'special_price' => '',
            'qty' => '0',
            'is_in_stock' => '1',
            'bundle_price_type' => 'dynamic',
            'bundle_sku_type' => 'dynamic',
            'bundle_price_view' => 'Price range',
            'bundle_weight_type' => 'dynamic',
            'bundle_values' => implode('|', $values),
        ];
    }

    /**
     * @param array<string, mixed> $component
     * @param array<string, mixed> $parent
     * @return array<string, string>
     */
    private function componentRow(array $component, array $parent): array
    {
        $name = (string) ($component['name'] ?? $parent['name'] . ' part ' . substr((string) $component['sku'], -2));
        $image = $this->shippedImage($component);

        return [
            'sku' => $component['sku'],
            'attribute_set_code' => self::ATTRIBUTE_SET,
            'product_type' => 'simple',
            'product_websites' => 'base',
            'name' => $name,
            'weight' => '1',
            'product_online' => '1',
            'tax_class_name' => 'Taxable Goods',
            'visibility' => self::NOT_VISIBLE,
            'price' => $this->money($component['price']),
            'url_key' => $this->slug($name),
            'qty' => '50',
            'is_in_stock' => '1',
            'manage_stock' => '1',
            'additional_attributes' => $this->additionalAttributes($parent),
            'base_image' => $image,
            'small_image' => $image,
            'thumbnail_image' => $image,
        ];
    }

    /**
     * File name of a component's first picture, empty when the file is not shipped (the import
     * rejects a row that names a missing file).
     *
     * @param array<string, mixed> $component
     * @return string
     */
    private function shippedImage(array $component): string
    {
        $file = basename((string) (((array) ($component['images'] ?? []))[0] ?? ''));

        return $file !== '' && is_file($this->assetsDir() . '/products/' . $file) ? $file : '';
    }

    /**
     * Fact values a detail attribute does not declare yet, appended so the import finds them.
     *
     * @param string[] $options
     * @return string[]
     */
    private function withFactOptions(string $code, array $options): array
    {
        foreach ($this->products() as $product) {
            $value = (string) ($product['facts'][$code] ?? '');
            if ($value !== '' && !isset($product['details'][$code]) && !in_array($value, $options, true)) {
                $options[] = $value;
            }
        }

        return $options;
    }

    /**
     * additional_attributes value for a product: its brand and its details.
     *
     * @param array<string, mixed> $product
     * @return string
     */
    private function additionalAttributes(array $product): string
    {
        $pairs = ['brand=' . $product['brand']];
        foreach ((array) ($product['details'] ?? []) as $code => $value) {
            $pairs[] = $code . '=' . $value;
        }
        foreach (array_keys(self::FACTS) as $code) {
            $value = $product['facts'][$code] ?? '';
            if ($value !== '' && !isset($product['details'][$code])) {
                $pairs[] = $code . '=' . $value;
            }
        }

        return implode(',', $pairs);
    }

    /**
     * @param array<string, mixed> $product
     * @return array<string, string>
     */
    private function stock(array $product): array
    {
        $qty = (int) ($product['qty'] ?? 0);

        return ['qty' => (string) $qty, 'is_in_stock' => $qty > 0 ? '1' : '0'];
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function slug(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    }

    /**
     * @param array<int, array<string, string>> $rows
     * @return string
     */
    private function toCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, self::PRODUCT_COLUMNS, ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($handle, array_map(static fn (string $column): string => (string) ($row[$column] ?? ''), self::PRODUCT_COLUMNS), ',', '"', '\\');
        }
        rewind($handle);

        return (string) stream_get_contents($handle);
    }
}
