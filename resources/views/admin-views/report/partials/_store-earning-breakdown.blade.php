@php($items = [
    ['label' => translate('Order sales'), 'icon' => 'tio-shopping-cart-outlined', 'tone' => 'teal', 'key' => 'order_sales'],
    ['label' => translate('Tax collected'), 'icon' => 'tio-receipt', 'tone' => 'blue', 'key' => 'tax_collected'],
    ['label' => translate('Packaging charge'), 'icon' => 'tio-inboxes', 'tone' => 'violet', 'key' => 'packaging_fee_collected'],
])

<div class="mdb-statuses mdb-statuses--three">
    @foreach ($items as $item)
        @include('admin-views.report.partials._earning-share-tile', ['item' => $item, 'breakdown' => $summary['breakdown'] ?? []])
    @endforeach
</div>
