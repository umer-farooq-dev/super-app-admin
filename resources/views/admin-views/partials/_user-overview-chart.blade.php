@php($user_segments = [
    ['name' => translate('Customer'), 'tone' => 'teal', 'value' => (int) $data['customer']],
    ['name' => translate('Store'), 'tone' => 'amber', 'value' => (int) $data['stores']],
    ['name' => translate('Deliveryman'), 'tone' => 'blue', 'value' => (int) $data['delivery_man']],
])
@php($user_total = array_sum(array_column($user_segments, 'value')))

<div class="mdb-donut">
    <div class="mdb-chart" data-mdb-chart="users" data-series="{{ json_encode($user_segments) }}"></div>
    <div class="mdb-donut__center">
        <span class="mdb-donut__total">{{ number_format($user_total) }}</span>
        <span class="mdb-donut__caption">{{ translate('Total users') }}</span>
    </div>
</div>
<ul class="mdb-legend">
    @foreach($user_segments as $segment)
        <li class="mdb-legend__item mdb-tone--{{ $segment['tone'] }}">
            <span class="mdb-dot"></span>
            <span class="mdb-legend__label">{{ $segment['name'] }}</span>
            <span class="mdb-legend__value">{{ number_format($segment['value']) }}</span>
            <span class="mdb-legend__share">{{ $user_total > 0 ? round($segment['value'] / $user_total * 100) : 0 }}%</span>
        </li>
    @endforeach
</ul>
