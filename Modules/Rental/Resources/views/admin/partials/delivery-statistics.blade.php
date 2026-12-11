@php($flowCounts = $flowCounts ?? [])
@php($statuses = [
    ['label' => translate('Pending trip'), 'icon' => 'tio-hourglass-outlined', 'tone' => 'amber', 'count' => $pendingCount, 'status' => 'pending'],
    ['label' => translate('Confirmed trip'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'teal', 'count' => $confirmedCount, 'status' => 'confirmed'],
    ['label' => translate('Ongoing trip'), 'icon' => 'tio-car', 'tone' => 'blue', 'count' => $ongoingCount, 'status' => 'ongoing'],
    ['label' => translate('Completed trip'), 'icon' => 'tio-done', 'tone' => 'green', 'count' => $completedCount, 'status' => 'completed'],
    ['label' => translate('Canceled trip'), 'icon' => 'tio-clear-circle-outlined', 'tone' => 'red', 'count' => $canceledCount, 'status' => 'canceled'],
    ['label' => translate('Payment failed trip'), 'icon' => 'tio-error-outlined', 'tone' => 'slate', 'count' => $paymentFailedCount ?? 0, 'status' => 'payment_failed'],
])
{{-- Every trip status has a card, so the cards add up to Total trip. --}}

<div class="row g-2" id="order_stats">
    <div class="col-lg-3">
        <a class="mdb-kpi mdb-tone--teal h-100" href="{{ route('admin.rental.trip.list') }}?status=all">
            <span class="mdb-kpi__top">
                <span class="mdb-kpi__icon"><i class="tio-receipt-outlined"></i></span>
                <i class="tio-arrow-forward mdb-kpi__go"></i>
            </span>
            <span class="mdb-kpi__label">{{ translate('Total trip') }}</span>
            <span class="mdb-kpi__value">{{ number_format($totalCount) }}</span>
            @include('rental::admin.partials._flow-split', ['split' => $flowCounts['total'] ?? []])
        </a>
    </div>
    <div class="col-lg-9">
        <div class="mdb-statuses h-100">
            @foreach($statuses as $status)
                @php($share = $totalCount > 0 ? round($status['count'] / $totalCount * 100) : 0)
                <a class="mdb-status justify-content-between mdb-tone--{{ $status['tone'] }}" href="{{ route('admin.rental.trip.list') }}?status={{ $status['status'] }}">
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
