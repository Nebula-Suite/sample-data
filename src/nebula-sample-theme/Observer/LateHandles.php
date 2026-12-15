<?php

declare(strict_types=1);

namespace Nebula\SampleTheme\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\LayoutInterface;

/**
 * Adds a sample handle after a page handle whose Nebula Storefront theme file places an element the skin moves.
 *
 * Theme layout files merge after module files within one handle, so a move in the skin's own
 * catalogsearch_result_index.xml loses to the theme's; a handle added here merges after both.
 */
class LateHandles implements ObserverInterface
{
    /**
     * @param array<string, string> $handles page handle => sample handle merged after it
     */
    public function __construct(
        private readonly array $handles = []
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $layout = $observer->getData('layout');
        if (!$layout instanceof LayoutInterface) {
            return;
        }

        $update = $layout->getUpdate();
        foreach (array_intersect_key($this->handles, array_flip($update->getHandles())) as $handle) {
            $update->addHandle($handle);
        }
    }
}
