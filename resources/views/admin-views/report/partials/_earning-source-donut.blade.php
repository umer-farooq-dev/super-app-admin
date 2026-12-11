<section class="mdb-card">
    <div class="mdb-card__head">
        <div class="mdb-card__heading">
            <span class="mdb-card__heading-icon mdb-tone--violet"><i class="tio-chart-donut-2"></i></span>
            <h2 class="mdb-card__title">{{ translate('Earnings by source') }}</h2>
        </div>
    </div>
    <div class="mdb-card__body d-flex flex-column" id="{{ $donut_id }}">
        <div class="mdb-empty" data-earning-source-empty hidden>
            <span class="mdb-empty__icon"><i class="tio-chart-donut-2"></i></span>
            <p class="mdb-empty__text">{{ translate('messages.Nothing earned in this period, so there is nothing to chart yet.') }}</p>
        </div>
        <div data-earning-source-board hidden>
            <div class="mdb-donut">
                <div class="mdb-chart" data-earning-source-chart></div>
                <div class="mdb-donut__center">
                    <span class="mdb-donut__total" data-earning-source-total></span>
                    <span class="mdb-donut__caption">{{ translate('Total earnings') }}</span>
                </div>
            </div>
            <ul class="mdb-legend" data-earning-source-legend></ul>
        </div>
    </div>
</section>
