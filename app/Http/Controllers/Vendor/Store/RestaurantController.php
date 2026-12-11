<?php

namespace App\Http\Controllers\Vendor\Store;

use App\Services\System\DateTimeFormatService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Store\StoreAnnouncementRequest;
use App\Http\Requests\Panel\Vendor\Store\StoreInfoUpdateRequest;
use App\Services\Store\StoreService;
use App\Services\System\BusinessSettingService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The store's own profile — the "my store" screens, not the admin's view of it.
 *
 * `StoreService::updateProfile()` already did all of this for the vendor API: columns, logo and
 * cover upload, translation rows and the vendor's userinfo mirror. The old controller carried its
 * own 60-line translation upsert loop; that is now the service's `syncStoreTranslations`.
 *
 * Extends `Controller`, not `BaseController`: these screens have no listing, so an `index()` would
 * exist only to satisfy `ControllerInterface`. See the refactor doc §5 D1.
 */
class RestaurantController extends Controller
{
    public function __construct(
        protected StoreService $storeService,
        protected BusinessSettingService $businessSettingService,
        protected DateTimeFormatService $dateTimeFormatService,
    ) {
    }

    public function view(): View
    {
        $shop = StoreContext::store();

        return view('vendor-views.shop.shopInfo', [
            'shop' => $shop,
            'labels' => $this->labels(),
            // D11: prepared here so the template makes no class call.
            'created_date' => $this->dateTimeFormatService->date($shop->created_at),
        ]);
    }

    public function edit(): View
    {
        $store = StoreContext::store();

        // The edit form needs untranslated columns, so the row is deliberately re-read without
        // the translate scope. The storage rows are identical either way, so they are carried
        // over rather than fetched again.
        $shop = $this->storeService->findWithRelations($store['id'], ['translations'], withoutTranslate: true);
        $shop->setRelation('storage', $store->storage);

        return view('vendor-views.shop.edit', [
            'shop' => $shop,
            'language' => $this->businessSettingService->value('language'),
            'labels' => $this->labels(),
            'lang_values' => $shop->translations
                ->groupBy('locale')
                ->map(fn ($rows) => $rows->pluck('value', 'key')),
        ]);
    }

    public function update(StoreInfoUpdateRequest $request): RedirectResponse
    {
        $store = $this->storeService->findWithRelations(StoreContext::id(), ['vendor.userinfo']);
        $payload = $request->payload();

        $this->storeService->updateProfile($store, $payload + [
            // The panel form has no SEO fields; carry the stored values so they are not wiped.
            'meta_title' => $store->meta_title,
            'meta_description' => $store->meta_description,
            'meta_data' => $store->meta_data,
            'translations' => $request->translationRows($payload['name'], $payload['address']),
        ]);

        Toastr::success(translate('messages.Store data updated'));

        return to_route('vendor.shop.view');
    }

    public function updateMessage(StoreAnnouncementRequest $request): RedirectResponse
    {
        $store = $this->storeService->findWithRelations(StoreContext::id());

        $this->storeService->updateAnnouncement($store, [
            // Only the message is on this form; keep the on/off flag as it stands.
            'announcement_status' => $store->announcement,
            'announcement_message' => $request->input('announcement_message'),
        ]);

        Toastr::success(translate('messages.Store data updated'));

        return to_route('vendor.shop.view');
    }

    /**
     * Provider-vs-store wording. The same provider test lives in the view composer that supplies
     * `$title`; it is one line, and duplicating it beats inventing a shared helper for it (R1).
     */
    private function labels(): array
    {
        $moduleType = StoreContext::store()?->module_type;
        $isProvider = ($moduleType === 'rental' && addon_published_status('Rental')) || $moduleType === 'service';

        return $isProvider
            ? [
                'view' => translate('messages.Provider view'),
                'my_info' => translate('My provider information'),
                'edit_information' => translate('messages.Edit provider information'),
                'announce' => translate('This feature is for sharing important information or announcements related to the provider.'),
                'edit' => translate('Edit provider'),
                'edit_info' => translate('Edit provider information'),
                'name' => translate('messages.Provider name'),
                'entity' => translate('messages.Provider'),
            ]
            : [
                'view' => translate('messages.Store view'),
                'my_info' => translate('My store information'),
                'edit_information' => translate('messages.Edit store information'),
                'announce' => translate('This feature is for sharing important information or announcements related to the store.'),
                'edit' => translate('Edit store'),
                'edit_info' => translate('messages.Edit store information'),
                'name' => translate('Store name'),
                'entity' => translate('messages.Store'),
            ];
    }
}
