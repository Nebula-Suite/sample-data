<?php

declare(strict_types=1);

namespace Nebula\SampleData\Model;

use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seed\Model\Profile\Profile;
use Nebula\Seed\Model\Run\StoreContext;
use Nebula\Seed\Model\Store\ViewOwnership;
use Nebula\Seed\Model\Tracking\EntityTracker;

/**
 * The store context a content refresh runs in. A refresh skips the store phase, so it never creates
 * a view; this hands the CMS phase the language views the sample created earlier, so their
 * translated rows stay current too. Null on a shop without those views, which then refreshes the
 * default rows only, as before.
 */
class RefreshStore
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly EntityTracker $tracker
    ) {
    }

    /**
     * @param Profile $profile
     * @return StoreContext|null
     */
    public function context(Profile $profile): ?StoreContext
    {
        $store = (array) $profile->get('store', []);
        $locales = [];
        foreach ((array) ($store['views'] ?? []) as $view) {
            $locales[(string) $view['code']] = (string) $view['locale'];
        }

        $extraViews = [];
        foreach (ViewOwnership::declaredCodes($store) as $code) {
            $id = $this->tracker->findEntityId($profile->getCode(), EntityTracker::TYPE_STORE_VIEW, $code);
            if ($id !== null && $this->exists((int) $id)) {
                $extraViews[$code] = (int) $id;
            }
        }
        if ($extraViews === []) {
            return null;
        }

        $default = $this->storeManager->getDefaultStoreView();
        if ($default === null) {
            return null;
        }
        $viewLocales = [(int) $default->getId() => (string) ($store['locale'] ?? '')];
        foreach ($extraViews as $code => $id) {
            $viewLocales[$id] = $locales[$code] ?? (string) ($store['locale'] ?? '');
        }

        return new StoreContext(
            (int) $default->getWebsiteId(),
            (int) $default->getStoreGroupId(),
            (int) $default->getId(),
            (int) $this->storeManager->getGroup($default->getStoreGroupId())->getRootCategoryId(),
            [(int) $default->getWebsiteId()],
            $viewLocales,
            $extraViews
        );
    }

    private function exists(int $id): bool
    {
        try {
            $this->storeManager->getStore($id);

            return true;
        } catch (\Magento\Framework\Exception\NoSuchEntityException) {
            return false;
        }
    }
}
