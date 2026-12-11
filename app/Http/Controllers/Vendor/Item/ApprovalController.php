<?php

namespace App\Http\Controllers\Vendor\Item;

use App\Http\Controllers\BaseController;
use App\Services\Item\AddonService;
use App\Services\Item\AllergyService;
use App\Services\Item\CategoryService;
use App\Services\Item\GenericNameService;
use App\Services\Item\ItemService;
use App\Services\Item\NutritionService;
use App\Services\Item\TagService;
use App\Services\Item\TempProductService;
use App\Services\System\BusinessSettingService;
use App\Support\Vendor\StoreContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Traits\Item\PharmacyBranchTrait;

/**
 * Products the store submitted that the admin has not approved yet, and the review screen for one.
 *
 * Split out of Vendor/ItemController (Phase 3, doc section 26.2). The whole screen only exists when
 * the admin has `product_approval` switched on, which is why index() 404s without it -- the route
 * carries no middleware for that setting.
 */
class ApprovalController extends BaseController
{
    use PharmacyBranchTrait;

    public function __construct(
        protected ItemService $itemService,
        protected TempProductService $tempProductService,
        protected CategoryService $categoryService,
        protected BusinessSettingService $businessSettingService,
    ) {
    }

    public function index(?Request $request): View|RedirectResponse
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyItemController::class, 'requestList');
        }

        abort_if((int) $this->businessSettingService->value('product_approval') !== 1, 404);

        $categoryId = $request?->query('category_id', 'all') ?? 'all';
        $type = $request?->query('type', 'all') ?? 'all';

        return view('vendor-views.product.pending_list', [
            'items' => $this->itemService->getPendingPanelList(
                filters: [
                    'store_id' => StoreContext::id(),
                    'category_id' => $categoryId,
                    'sub_category_id' => $request?->query('sub_category_id', 'all') ?? 'all',
                    'type' => $type,
                    'name' => $request?->input('search'),
                ],
                paginate: ['per_page' => (int) config('default_pagination'), 'page' => (int) ($request?->query('page') ?: 1)],
            ),
            'category' => is_numeric($categoryId)
                ? ($this->categoryService->findBasicById($categoryId) ?? abort(404))
                : null,
            'sub_categories' => $categoryId != 'all'
                ? $this->categoryService->findChildrenBasic($categoryId)
                : [],
            'type' => $type,
        ]);
    }

    /** The submission as the admin will see it, with every locale and the taxonomies spelled out. */
    public function requestedView(string $id): View
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyItemController::class, 'view');
        }

        $product = $this->tempProductService->findForPanelDetail($id) ?? abort(404);

        $language = $this->businessSettingService->value('language', false) ?? null;

        return view('vendor-views.product.requested_product_view', [
            'product' => $product,
            'product_nutritions' => $this->names(NutritionService::class, $product->nutrition_ids, 'nutrition'),
            'product_allergies' => $this->names(AllergyService::class, $product->allergy_ids, 'allergy'),
            'generic_name' => app(GenericNameService::class)
                ->getByIds($this->ids($product->generic_ids), ['generic_name'])
                ->first()?->generic_name,
            'tags' => app(TagService::class)->getByIds($this->ids($product->tag_ids), ['tag']),
            'addons' => app(AddonService::class)->getByIds($this->ids($product['add_ons'])),
            'language' => $language,
            // The blade used to decode this itself, twice.
            'languages' => $language ? (array) json_decode($language) : [],
        ]);
    }

    /** The plucked column, which is the shape the review blade prints. */
    private function names(string $service, mixed $json, string $column): mixed
    {
        $ids = $this->ids($json);

        return $ids ? app($service)->getByIds($ids, [$column])->pluck($column) : collect();
    }

    /**
     * The id columns hold JSON, and not always a list — `generic_ids` can be a bare number. A
     * single value is wrapped so every reader can use whereIn.
     *
     * @return array<int, mixed>
     */
    private function ids(mixed $json): array
    {
        $decoded = is_array($json) ? $json : json_decode((string) $json, true);

        return array_values(array_filter((array) $decoded, fn ($id) => $id !== null && $id !== ''));
    }
}
