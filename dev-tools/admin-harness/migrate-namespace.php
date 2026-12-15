<?php

declare(strict_types=1);

/** Migrate an unpublished development installation before setup:upgrade. Dry-run by default. */
$options = getopt('', ['root:', 'apply']);
$root = $options['root'] ?? getenv('NEBULA_MAGENTO_ROOT') ?: dirname(__DIR__, 3);
if (!is_file($root . '/app/etc/env.php')) {
    throw new RuntimeException('Pass --root=/path/to/magento containing app/etc/env.php.');
}
$config = require $root . '/app/etc/env.php';
$database = $config['db']['connection']['default'];
$host = $database['host'];
$dsn = str_starts_with($host, '/') ? 'unix_socket=' . $host : 'host=' . $host;
if (preg_match('/^([^:]+):(\d+)$/', $host, $match)) {
    $dsn = 'host=' . $match[1] . ';port=' . $match[2];
}
$pdo = new PDO('mysql:' . $dsn . ';dbname=' . $database['dbname'] . ';charset=utf8mb4',
    $database['username'], $database['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$prefix = $config['db']['table_prefix'] ?? '';
$mapping = json_decode((string) file_get_contents(__DIR__ . '/namespace-migration.json'), true, 512, JSON_THROW_ON_ERROR);
$quote = static fn (string $name): string => '`' . str_replace('`', '``', $name) . '`';
$tables = array_fill_keys($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), true);
$renames = [];
$drops = [];
$hasRows = static fn (string $table): bool => (bool) $pdo->query('SELECT 1 FROM ' . $quote($table) . ' LIMIT 1')->fetchColumn();
foreach ($mapping['tables'] as $old => $new) {
    if (!isset($tables[$prefix . $old])) {
        continue;
    }
    if (isset($tables[$prefix . $new])) {
        // A setup:upgrade run before this script creates the new table empty. That table holds nothing,
        // so it gives way to the old one; any other collision is data on both sides and needs a person.
        if (!$hasRows($prefix . $old)) {
            echo "  $old is empty and $new exists; nothing to carry over, $old is left as it is\n";
            continue;
        }
        if ($hasRows($prefix . $new)) {
            throw new RuntimeException("Both $old and $new hold rows. Reconcile their data before migration.");
        }
        $drops[] = $prefix . $new;
    }
    $renames[$prefix . $old] = $prefix . $new;
}
foreach ($mapping['replacements'] as $old => $new) {
    if (str_contains($old, '\\')) {
        $mapping['replacements'][str_replace('\\', '\\\\', $old)] = str_replace('\\', '\\\\', $new);
    }
}
// Rewrite only complete module/namespace identifiers and the known configuration/route prefixes.
uksort($mapping['replacements'], static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
$pattern = '~(?:' . implode('|', array_map(static fn (string $s): string => preg_quote($s, '~'), array_keys($mapping['replacements']))) . ')(?![A-Za-z0-9])~';
$rewrite = static fn (string $value): string => preg_replace_callback($pattern,
    static fn (array $match): string => $mapping['replacements'][$match[0]], $value);
$columns = [
    'setup_module' => ['module', ['module']],
    'core_config_data' => ['config_id', ['path', 'value']],
    'authorization_rule' => ['rule_id', ['resource_id']],
    'theme' => ['theme_id', ['theme_path', 'code']],
    'ui_bookmark' => ['bookmark_id', ['namespace', 'config']],
    'widget_instance' => ['instance_id', ['instance_type', 'widget_parameters']],
    'cms_page' => ['page_id', ['content', 'layout_update_xml']],
    'cms_block' => ['block_id', ['content']],
    'email_template' => ['template_id', ['template_text', 'orig_template_code']],
    'eav_attribute' => ['attribute_id', ['backend_model', 'frontend_model', 'source_model']],
];
$updates = [];
foreach ($columns as $table => [$key, $names]) {
    $table = $prefix . $table;
    if (!isset($tables[$table])) {
        continue;
    }
    $available = array_column($pdo->query('DESCRIBE ' . $quote($table))->fetchAll(PDO::FETCH_ASSOC), 'Field');
    $names = array_values(array_intersect($names, $available));
    if ($names === []) {
        continue;
    }
    foreach ($pdo->query('SELECT ' . implode(', ', array_map($quote, array_unique([$key, ...$names]))) . ' FROM ' . $quote($table)) as $row) {
        $changes = [];
        foreach ($names as $name) {
            if (!is_string($row[$name])) {
                continue;
            }
            // Never perform textual substitutions inside PHP serialization: string lengths
            // would become invalid. Legacy serialized settings need application-specific migration.
            if (preg_match('/^(?:a|O|s|i|b|d):/', $row[$name]) === 1) {
                if ($rewrite($row[$name]) !== $row[$name]) {
                    throw new RuntimeException("Legacy serialized value in $table.$name needs manual migration.");
                }
                continue;
            }
            $value = $rewrite($row[$name]);
            if ($value !== $row[$name]) {
                $changes[$name] = $value;
            }
        }
        if ($changes !== []) {
            $updates[] = [$table, $key, $row[$key], $changes];
        }
    }
}
printf("Namespace migration: %d table renames, %d stored records to update.\n", count($renames), count($updates));
foreach ($drops as $table) {
    printf("  drop %s, empty, created by an upgrade that ran before this migration\n", $table);
}
foreach ($renames as $old => $new) {
    printf("  %s -> %s\n", $old, $new);
}
if (!array_key_exists('apply', $options)) {
    echo "Dry run. Back up the database, then repeat with --apply before setup:upgrade.\n";
    exit(0);
}
// Foreign key checks are off only for the drop: a plain upgrade may already have pointed other tables'
// foreign keys at the empty table, and the rename below gives those keys their table back.
if ($drops !== []) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($drops as $table) {
        $pdo->exec('DROP TABLE ' . $quote($table));
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}
// MySQL performs the table renames as one statement; it never copies or drops their data.
if ($renames !== []) {
    $clauses = [];
    foreach ($renames as $old => $new) {
        $clauses[] = $quote($old) . ' TO ' . $quote($new);
    }
    $pdo->exec('RENAME TABLE ' . implode(', ', $clauses));
}
try {
    $pdo->beginTransaction();
    foreach ($updates as [$table, $key, $id, $changes]) {
        $sql = 'UPDATE ' . $quote($table) . ' SET ' . implode(', ', array_map(
            static fn (string $column): string => $quote($column) . ' = ?', array_keys($changes)))
            . ' WHERE ' . $quote($key) . ' = ?';
        $pdo->prepare($sql)->execute([...array_values($changes), $id]);
    }
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($renames !== []) {
        $clauses = [];
        foreach ($renames as $old => $new) {
            $clauses[] = $quote($new) . ' TO ' . $quote($old);
        }
        $pdo->exec('RENAME TABLE ' . implode(', ', $clauses));
    }
    throw $error;
}
echo "Migration complete. Update app/etc/config.php module keys, then run setup:upgrade.\n";
