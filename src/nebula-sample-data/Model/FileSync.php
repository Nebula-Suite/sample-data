<?php
declare(strict_types=1);

namespace Nebula\SampleData\Model;

/**
 * Copies a shipped file into place, replacing a target whose content differs. A re-run therefore
 * repairs files an older package version left behind, such as the first placeholder images.
 */
class FileSync
{
    /**
     * @param string $source absolute path of the shipped file
     * @param string $target absolute path to write
     * @return bool true when the target was created or replaced
     */
    public static function copy(string $source, string $target): bool
    {
        if (is_file($target) && hash_file('sha256', $target) === hash_file('sha256', $source)) {
            return false;
        }
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Cannot create %s.', $dir));
        }
        if (!copy($source, $target)) {
            throw new \RuntimeException(sprintf('Cannot write %s.', $target));
        }

        return true;
    }
}
