@php($driver_sell = $driver_sell ?? [])
@php($self_sell = $self_sell ?? [])
@php($sales_series = [
    ['name' => translate('Driver driven earnings'), 'tone' => 'teal', 'data' => array_map('floatval', array_values($driver_sell))],
    ['name' => translate('Self driven earnings'), 'tone' => 'violet', 'data' => array_map('floatval', array_values($self_sell))],
    ['name' => translate('Commission earning'), 'tone' => 'amber', 'data' => array_map('floatval', array_values($commission))],
    ['name' => translate('Subscription earning'), 'tone' => 'blue', 'data' => array_map('floatval', array_values($total_subs))],
])
{{-- Gross = driver driven + self driven; shown as the lead total, its two parts drawn as lines. --}}
@php($sales_summary = array_merge([
    ['name' => translate('Gross earnings'), 'tone' => 'green', 'data' => array_map('floatval', array_values($total_sell))],
], $sales_series))
@php($sales_labels = array_map(fn ($value) => trim($value, '"'), array_values($label)))

<div class="mdb-sales-sum">
    @foreach($sales_summary as $index => $series)
        <div class="mdb-sales-sum__item mdb-tone--{{ $series['tone'] }}{{ $index === 0 ? ' mdb-sales-sum__item--lead' : '' }}">
            <span class="mdb-sales-sum__label"><span class="mdb-dot"></span>{{ $series['name'] }}</span>
            <span class="mdb-sales-sum__value">{{ \App\CentralLogics\Helpers::format_currency(array_sum($series['data'])) }}</span>
        </div>
    @endforeach
</div>
<div class="mdb-chart mdb-chart--sales" data-rental-chart="sales"
     data-labels="{{ json_encode($sales_labels) }}"
     data-series="{{ json_encode($sales_series) }}"></div>
