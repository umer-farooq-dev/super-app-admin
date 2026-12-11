<?php

namespace App\Services\Payment;

use App\CentralLogics\Helpers;
use App\Models\ProCustomerSubscription;
use App\Models\ProCustomerSubscriptionPlan;
use App\Models\ProCustomerTransaction;
use App\Services\BaseService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ProCustomerSubscriptionPlanService extends BaseService
{
    private const FREE_TRIAL = 'free_trial';

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return ProCustomerSubscriptionPlan::where('status', 1)
            ->when($filters['exclude_free_trial'] ?? false, fn ($query) => $query->where('plan_type', '!=', self::FREE_TRIAL))
            ->orderBy('duration')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function findActive(mixed $id): ?ProCustomerSubscriptionPlan
    {
        return ProCustomerSubscriptionPlan::where('id', $id)->where('status', 1)->first();
    }

    public function findUntranslatedName(mixed $planId): mixed
    {
        return ProCustomerSubscriptionPlan::withoutGlobalScope('translate')
            ->with('translations')
            ->where('id', $planId)
            ->value('plan_name');
    }


    // ================================================================= the admin panel
    //
    // The price-setup screen (doc section 72).

    /**
     * The plan cards, newest first, nine to a page.
     *
     * **Not** `getList()`: that one shows the storefront only active plans, oldest duration first,
     * and can hide the free trial. The admin screen lists every plan including the switched-off
     * ones, because switching one back on is done from here.
     */
    public function adminList(): LengthAwarePaginator
    {
        return ProCustomerSubscriptionPlan::select(['id', 'plan_name', 'plan_type', 'price', 'duration', 'status'])
            ->orderBy('id', 'desc')
            ->paginate(9);
    }

    /**
     * Plan id => name, for every filter dropdown on the subscriber and transaction screens.
     */
    public function adminOptions()
    {
        return ProCustomerSubscriptionPlan::orderBy('id')->get(['id', 'plan_name']);
    }

    /**
     * The same options, plus a row for each plan that statistics still refer to but that has since
     * been deleted -- otherwise a filter chip points at a plan the dropdown cannot show.
     *
     * The name comes from whichever subscription or transaction still carries it; those tables keep
     * `plan_name` precisely so a deleted plan is still readable.
     */
    public function adminOptionsWithDeleted(array $statPlanIds)
    {
        $plans = $this->adminOptions();
        $orphanIds = array_values(array_diff($statPlanIds, $plans->pluck('id')->all()));

        $orphans = collect($orphanIds)->map(function ($planId) {
            $name = ProCustomerSubscription::where('plan_id', $planId)->value('plan_name')
                ?? ProCustomerTransaction::where('plan_id', $planId)->value('plan_name')
                ?? translate('messages.deleted_plan');

            return (object) [
                'id' => $planId,
                'plan_name' => $name.' ('.translate('messages.deleted').')',
            ];
        });

        return $plans->concat($orphans)->values();
    }

    public function adminFindOrFail(mixed $id): ProCustomerSubscriptionPlan
    {
        return ProCustomerSubscriptionPlan::findOrFail($id);
    }

    /**
     * The untranslated row plus its translation rows -- the edit modal fills one input per locale.
     */
    public function adminFindForEdit(mixed $id): ProCustomerSubscriptionPlan
    {
        return ProCustomerSubscriptionPlan::withoutGlobalScope('translate')
            ->with('translations')
            ->findOrFail($id);
    }

    /**
     * The rules and messages both write paths share -- identical in the original.
     *
     * @return array{0: array, 1: array}
     */
    public function adminRules(): array
    {
        return [[
            'plan_name' => 'array',
            'plan_name.*' => 'nullable|string|max:70',
            'plan_name.0' => 'required|string|max:70',
            'plan_type' => 'required|in:free_trial,paid',
            'price' => 'required|numeric|min:0',
            'duration' => 'required|integer|min:1|max:3650',
        ], [
            'plan_name.0.required' => translate('messages.Default plan name is required'),
            'plan_name.0.max' => translate('messages.Plan name is too long.').' '.translate('messages.Character limit').': 70',
            'plan_name.*.max' => translate('messages.Plan name is too long.').' '.translate('messages.Character limit').': 70',
            'duration.max' => translate('messages.Maximum duration').': '.\Carbon\CarbonInterval::years(10)->forHumans(),
        ]];
    }

    public function adminCreate(Request $request): void
    {
        $plan = new ProCustomerSubscriptionPlan;
        $plan->status = 1;
        $this->adminFill($plan, $request);
    }

    public function adminUpdate(mixed $id, Request $request): void
    {
        $this->adminFill(ProCustomerSubscriptionPlan::findOrFail($id), $request);
    }

    /**
     * A free trial is always free, whatever price was posted.
     *
     * The default locale's name is the one stored on the row; the rest become translation rows.
     */
    private function adminFill(ProCustomerSubscriptionPlan $plan, Request $request): void
    {
        $defaultIndex = array_search('default', $request->lang ?? ['default']);

        $plan->plan_name = $request->plan_name[$defaultIndex] ?? $request->plan_name[0];
        $plan->plan_type = $request->plan_type;
        $plan->price = $request->plan_type === self::FREE_TRIAL ? 0 : $request->price;
        $plan->duration = $request->duration;
        $plan->save();

        if ($request->has('lang')) {
            Helpers::add_or_update_translations(
                request: $request,
                key_data: 'plan_name',
                name_field: 'plan_name',
                model_name: 'ProCustomerSubscriptionPlan',
                data_id: $plan->id,
                data_value: $plan->plan_name
            );
        }
    }

    public function adminSetStatus(mixed $id, mixed $status): void
    {
        $plan = ProCustomerSubscriptionPlan::findOrFail($id);
        $plan->status = (int) $status;
        $plan->save();
    }

    /**
     * Deleting a plan leaves its subscriptions and transactions in place -- they keep their own
     * `plan_name` copy, which is what `adminOptionsWithDeleted()` reads.
     */
    public function adminDelete(mixed $id): void
    {
        $plan = ProCustomerSubscriptionPlan::findOrFail($id);
        $plan->translations()->delete();
        $plan->delete();
    }

    /**
     * The plans the admin may put this customer on.
     *
     * A customer who has already had a free trial is not offered another one -- except the one they
     * are on right now, which has to stay in the list or the current plan vanishes from the form.
     */
    public function adminAvailableFor(bool $hasUsedFreeTrial, mixed $activeFreeTrialPlanId)
    {
        return ProCustomerSubscriptionPlan::where('status', 1)
            ->when($hasUsedFreeTrial, function ($query) use ($activeFreeTrialPlanId) {
                $query->where(function ($q) use ($activeFreeTrialPlanId) {
                    $q->where('plan_type', '!=', self::FREE_TRIAL);
                    if ($activeFreeTrialPlanId) {
                        $q->orWhere('id', $activeFreeTrialPlanId);
                    }
                });
            })
            ->orderBy('duration')
            ->get();
    }
}
