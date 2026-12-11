@php
    $items = [
        ['label' => translate('Trip commission'), 'icon' => 'tio-briefcase-outlined', 'tone' => 'green', 'key' => 'trip_commission'],
        ['label' => translate('Subscription packages'), 'icon' => 'tio-crown-outlined', 'tone' => 'violet', 'key' => 'subscription_earning'],
        ['label' => \App\CentralLogics\Helpers::additional_charge_label(), 'icon' => 'tio-add-circle-outlined', 'tone' => 'orange', 'key' => 'additional_charge'],
    ];
    $breakdown = $earnings + ['subscription_earning_percentage' => $earnings['subscription_percentage'] ?? 0];
@endphp

<div class="mdb-statuses mdb-statuses--fluid">
    @foreach ($items as $item)
        @include('admin-views.report.partials._earning-share-tile', ['item' => $item, 'breakdown' => $breakdown])
    @endforeach
</div>
