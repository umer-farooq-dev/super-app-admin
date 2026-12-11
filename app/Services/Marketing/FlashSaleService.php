<?php

namespace App\Services\Marketing;

use App\Models\FlashSale;
use App\Services\BaseService;
use App\Traits\Item\ItemRelationsTrait;
use App\Traits\Customer\PersonalizationTrait;
use App\Services\System\TranslationService;
use DateTime;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Config;

class FlashSaleService extends BaseService
{
    use PersonalizationTrait;

    use ItemRelationsTrait;

    private const DETAIL_COLUMNS = ['id', 'end_date'];

    private const PRODUCT_COLUMNS = ['id', 'flash_sale_id', 'item_id', 'stock', 'sold'];

    /** The admin list for the current module: title search, ordered by title, query string kept. */
    public function getAdminList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;
        $terms = explode(' ', (string) $search);

        return FlashSale::withCount(['activeProducts', 'products'])
            ->where('module_id', Config::get('module.current_module_id'))
            ->orderBy('title')
            ->when($search, fn ($query) => $query->where(function ($inner) use ($terms) {
                foreach ($terms as $term) {
                    $inner->orWhere('title', 'like', "%{$term}%");
                }
            }))
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate))
            ->withQueryString();
    }

    public function findWithTranslations(mixed $id): FlashSale
    {
        return FlashSale::withoutGlobalScope('translate')->with('translations')->findOrFail($id);
    }

    public function findOrFail(mixed $id): FlashSale
    {
        return FlashSale::findOrFail($id);
    }

    public function find(mixed $id): ?FlashSale
    {
        return FlashSale::find($id);
    }

    /** Does the admin / vendor split add up to a whole? The screen refuses the save when it does not. */
    public function splitIsWhole(array $data): bool
    {
        return (($data['admin_discount_percentage'] ?? 0) + ($data['vendor_discount_percentage'] ?? 0)) == 100;
    }

    public function create(array $data): FlashSale
    {
        $sale = new FlashSale;
        $this->fill($sale, $data);
        $sale->module_id = Config::get('module.current_module_id');
        $sale->is_publish = 0;
        $sale->save();

        $this->syncTranslations($data, $sale);

        return $sale;
    }

    public function update(FlashSale $sale, array $data): FlashSale
    {
        $this->fill($sale, $data);
        $sale->save();

        $this->syncTranslations($data, $sale);

        return $sale;
    }

    /** Publishing one unpublishes every other sale in the module — one campaign at a time. */
    public function publish(FlashSale $sale, mixed $publish): void
    {
        $sale->is_publish = $publish;
        $sale->save();

        FlashSale::whereNot('id', $sale->id)
            ->where('module_id', Config::get('module.current_module_id'))
            ->update(['is_publish' => 0]);
    }

    public function delete(FlashSale $sale): bool
    {
        $sale->products()->delete();
        $sale->translations()->delete();

        return (bool) $sale->delete();
    }

    /**
     * `new DateTime($value)` throws on an unparseable date, which is why the screen answers 500
     * rather than a validation error for one — the rules only check `required` (doc section 48.1).
     * Kept, because a date rule here would start refusing input the form accepts.
     */
    private function fill(FlashSale $sale, array $data): void
    {
        $sale->title = ($data['title'] ?? [])[array_search('default', $data['lang'] ?? [])] ?? null;
        $sale->start_date = (new DateTime($data['start_date'] ?? null))->format('Y-m-d H:i:s');
        $sale->end_date = (new DateTime($data['end_date'] ?? null))->format('Y-m-d H:i:s');
        $sale->admin_discount_percentage = $data['admin_discount_percentage'] ?? null;
        $sale->vendor_discount_percentage = $data['vendor_discount_percentage'] ?? null;
    }

    private function syncTranslations(array $data, FlashSale $sale): void
    {
        app(TranslationService::class)->addOrUpdate(
            $data, 'title', 'title', 'FlashSale', $sale->id, $sale->title
        );
    }

    public function getRunning(array $filters = []): mixed
    {
        $flashSale = $this->runningQuery($filters)
            ->with([
                'activeProducts' => fn ($query) => $query
                    ->select(self::PRODUCT_COLUMNS)
                    ->with(['item' => fn ($item) => $item->with($this->itemRelationSet())]),
            ])
            ->whereHas('activeProducts.item.store', fn ($query) => $this->storeInZone($query, $filters))
            ->first(self::DETAIL_COLUMNS);

        if ($flashSale && ! empty($filters['customer_id'])) {
            $flashSale->setRelation('activeProducts', $this->reorderByPreference(
                $flashSale->activeProducts,
                $filters['customer_id'],
                'item.category_id',
                'category'
            ));
        }

        return $flashSale;
    }

    public function findRunning(array $filters = []): mixed
    {
        return $this->runningQuery($filters)->first(self::DETAIL_COLUMNS);
    }

    public function getRunningTitles(): mixed
    {
        return FlashSale::active()->running()->get(['id', 'title']);
    }

    private function runningQuery(array $filters): mixed
    {
        $zoneIds = $filters['zone_ids'] ?? [];

        return FlashSale::withoutGlobalScope('translate')
            ->module($filters['module_id'] ?? null)
            ->whereHas('module.zones', fn ($query) => $query->whereIn('zones.id', $zoneIds))
            ->running()
            ->active();
    }

    private function storeInZone(mixed $query, array $filters): void
    {
        $moduleId = $filters['module_id'] ?? null;

        $query->when($moduleId, fn ($store) => $store
            ->where('module_id', $moduleId)
            ->whereHas('zone.modules', fn ($zone) => $zone->where('modules.id', $moduleId)))
            ->whereIn('zone_id', $filters['zone_ids'] ?? []);
    }

}
