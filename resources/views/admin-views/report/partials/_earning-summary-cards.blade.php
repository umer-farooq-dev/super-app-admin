@php
    $filter = request()->filter;
    $show_comparison = in_array($filter, ['this_week', 'this_month', 'this_year', 'custom', 'previous_year']);
    $comparison_text = translate('messages.vs last period');
    if ($filter == 'this_week') {
        $comparison_text = translate('messages.vs last week');
    } elseif ($filter == 'this_month') {
        $comparison_text = translate('messages.vs last month');
    } elseif ($filter == 'this_year') {
        $comparison_text = translate('messages.vs last year');
    } elseif ($filter == 'previous_year') {
        $comparison_text = translate('messages.vs two years ago');
    }
    $delta_class = function ($percentage, $positive, $rising_is_good = true) {
        if ($percentage == 0) {
            return 'mdb-delta mdb-delta--flat';
        }
        return $positive === $rising_is_good ? 'mdb-delta' : 'mdb-delta mdb-delta--down';
    };
@endphp

<div class="mdb-kpis mdb-kpis--three">
    <div class="mdb-kpi mdb-tone--teal">
        <span class="mdb-kpi__top">
            <span class="mdb-kpi__icon"><i class="tio-wallet-outlined"></i></span>
        </span>
        <span class="mdb-kpi__label">
            {{ translate('Net profit') }}
            <i class="tio-info-outined" tabindex="0" data-toggle="tooltip" data-placement="top" title="{{ $net['hint'] }}"></i>
        </span>
        <span class="mdb-kpi__value {{ $net['value'] < 0 ? 'text-danger' : '' }}">{{ \App\CentralLogics\Helpers::format_currency($net['value']) }}</span>
        @if ($show_comparison)
            <span class="mdb-kpi__foot">
                <span class="{{ $delta_class($net['percentage'], $net['positive']) }}">
                    @if ($net['percentage'] != 0)
                        <i class="{{ $net['positive'] ? 'tio-trending-up' : 'tio-trending-down' }}"></i>
                    @endif
                    {{ abs($net['percentage']) }}%
                </span>
                <span>{{ $comparison_text }}</span>
            </span>
        @endif
    </div>
    @foreach ($cards as $card)
        <div class="mdb-kpi mdb-tone--{{ $card['tone'] }}">
            <span class="mdb-kpi__top">
                <span class="mdb-kpi__icon"><i class="{{ $card['icon'] }}"></i></span>
            </span>
            <span class="mdb-kpi__label">{{ $card['label'] }}</span>
            <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($card['value']) }}</span>
            @if ($show_comparison)
                <span class="mdb-kpi__foot">
                    <span class="{{ $delta_class($card['percentage'], $card['positive'], $card['rising_is_good']) }}">
                        @if ($card['percentage'] != 0)
                            <i class="{{ $card['positive'] ? 'tio-trending-up' : 'tio-trending-down' }}"></i>
                        @endif
                        {{ abs($card['percentage']) }}%
                    </span>
                    <span>{{ $comparison_text }}</span>
                </span>
            @endif
        </div>
    @endforeach
</div>
