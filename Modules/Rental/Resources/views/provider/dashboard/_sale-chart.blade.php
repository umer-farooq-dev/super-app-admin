@php($driver_earning = $driver_earning ?? [])
@php($self_earning = $self_earning ?? [])
{{-- Gross = driver driven + self driven; the lead total, its two parts drawn as lines. --}}
@php($earning_series = [
    ['name' => translate('Driver driven earnings'), 'tone' => 'teal', 'data' => array_map('floatval', array_values($driver_earning))],
    ['name' => translate('Self driven earnings'), 'tone' => 'violet', 'data' => array_map('floatval', array_values($self_earning))],
])
@php($earning_labels = array_map(fn ($value) => trim($value, '"'), array_values($label)))

{{-- Laid out as the Figma frame: the gross total as the headline, the two lines as an inline legend. --}}
<div class="rental-earning-head">
    <div class="rental-earning-head__total mdb-tone--green">
        <span class="rental-earning-head__value">{{ \App\CentralLogics\Helpers::format_currency(array_sum(array_map('floatval', array_values($commission)))) }}</span>
        <span class="rental-earning-head__label">{{ translate('Gross earnings') }}</span>
    </div>
    <ul class="rental-earning-head__legend">
        @foreach($earning_series as $series)
            <li class="mdb-tone--{{ $series['tone'] }}" title="{{ \App\CentralLogics\Helpers::format_currency(array_sum($series['data'])) }}">
                <span class="mdb-dot"></span>{{ $series['name'] }}
            </li>
        @endforeach
    </ul>
</div>
<div class="mdb-chart mdb-chart--sales" data-rental-chart="sales"
     data-labels="{{ json_encode($earning_labels) }}"
     data-series="{{ json_encode($earning_series) }}"></div>
