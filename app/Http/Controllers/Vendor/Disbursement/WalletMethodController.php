<?php

namespace App\Http\Controllers\Vendor\Disbursement;

use App\Services\System\DateTimeFormatService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Disbursement\WalletMethodStoreRequest;
use App\Services\Payment\DisbursementWithdrawalMethodService;
use App\Services\Payment\WithdrawalMethodService;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * The vendor's disbursement (withdrawal) methods — one set for all their stores, as payouts are
 * the vendor's (multi-store plan, decision #17).
 *
 * Every operation already existed on `DisbursementWithdrawalMethodService`, which the
 * delivery-man side and the vendor API also use — the service keys off whichever owner column it
 * is given (`vendor_id` here), so nothing needed adding for the panel. That also replaced a raw
 * `DB::table('disbursement_withdrawal_methods')->insert()`.
 *
 * `index()` keeps `?Request` because `App\Contracts\ControllerInterface` fixes that signature;
 * see the refactor doc §5 D1.
 */
class WalletMethodController extends BaseController
{
    public function __construct(
        protected DisbursementWithdrawalMethodService $disbursementMethodService,
        protected WithdrawalMethodService $withdrawalMethodService,
        protected DateTimeFormatService $dateTimeFormatService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $vendorWithdrawalMethods = $this->disbursementMethodService->getList(
            filters: $this->ownerFilters($request?->input('search')),
            paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        );

        return view('vendor-views.wallet-method.index', [
            'withdrawal_methods' => $this->withdrawalMethodService->getActiveAll(),
            'vendor_withdrawal_methods' => $vendorWithdrawalMethods,
            'display' => $this->methodDisplay($vendorWithdrawalMethods),
            'wmLang' => [
                'hint' => translate('Choose a method above and the details it needs will appear here.'),
                'loading' => translate('Loading method details'),
                'failed' => translate('Could not load the details for this method. Please try again.'),
                'optional' => translate('Optional'),
                'details' => translate('Account details'),
            ],
        ]);
    }

    public function store(WalletMethodStoreRequest $request): RedirectResponse
    {
        $method = $this->disbursementMethodService->create($request->payload(StoreContext::vendorId()));

        if (! $method) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        Toastr::success(translate('Disbursement method stored.'));

        return back();
    }

    public function default(mixed $id, mixed $default): RedirectResponse
    {
        $method = $this->disbursementMethodService->makeDefault($id, $this->ownerFilters(), $default);

        if (! $method) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        Toastr::success(translate('messages.Default method updated'));

        return back();
    }

    public function destroy(mixed $id): RedirectResponse
    {
        if (! $this->disbursementMethodService->delete($id, $this->ownerFilters())) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    private function methodDisplay(iterable $methods): array
    {
        $rows = [];

        foreach ($methods as $method) {
            $fields = json_decode($method->method_fields ?? '', true);

            $rows[$method->id] = [
                'lines' => collect(is_array($fields) ? $fields : [])
                    ->filter(fn ($value) => is_scalar($value) && (string) $value !== '')
                    ->map(fn ($value, $key) => [
                        'label' => ucwords(str_replace(['_', '-'], ' ', (string) $key)),
                        'value' => (string) $value,
                    ])
                    ->values()
                    ->all(),
                'created_date' => $this->dateTimeFormatService->date($method->created_at),
                'created_at_full' => $this->dateTimeFormatService->dateTime($method->created_at),
                'created_ago' => Carbon::parse($method->created_at)->diffForHumans(),
            ];
        }

        return $rows;
    }

    /** Every query on this screen is scoped to the signed-in vendor. */
    private function ownerFilters(?string $search = null): array
    {
        return [
            'vendor_id' => StoreContext::vendorId(),
            'search' => $search,
        ];
    }
}
