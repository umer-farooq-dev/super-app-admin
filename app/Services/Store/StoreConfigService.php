<?php

namespace App\Services\Store;

use App\Events\Store\StoreVerifiedBadgeChanged;
use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\StoreConfig;
use App\Services\BaseService;

class StoreConfigService extends BaseService
{
    public function findLowStockWarningLevel(mixed $storeId): mixed
    {
        return StoreConfig::where('store_id', $storeId)
            ->where('show_low_stock_count', 1)
            ->value('minimum_stock_for_warning');
    }

    public function findOrNewForStore(mixed $storeId): StoreConfig
    {
        return StoreConfig::firstOrNew(['store_id' => $storeId]);
    }

    public function ensureForStore(mixed $storeId): void
    {
        $this->findOrNewForStore($storeId)->save();
    }

    /** The low-stock warning pair from the stock settings form. */
    public function updateStockSettings(mixed $storeId, array $data): StoreConfig
    {
        $config = $this->findOrNewForStore($storeId);
        $config->show_low_stock_count = $data['show_low_stock_count'];
        $config->minimum_stock_for_warning = $data['minimum_stock_for_warning'];
        $config->save();

        return $config;
    }

    /**
     * The settings screen's toggles that live on `store_configs` rather than on the store row.
     *
     * `halal_tag_status`, `extra_packaging_status`, `extra_packaging_amount` and `can_edit_order`
     * are config columns; everything else the screen toggles is a store column.
     */
    public function setFlag(mixed $storeId, string $column, mixed $value): StoreConfig
    {
        $config = $this->findOrNewForStore($storeId);
        $config[$column] = $value;
        $config->save();

        return $config;
    }

    /** Written with updateOrInsert because a store may not have a config row yet. */
    public function setWebsiteBuilderStatus(Store $store, mixed $status): void
    {
        $store->storeConfig()->updateOrInsert(
            ['store_id' => $store->id],
            ['website_builder_status' => $status],
        );
    }

    /**
     * Carry forward the two stock columns when the setup form does not include them.
     *
     * The setup form and the stock form both write `store_configs`, but the setup form only posts
     * the stock fields on some module types — so an absent key must keep the stored value, and
     * `show_low_stock_count` defaults to 1 rather than 0 for a config row that has never had one.
     */
    public function updateSetupConfig(mixed $storeId, array $data): StoreConfig
    {
        $config = $this->findOrNewForStore($storeId);
        $config->extra_packaging_amount = $data['extra_packaging_amount'] ?? 0;
        $config->extra_packaging_status = $data['extra_packaging_status'] ?? 0;
        $config->minimum_stock_for_warning = array_key_exists('minimum_stock_for_warning', $data)
            ? (int) ($data['minimum_stock_for_warning'] ?? 0)
            : ($config->minimum_stock_for_warning ?? 0);
        $config->show_low_stock_count = array_key_exists('show_low_stock_count', $data)
            ? (int) ($data['show_low_stock_count'] ?? 0)
            : ($config->show_low_stock_count ?? 1);
        $config->save();

        return $config;
    }

    public function toggleVerifiedSeller(Store $store, ?int $status = null): int
    {
        $storeConfig = $this->findOrNewForStore($store->id);
        $storeConfig->verified_seller = is_null($status) ? (int) ! ($storeConfig->verified_seller ?? 0) : (int) $status;
        if ((int) $storeConfig->verified_seller === 1) {
            $storeConfig->has_seen_verified_badge_popup = 0;
        }
        $storeConfig->save();

        Helpers::deleteCacheData('verified_seller_eligible_providers_');
        Helpers::deleteCacheData('verified_seller_eligible_stores_');

        StoreVerifiedBadgeChanged::dispatch($store, verified: (int) $storeConfig->verified_seller === 1);

        return (int) $storeConfig->verified_seller;
    }

    public function markVerifiedBadgePopupSeen(Store $store): int
    {
        $storeConfig = $this->findOrNewForStore($store->id);
        $storeConfig->has_seen_verified_badge_popup = 1;
        $storeConfig->save();

        return (int) $storeConfig->has_seen_verified_badge_popup;
    }

    /**
     * The recommended-store flags, written with `updateOrInsert` because a store may not have a
     * config row yet -- and, being the query builder rather than Eloquent, it deliberately fires
     * no model events, exactly as the three admin screens did when they wrote this inline.
     */
    public function setRecommendedFlags(mixed $storeId, array $values): void
    {
        StoreConfig::updateOrInsert(['store_id' => $storeId], $values);
    }

    /** A store's repeat_order setting, or null when it has no config row. */
    public function repeatOrderSetting($storeId)
    {
        return StoreConfig::where('store_id', $storeId)->value('repeat_order');
    }
}
