@php($is_food = $store_data?->module?->module_type == 'food')
@php($kpis = [
    ['label' => translate('confirmed'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'teal', 'count' => $data['confirmed'], 'status' => 'confirmed'],
    ['label' => $is_food ? translate('Cooking') : translate('Processing'), 'icon' => $is_food ? 'tio-restaurant' : 'tio-shopping-basket-outlined', 'tone' => 'amber', 'count' => $data['cooking'], 'status' => 'cooking'],
    ['label' => translate('Ready for delivery'), 'icon' => 'tio-shopping-cart', 'tone' => 'green', 'count' => $data['ready_for_delivery'], 'status' => 'ready_for_delivery'],
    ['label' => translate('Item on the way'), 'icon' => 'tio-bike', 'tone' => 'violet', 'count' => $data['item_on_the_way'], 'status' => 'item_on_the_way'],
])
@php($statuses = [
    ['label' => translate('Delivered'), 'icon' => 'tio-done', 'tone' => 'green', 'count' => $data['delivered'], 'status' => 'delivered'],
    ['label' => translate('Refunded'), 'icon' => 'tio-restore', 'tone' => 'orange', 'count' => $data['refunded'], 'status' => 'refunded'],
    ['label' => translate('Scheduled'), 'icon' => 'tio-time', 'tone' => 'blue', 'count' => $data['scheduled'], 'status' => 'scheduled'],
    ['label' => translate('All'), 'icon' => 'tio-receipt-outlined', 'tone' => 'slate', 'count' => $data['all'], 'status' => 'all'],
])
@php($order_total = max((int) $data['all'], 1))

<div class="mdb-kpis">
    @foreach($kpis as $kpi)
        <a class="mdb-kpi mdb-tone--{{ $kpi['tone'] }}" href="{{ route('vendor.order.list', [$kpi['status']]) }}">
            <span class="mdb-kpi__top">
                <span class="mdb-kpi__icon"><i class="{{ $kpi['icon'] }}"></i></span>
                <i class="tio-arrow-forward mdb-kpi__go"></i>
            </span>
            <span class="mdb-kpi__label">{{ $kpi['label'] }}</span>
            <span class="mdb-kpi__value">{{ number_format($kpi['count']) }}</span>
        </a>
    @endforeach
</div>

<div class="mdb-status-group">
    <div class="mdb-status-group__label">{{ translate('Order status') }}</div>
    <div class="mdb-statuses">
        @foreach($statuses as $status)
            @php($share = $status['status'] == 'all' ? 100 : min(100, round($status['count'] / $order_total * 100)))
            <a class="mdb-status mdb-tone--{{ $status['tone'] }}" href="{{ route('vendor.order.list', [$status['status']]) }}">
                <span class="mdb-status__row">
                    <span class="mdb-status__icon"><i class="{{ $status['icon'] }}"></i></span>
                    <span class="mdb-status__label">{{ $status['label'] }}</span>
                    <span class="mdb-status__count">{{ number_format($status['count']) }}</span>
                </span>
                <span class="mdb-status__row">
                    <span class="mdb-status__bar flex-grow-1"><span style="width: {{ $share }}%"></span></span>
                    <span class="mdb-status__share">{{ $share }}%</span>
                </span>
            </a>
        @endforeach
    </div>
</div>
