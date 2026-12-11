@php($wide_total = count($cards) > 4)
<div class="mdb-kpis {{ $wide_total ? '' : 'mdb-kpis--fluid' }} mb-3">
    <div class="mdb-kpi mdb-tone--teal {{ $wide_total ? 'mdb-kpi--wide' : '' }}">
        <span class="mdb-kpi__top">
            <span class="mdb-kpi__icon"><i class="tio-chart-bar-4"></i></span>
        </span>
        <span class="mdb-kpi__label">{{ $total['label'] }}</span>
        <span class="mdb-kpi__value">{{ number_format((int) $total['value']) }}</span>
    </div>
    @foreach ($cards as $card)
        <div class="mdb-kpi mdb-tone--{{ $card['tone'] }}">
            <span class="mdb-kpi__top">
                <span class="mdb-kpi__icon"><i class="{{ $card['icon'] }}"></i></span>
            </span>
            <span class="mdb-kpi__label">
                {{ $card['label'] }}
                @isset($card['hint'])
                    <i class="tio-info-outined" tabindex="0" data-toggle="tooltip" data-placement="top" title="{{ $card['hint'] }}"></i>
                @endisset
            </span>
            <span class="mdb-kpi__value">{{ number_format((int) $card['value']) }}</span>
        </div>
    @endforeach
</div>
