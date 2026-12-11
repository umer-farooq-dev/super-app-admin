<?php

namespace App\Services\Marketing;

use App\CentralLogics\Helpers;
use App\Models\CashBack;
use App\Services\BaseService;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CashBackService extends BaseService
{
    private const LIST_COLUMNS = [
        'id', 'title', 'cashback_type', 'cashback_amount',
        'min_purchase', 'max_discount', 'start_date', 'end_date',
    ];

    public function getAddData(array $input): array
    {
        $customerId  = ($input['customer_id'] ?? null) ?? ['all'];
        return [
            "title" => ($input['title'] ?? null)[array_search('default', ($input['lang'] ?? null))],
            'customer_id' =>  json_encode($customerId),
            "cashback_type" => ($input['cashback_type'] ?? null),
            "same_user_limit" => ($input['same_user_limit'] ?? null),
            "cashback_amount" => ($input['cashback_amount'] ?? null),
            "min_purchase" => ($input['min_purchase'] ?? null) != null ? ($input['min_purchase'] ?? null) : 0,
            "max_discount" => ($input['max_discount'] ?? null) != null ? ($input['max_discount'] ?? null) : 0,
            "start_date" => ($input['start_date'] ?? null),
            "end_date" => ($input['end_date'] ?? null),
        ];
    }

    public function getUpdateData(array $input): array
    {
        return $this->getAddData($input);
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
            ->orderByDesc('cashback_amount')
            ->paginate($this->pageSize($paginate), self::LIST_COLUMNS, 'page', $this->pageNumber($paginate));
    }

    public function calculateForAmount(mixed $amount, mixed $customerId, ?int $moduleId): array
    {
        return $this->calculateForCustomer($amount, $customerId, $this->resolveCashbackType($moduleId));
    }

    public function calculateForCustomer(mixed $amount, mixed $customerId, mixed $type = null): array
    {
        $data = [
            'calculated_amount' => (float) 0,
            'cashback_amount' => 0,
            'cashback_type' => '',
            'min_purchase' => 0,
            'max_discount' => 0,
            'id' => 0,
        ];

        try {
            $percent_bonus = CashBack::active()->when($type, function ($query) use ($type) {
                $type === 'service' ? $query->service() : $query->rental();
            }, fn ($query) => $query->where('is_rental', 0)->where('is_service', 0))
                ->where('cashback_type', 'percentage')
                ->Running()
                ->where('min_purchase', '<=', $amount)
                ->where(function ($query) use ($customerId) {
                    $query->whereJsonContains('customer_id', [(string) $customerId])->orWhereJsonContains('customer_id', ['all']);
                })
                ->when(is_numeric($customerId), function ($q) use ($customerId) {
                    $q->where('same_user_limit', '>', function ($query) use ($customerId) {
                        $query->select(DB::raw('COUNT(*)'))
                            ->from('cash_back_histories')
                            ->where('user_id', $customerId)
                            ->whereColumn('cash_back_id', 'cash_backs.id');
                    });
                })
                ->orderBy('cashback_amount', 'desc')
                ->first();

            $amount_bonus = CashBack::active()->where('cashback_type', 'amount')->when($type, function ($query) use ($type) {
                $type === 'service' ? $query->service() : $query->rental();
            }, fn ($query) => $query->where('is_rental', 0)->where('is_service', 0))
                ->Running()
                ->where(function ($query) use ($customerId) {
                    $query->whereJsonContains('customer_id', [(string) $customerId])->orWhereJsonContains('customer_id', ['all']);
                })
                ->where('min_purchase', '<=', $amount)
                ->when(is_numeric($customerId), function ($q) use ($customerId) {
                    $q->where('same_user_limit', '>', function ($query) use ($customerId) {
                        $query->select(DB::raw('COUNT(*)'))
                            ->from('cash_back_histories')
                            ->where('user_id', $customerId)
                            ->whereColumn('cash_back_id', 'cash_backs.id');
                    });
                })
                ->orderBy('cashback_amount', 'desc')->first();

            if ($percent_bonus && ($amount >= $percent_bonus->min_purchase)) {
                $p_bonus = ($amount * $percent_bonus->cashback_amount) / 100;
                $p_bonus = $p_bonus > $percent_bonus->max_discount ? $percent_bonus->max_discount : $p_bonus;
                $p_bonus = round($p_bonus, config('round_up_to_digit'));
            } else {
                $p_bonus = 0;
            }

            if ($amount_bonus && ($amount >= $amount_bonus->min_purchase)) {
                $a_bonus = $amount_bonus ? $amount_bonus->cashback_amount : 0;
                $a_bonus = round($a_bonus, config('round_up_to_digit'));
            } else {
                $a_bonus = 0;
            }

            $cashback_amount = max([$p_bonus, $a_bonus]);

            if ($p_bonus == $cashback_amount) {
                $data = [
                    'calculated_amount' => (float) $cashback_amount,
                    'cashback_amount' => $percent_bonus?->cashback_amount ?? 0,
                    'cashback_type' => $percent_bonus?->cashback_type ?? '',
                    'min_purchase' => $percent_bonus?->min_purchase ?? 0,
                    'max_discount' => $percent_bonus?->max_discount ?? 0,
                    'id' => $percent_bonus?->id,
                ];

            } elseif ($a_bonus == $cashback_amount) {
                $data = [
                    'calculated_amount' => (float) $cashback_amount,
                    'cashback_amount' => $amount_bonus?->cashback_amount ?? 0,
                    'cashback_type' => $amount_bonus?->cashback_type ?? '',
                    'min_purchase' => $amount_bonus?->min_purchase ?? 0,
                    'max_discount' => $amount_bonus?->max_discount ?? 0,
                    'id' => $amount_bonus?->id,
                ];
            }

            return $data;
        } catch (\Exception) {
            return $data;
        }

    }

    private function resolveCashbackType(?int $moduleId): int|string|null
    {
        return match (Helpers::moduleTypeById($moduleId)) {
            'rental' => 1,
            'service' => 'service',
            default => null,
        };
    }

    private function buildQuery(array $filters): Builder
    {
        $customerId = $filters['customer_id'] ?? 'all';
        $moduleType = Helpers::moduleTypeById($filters['module_id'] ?? null);

        return CashBack::translateOnly(['title'])
            ->active()
            ->when($moduleType === 'rental', fn ($query) => $query->rental())
            ->when($moduleType === 'service', fn ($query) => $query->service())
            ->running()
            ->where(function ($query) use ($customerId) {
                $query->whereJsonContains('customer_id', [(string) $customerId])
                    ->orWhereJsonContains('customer_id', ['all']);
            })
            ->when(is_numeric($customerId), fn ($query) => $query->where(
                'same_user_limit',
                '>',
                fn ($sub) => $sub->selectRaw('COUNT(*)')
                    ->from('cash_back_histories')
                    ->where('user_id', $customerId)
                    ->whereColumn('cash_back_id', 'cash_backs.id')
            ));
    }

    // ================================================================= the module admin panels
    //
    // The Rental and Service admin cashback screens (doc section 88). `cash_backs` is one table
    // the core modules, Rental and Service share, told apart by `is_rental` / `is_service`, and the
    // model carries a scope for each -- so these are one screen in two module skins rather than
    // twins, and `$scope` is all that separates most of it.
    //
    // Everything here is **the panel**: `getAddData()` above builds the same columns a third way
    // for the core screen and differs on two null cases (an absent customer list, and an empty
    // string for the two optional amounts). Converging the three is in doc section 14.

    public const PANEL_RENTAL = 'rental';

    public const PANEL_SERVICE = 'service';

    /** Everything the list screen prints. `$extraCustomerIds` is the Service screen's `old()`. */
    public function panelScreen(string $scope, Request $request, array $extraCustomerIds = []): array
    {
        return [
            'cashBacks' => $this->panelQuery($scope, $request['search'])->paginate(config('default_pagination')),
            'language' => getWebConfig('language'),
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
            'users' => Helpers::customers_by_ids(array_merge($extraCustomerIds, [$request['customer']])),
        ];
    }

    /** Everything the edit screen prints, for a row that belongs to this module. */
    public function panelEditScreen(string $scope, mixed $id): array
    {
        $cashback = $this->panelFindOrFail($scope, $id);

        return [
            'cashback' => $cashback,
            'language' => getWebConfig('language') ?? [],
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
            'users' => Helpers::customers_by_ids(json_decode($cashback->customer_id)),
        ];
    }

    /**
     * The search box: every word matched against the title, any one hitting being enough.
     *
     * Newest first -- **not** `getList()`'s `cashback_amount` order, which is the storefront's.
     */
    private function panelQuery(string $scope, mixed $search)
    {
        $words = explode(' ', (string) $search);

        return $this->panelScoped($scope)
            ->when($search, fn ($query) => $query->where(function ($q) use ($words) {
                foreach ($words as $word) {
                    $q->orWhere('title', 'like', "%{$word}%");
                }
            }))
            ->latest();
    }

    /** The module's rows, and only those. */
    private function panelScoped(string $scope)
    {
        return $scope === self::PANEL_SERVICE ? CashBack::service() : CashBack::rental();
    }

    /** One row of this module's; a 404 when the id is not theirs, as the edit and update do. */
    public function panelFindOrFail(string $scope, mixed $id): CashBack
    {
        return $this->panelScoped($scope)->findOrFail($id);
    }

    /**
     * One row of this module's, or null -- for the two routes that answer a toast rather than a
     * 404 when the id is not theirs.
     */
    public function panelFind(string $scope, mixed $id): ?CashBack
    {
        return $this->panelScoped($scope)->find($id);
    }

    /**
     * The rules both screens post against.
     *
     * `title.0` is the default locale's title, which is what goes into `cash_backs.title`
     * (`varchar(255) NOT NULL`). It carries both the `required` and the length limit because
     * neither screen had either: a blank default title was stored, and reading it back threw a
     * TypeError out of the model's `string` accessor -- a 500 on every screen that printed it
     * (defect D-44). `title` itself stays `required`, which is the array being present.
     *
     * @return array{0: array, 1: array}
     */
    public function panelRules(): array
    {
        $flatCap = request('cashback_type') === 'amount' && (float) request('min_purchase') > 0 ? '|lte:min_purchase' : '';

        return [[
            'title' => 'required',
            'title.0' => 'required|max:255',
            'cashback_type' => 'required|in:percentage,amount',
            'same_user_limit' => 'required|integer|min:1',
            'cashback_amount' => 'required|numeric|gt:0'.$flatCap,
            'min_purchase' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after:start_date',
        ], [
            'cashback_amount.lte' => translate('Cashback amount cannot be greater than the minimum purchase amount'),
        ]];
    }

    /** A percentage cashback over 100% is refused by both screens, with a toast rather than a rule. */
    public function panelExceedsPercentage(Request $request): bool
    {
        return $request->cashback_type == 'percentage' && $request->cashback_amount > 100;
    }

    /**
     * The columns both screens write.
     *
     * `$customerId` is passed in rather than read here because the two screens disagree about what
     * an **absent** customer list means: the rental screen stores `json_encode(null)`, the service
     * screen `["all"]`. Preserved on both sides (doc section 88).
     */
    public function panelColumns(string $scope, Request $request, mixed $customerId): array
    {
        $flag = $scope === self::PANEL_SERVICE ? 'is_service' : 'is_rental';

        return [
            'title' => $request->title[$this->panelDefaultIndex($request)],
            'customer_id' => json_encode($customerId),
            'cashback_type' => $request->cashback_type,
            'same_user_limit' => $request->same_user_limit,
            'cashback_amount' => $request->cashback_amount,
            'min_purchase' => $request->min_purchase ?? 0,
            'max_discount' => $request->max_discount ?? 0,
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
            $flag => true,
        ];
    }

    /**
     * Where `default` sits in the posted `lang[]`.
     *
     * A post with no `lang[]` reached `array_search('default', null)` and was a 500 on all four
     * write routes (the D-38 family); it now reads the first title, which is what a `lang[]`
     * carrying no `default` already did.
     */
    private function panelDefaultIndex(Request $request): int
    {
        $index = array_search('default', is_array($request->lang) ? $request->lang : ['default']);

        return $index === false ? 0 : (int) $index;
    }

    /**
     * Write the row and its title translations. Passing no cashback creates one.
     *
     * The caller keeps the try/catch: both screens answer a toast and `back()` on failure, and the
     * message differs between create and update.
     */
    public function panelSave(?CashBack $cashback, array $columns, Request $request): CashBack
    {
        if ($cashback === null) {
            $cashback = CashBack::create($columns);
        } else {
            $cashback->update($columns);
        }

        Helpers::add_or_update_translations(
            request: $request,
            key_data: 'title',
            name_field: 'title',
            model_name: 'CashBack',
            data_id: $cashback->id,
            data_value: $cashback->title
        );

        return $cashback;
    }

    public function panelToggleStatus(CashBack $cashback): void
    {
        $cashback->update(['status' => ! $cashback->status]);
    }

    public function panelDelete(CashBack $cashback): void
    {
        $cashback->translations()->delete();
        $cashback->delete();
    }
}
