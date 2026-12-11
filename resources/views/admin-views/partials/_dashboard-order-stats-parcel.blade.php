@php($parcel_statuses = [
    ['label' => translate('Unassigned orders'), 'icon' => 'tio-hourglass-outlined', 'tone' => 'blue', 'count' => $data['searching_for_dm'], 'status' => 'searching_for_deliverymen'],
    ['label' => translate('Out for delivery'), 'icon' => 'tio-bike', 'tone' => 'violet', 'count' => $data['picked_up'], 'status' => 'item_on_the_way'],
    ['label' => translate('Delivered'), 'icon' => 'tio-done', 'tone' => 'green', 'count' => $data['delivered'], 'status' => 'delivered'],
    ['label' => translate('Failed orders'), 'icon' => 'tio-error-outlined', 'tone' => 'red', 'count' => $data['refund_requested'], 'status' => 'failed'],
])

<div class="row g-3">
    <div class="col-xl-3">
        <a class="mdb-kpi mdb-tone--teal h-100" href="{{ route('admin.parcel.orders', ['all']) }}">
            <span class="mdb-kpi__top">
                <span class="mdb-kpi__icon"><i class="tio-receipt-outlined"></i></span>
                <i class="tio-arrow-forward mdb-kpi__go"></i>
            </span>
            <span class="mdb-kpi__label">{{ translate('Total orders') }}</span>
            <span class="mdb-kpi__value">{{ number_format($data['total_orders']) }}</span>
        </a>
    </div>
    <div class="col-xl-9">
        <div class="mdb-statuses h-100">
            @foreach($parcel_statuses as $status)
                @php($share = $data['total_orders'] > 0 ? round($status['count'] / $data['total_orders'] * 100) : 0)
                <a class="mdb-status mdb-tone--{{ $status['tone'] }}" href="{{ route('admin.parcel.orders', [$status['status']]) }}">
                    <span class="mdb-status__row">
                        <span class="mdb-status__icon"><i class="{{ $status['icon'] }}"></i></span>
                        <span class="mdb-status__label">{{ $status['label'] }}</span>
                        <span class="mdb-status__count">{{ number_format($status['count']) }}</span>
                    </span>
                    <span class="mdb-status__row">
                        <span class="mdb-status__bar flex-grow-1"><span style="width: {{ min($share, 100) }}%"></span></span>
                        <span class="mdb-status__share">{{ $share }}%</span>
                    </span>
                </a>
            @endforeach
        </div>
    </div>
</div>
