<?php

declare(strict_types=1);

// Tests exercise this checkout against a real Magento Open Source / MageOS autoloader.
$packageRoot = dirname(__DIR__);
$magentoRoot = getenv('NEBULA_MAGENTO_ROOT') ?: $packageRoot;
if (!getenv('NEBULA_MAGENTO_ROOT')) {
    while ((!is_file($magentoRoot . '/app/bootstrap.php') || !is_file($magentoRoot . '/vendor/autoload.php')) && dirname($magentoRoot) !== $magentoRoot) {
        $magentoRoot = dirname($magentoRoot);
    }
}
if (!is_file($magentoRoot . '/vendor/autoload.php') || !is_file($magentoRoot . '/app/bootstrap.php')) {
    throw new RuntimeException('Set NEBULA_MAGENTO_ROOT to an installed Magento Open Source / MageOS project.');
}
require_once $magentoRoot . '/vendor/autoload.php';

$checkoutLoader = new \Composer\Autoload\ClassLoader();
$manifests = array_merge(
    glob($packageRoot . '/src/*/composer.json') ?: [],
    glob($packageRoot . '/code/*/*/composer.json') ?: [],
    glob($packageRoot . '/app/code/Nebula/*/composer.json') ?: [],
    [$packageRoot . '/composer.json']
);
foreach ($manifests as $manifest) {
    $config = json_decode((string) file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR);
    foreach ($config['autoload']['psr-4'] ?? [] as $namespace => $paths) {
        // Only the product's code belongs to this loader; platform types come from Magento.
        if (str_starts_with($namespace, 'Nebula\\')) {
            $checkoutLoader->addPsr4($namespace, array_map(
                static fn (string $path): string => dirname($manifest) . '/' . $path,
                (array) $paths
            ));
        }
    }
}
$checkoutLoader->register(true);
\Magento\Framework\Phrase::setRenderer(new \Magento\Framework\Phrase\Renderer\Placeholder());

// Magento factories/proxies are generated on demand, without a database or DI compilation.
if (!defined('TESTS_TEMP_DIR')) {
    define('TESTS_TEMP_DIR', sys_get_temp_dir() . '/nebula-unit-' . getmypid());
}
require_once $magentoRoot . '/dev/tests/unit/framework/autoload.php';
