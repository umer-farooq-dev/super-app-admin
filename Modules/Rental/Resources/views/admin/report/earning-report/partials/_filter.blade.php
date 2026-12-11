<div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
    <div class="card card-lg sidebar-card sidebar-footer-fixed">
        @include('partials._filter-drawer-head', [
            'fd_title' => translate('Earning filter'),
        ])

        <form class="card-body sidebar-body sidebar-scrollbar date-filter-wrapper" method="GET" action="{{ route('admin.transactions.report.admin-earning-report') }}" id="rental_admin_earning_filter_form">
            <input type="hidden" name="tab" value="rental">
            <input type="hidden" name="module_id" value="all">

            <small class="text-cap mb-3">{{ translate('Date range') }}</small>
            <select name="filter" id="rental_admin_filter" class="form-control js-select2-custom date-type-select">
                <option value="all_time" {{ request('filter', 'all_time') === 'all_time' ? 'selected' : '' }}>{{ translate('All time') }}</option>
                <option value="this_week" {{ request('filter') === 'this_week' ? 'selected' : '' }}>{{ translate('This week') }}</option>
                <option value="this_month" {{ request('filter') === 'this_month' ? 'selected' : '' }}>{{ translate('This month') }}</option>
                <option value="this_year" {{ request('filter') === 'this_year' ? 'selected' : '' }}>{{ translate('This year') }}</option>
                <option value="previous_year" {{ request('filter') === 'previous_year' ? 'selected' : '' }}>{{ translate('Previous year') }}</option>
                <option value="custom" {{ request('filter') === 'custom' ? 'selected' : '' }}>{{ translate('Custom range') }}</option>
            </select>

            <div class="fd-daterange mt-3">
                <div class="fd-daterange__field custom-date-div {{ request('filter') === 'custom' ? '' : 'd--none' }}">
                    <label class="fd-sublabel" for="rental_admin_start_date">{{ translate('Start date') }}</label>
                    <input type="date" id="rental_admin_start_date" name="from" value="{{ request('from') }}" class="form-control">
                </div>
                <div class="fd-daterange__field custom-date-div {{ request('filter') === 'custom' ? '' : 'd--none' }}">
                    <label class="fd-sublabel" for="rental_admin_end_date">{{ translate('End date') }}</label>
                    <input type="date" id="rental_admin_end_date" name="to" value="{{ request('to') }}" class="form-control">
                </div>
            </div>

            <div class="card-footer sidebar-footer">
                <div class="row gx-2">
                    <div class="col">
                        <a href="{{ $resetUrl }}" class="btn btn-block btn-white"><i class="tio-clear-circle-outlined"></i> {{ translate('messages.Reset') }}</a>
                    </div>
                    <div class="col">
                        <button type="submit" class="btn btn-block btn-primary"><i class="tio-filter-list"></i> {{ translate('Apply filters') }}</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
