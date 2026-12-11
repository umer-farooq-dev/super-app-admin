<div class="card" id="medicine-form-list-wrapper" data-ajax-region
    data-ajax-url="{{ url()->full() }}"
    data-ajax-links=".page-link, .list-reset-search"
    data-ajax-forms=".search-form">
    <div class="card-header py-2 border-0">
        <div class="search--button-wrapper">
            <form class="search-form mr-auto">
                <div class="input-group input--group">
                    <input type="search" name="search" class="form-control" maxlength="100"
                        value="{{ request()?->search }}"
                        placeholder="{{ translate('messages.Search medicine form') }}"
                        aria-label="{{ translate('messages.Search medicine form') }}">
                    <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                </div>
            </form>

            @if (request()->input('search'))
                <a class="btn btn--primary ml-2 list-reset-search" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
            @endif

            <div class="hs-unfold mr-2">
                <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                    data-hs-unfold-options='{
                        "target": "#medicineFormExportDropdown",
                        "type": "css-animation"
                    }'>
                    <i class="tio-download-to mr-1 text-title"></i> {{ translate('messages.Export') }}
                </a>
                <div id="medicineFormExportDropdown"
                    class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                    <span class="dropdown-header">{{ translate('messages.Download Options') }}</span>
                    <a class="dropdown-item"
                        href="{{ route('admin.medicine-form.export', ['type' => 'excel', 'search' => request()->search]) }}">
                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                            src="{{ asset('public/assets/admin/svg/components/excel.svg') }}" alt="">
                        {{ translate('messages.Excel') }}
                    </a>
                    <a class="dropdown-item"
                        href="{{ route('admin.medicine-form.export', ['type' => 'csv', 'search' => request()->search]) }}">
                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                            src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}" alt="">
                        {{ translate('messages.CSV') }}
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive datatable-custom">
            <table id="medicineFormDatatable"
                class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions"
                data-hs-datatables-options='{
                    "order": [],
                    "orderCellsTop": true,
                    "paging": false
                }'>
                <thead class="thead-light">
                    <tr>
                        <th class="border-0">{{ translate('Medicine Form') }}</th>
                        <th class="border-0">{{ translate('messages.Translations') }}</th>
                        <th class="border-0 col--numeric">{{ translate('Used In Medicine') }}</th>
                        <th class="border-0 col--numeric">{{ translate('messages.Stores') }}</th>
                        <th class="border-0">{{ translate('messages.Created At') }}</th>
                        <th class="border-0">{{ translate('Last Modified') }}</th>
                        <th class="border-0">{{ translate('messages.Status') }}</th>
                        <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                    </tr>
                </thead>
                <tbody id="set-rows">
                    @foreach ($medicineForms as $key => $medicineForm)
                        @include('admin-views.medicine-form.partials._row')
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if (count($medicineForms) !== 0)
        <hr>
    @endif

    @if (count($medicineForms) === 0)
        <div class="empty--data">
            <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
            @if (request()->input('search'))
                <h5>{{ translate('messages.No medicine form matches your search.') }}</h5>
                <p class="text-muted font-size-sm">{{ translate('Try a different spelling, or clear the search to see every medicine form.') }}</p>
            @else
                <h5>{{ translate('messages.No medicine form added yet.') }}</h5>
                <p class="text-muted font-size-sm">{{ translate('Add your first one with the form above — tablet, syrup or injection are good starting points.') }}</p>
            @endif
        </div>
    @endif

    <div class="page-area px-4 pb-3">
        {!! $medicineForms->links() !!}
    </div>
</div>
