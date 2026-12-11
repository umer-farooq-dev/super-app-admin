<?php

namespace App\Services\Marketing;

use App\CentralLogics\Helpers;
use App\Events\Store\CampaignJoinRequested;
use App\Events\Store\CampaignJoinRequestReviewed;
use App\Models\Campaign;
use App\Models\Store;
use App\Models\Translation;
use App\Rules\ImageFile;
use App\Services\BaseService;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class CampaignService extends BaseService
{
    private const LIST_COLUMNS = [
        'id', 'title', 'description', 'slug', 'image', 'module_id',
        'start_date', 'end_date', 'start_time', 'end_time',
    ];

    public function runningQuery(array $zoneIds, mixed $moduleId, array $filters = []): mixed
    {
        return Campaign::with(['storage' => fn ($query) => $query->select(STORAGE_RELATION_COLUMNS)])
            ->whereHas('module.zones', fn ($query) => $query->whereIn('zones.id', $zoneIds))
            ->when($moduleId, function ($query) use ($moduleId, $zoneIds, $filters) {
                $query->module($moduleId);

                if (! ($filters['all_zone_service'] ?? false)) {
                    $query->whereHas('stores', fn ($sub) => $sub->whereIn('zone_id', $zoneIds));
                }
            })
            ->running()
            ->active();
    }

    public function getList(
        array $filters = [],
        array $with = [],
        array $withCount = [],
        bool $withTrashed = false,
        array $paginate = []
    ): LengthAwarePaginator {
        return $this->buildQuery($filters)
            ->with($with)
            ->withCount($withCount)
            ->paginate($this->pageSize($paginate), self::LIST_COLUMNS, 'page', $this->pageNumber($paginate));
    }

    public function find(mixed $id, array $filters = []): ?Campaign
    {
        $campaign = Campaign::translateOnly(['title', 'description'])
            ->withStorage()
            ->whereHas('module.zones', fn ($query) => $query->whereIn('zones.id', $filters['zone_ids'] ?? []))
            ->with(['stores' => fn ($query) => $this->constrainStores($query, $filters)])
            ->running()
            ->active()
            ->where(fn ($query) => $query->where('id', $id)->orWhere('slug', $id))
            ->first(self::LIST_COLUMNS);

        return $campaign;
    }

    public function getVendorList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->vendorBaseQuery($filters)
            ->with(['stores' => fn ($query) => $query->select('stores.id')->withStorage()])
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The vendor PANEL's running-campaign list.
     *
     * Kept separate from getVendorList() rather than bolted onto it with flags: the two surfaces
     * genuinely need different payloads. The API resource walks the full `stores` collection to
     * work out `is_joined`, while the panel needs only this store's pivot row plus a confirmed
     * count and a search. The shared half lives in vendorBaseQuery().
     */
    public function getVendorPanelList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $storeId = $filters['store_id'] ?? null;
        $search = $filters['search'] ?? null;
        $terms = explode(' ', (string) $search);

        return $this->vendorBaseQuery($filters)
            ->with(['stores' => fn ($query) => $query->where('stores.id', $storeId)
                ->without('storeConfig')
                ->withoutGlobalScope('translate')])
            ->withCount(['stores as joined_stores_count' => fn ($query) => $query->where('campaign_store.campaign_status', 'confirmed')])
            ->when($search, fn ($query) => $query->where(function ($group) use ($terms) {
                foreach ($terms as $term) {
                    $group->orWhere('title', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhere('slug', 'like', "%{$term}%")
                        ->orWhereHas('translations', fn ($t) => $t->where('value', 'like', "%{$term}%"));
                }
            }))
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    private function vendorBaseQuery(array $filters): mixed
    {
        return Campaign::withStorage()
            ->module($filters['module_id'] ?? null)
            ->running()
            ->latest();
    }

    public function updateStoreMembership(mixed $campaignId, mixed $store, bool $join): array
    {
        // Only a campaign of the store's own module, as the list it was picked from shows; the id
        // alone let a store join a running campaign in any module. $store is a model or a bare id.
        $moduleId = is_object($store) ? $store->module_id : \App\Models\Store::whereKey($store)->value('module_id');
        $campaign = Campaign::where('status', 1)->where('module_id', $moduleId)->find($campaignId);

        if (! $campaign) {
            return ['status_code' => 404, 'code' => 'campaign', 'message' => 'Campaign not found or upavailable!'];
        }

        $storeId = is_object($store) ? $store->id : $store;

        if ($join && $campaign->stores()->where('stores.id', $storeId)->exists()) {
            return [
                'status_code' => 403,
                'code' => 'campaign',
                'message' => translate('messages.You are already joined to the campaign'),
            ];
        }

        // The pivot carries campaign_status plus its own timestamps, and the relation declares
        // withPivot() but not withTimestamps() — so a bare sync left created_at/updated_at NULL.
        // 'pending' matches the column default, so this is explicit rather than new behaviour.
        $join
            ? $campaign->stores()->syncWithoutDetaching([
                $storeId => ['campaign_status' => 'pending', 'created_at' => now(), 'updated_at' => now()],
            ])
            : $campaign->stores()->detach($storeId);
        $campaign->save();

        if ($join) {
            // rescue(), the convention this repo already uses for notification dispatch
            // (WithdrawRequestService): a listener that fails must not take the request down.
            rescue(fn () => CampaignJoinRequested::dispatch($campaign, $store));
        }

        return [
            'status_code' => 200,
            'message' => $join
                ? translate('messages.You are successfully joined to the campaign')
                : translate('messages.You are successfully removed from the campaign'),
        ];
    }

    private function buildQuery(array $filters): Builder
    {
        $zoneIds = $filters['zone_ids'] ?? [];

        return Campaign::translateOnly(['title', 'description'])
            ->withStorage()
            ->whereHas('module.zones', fn ($query) => $query->whereIn('zones.id', $zoneIds))
            ->when($filters['module_id'] ?? null, function ($query) use ($filters, $zoneIds) {
                $query->module($filters['module_id']);

                if (! ($filters['all_zone_service'] ?? false)) {
                    $query->whereHas('stores', fn ($q) => $q->whereIn('zone_id', $zoneIds));
                }
            })
            ->running()
            ->active();
    }

    private function constrainStores($query, array $filters): void
    {
        $zoneIds = $filters['zone_ids'] ?? [];
        $moduleId = $filters['module_id'] ?? null;

        $query->translateOnly(['name'])
            ->with([
                'storage' => fn ($q) => $q->select(STORAGE_RELATION_COLUMNS),
                'storeConfig' => fn ($q) => $q->select('store_id', 'verified_seller', 'extra_packaging_status', 'extra_packaging_amount'),
                'module' => fn ($q) => $q->withoutGlobalScope('translate')->select('id', 'module_type'),
                'discount' => fn ($q) => $q->validate(),
            ])
            ->withOpen($filters['longitude'] ?? 0, $filters['latitude'] ?? 0)
            ->active()
            ->where('campaign_status', 'confirmed')
            ->when($moduleId, function ($q) use ($moduleId) {
                $q->where('module_id', $moduleId)
                    ->whereHas('zone.modules', fn ($z) => $z->where('modules.id', $moduleId));
            })
            ->whereIn('zone_id', $zoneIds);
    }






    // ================================================================= the admin panel
    //
    // Everything below belongs to `Admin\CampaignController` (doc section 71). It is kept apart
    // from the customer/vendor methods above on purpose (§15 D15): the admin screens filter by the
    // selected module rather than by zone, carry the joined/pending store counts, and write. Where
    // a method here looks like one above, its docblock says what it is *not*.

    /**
     * The admin list of store-wide campaigns, with the three store counts the screen prints.
     *
     * **Not** `getList()`: that one is zone-scoped for the storefront and has no counts.
     */
    public function adminList(array $key, mixed $moduleId)
    {
        return $this->adminQuery($key, $moduleId)
            ->with('module')
            ->withCount([
                'stores',
                'stores as joined_stores_count' => function ($q) {
                    $q->where('campaign_store.campaign_status', 'confirmed');
                },
                'stores as pending_stores_count' => function ($q) {
                    $q->where('campaign_store.campaign_status', 'pending');
                },
            ])
            ->latest()->paginate(config('default_pagination'));
    }

    /**
     * The same rows for the export: every one of them, with only the store count.
     */
    public function adminExportRows(array $key, mixed $moduleId)
    {
        return $this->adminQuery($key, $moduleId)->with(['module'])->withCount('stores')->latest()->get();
    }

    /**
     * The search the list and the export share: any word in the box matching the title.
     *
     * `isset($key)` is always true -- `explode()` never returns null -- so the `when()` is a no-op
     * wrapper and the title filter always applies, including for an empty search where it matches
     * everything. Left as it was.
     */
    private function adminQuery(array $key, mixed $moduleId)
    {
        return Campaign::withStorage()->where('module_id', $moduleId)
            ->when(isset($key), function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('title', 'like', "%{$value}%");
                    }
                });
            });
    }

    /**
     * The edit screen reads the untranslated row plus its translation rows, because the form edits
     * every locale at once.
     */
    public function adminFindForEdit(mixed $id): Campaign
    {
        return Campaign::withoutGlobalScope('translate')->with('translations')->findOrFail($id);
    }

    public function adminFindForView(mixed $id): ?Campaign
    {
        return Campaign::where('id', $id)->withCount('stores')->first();
    }

    public function adminViewStores(Campaign $campaign, ?string $search)
    {
        return $campaign->stores()->with('vendor:id,f_name,l_name')->search($search)->paginate(config('default_pagination'));
    }

    public function adminStoreIds(Campaign $campaign): array
    {
        return $campaign->stores()->pluck('stores.id')->toArray();
    }

    public function adminStoreExportRows(Campaign $campaign, ?string $search)
    {
        return $campaign->stores()->search($search)->get();
    }

    public function adminSetStatus(mixed $id, mixed $status): void
    {
        $campaign = Campaign::findOrFail($id);
        $campaign->status = $status;
        $campaign->save();
    }

    public function adminDelete(Campaign $campaign): void
    {
        Helpers::check_and_delete('campaign/', $campaign->image);

        $campaign->translations()->delete();
        $campaign->delete();
    }

    /**
     * Create a store-wide campaign.
     *
     * Answers the legacy panel shape: `['errors' => [{code, message}]]` at HTTP 200 on a refusal,
     * `[]` on success (§5 D2).
     */
    public function adminCreate(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|unique:campaigns|max:191',
            'description' => 'max:1000',
            'image' => ImageFile::rules('required'),
            'title.0' => 'required',
            'description.0' => 'required',
        ], [
            'title.0.required' => translate('Default title is required'),
            'description.0.required' => translate('Default description is required'),
        ]);

        if ($validator->fails()) {
            return ['errors' => Helpers::error_processor($validator)];
        }

        $campaign = new Campaign;
        $campaign->title = $request->title[array_search('default', $request->lang)];
        $campaign->description = $request->description[array_search('default', $request->lang)];
        $campaign->image = Helpers::upload('campaign/', 'png', $request->file('image'));
        $this->fillAdminSchedule($campaign, $request);
        $campaign->module_id = Config::get('module.current_module_id');
        $campaign->save();

        Translation::insert($this->adminTranslationRows($request, $campaign));

        return [];
    }

    /**
     * Change a store-wide campaign.
     *
     * Note the rules: no `unique` on the title here, and no `image` rule at all -- the image is
     * only replaced when one was posted.
     */
    public function adminUpdate(Campaign $campaign, Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|max:191',
            'description' => 'max:1000',
            'title.0' => 'required',
            'description.0' => 'required',
        ], [
            'title.0.required' => translate('Default title is required'),
            'description.0.required' => translate('Default description is required'),
        ]);

        if ($validator->fails()) {
            return ['errors' => Helpers::error_processor($validator)];
        }

        $campaign->title = $request->title[array_search('default', $request->lang)];
        $campaign->description = $request->description[array_search('default', $request->lang)];
        $campaign->image = $request->has('image') ? Helpers::update('campaign/', $campaign->image, 'png', $request->file('image')) : $campaign->image;
        $this->fillAdminSchedule($campaign, $request);
        $campaign->save();

        $this->adminUpsertTranslations($request, $campaign);

        return [];
    }

    private function fillAdminSchedule(Campaign $campaign, Request $request): void
    {
        $campaign->start_date = $request->start_date;
        $campaign->end_date = $request->end_date;
        $campaign->start_time = $request->start_time;
        $campaign->end_time = $request->end_time;
    }

    /**
     * The per-locale title and description rows for a brand new campaign.
     *
     * The rule in both halves: a locale that posted nothing *and* happens to be the app's own
     * locale is stored with the default value anyway, so the app locale always has a row; any
     * other locale that posted nothing is skipped. `default` itself is never a row -- that value
     * lives on the campaign.
     */
    private function adminTranslationRows(Request $request, Campaign $campaign): array
    {
        $data = [];

        foreach ($this->adminTranslationPairs($request, $campaign) as [$key, $field, $value]) {
            $data[] = [
                'translationable_type' => 'App\Models\Campaign',
                'translationable_id' => $campaign->id,
                'locale' => $key,
                'key' => $field,
                'value' => $value,
            ];
        }

        return $data;
    }

    private function adminUpsertTranslations(Request $request, Campaign $campaign): void
    {
        foreach ($this->adminTranslationPairs($request, $campaign) as [$key, $field, $value]) {
            Translation::updateOrInsert([
                'translationable_type' => 'App\Models\Campaign',
                'translationable_id' => $campaign->id,
                'locale' => $key,
                'key' => $field,
            ], ['value' => $value]);
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: mixed}>
     */
    private function adminTranslationPairs(Request $request, Campaign $campaign): array
    {
        $pairs = [];
        $default_lang = str_replace('_', '-', app()->getLocale());

        foreach ($request->lang as $index => $key) {
            if ($default_lang == $key && ! ($request->title[$index])) {
                if ($key != 'default') {
                    $pairs[] = [$key, 'title', $campaign->title];
                }
            } elseif ($request->title[$index] && $key != 'default') {
                $pairs[] = [$key, 'title', $request->title[$index]];
            }

            if ($default_lang == $key && ! ($request->description[$index])) {
                // `isset()` on the model attribute, not on the request: a campaign saved without a
                // description gets no row at all for the app locale.
                if (isset($campaign->description) && $key != 'default') {
                    $pairs[] = [$key, 'description', $campaign->description];
                }
            } elseif ($request->description[$index] && $key != 'default') {
                $pairs[] = [$key, 'description', $request->description[$index]];
            }
        }

        return $pairs;
    }

    /**
     * Add a store to a campaign from the admin side.
     *
     * **Not** `updateStoreMembership()`: that is the vendor joining, which checks the campaign is
     * running and in the store's own module and files a *pending* request. This is the admin
     * putting a store in, so it lands `confirmed` with no such check and raises no event.
     */
    public function adminAddStore(Campaign $campaign, mixed $storeId): void
    {
        $campaign->stores()->syncWithoutDetaching([
            $storeId => ['campaign_status' => 'confirmed', 'updated_at' => now(), 'created_at' => now()],
        ]);
        $campaign->save();
    }

    /**
     * Take a store out of a campaign from the admin side.
     *
     * **Not** `updateStoreMembership()` with `$join = false`: that one is the store leaving on its
     * own and is silent. This is the admin removing it, which tells the vendor
     * (`CampaignJoinRequestReviewed`, not approved).
     *
     * The detach happens first and is reported as done even when the store id does not exist --
     * unchanged, and recorded in §14 with the other false-success messages.
     */
    public function adminRemoveStore(Campaign $campaign, mixed $storeId): void
    {
        $campaign->stores()->detach($storeId);
        $campaign->save();

        $store = Store::with('vendor')->find($storeId);

        if (! $store) {
            return;
        }

        try {
            CampaignJoinRequestReviewed::dispatch($campaign, $store, approved: false);
        } catch (\Exception $e) {
            Log::error('admin.campaign_controller.remove_store_failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);
        }
    }

    /**
     * Answer a store's pending join request.
     *
     * `$status` is written to the pivot as given -- the route accepts any string, and
     * `approved: $status == 'confirmed'` means anything else reads as a rejection.
     */
    public function adminSetStoreConfirmation(mixed $campaignId, mixed $storeId, ?string $status): void
    {
        $campaign = Campaign::findOrFail($campaignId);
        $campaign->stores()->updateExistingPivot($storeId, ['campaign_status' => $status, 'updated_at' => now()]);
        $campaign->save();

        try {
            CampaignJoinRequestReviewed::dispatch(
                campaign: $campaign,
                store: Store::with('vendor')->find($storeId),
                approved: $status == 'confirmed',
            );
        } catch (\Throwable $e) {
            Log::error('admin.campaign_controller.store_confirmation_failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);
        }
    }
}
