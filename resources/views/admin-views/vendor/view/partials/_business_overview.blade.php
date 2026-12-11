{{--
    One store's earnings, in the vendor page's wallet-card style. Store-scoped on purpose: the
    wallet itself is the vendor's (store_wallets is keyed by vendor_id), so cash in hand and
    withdrawals stay on the vendor's page.

    @param array $business_overview  formatted total_earning, admin_commission, this_month_earning
--}}
<section class="mdb-card mb-3">
    <div class="mdb-card__head">
        <div class="mdb-card__heading">
            <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-chart-bar-4"></i></span>
            <h2 class="mdb-card__title">{{ translate('Business overview') }}</h2>
        </div>
    </div>
    <div class="mdb-card__body">
        <div class="mdb-kpis mdb-kpis--three">
            <div class="mdb-kpi mdb-tone--blue">
                <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-trending-up"></i></span></span>
                <span class="mdb-kpi__label">{{ translate('Total earning') }}</span>
                <span class="mdb-kpi__value">{{ $business_overview['total_earning'] }}</span>
            </div>
            <div class="mdb-kpi mdb-tone--violet">
                <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-chart-pie-1"></i></span></span>
                <span class="mdb-kpi__label">{{ translate('Admin commission') }}</span>
                <span class="mdb-kpi__value">{{ $business_overview['admin_commission'] }}</span>
            </div>
            <div class="mdb-kpi mdb-tone--teal">
                <span class="mdb-kpi__top"><span class="mdb-kpi__icon"><i class="tio-calendar-month"></i></span></span>
                <span class="mdb-kpi__label">{{ translate('This month') }}</span>
                <span class="mdb-kpi__value">{{ $business_overview['this_month_earning'] }}</span>
            </div>
        </div>
    </div>
</section>
