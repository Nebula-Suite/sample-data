<?php
declare(strict_types=1);

require __DIR__ . '/../src/nebula-sample-data/Model/FileSync.php';

use Nebula\SampleData\Model\FileSync;

$root = sys_get_temp_dir() . '/nebula-file-sync-' . bin2hex(random_bytes(4));
mkdir($root . '/src', 0775, true);
$assets = glob(__DIR__ . '/../src/nebula-sample-data/assets/media/*.webp');
$source = $root . '/src/slot.webp';
copy($assets[0], $source);
$target = $root . '/media/wysiwyg/sample/slot.webp';

$checks = [];
$checks['fresh install writes'] = FileSync::copy($source, $target) === true;
$checks['rerun keeps identical file'] = FileSync::copy($source, $target) === false;
file_put_contents($target, str_repeat('x', 3000));
$checks['stale placeholder replaced'] = FileSync::copy($source, $target) === true;
$checks['content matches package'] = hash_file('sha256', $target) === hash_file('sha256', $source);

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
foreach ($checks as $label => $ok) {
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
}
exec('rm -r ' . escapeshellarg($root));
exit($failed === [] ? 0 : 1);
