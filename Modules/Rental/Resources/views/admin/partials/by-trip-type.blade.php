@php
    $trip_tones = ['hourly' => 'teal', 'day_wise' => 'blue', 'monthly' => 'violet', 'one_way' => 'amber', 'round_way' => 'green', 'distance_wise' => 'red'];
    $trip_segments = [];
    foreach ($trip_tones as $trip_type => $tone) {
        $count = (int) ($typeCounts[$trip_type] ?? 0);
        // Distance wise only exists on trips booked before the flow split; drop it once none are left.
        if ($trip_type === 'distance_wise' && $count === 0) {
            continue;
        }
        $trip_segments[] = ['name' => \Modules\Rental\Support\RentalTripTypes::label($trip_type), 'tone' => $tone, 'value' => $count];
    }
@endphp
@php($segment_total = array_sum(array_column($trip_segments, 'value')))

<div class="mdb-donut">
    <div class="mdb-chart" data-rental-chart="donut" data-series="{{ json_encode($trip_segments) }}"></div>
    <div class="mdb-donut__center">
        <span class="mdb-donut__total">{{ number_format($totalCount) }}</span>
        <span class="mdb-donut__caption">{{ translate('Total trip') }}</span>
    </div>
</div>
<ul class="mdb-legend">
    @foreach($trip_segments as $segment)
        <li class="mdb-legend__item mdb-tone--{{ $segment['tone'] }}">
            <span class="mdb-dot"></span>
            <span class="mdb-legend__label">{{ $segment['name'] }}</span>
            <span class="mdb-legend__value">{{ number_format($segment['value']) }}</span>
            <span class="mdb-legend__share">{{ $segment_total > 0 ? round($segment['value'] / $segment_total * 100) : 0 }}%</span>
        </li>
    @endforeach
</ul>
