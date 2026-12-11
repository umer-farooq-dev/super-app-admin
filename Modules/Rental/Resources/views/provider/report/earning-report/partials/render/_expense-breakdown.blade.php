@php($items = [
    ['label' => translate('Trip commission'), 'icon' => 'tio-briefcase-outlined', 'tone' => 'violet', 'key' => 'trip_commission'],
    ['label' => translate('Subscription amount'), 'icon' => 'tio-crown-outlined', 'tone' => 'blue', 'key' => 'subscription_amount'],
    ['label' => translate('Discount on trip'), 'icon' => 'tio-label-outlined', 'tone' => 'red', 'key' => 'discount_on_trip'],
    ['label' => translate('Coupon discount'), 'icon' => 'tio-ticket', 'tone' => 'amber', 'key' => 'coupon_discount'],
])

<div class="mdb-statuses">
    @foreach ($items as $item)
        @include('admin-views.report.partials._earning-share-tile', ['item' => $item, 'breakdown' => $expenses ?? []])
    @endforeach
</div>
