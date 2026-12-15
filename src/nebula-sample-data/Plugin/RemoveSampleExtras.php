<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\ProductLabel\Api\V1\LabelRepositoryInterface;
use Nebula\Seed\Model\ExtrasRemover;

/**
 * Teaches the engine teardown the landing pages, labels and URL rewrites the sample tracks.
 */
class RemoveSampleExtras
{
    public function __construct(
        private readonly LandingPageRepositoryInterface $pages,
        private readonly LabelRepositoryInterface $labels,
        private readonly SeedUrlRewrites $rewrites
    ) {
    }

    /**
     * @param ExtrasRemover $subject
     * @param callable $proceed
     * @param string $type
     * @param string $entityId
     * @param string $naturalKey
     * @return bool whether the entity was removed
     */
    public function aroundRemove(ExtrasRemover $subject, callable $proceed, string $type, string $entityId, string $naturalKey): bool
    {
        $remove = match ($type) {
            SeedLabels::TYPE => fn () => $this->labels->deleteById((int) $entityId),
            SeedLandingPages::TYPE => fn () => $this->pages->deleteById((int) $entityId),
            SeedUrlRewrites::TYPE => fn () => $this->rewrites->remove((int) $entityId),
            default => null,
        };
        if ($remove === null) {
            return $proceed($type, $entityId, $naturalKey);
        }

        try {
            $remove();
        } catch (\Throwable) {
            return false;
        }

        return true;
    }
}
