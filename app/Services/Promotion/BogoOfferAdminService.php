<?php

namespace App\Services\Promotion;

use App\Models\BogoOffer;
use App\Models\BogoOfferStore;
use App\Services\BaseService;
use App\Traits\Promotion\HandlesBogoEnrollment;
use App\Support\Storage\FileStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use App\Models\AddOn;
use App\Models\Store;

/**
 * The admin's side of BOGO: creating offers and deciding who runs them.
 *
 * An offer is a shell -- quantities, a window, caps -- and holds no items. Which items make up
 * the bundle is chosen per store at enrolment, because two stores joining the same offer will
 * price and staff it differently. That is why nothing here touches bogo_offer_items.
 */
class BogoOfferAdminService extends BaseService
{
    use HandlesBogoEnrollment;

    /**
     * The admin list, with the two counts the Store column shows.
     *
     * A denied request is not a store on the offer -- counting it made the column read higher
     * than the number of stores that could ever serve the bundle, with nothing on the page saying
     * so. Approved plus still-to-be-decided is what the number means, and the tooltip splits it so
     * the reader does not have to open the offer to find out which is which.
     *
     * withCount rather than a count per row: lazy loading throws outside production, and a per-row
     * count would be one query per offer on every page.
     */
    public function list(?string $search, ?int $moduleId, int $perPage): LengthAwarePaginator
    {
        return BogoOffer::withCount([
            'enrollments as enrollments_count' => fn ($q) => $q->whereIn('status', [
                BogoOfferStore::STATUS_APPROVED, BogoOfferStore::STATUS_PENDING,
            ]),
            'enrollments as approved_count' => fn ($q) => $q->where('status', BogoOfferStore::STATUS_APPROVED),
        ])
            ->with('storage')
            ->when($moduleId, fn ($q) => $q->where('module_id', $moduleId))
            ->when($search, function ($query) use ($search) {
                // Trimmed and emptied out first: a padded search splits into empty pieces, each of
                // which becomes LIKE '%%' and matches every row -- so "  term  " answered with the
                // whole list instead of the one match. Grouped so the OR chain cannot escape the
                // module filter beside it.
                $query->where(function ($q) use ($search) {
                    foreach (array_filter(explode(' ', trim($search))) as $word) {
                        $q->orWhere('title', 'like', "%{$word}%");
                    }
                });
            })
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

    public function store(Request $request): BogoOffer
    {
        return DB::transaction(function () use ($request) {
            $offer = BogoOffer::create([
                // The panel's current module, not a posted field. Every admin screen is scoped by
                // the header's module switcher, so an offer belongs to whichever module the admin
                // was looking at -- the same way CampaignController stamps a campaign.
                'module_id' => Config::get('module.current_module_id'),
                // title[] and lang[] arrive as parallel arrays -- the house convention every
                // other multilingual form posts. The row itself carries the default-language
                // value; the alternatives go to the translations table via TranslationRepository.
                'title' => $this->defaultLangValue($request, 'title'),
                'description' => $this->defaultLangValue($request, 'description'),
                // 2 MB, and GIF is allowed on the offer image per the supplied design. Uploads of
                // jpg/jpeg/png are re-encoded to webp by FileStorage; a gif passes through.
                'image' => $request->hasFile('image')
                    ? FileStorage::upload('bogo_offer/', $request->file('image'), 2, 'jpg,jpeg,png,gif')
                    : null,
                'buy_qty' => (int) $request->input('buy_qty'),
                'get_qty' => (int) $request->input('get_qty'),
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'usage_limit_total' => $request->input('usage_limit_total') ?: null,
                'usage_limit_per_customer' => $request->input('usage_limit_per_customer') ?: null,
                'order_types' => BogoOffer::orderTypesEnabled() ? $request->input('order_types') : null,
                'status' => 1,
                'admin_id' => auth('admin')->id(),
            ]);

            return $offer;
        });
    }

    public function update(BogoOffer $offer, Request $request): BogoOffer
    {
        return DB::transaction(function () use ($offer, $request) {
            $data = [
                // title[] and lang[] arrive as parallel arrays -- the house convention every
                // other multilingual form posts. The row itself carries the default-language
                // value; the alternatives go to the translations table via TranslationRepository.
                'title' => $this->defaultLangValue($request, 'title'),
                'description' => $this->defaultLangValue($request, 'description'),
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'usage_limit_total' => $request->input('usage_limit_total') ?: null,
                'usage_limit_per_customer' => $request->input('usage_limit_per_customer') ?: null,
                'order_types' => BogoOffer::orderTypesEnabled() ? $request->input('order_types') : $offer->order_types,
            ];

            // Buy/get quantities are editable only until the first store enrols: after that the
            // enrolled item sets have been built to total them and could no longer be reconciled.
            if (! $offer->isQuantityLocked()) {
                $data['buy_qty'] = (int) $request->input('buy_qty');
                $data['get_qty'] = (int) $request->input('get_qty');
            }

            if ($request->hasFile('image')) {
                $data['image'] = FileStorage::update('bogo_offer/', $offer->image, $request->file('image'), 2, 'jpg,jpeg,png,gif');
            }

            $offer->update($data);

            return $offer;
        });
    }

    /**
     * Switching an offer off takes its bundles out of every cart holding them.
     *
     * A bundle nobody can order cannot sit in a cart priced at zero waiting to fail at checkout,
     * so the cart is corrected now rather than at the customer's next read.
     */
    public function setStatus(BogoOffer $offer, int $status): void
    {
        $offer->update(['status' => $status]);

        if (! $status) {
            $offer->strandCarts();
        }
    }

    public function delete(BogoOffer $offer): void
    {
        DB::transaction(function () use ($offer) {
            $offer->strandCarts();
            $offer->translations()->delete();
            // Enrolments and their frozen items cascade on the foreign key.
            $offer->delete();
        });
    }

    /**
     * The admin invites a store: the enrolment and its frozen items are written together. The
     * items are passed straight through to syncEnrollmentItems(), which is what checks their shape.
     */
    public function enrollStore(BogoOffer $offer, int $storeId, string $signature, $buyItems, $getItems): void
    {
        DB::transaction(function () use ($offer, $storeId, $signature, $buyItems, $getItems) {
            $enrollment = BogoOfferStore::create([
                'bogo_offer_id' => $offer->id,
                'store_id' => $storeId,
                'status' => BogoOfferStore::STATUS_PENDING,
                'requested_by' => 'admin',
                'joined_at' => now(),
                'combination_signature' => $signature,
                'checked' => 0,
            ]);

            $this->syncEnrollmentItems($enrollment, $buyItems, $getItems);
        });
    }

    /** Saves a reworked selection onto a pending or rejected enrolment, and moves it to its next state. */
    public function reworkEnrollment(BogoOfferStore $enrollment, string $signature, bool $resubmitting, $buyItems, $getItems): void
    {
        DB::transaction(function () use ($enrollment, $signature, $resubmitting, $buyItems, $getItems) {
            $this->syncEnrollmentItems($enrollment, $buyItems, $getItems);

            $enrollment->combination_signature = $signature;
            $enrollment->status = $resubmitting ? BogoOfferStore::STATUS_PENDING : BogoOfferStore::STATUS_APPROVED;
            $enrollment->requested_by = $resubmitting ? 'admin' : $enrollment->requested_by;
            // A reworked denial is a fresh invitation, so it is unread again and the vendor
            // dashboard announces it -- even if the store had already seen the old one.
            $enrollment->checked = $resubmitting ? 0 : $enrollment->checked;
            $enrollment->rejection_reason = null;
            $enrollment->rejected_by = null;
            $enrollment->save();
        });
    }

    public function removeEnrollment(BogoOfferStore $enrollment): void
    {
        DB::transaction(function () use ($enrollment) {
            // Nobody is left to serve these bundles, so they go with the enrolment -- the same
            // reasoning the whole-offer delete applies to every cart holding one.
            $enrollment->strandCarts();
            $enrollment->items()->delete();
            $enrollment->delete();
        });
    }

    /**
     * The value posted for the default language.
     *
     * title[] and lang[] are parallel arrays, so the default entry is found by locating 'default'
     * in lang[] and reading the same index. Falls back to the first entry when a form posts a
     * plain string instead, which the no-language case does.
     */
    private function defaultLangValue(Request $request, string $key): ?string
    {
        $values = $request->input($key);

        if (! is_array($values)) {
            return $values;
        }

        $langs = (array) $request->input('lang', []);
        $index = array_search('default', $langs, true);

        return $index !== false ? ($values[$index] ?? null) : ($values[0] ?? null);
    }

    /** An offer of the module with its storage and joined-store count, or a 404. */
    public function findForViewOrFail($moduleId, $id)
    {
        return BogoOffer::with('storage')->withCount([
            'enrollments as joined_count' => fn ($q) => $q->whereIn('status', [
                BogoOfferStore::STATUS_APPROVED, BogoOfferStore::STATUS_PENDING,
            ]),
        ])
            ->where('module_id', $moduleId)
            ->findOrFail($id);
    }

    /** Active stores of the offer's module not yet on it, as id/name. */
    public function availableStoresFor($offer)
    {
        return Store::active()
                ->where('module_id', $offer->module_id)
                ->whereNotIn('id', $offer->enrollments()->pluck('store_id'))
                ->orderBy('name')
                ->get(['id', 'name']);
    }

    /** One enrolment with every relation its drawer renders, or a 404. */
    public function findEnrollmentForDrawerOrFail($offer, $enrollmentId)
    {
        return BogoOfferStore::with([
            'store.storage',
            'items.item.module', 'items.item.storage',
            'buyItems.item.module', 'buyItems.item.storage',
            'getItems.item.module', 'getItems.item.storage',
        ])
            ->where('bogo_offer_id', $offer->id)
            ->findOrFail($enrollmentId);
    }

    /** Whether the store is already on the offer. */
    public function isEnrolled($offer, $storeId)
    {
        return BogoOfferStore::where('bogo_offer_id', $offer->id)->where('store_id', $storeId)->exists();
    }

    /** One enrolment of an offer, or a 404. */
    public function findEnrollmentOrFail($offer, $enrollmentId)
    {
        return BogoOfferStore::where('bogo_offer_id', $offer->id)->findOrFail($enrollmentId);
    }

    /** One enrolment with its store and items, for an approve or reject. */
    public function findEnrollmentForDecisionOrFail($offer, $enrollmentId)
    {
        return BogoOfferStore::with(['store.storage', 'items.item.module'])
            ->where('bogo_offer_id', $offer->id)
            ->findOrFail($enrollmentId);
    }

    /** One enrolment by the offer id, or a 404. */
    public function findEnrollmentOfOfferIdOrFail($id, $enrollmentId)
    {
        return BogoOfferStore::where('bogo_offer_id', $id)->findOrFail($enrollmentId);
    }

    /** Every offer of the module, searched, with enrolment counts. */
    public function listForExport($moduleId, $request)
    {
        return BogoOffer::withCount([
            'enrollments as enrollments_count' => fn ($q) => $q->whereIn('status', [
                BogoOfferStore::STATUS_APPROVED, BogoOfferStore::STATUS_PENDING,
            ]),
        ])
            ->where('module_id', $moduleId)
            ->when($request->input('search'), function ($query) use ($request) {
                // Grouped so the OR chain cannot escape the module filter beside it.
                $query->where(function ($q) use ($request) {
                    foreach ($this->searchWords($request->input('search')) as $word) {
                        $q->orWhere('title', 'like', "%{$word}%");
                    }
                });
            })
            ->latest()
            ->get();
    }

    /** The enrolment rows of an offer, with their relations, filtered by a store-name search, newest first. */
    public function enrollmentQueryFor($offer, $search)
    {
        return BogoOfferStore::with([
            'store.storage',
            'items',
            'buyItems.item.module', 'buyItems.item.storage',
            'getItems.item.module', 'getItems.item.storage',
        ])
            ->where('bogo_offer_id', $offer->id)
            ->when($search, function ($query) use ($search) {
                $query->whereHas('store', function ($q) use ($search) {
                    foreach ($this->searchWords($search) as $word) {
                        $q->orWhere('name', 'like', "%{$word}%");
                    }
                });
            })
            ->latest();
    }

    /** Add-ons as id/name/price with translations. */
    public function addOnsByIds($ids)
    {
        return AddOn::with('translations')->whereIn('id', $ids)->get(['id', 'name', 'price']);
    }

    /** An offer of the module, optionally with every translation, or a 404. */
    public function findInModuleOrFail($translations, $moduleId, $id)
    {
        return BogoOffer::when($translations, fn ($q) => $q->withAllTranslations())
            ->where('module_id', $moduleId)
            ->findOrFail($id);
    }

    /**
     * Trimmed and emptied out first: a padded search splits into empty pieces, each of which
     * becomes LIKE '%%' and matches every row -- so "  term  " answered with the whole list
     * instead of the one match.
     *
     * @return string[]
     */
    private function searchWords(?string $search): array
    {
        return array_values(array_filter(explode(' ', trim((string) $search))));
    }

    /** One offer or null. */
    public function findOffer($id)
    {
        return BogoOffer::find($id);
    }
}
