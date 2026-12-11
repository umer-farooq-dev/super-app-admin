<?php

namespace App\Http\Controllers\Vendor\Item;

use App\Support\Vendor\StoreContext;
use App\Exports\ReviewsExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Item\ReviewExportRequest;
use App\Http\Requests\Panel\Vendor\Item\ReviewReplyRequest;
use App\Services\Item\ReviewService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\System\DateTimeFormatService;

/**
 * The store's item reviews, and the vendor's replies to them.
 *
 * Backed by `Item\ReviewService`, which already served the vendor API — the screen, its export
 * and `Api/V1/Vendor/Item/ItemReviewController` now share one query builder and one write path.
 *
 * Store context resolves here and travels on as a scalar, which is what
 * `Vendor\StoreCategoryController` already does — a service must not read auth (architecture
 * rule 1).
 *
 * `index()` keeps `?Request` because `App\Contracts\ControllerInterface` fixes that signature and
 * PHP forbids narrowing a parameter type; see the refactor doc §5 D1.
 */
class ReviewController extends BaseController
{
    public function __construct(
        protected ReviewService $reviewService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $reviews = $this->reviewService->getVendorList(
            filters: $this->listFilters($request?->input('search')),
            paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        );

        return view('vendor-views.review.index', [
            'reviews' => $reviews,
            'display' => $this->displayRows($reviews),
        ]);
    }

    public function reviewsExport(ReviewExportRequest $request): BinaryFileResponse
    {
        $search = $request->filters()['search'];

        $export = new ReviewsExport([
            'data' => $this->reviewService->getVendorExportRows($this->listFilters($search)),
            'search' => $search,
            'is_pharmacy' => StoreContext::store()?->module_type === 'pharmacy',
        ]);

        return Excel::download($export, 'ReviewsExport.'.($request->isCsv() ? 'csv' : 'xlsx'));
    }

    public function updateReply(ReviewReplyRequest $request, mixed $id): RedirectResponse
    {
        $review = $this->reviewService->updateReply(
            $request->payload($id),
            StoreContext::id(),
        );

        if (! $review) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        Toastr::success(translate('messages.Review reply updated'));

        return to_route('vendor.reviews');
    }

    /**
     * Everything the template would otherwise work out for itself, keyed by review id.
     *
     * D11: a panel template makes no class call at all, so the dates, the truncations and the
     * attachment count are finished here and the Blade only prints them (rule 7). `Str::limit`
     * is left on its defaults where the template used them — 100 characters, "..." suffix.
     */
    private function displayRows(iterable $reviews): array
    {
        $rows = [];

        foreach ($reviews as $review) {
            $rows[$review->id] = [
                'attachment_count' => $this->reviewService->attachmentCount($review),
                'item_name' => $review->item ? Str::limit($review->item['name'], 30) : null,
                'customer_name' => $review->customer
                    ? Str::limit($review->customer['f_name'].' '.$review->customer['l_name'])
                    : null,
                'customer_phone' => $review->customer ? Str::limit($review->customer->phone) : null,
                'created_date' => app(DateTimeFormatService::class)->date($review->created_at),
                'created_time' => app(DateTimeFormatService::class)->time($review->created_at),
                'replied_date' => $review->replied_at ? app(DateTimeFormatService::class)->date($review->replied_at) : '',
            ];
        }

        return $rows;
    }

    private function listFilters(?string $search): array
    {
        return [
            'store_id' => StoreContext::id(),
            'search' => $search,
            'is_pharmacy' => StoreContext::store()?->module_type === 'pharmacy',
        ];
    }
}
