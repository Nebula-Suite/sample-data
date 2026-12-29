<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

// Magento generates factories at compile time, so a standalone checkout has none to mock.
spl_autoload_register(static function (string $class): void {
    if ($class !== 'Magento\Email\Model\TemplateFactory') {
        return;
    }
    eval('namespace Magento\Email\Model; class TemplateFactory { public function create(array $data = []) {} }');
});
