<?php

namespace App\Support\Vendor;

/**
 * The switches decided once per vendor and forced onto every store they own, and where each one
 * lands on a store.
 *
 * Only the website builder works this way. The vendor chooses whether the builder is available at
 * all; the site itself is still per store, picked from the switcher (decision #24).
 *
 * Item setup, reviews, POS, store-managed delivery and edit-order were vendor-level until
 * 2026-10-08 and are **store settings again**: two shops of one vendor can genuinely differ — one
 * has a POS terminal, the other does not. They are written straight to the store by the store's own
 * settings screen (Admin\VendorController::store_status and the vendor panel), never through here.
 */
class VendorSettingsMap
{
    public const SWITCHES = [
        'website_builder_status',
    ];

    private const DEFAULT_TARGETS = [
        'website_builder_status' => ['store_configs', 'website_builder_status'],
    ];

    /** @return array{0: 'stores'|'store_configs', 1: string} where $switch lands for a store of $moduleType */
    public static function target(string $switch, ?string $moduleType): array
    {
        return self::DEFAULT_TARGETS[$switch];
    }

    public static function isSwitch(?string $key): bool
    {
        return in_array($key, self::SWITCHES, true);
    }

    /** The vendor switch a store-level column stands for, if any — for screens that still post store columns. */
    public static function switchFor(string $column, ?string $moduleType): ?string
    {
        foreach (self::SWITCHES as $switch) {
            if (self::target($switch, $moduleType)[1] === $column) {
                return $switch;
            }
        }

        return null;
    }
}
