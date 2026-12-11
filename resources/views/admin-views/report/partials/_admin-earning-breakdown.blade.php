@php
    $is_parcel = !empty($earnings['is_parcel']);
    $items = array_values(array_filter([
        $is_parcel ? null : ['label' => translate('Order commission'), 'icon' => 'tio-briefcase-outlined', 'tone' => 'green', 'key' => 'order_commission'],
        $include_subscription ? ['label' => translate('Subscription packages'), 'icon' => 'tio-crown-outlined', 'tone' => 'violet', 'key' => 'subscription_earning'] : null,
        !empty($include_pro_customer) ? ['label' => translate('Pro customer subscription'), 'icon' => 'tio-user-big-outlined', 'tone' => 'blue', 'key' => 'pro_customer_subscription'] : null,
        ['label' => translate('Delivery fee commission'), 'icon' => 'tio-bike', 'tone' => 'amber', 'key' => 'delivery_fee_comission'],
        ['label' => $earnings['additional_charge_name'], 'icon' => 'tio-add-circle-outlined', 'tone' => 'orange', 'key' => 'additional_charge'],
        empty($earnings['express_charge']) ? null : ['label' => translate('Express delivery charge'), 'icon' => 'tio-flash', 'tone' => 'teal', 'key' => 'express_charge'],
    ]));
    $breakdown = $earnings + ['subscription_earning_percentage' => $earnings['subscription_percentage'] ?? 0];
@endphp

<div class="mdb-statuses mdb-statuses--fluid">
    @foreach ($items as $item)
        @include('admin-views.report.partials._earning-share-tile', ['item' => $item, 'breakdown' => $breakdown])
    @endforeach
</div>
