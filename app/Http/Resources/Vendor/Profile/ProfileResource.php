<?php

namespace App\Http\Resources\Vendor\Profile;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class ProfileResource extends BaseResource
{
    private const DROPPED = ['orders', 'rating', 'todaysorders', 'this_week_orders', 'this_month_orders', 'wallet', 'storage'];

    private const STORE_DROPPED = ['storage', 'translations','store_sub','store_sub_update_application'];

    public function __construct(mixed $resource, private readonly array $extras = [])
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $vendor = $this->resource;
        $wallet = $vendor->wallet;
        $walletData = WalletResource::payload($wallet);

        $data = $vendor->attributesToArray();
        $appends = [];

        foreach ($vendor->getAppends() as $append) {
            $appends[$append] = $data[$append] ?? null;
            unset($data[$append]);
        }

        $appends['image_full_url'] = $vendor->image_full_url;

        foreach ($this->extras['stats'] ?? [] as $key => $value) {
            $data[$key] = $value;
        }

        $data['member_since_days'] = (int) $vendor->created_at->diffInDays();
        // Legacy top-level wallet keys, kept so the app in the field keeps working; `wallet` below is the same figures.
        $data['cash_in_hands'] = $walletData['cash_in_hands'];
        $data['balance'] = $walletData['balance'];

        // The store's own total when the stats carry one; the vendor wallet's only otherwise.
        $data['total_earning'] ??= $walletData['total_earning'];

        $data['Payable_Balance'] = $walletData['payable_balance'];
        $data['withdraw_able_balance'] = $walletData['withdraw_able_balance'];
        $data['adjust_able'] = $walletData['adjust_able'];
        $data['show_pay_now_button'] = $walletData['show_pay_now_button'];
        $data['pending_withdraw'] = $walletData['pending_withdraw'];
        $data['total_withdrawn'] = $walletData['total_withdrawn'];
        $data['dynamic_balance'] = $walletData['dynamic_balance'];
        $data['dynamic_balance_type'] = $walletData['dynamic_balance_type'];
        $data['over_flow_warning'] = $walletData['over_flow_warning'];
        $data['over_flow_block_warning'] = $walletData['over_flow_block_warning'];

        $data['stores'] = $this->storePayload();
        $data['translations'] = $this->extras['translations'] ?? null;

        $data['employee_role'] = $this->extras['employee_role'] ?? null;

        if (array_key_exists('roles', $this->extras)) {
            $data['roles'] = $this->extras['roles'];
            $data['employee_info'] = $this->extras['employee_info'];
        }

        $data['subscription_transactions'] = (bool) ($this->extras['has_subscription_transactions'] ?? false);

        if ($this->extras['subscription'] ?? null) {
            $data['subscription'] = $this->extras['subscription'];
            $data['subscription_other_data'] = $this->extras['subscription_other_data'];
        }

        $data['out_of_stock_count'] = (int) ($this->extras['out_of_stock_count'] ?? 0);

        foreach ($appends as $key => $value) {
            $data[$key] = $value;
        }

        foreach (self::DROPPED as $relation) {
            unset($data[$relation]);
        }

        $data['wallet'] = $walletData;

        return $data + array_diff_key($vendor->relationsToArray(), array_flip(self::DROPPED));
    }

    private function storePayload(): ?array
    {
        $store = $this->extras['store'] ?? null;

        if (! $store) {
            return null;
        }

        return array_diff_key($store, array_flip(self::STORE_DROPPED));
    }
}
