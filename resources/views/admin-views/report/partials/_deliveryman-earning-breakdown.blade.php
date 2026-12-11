@php
    $items = [
        ['label' => translate('Total delivery charge'), 'icon' => 'tio-bike', 'tone' => 'violet', 'key' => 'delivery_charge'],
        ['label' => translate('Total tips'), 'icon' => 'tio-gift', 'tone' => 'green', 'key' => 'dm_tips'],
    ];
@endphp

<div class="mdb-statuses mdb-statuses--fluid">
    @foreach ($items as $item)
        @include('admin-views.report.partials._earning-share-tile', ['item' => $item, 'breakdown' => $summary['breakdown'] ?? []])
    @endforeach
</div>
