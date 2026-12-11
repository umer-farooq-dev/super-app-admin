@php($flowCounts = $flowCounts ?? [])
@php($kpis = [
    ['label' => translate('confirmed'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'teal', 'count' => $confirmedCount, 'status' => 'confirmed'],
    ['label' => translate('Ongoing trip'), 'icon' => 'tio-car', 'tone' => 'blue', 'count' => $ongoingCount, 'status' => 'ongoing'],
    ['label' => translate('Completed'), 'icon' => 'tio-done', 'tone' => 'green', 'count' => $completedCount, 'status' => 'completed'],
    ['label' => translate('Canceled'), 'icon' => 'tio-clear-circle-outlined', 'tone' => 'red', 'count' => $canceledCount, 'status' => 'canceled'],
])
@php($statuses = [
    ['label' => translate('All'), 'icon' => 'tio-receipt-outlined', 'tone' => 'slate', 'count' => $totalCount, 'status' => 'all'],
    ['label' => translate('Pending'), 'icon' => 'tio-hourglass-outlined', 'tone' => 'amber', 'count' => $pendingCount, 'status' => 'pending'],
    ['label' => translate('Payment failed'), 'icon' => 'tio-error-outlined', 'tone' => 'red', 'count' => $paymentFailedCount ?? 0, 'status' => 'payment_failed'],
    ['label' => translate('Scheduled'), 'icon' => 'tio-time', 'tone' => 'violet', 'count' => $scheduledCount, 'status' => 'scheduled'],
    ['label' => translate('Instant booking'), 'icon' => 'tio-flash', 'tone' => 'orange', 'count' => $instantCount, 'status' => 'instant'],
])
@php($trip_total = max((int) $totalCount, 1))

<div id="order_stats">
    <div class="mdb-kpis">
        @foreach($kpis as $kpi)
            <a class="mdb-kpi mdb-tone--{{ $kpi['tone'] }}" href="{{ route('vendor.trip.list', ['status' => $kpi['status']]) }}">
                <span class="mdb-kpi__top">
                    <span class="mdb-kpi__icon"><i class="{{ $kpi['icon'] }}"></i></span>
                    <i class="tio-arrow-forward mdb-kpi__go"></i>
                </span>
                <span class="mdb-kpi__label">{{ $kpi['label'] }}</span>
                <span class="mdb-kpi__value">{{ number_format($kpi['count']) }}</span>
                @include('rental::admin.partials._flow-split', ['split' => $flowCounts[$kpi['status']] ?? []])
            </a>
        @endforeach
    </div>

    <div class="mdb-status-group">
        <div class="mdb-status-group__label">{{ translate('Trip status') }}</div>
        <div class="mdb-statuses">
            @foreach($statuses as $status)
                @php($share = $status['status'] == 'all' ? 100 : min(100, round($status['count'] / $trip_total * 100)))
                <a class="mdb-status mdb-tone--{{ $status['tone'] }}" href="{{ route('vendor.trip.list', ['status' => $status['status']]) }}">
                    <span class="mdb-status__row">
                        <span class="mdb-status__icon"><i class="{{ $status['icon'] }}"></i></span>
                        <span class="mdb-status__label">{{ $status['label'] }}</span>
                        <span class="mdb-status__count">{{ number_format($status['count']) }}</span>
                    </span>
                    <span class="mdb-status__row">
                        <span class="mdb-status__bar flex-grow-1"><span style="width: {{ $share }}%"></span></span>
                        <span class="mdb-status__share">{{ $share }}%</span>
                    </span>
                    @include('rental::admin.partials._flow-split', ['split' => $flowCounts[$status['status']] ?? []])
                </a>
            @endforeach
        </div>
    </div>
</div>
