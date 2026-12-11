<div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
    <div class="card card-lg sidebar-card sidebar-footer-fixed">
        @include('partials._filter-drawer-head', [
            'fd_title' => translate('Earning filter'),
        ])

        <form class="card-body sidebar-body sidebar-scrollbar date-filter-wrapper" method="GET" action="{{ $report_url }}" id="provider_earning_filter_form">
            @if(!empty($tab))
                <input type="hidden" name="tab" value="{{ $tab }}">
            @endif
            @if(!empty($show_store_select))
                <small class="text-cap mb-3">{{ translate('Select provider') }}</small>
                <select name="store_id" id="rental_provider_store_id" data-get-provider-url="{{ route('admin.store.get-providers') }}" data-placeholder="{{ translate('Select provider') }}" class="js-data-example-ajax form-control">
                    @if (isset($store))
                        <option value="{{ $store->id }}" data-verified="{{ (int) $store->verified_seller }}" selected>{{ $store->name }}</option>
                    @else
                        <option value="all" selected>{{ translate('All provider') }}</option>
                    @endif
                </select>

                <hr class="my-4">
            @elseif(isset($vendor_providers))
                {{-- The vendor panel's Business level: all the vendor's providers, or one of them. --}}
                <small class="text-cap mb-3">{{ translate('Select provider') }}</small>
                <select name="store_id" id="rental_provider_store_id" class="form-control js-select2-custom" data-static="1">
                    <option value="all">{{ translate('All my providers') }}</option>
                    @foreach($vendor_providers as $vendorProvider)
                        <option value="{{ $vendorProvider->id }}" {{ (string) request('store_id') === (string) $vendorProvider->id ? 'selected' : '' }}>{{ $vendorProvider->name }}</option>
                    @endforeach
                </select>

                <hr class="my-4">
            @else
                <input type="hidden" name="store_id" id="rental_provider_store_id" value="{{ $store_id ?? 'all' }}">
            @endif

            <small class="text-cap mb-3">{{ translate('Date range') }}</small>
            <select name="filter" id="rental_provider_filter" class="form-control js-select2-custom date-type-select">
                <option value="all_time" {{ request('filter', 'all_time') === 'all_time' ? 'selected' : '' }}>{{ translate('All time') }}</option>
                <option value="this_week" {{ request('filter') === 'this_week' ? 'selected' : '' }}>{{ translate('This week') }}</option>
                <option value="this_month" {{ request('filter') === 'this_month' ? 'selected' : '' }}>{{ translate('This month') }}</option>
                <option value="this_year" {{ request('filter') === 'this_year' ? 'selected' : '' }}>{{ translate('This year') }}</option>
                <option value="previous_year" {{ request('filter') === 'previous_year' ? 'selected' : '' }}>{{ translate('Previous year') }}</option>
                <option value="custom" {{ request('filter') === 'custom' ? 'selected' : '' }}>{{ translate('Custom range') }}</option>
            </select>

            <div class="fd-daterange mt-3">
                <div class="fd-daterange__field custom-date-div {{ request('filter') === 'custom' ? '' : 'd--none' }}">
                    <label class="fd-sublabel" for="rental_provider_start_date">{{ translate('Start date') }}</label>
                    <input type="date" id="rental_provider_start_date" name="from" value="{{ request('from') }}" class="form-control">
                </div>
                <div class="fd-daterange__field custom-date-div {{ request('filter') === 'custom' ? '' : 'd--none' }}">
                    <label class="fd-sublabel" for="rental_provider_end_date">{{ translate('End date') }}</label>
                    <input type="date" id="rental_provider_end_date" name="to" value="{{ request('to') }}" class="form-control">
                </div>
            </div>

            <div class="card-footer sidebar-footer">
                <div class="row gx-2">
                    <div class="col">
                        <a href="{{ $reset_url }}" class="btn btn-block btn-white"><i class="tio-clear-circle-outlined"></i> {{ translate('messages.Reset') }}</a>
                    </div>
                    <div class="col">
                        <button type="submit" class="btn btn-block btn-primary"><i class="tio-filter-list"></i> {{ translate('Apply filters') }}</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
