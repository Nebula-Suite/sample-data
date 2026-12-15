<?php

declare(strict_types=1);

namespace Nebula\SampleData\Model;

/**
 * True while setup:upgrade refreshes content already on the shop. The plugins that only create
 * missing rows (landing pages, labels, URL rewrites) stay out of it, so a merchant's deletion sticks.
 */
class RefreshMode
{
    private bool $active = false;

    /**
     * @param bool $active
     * @return void
     */
    public function set(bool $active): void
    {
        $this->active = $active;
    }

    /**
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->active;
    }
}
