<?php

namespace App\Services\Vendor;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\System\BusinessSettingService;
use App\Support\Vendor\StoreContext;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Services\Vehicle\VehicleDriverService;
use Modules\Service\Entities\Service;
use Modules\Service\Services\ServicemanService;

/**
 * View data for the vendor layout shell (layouts/vendor/app.blade.php).
 *
 * Replaces the raw <?php block that opened the file -- text direction, country
 * code, module type, the verified-badge popup flags -- plus the @php blocks
 * that resolved the chrome version and the FCM credentials.
 */
class VendorLayoutService
{
    public function build(): array
    {
        $store = Helpers::get_store_data();
        $moduleType = $store?->module_type;
        $isBusiness = StoreContext::isBusiness();
        // Two states, not one: every page of a store under review runs with its navigation
        // switched off, and the dashboard additionally carries the notice over it.
        $underReview = $store !== null && ! $store->isApproved();
        $review = $this->storeReview($store);

        return [
            'isBusiness' => $isBusiness,
            // Chat is one store's inbox; there is nothing to poll for at the Business level,
            // where VendorMiddleware refuses vendor.message.list for lack of a selected store --
            // nor for a store the route refuses (under review, or a plan without chat).
            'showChatPoll' => ! $isBusiness && Helpers::employee_module_permission_check('chat') && (bool) $store?->canOpenChat(),
            // The store-side half of the sidebars' Chat link; the role permission is checked there.
            'chatStoreAllows' => (bool) $store?->canOpenChat(),
            'storeUnderReview' => $underReview,
            'storeReview' => $review,
            'staffSections' => $isBusiness ? $this->staffSections() : [],
            'switcher' => $this->switcher($store),
            'site_direction' => $this->siteDirection(),
            // Lower-cased for intl-tel-input, which matches ISO2 codes case-sensitively: it reads
            // the stored "BD" as unknown and silently falls back to the first country in its list
            // (Afghanistan, +93), so every phone field in the panel offered the wrong dial code.
            'countryCode' => strtolower(app(BusinessSettingService::class)->value('country') ?? 'auto'),
            'moduleType' => $moduleType,
            'verifiedBadgePopupShow' => (bool) ($store?->storeConfig?->verified_seller
                && ! $store?->storeConfig?->has_seen_verified_badge_popup),
            'verifiedBadgePopupLabel' => $store?->isProvider()
                ? translate('messages.Provider')
                : translate('messages.Store'),
            'fcmCredentials' => (array) (app(BusinessSettingService::class)->value('fcm_credentials') ?: []),
            'storeId' => Helpers::get_store_id(),
            // Mirrors layouts/admin/app.blade.php: the order pop-up is gated on the same
            // two global business settings the admin panel uses -- admin_order_notification
            // as the on/off switch and order_notification_type for how it is delivered.
            // Default 'manual' matches the admin layout (the vendor side previously
            // defaulted to 'firebase', which disagreed with admin for an unset value).
            'admin_order_notification' => app(BusinessSettingService::class)->value('admin_order_notification') ?? 0,
            'order_notification_type' => app(BusinessSettingService::class)->value('order_notification_type') ?? 'manual',
        ] + $this->chrome($moduleType, $isBusiness, $underReview, $review !== null);
    }

    /**
     * Which staff sections the Business sidebar shows (settled 2026-10-18): delivery men once a
     * store of the vendor runs its own delivery, drivers once they run a Rental provider,
     * servicemen once they run a Service provider. Each would otherwise open on staff with
     * nothing to carry.
     */
    private function staffSections(): array
    {
        $vendorId = StoreContext::vendor()?->id;

        return [
            'couriers' => app(DeliveryManService::class)->eligibleStores($vendorId)->isNotEmpty(),
            'drivers' => addon_published_status('Rental')
                && app(VehicleDriverService::class)->eligibleProviders($vendorId)->isNotEmpty(),
            'servicemen' => service_addon_active()
                && app(ServicemanService::class)->eligibleProviders($vendorId)->isNotEmpty(),
        ];
    }

    /**
     * The notice over a dashboard whose store the admin has not decided on yet (decision #32).
     *
     * The dashboard still renders -- blurred behind this -- so the vendor sees the panel they are
     * waiting for. Only there: item management, the one other page a store under review opens,
     * works normally.
     */
    private function storeReview(?Store $store): ?array
    {
        // The dashboard of the module this store belongs to -- `vendor.dashboard` renders it for
        // most, and forwards rental and service stores to their own. All three are the same
        // screen as far as the vendor is concerned, so all three carry the notice; without the
        // other two a pending provider opened a dashboard that looked fully usable.
        if ($store === null || $store->isApproved()
            || ! request()->routeIs('vendor.dashboard', 'vendor.providerDashboard', 'vendor.service.dashboard')) {
            return null;
        }

        $denied = $store->isDenied();
        $provider = $store->isProvider();

        return [
            'denied' => $denied,
            'title' => match (true) {
                $denied && $provider => translate('Your Provider Request Is Denied'),
                $denied => translate('Your Store Request Is Denied'),
                $provider => translate('Your Provider Is Under Review'),
                default => translate('Your Store Is Under Review'),
            },
            'text' => match (true) {
                $denied && $provider => translate('This provider was not approved. Edit the provider with the correction the admin asked for and send it for review again.'),
                $denied => translate('This store was not approved. Edit the store with the correction the admin asked for and send it for review again.'),
                $provider => translate("This provider is under review for approval. We'll do our best to resolve it as soon as possible. To know more please contact admin."),
                default => translate("This store is under review for approval. We'll do our best to resolve it as soon as possible. To know more please contact admin."),
            },
            // The admin's reason, shown as given.
            'note' => $denied ? $store->rejection_note : null,
            // The request itself, not a mail to the admin: the vendor chats with the admin as
            // themselves and that screen is not built yet (multi-store plan, Part 1 A3 / E7).
            'actionLabel' => $provider ? translate('View provider request') : translate('View store request'),
            'actionUrl' => route('vendor.business.stores.show', $store->id),
            // A pending store is pointed at its item / vehicle / service menu each time it is selected
            // (not only the first time ever): that menu is the one thing it can work on until the
            // admin decides.
            'tip' => $this->pendingSetupTip($store, $denied),
        ];
    }

    /**
     * The rail section and text for a pending store's setup tip, else null: its vehicle menu for a
     * Rental provider, its service menu for a Service provider, its item menu for every other store
     * -- the one menu a store under review can use.
     *
     * Once per selection: a reload of the same store does not show it again. The flag is one of
     * StoreContext's per-store session keys, so switching to another store or the Business level
     * clears it and coming back shows the tip again.
     */
    private function pendingSetupTip(Store $store, bool $denied): ?array
    {
        if ($denied || session('pending_setup_tip_shown') === $store->id) {
            return null;
        }

        session()->put('pending_setup_tip_shown', $store->id);

        return match ($store->module_type) {
            'rental' => [
                'section' => 'fleet',
                'title' => translate('Vehicle setup'),
                'body' => translate('Add your vehicles from this menu while your provider is under review. They will be ready for customers once it is approved.'),
                'action' => translate('Got it!'),
            ],
            'service' => [
                'section' => 'service',
                'title' => translate('Service setup'),
                'body' => translate('Add your services from this menu while your provider is under review. They will be ready for customers once it is approved.'),
                'action' => translate('Got it!'),
            ],
            default => [
                'section' => 'catalog',
                'title' => translate('Item setup'),
                'body' => translate('Add your items from this menu while your store is under review. They will be ready for customers once it is approved.'),
                'action' => translate('Got it!'),
            ],
        };
    }

    /**
     * The panel switcher (multi-store plan, decision #28): Business Overview, then every store the
     * actor may open, with its module, item count and review state.
     */
    private function switcher(?Store $current): array
    {
        $ids = StoreContext::accessibleStoreIds();
        // module_type as well as the name: it decides what the store's catalogue is counted from.
        $stores = Store::withoutGlobalScopes()->with(['module:id,module_name,module_type', 'translations', 'storage', 'storeConfig'])
            ->whereIn('id', $ids)
            ->where('approval_status', '!=', Store::APPROVAL_DENIED)
            ->orderBy('id')->get(['id', 'name', 'logo', 'module_id', 'approval_status']);
        $catalogue = $this->catalogueCounts($stores);

        return [
            'business' => StoreContext::canUseBusiness(),
            'current' => $current,
            // The trigger shows the open store's name, clipped to what the 166px column holds.
            'currentName' => $current ? Str::limit($current->name, 22) : null,
            'currentModule' => $current?->module?->module_name,
            'currentVerified' => (bool) $current?->verified_seller,
            'stores' => $stores->map(fn (Store $store) => [
                'id' => $store->id,
                'name' => $store->name,
                'logo' => $store->logo_full_url,
                'module' => $store->module?->module_name,
                // The admin's badge: module switch AND this store's own flag (Helpers::get_verified_seller_status).
                'verified' => (bool) $store->verified_seller,
                'catalogue' => $catalogue[$store->id]['count'] ?? 0,
                'catalogueLabel' => $catalogue[$store->id]['label'] ?? translate('Items'),
                // Spelled out here so the view only has to compare two plain strings.
                'state' => match ($store->approval_status) {
                    Store::APPROVAL_PENDING => 'pending',
                    Store::APPROVAL_DENIED => 'denied',
                    default => null,
                },
            ])->all(),
        ];
    }

    /**
     * How much each store has to sell, and what that is called there.
     *
     * Not every module keeps its catalogue in `items`: a service store's is in `services`, a
     * rental provider's in `vehicles` and a pharmacy store's in `pharmacy_store_items` -- its
     * `items` rows are the shared master list, not what that store sells. Counting items for all
     * of them reported 0 for two and the wrong number for the third, and called it "Items" either
     * way.
     *
     * One grouped query per kind actually present, not one per store -- the switcher lists every
     * store a vendor owns.
     *
     * Public because the store lists print the same figure (Vendor-36/40: the switcher and the
     * lists disagreed about the same store). Takes any iterable of Stores with `module` loaded.
     *
     * @return array<int, array{count: int, label: string}>
     */
    public function catalogueCounts(mixed $stores): array
    {
        $byType = $stores->groupBy(fn (Store $store) => $store->module?->module_type ?? 'default');
        $counts = [];

        $tally = function (mixed $query, string $column, mixed $ids) {
            return $query->whereIn($column, $ids)
                ->selectRaw($column.', COUNT(*) as total')->groupBy($column)->pluck('total', $column);
        };

        foreach ($byType as $type => $group) {
            $ids = $group->pluck('id')->all();

            [$rows, $label] = match (true) {
                $type === 'service' && service_addon_active() => [
                    $tally(Service::withoutGlobalScopes(), 'store_id', $ids),
                    translate('Services'),
                ],
                $type === 'rental' && addon_published_status('Rental') === 1 => [
                    $tally(Vehicle::withoutGlobalScopes(), 'provider_id', $ids),
                    translate('Vehicles'),
                ],
                $type === 'pharmacy' => [
                    $tally(PharmacyStoreItem::withoutGlobalScopes(), 'store_id', $ids),
                    translate('Items'),
                ],
                default => [
                    $tally(Item::withoutGlobalScopes(), 'store_id', $ids),
                    translate('Items'),
                ],
            };

            foreach ($ids as $id) {
                $counts[$id] = ['count' => (int) ($rows[$id] ?? 0), 'label' => $label];
            }
        }

        return $counts;
    }

    /**
     * Demo mode keeps direction in its own session key so the public demo can be
     * flipped without affecting a real vendor's saved preference.
     */
    public function siteDirection(): string
    {
        if (getEnvMode() === 'demo') {
            return session()->get('site_direction_vendor') ?: 'ltr';
        }

        return session()->has('vendor_site_direction')
            ? session()->get('vendor_site_direction')
            : 'ltr';
    }

    /**
     * v2 chrome is opt-out via config('layout.version'); it only applies to
     * stores that resolve to a module type.
     */
    private function chrome(?string $moduleType, bool $isBusiness = false, bool $underReview = false, bool $storeReview = false): array
    {
        $features = (array) config('layout.features', []);

        // The Business level exists only in the v2 chrome.
        $useV2 = $isBusiness || match (config('layout.version', 'auto')) {
            'v1' => false,
            default => isset($moduleType),
        };

        return [
            'layout_features' => $features,
            'use_v2_chrome' => $useV2,
            'layoutBodyClass' => trim(implode(' ', array_filter([
                'footer-offset',
                $useV2 ? 'v2-chrome' : null,
                $useV2 && ($features['pin'] ?? true) === false ? 'layout-no-pin' : null,
                $underReview ? 'store-review' : null,
                $storeReview ? 'store-review-lock' : null,
            ]))),
        ];
    }
}
