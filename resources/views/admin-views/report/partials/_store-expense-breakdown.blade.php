@php($items = [
    ['label' => translate('Commission paid'), 'icon' => 'tio-briefcase-outlined', 'tone' => 'violet', 'key' => 'admin_commission'],
    ['label' => translate('Subscription fee'), 'icon' => 'tio-crown-outlined', 'tone' => 'blue', 'key' => 'subscription_fee'],
    ['label' => translate('Discount on item'), 'icon' => 'tio-label-outlined', 'tone' => 'red', 'key' => 'discount_on_item'],
    ['label' => translate('Coupon contribution'), 'icon' => 'tio-ticket', 'tone' => 'amber', 'key' => 'coupon_contribution'],
    ['label' => translate('Free delivery'), 'icon' => 'tio-bike', 'tone' => 'green', 'key' => 'free_delivery'],
    ['label' => translate('BOGO discount'), 'icon' => 'tio-gift', 'tone' => 'orange', 'key' => 'bogo_discount'],
    ['label' => translate('Happy hour discount'), 'icon' => 'tio-time', 'tone' => 'teal', 'key' => 'happy_hour_discount'],
    ['label' => translate('Bundle discount'), 'icon' => 'tio-layers-outlined', 'tone' => 'slate', 'key' => 'bundle_discount'],
])

<div class="mdb-statuses">
    @foreach ($items as $item)
        @include('admin-views.report.partials._earning-share-tile', ['item' => $item, 'breakdown' => $summary['breakdown'] ?? []])
    @endforeach
</div>
