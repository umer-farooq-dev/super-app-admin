<?php

namespace App\Http\Requests\Common\Item;

use App\Http\Requests\BaseRequest;
use App\Models\Order;
use Illuminate\Validation\Rule;

class ReviewStoreRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'item_id' => [Rule::requiredIf(! $this->isStoreReview()), 'nullable', 'exists:items,id'],
            'order_id' => [
                'required',
                Rule::exists('orders', 'id')
                    ->where('user_id', $this->user()?->id)
                    ->whereIn('order_status', ['delivered', ...Order::REPEAT_REFUND_STATUSES])
                    ->where(fn ($query) => $query->whereNull('repeat_type')->orWhereNotNull('parent_order_id')),
            ],
            'rating' => 'required|numeric|min:1|max:5',
        ];
    }

    public function messages(): array
    {
        return [
            'order_id.exists' => translate('messages.You can only review your own delivered orders'),
            'item_id.exists' => translate('No data found'),
        ];
    }

    public function payload(): array
    {
        return [
            'item_id' => $this->isStoreReview() ? null : $this->input('item_id'),
            'order_id' => $this->input('order_id'),
            'rating' => $this->input('rating'),
            'comment' => $this->input('comment'),
            'attachment' => array_values(array_filter((array) $this->file('attachment'))),
        ];
    }

    private function isStoreReview(): bool
    {
        return Order::withoutGlobalScopes()->whereKey($this->input('order_id'))->whereHas('module', fn ($module) => $module->where('module_type', 'pharmacy'))->exists();
    }
}
