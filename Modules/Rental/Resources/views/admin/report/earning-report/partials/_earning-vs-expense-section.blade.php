<section class="mdb-card">
    <div class="mdb-card__head">
        <div class="mdb-card__heading">
            <span class="mdb-card__heading-icon mdb-tone--orange"><i class="tio-chart-bar-1"></i></span>
            <h2 class="mdb-card__title">{{ translate('Earnings vs expenses') }}</h2>
        </div>
    </div>
    <div class="mdb-card__body">
        <div class="report-chart-frame">
            <div class="report-chart-y-axis">{{ translate('Amount') }}</div>
            <div class="report-chart-body">
                <div id="rental-admin-earning-expense-chart" class="w-100"></div>
                <div class="report-chart-x-axis">{{ translate('Time period') }}</div>
            </div>
        </div>
    </div>
</section>
