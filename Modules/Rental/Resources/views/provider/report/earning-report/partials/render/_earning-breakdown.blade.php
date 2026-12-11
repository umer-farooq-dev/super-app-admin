@php($items = [
    ['label' => translate('Trip earning'), 'icon' => 'tio-car', 'tone' => 'teal', 'key' => 'trip_store_earning'],
    ['label' => translate('Fuel & toll (pass-through)'), 'icon' => 'tio-gas-station', 'tone' => 'amber', 'key' => 'pass_through_amount'],
    ['label' => translate('Tax amount'), 'icon' => 'tio-receipt', 'tone' => 'blue', 'key' => 'tax_amount'],
])

<div class="mdb-statuses mdb-statuses--fluid">
    @foreach ($items as $item)
        @include('admin-views.report.partials._earning-share-tile', ['item' => $item, 'breakdown' => $breakdown ?? []])
    @endforeach
</div>
