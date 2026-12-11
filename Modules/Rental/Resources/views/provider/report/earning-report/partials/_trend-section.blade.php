<section class="mdb-card mb-3">
    <div class="mdb-card__head">
        <div class="mdb-card__heading">
            <span class="mdb-card__heading-icon mdb-tone--green"><i class="tio-chart-line-up"></i></span>
            <h2 class="mdb-card__title">{{ translate('Earnings trend') }}</h2>
        </div>
    </div>
    <div class="mdb-card__body">
        <div id="rental-provider-earning-trend-empty" class="mdb-empty" hidden>
            <span class="mdb-empty__icon"><i class="tio-chart-line-up"></i></span>
            <p class="mdb-empty__text">{{ translate('messages.Nothing earned in this period, so there is nothing to chart yet.') }}</p>
        </div>
        <div class="report-chart-frame" id="rental-provider-earning-trend-frame">
            <div class="report-chart-y-axis">{{ translate('Earning amount') }}</div>
            <div class="report-chart-body">
                <div id="rental-provider-earning-trend-chart" class="w-100"></div>
                <div class="report-chart-x-axis">{{ translate('Time period') }}</div>
            </div>
        </div>
    </div>
</section>
