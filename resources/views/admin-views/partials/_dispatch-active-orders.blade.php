@php($order_segments = [
    ['name' => translate('Unassigned orders'), 'tone' => 'blue', 'value' => (int) $data['searching_for_dm']],
    ['name' => translate('Accepted by deliveryman'), 'tone' => 'green', 'value' => (int) $data['accepted_by_dm']],
    ['name' => translate('Out for delivery'), 'tone' => 'violet', 'value' => (int) $data['picked_up']],
])
@php($order_total = array_sum(array_column($order_segments, 'value')))

<div class="mdb-donut">
    <div class="mdb-chart" data-mdb-chart="users" data-series="{{ json_encode($order_segments) }}"></div>
    <div class="mdb-donut__center">
        <span class="mdb-donut__total">{{ number_format($order_total) }}</span>
        <span class="mdb-donut__caption">{{ translate('Active orders') }}</span>
    </div>
</div>
<ul class="mdb-legend">
    @foreach($order_segments as $segment)
        <li class="mdb-legend__item mdb-tone--{{ $segment['tone'] }}">
            <span class="mdb-dot"></span>
            <span class="mdb-legend__label">{{ $segment['name'] }}</span>
            <span class="mdb-legend__value">{{ number_format($segment['value']) }}</span>
            <span class="mdb-legend__share">{{ $order_total > 0 ? round($segment['value'] / $order_total * 100) : 0 }}%</span>
        </li>
    @endforeach
</ul>
