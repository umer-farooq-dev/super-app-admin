@php
    $is_parcel = in_array('parcel', $expenses['order_types']);
    $items = array_values(array_filter([
        $is_parcel ? null : ['label' => translate('Free delivery costs'), 'icon' => 'tio-bike', 'tone' => 'red', 'key' => 'free_delivery'],
        $is_parcel ? null : ['label' => translate('Coupon offers'), 'icon' => 'tio-ticket', 'tone' => 'amber', 'key' => 'coupon_discount'],
        $include_subscription ? ['label' => translate('Discount on item'), 'icon' => 'tio-label-outlined', 'tone' => 'orange', 'key' => 'discount_on_item'] : null,
        $include_subscription ? ['label' => translate('Bundle offers'), 'icon' => 'tio-layers-outlined', 'tone' => 'slate', 'key' => 'bundle_discount'] : null,
        $include_subscription ? ['label' => translate('Pro customer discount'), 'icon' => 'tio-premium-outlined', 'tone' => 'blue', 'key' => 'pro_discount_on_product'] : null,
        $include_subscription ? ['label' => translate('Add fund bonus'), 'icon' => 'tio-wallet-outlined', 'tone' => 'green', 'key' => 'add_fund_bonus'] : null,
        ['label' => translate('Cashback'), 'icon' => 'tio-restore', 'tone' => 'violet', 'key' => 'cashback'],
        !$is_parcel && ($expenses['slightly_delay'] ?? 0) > 0 ? ['label' => translate('Slightly delay delivery charge'), 'icon' => 'tio-time', 'tone' => 'red', 'key' => 'slightly_delay'] : null,
        !$is_parcel && ($expenses['other'] ?? 0) > 0 ? ['label' => translate('Other'), 'hint' => translate('Includes user referral discounts.'), 'icon' => 'tio-more-horizontal', 'tone' => 'teal', 'key' => 'other'] : null,
    ]));
@endphp

<div class="mdb-statuses mdb-statuses--fluid">
    @foreach ($items as $item)
        @include('admin-views.report.partials._earning-share-tile', ['item' => $item, 'breakdown' => $expenses])
    @endforeach
</div>
