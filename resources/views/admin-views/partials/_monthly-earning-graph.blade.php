@php($params = session('dash_params'))
@php($sales_series = [
    ['name' => translate('Gross sale'), 'tone' => 'teal', 'data' => array_map('floatval', array_values($total_sell))],
    ['name' => translate('Admin commission'), 'tone' => 'amber', 'data' => array_map('floatval', array_values($commission))],
    ['name' => translate('Delivery commission'), 'tone' => 'blue', 'data' => array_map('floatval', array_values($delivery_commission))],
])
@php($sales_labels = array_map(fn ($value) => trim($value, '"'), array_values($label)))
@php($sales_periods = ['this_year' => translate('This year'), 'this_month' => translate('This month'), 'this_week' => translate('This week')])

<div class="mdb-card__head">
    <div class="mdb-card__heading">
        <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-chart-line-up"></i></span>
        <h2 class="mdb-card__title">{{ translate('Sales overview') }}</h2>
    </div>
    <select class="custom-select mdb-select commission_overview_stats_update" name="commission_overview" aria-label="{{ translate('Sales overview') }}">
        @foreach($sales_periods as $value => $text)
            <option value="{{ $value }}" {{ $params['commission_overview'] == $value ? 'selected' : '' }}>{{ $text }}</option>
        @endforeach
    </select>
</div>
<div class="mdb-card__body">
    <div class="mdb-sales-sum">
        @foreach($sales_series as $index => $series)
            <div class="mdb-sales-sum__item mdb-tone--{{ $series['tone'] }}{{ $index === 0 ? ' mdb-sales-sum__item--lead' : '' }}">
                <span class="mdb-sales-sum__label"><span class="mdb-dot"></span>{{ $series['name'] }}</span>
                <span class="mdb-sales-sum__value">{{ \App\CentralLogics\Helpers::format_currency(array_sum($series['data'])) }}</span>
            </div>
        @endforeach
    </div>
    <div class="mdb-chart mdb-chart--sales" data-mdb-chart="sales"
         data-labels="{{ json_encode($sales_labels) }}"
         data-series="{{ json_encode($sales_series) }}"></div>
</div>
