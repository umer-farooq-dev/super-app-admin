@php
    $items = array_values(array_filter([
        ['label' => translate('Cashback'), 'icon' => 'tio-restore', 'tone' => 'violet', 'key' => 'cashback'],
        ['label' => translate('Discount on trip'), 'icon' => 'tio-label-outlined', 'tone' => 'red', 'key' => 'discount_on_trip'],
        ['label' => translate('Coupon offers'), 'icon' => 'tio-ticket', 'tone' => 'amber', 'key' => 'coupon_discount'],
        ($expenses['pro_discount'] ?? 0) > 0 ? ['label' => translate('Pro discount'), 'icon' => 'tio-premium-outlined', 'tone' => 'blue', 'key' => 'pro_discount'] : null,
    ]));
@endphp

<div class="mdb-statuses mdb-statuses--fluid">
    @foreach ($items as $item)
        @include('admin-views.report.partials._earning-share-tile', ['item' => $item, 'breakdown' => $expenses])
    @endforeach
</div>
