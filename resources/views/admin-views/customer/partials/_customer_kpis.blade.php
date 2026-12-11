<div class="mdb-kpis mdb-kpis--fluid mb-3">
    @foreach ($customer_kpis as $kpi)
        <{{ isset($kpi['url']) ? 'a' : 'div' }} class="mdb-kpi mdb-tone--{{ $kpi['tone'] }}" @isset($kpi['url']) href="{{ $kpi['url'] }}" @endisset>
            <span class="mdb-kpi__top">
                <span class="mdb-kpi__icon"><i class="{{ $kpi['icon'] }}"></i></span>
                @isset($kpi['url'])
                    <i class="tio-arrow-forward mdb-kpi__go"></i>
                @endisset
            </span>
            <span class="mdb-kpi__label">{{ $kpi['label'] }}</span>
            <span class="mdb-kpi__value {{ $kpi['value_class'] ?? '' }}">{{ $kpi['value'] }}</span>
            @isset($kpi['foot_label'])
                <span class="mdb-kpi__foot">
                    <span>{{ $kpi['foot_label'] }}:</span>
                    <span class="mdb-delta {{ $kpi['foot_class'] ?? 'mdb-delta--flat' }}">{{ $kpi['foot_value'] }}</span>
                </span>
            @elseif (isset($kpi['url']))
                <span class="mdb-kpi__foot">{{ translate('View all') }}</span>
            @endisset
        </{{ isset($kpi['url']) ? 'a' : 'div' }}>
    @endforeach
</div>
