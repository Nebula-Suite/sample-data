<?php

declare(strict_types=1);

namespace Nebula\SampleData\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Nebula\Seed\Model\Profile\Profile;

/**
 * Completes the static nebula-sample profile with the sections generated from content/ and writes
 * the files the engine reads from disk (the product CSV and its images).
 */
class ProfileMaterializer
{
    public const PROFILE = 'nebula-sample';
    public const IMPORT_IMAGES = 'pub/media/import/nebula-sample';

    public function __construct(
        private readonly ContentSource $content,
        private readonly Translations $translations,
        private readonly DirectoryList $directoryList
    ) {
    }

    /**
     * @param Profile $static the profile as loaded from seed/nebula-sample
     * @return Profile the same profile with generated sections, rooted in a writable directory
     */
    public function materialize(Profile $static): Profile
    {
        $data = $static->toArray();
        $data['categories'] = $this->content->categories();
        $data['attributes'] = $this->content->attributes();
        $data['cms'] = $this->translations->withCms($this->content->cms());
        $data['i18n'] = $this->translations->seedI18n();
        $data['config']['views'] = array_replace_recursive(
            $this->translations->configViews($data['config']['values'] ?? [], $this->viewLocales($data['store'] ?? [])),
            $data['config']['views'] ?? []
        );
        $data['extras']['email_templates'] = $this->content->emailTemplates();
        $data['extras'] = $this->withAdminPasswords($data['extras'] ?? []);
        $data['products'] = $data['products'] + ['positions' => $this->content->positions()];

        $dir = $this->directoryList->getPath(DirectoryList::VAR_DIR) . '/nebula-sample/profile';
        $this->writeIfChanged($dir . '/products.csv', $this->content->productsCsv(date('Y-m-d')));
        $this->copyImages();

        return new Profile($data, $dir);
    }

    /**
     * Removes the files materialize() put on disk.
     *
     * @return void
     */
    public function removeFiles(): void
    {
        $root = $this->directoryList->getRoot();
        foreach ([$root . '/' . self::IMPORT_IMAGES, $this->directoryList->getPath(DirectoryList::VAR_DIR) . '/nebula-sample'] as $dir) {
            $this->removeDir($dir);
        }
    }

    /**
     * @param array<string, mixed> $store the store.json section
     * @return array<string, string> extra view code => locale
     */
    private function viewLocales(array $store): array
    {
        $locales = [];
        foreach ((array) ($store['views'] ?? []) as $view) {
            $locales[(string) $view['code']] = (string) $view['locale'];
        }

        return $locales;
    }

    /**
     * Sample admin users get a random password at install, so no shop ever carries a known one.
     * Use the admin "forgot password" flow to sign in as one.
     *
     * @param array<string, mixed> $extras
     * @return array<string, mixed>
     */
    private function withAdminPasswords(array $extras): array
    {
        foreach ($extras['admin']['users'] ?? [] as $index => $user) {
            $extras['admin']['users'][$index]['password'] = bin2hex(random_bytes(12)) . 'Aa1!';
        }

        return $extras;
    }

    private function copyImages(): void
    {
        $target = $this->directoryList->getRoot() . '/' . self::IMPORT_IMAGES;
        if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
            throw new \RuntimeException(sprintf('Cannot create %s.', $target));
        }
        foreach (glob($this->content->assetsDir() . '/products/*.webp') ?: [] as $file) {
            FileSync::copy($file, $target . '/' . basename($file));
        }
    }

    private function writeIfChanged(string $path, string $contents): void
    {
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0775, true) && !is_dir(dirname($path))) {
            throw new \RuntimeException(sprintf('Cannot create %s.', dirname($path)));
        }
        if (!is_file($path) || file_get_contents($path) !== $contents) {
            file_put_contents($path, $contents);
        }
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
