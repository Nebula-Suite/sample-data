<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Siteation\StoreInfoMenus\ViewModel\StoreInfoMenus;

/**
 * The URL builder appends a slash to a bare path, so a category link such as tools-workshop.html
 * is rendered as /tools-workshop.html/ and costs a redirect. Page links keep their builder output.
 */
class TrimMenuUrlSlash
{
    /**
     * @param StoreInfoMenus $subject
     * @param string $result
     * @return string
     */
    public function afterGetUrl(StoreInfoMenus $subject, string $result): string
    {
        return str_ends_with($result, '.html/') ? rtrim($result, '/') : $result;
    }
}
