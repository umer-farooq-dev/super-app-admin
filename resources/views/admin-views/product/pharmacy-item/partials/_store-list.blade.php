<div class="card" id="pharmacy-store-list-wrapper" data-ajax-region
    data-ajax-url="{{ url()->full() }}"
    data-ajax-links=".page-link, .list-reset-search, .pharmacy-sort-link"
    data-ajax-forms=".search-form">
    <div class="card-header py-2 border-0">
        <div class="search--button-wrapper">
            <h5 class="card-title">
                {{ translate('Store List') }}
                <span class="badge badge-soft-dark ml-2">{{ $storeItems->total() }}</span>
            </h5>
            <form class="search-form">
                @foreach (array_filter(\Illuminate\Support\Arr::only($filters, ['sort', 'direction']), fn ($value) => $value !== null && $value !== '') as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="input--group input-group">
                    <input type="search" name="search" class="form-control" maxlength="191" value="{{ request()?->search }}"
                        placeholder="{{ translate('messages.Search by store name') }}">
                    <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                </div>
            </form>
            @if (request()->input('search'))
                <a class="btn btn--primary list-reset-search" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
            @endif
            <div class="hs-unfold">
                <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                    data-hs-unfold-options='{"target": "#pharmacyStoreExportDropdown","type": "css-animation"}'>
                    <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                </a>
                <div id="pharmacyStoreExportDropdown" class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                    <span class="dropdown-header">{{ translate('messages.Download Options') }}</span>
                    <a class="dropdown-item" href="{{ route('admin.pharmacy-item.store-item.export', [$item->id, 'excel', 'search' => request()->search, 'sort' => request()->sort, 'direction' => request()->direction]) }}">
                        <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin/svg/components/excel.svg') }}" alt="">
                        {{ translate('messages.Excel') }}
                    </a>
                    <a class="dropdown-item" href="{{ route('admin.pharmacy-item.store-item.export', [$item->id, 'csv', 'search' => request()->search, 'sort' => request()->sort, 'direction' => request()->direction]) }}">
                        <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}" alt="">
                        {{ translate('messages.CSV') }}
                    </a>
                </div>
            </div>
            @if ($item->is_approved)
                <button type="button" class="btn btn--primary pharmacy-store-drawer-open"
                    data-url="{{ route('admin.pharmacy-item.store-item.create', [$item->id]) }}">
                    <i class="tio-add"></i> {{ translate('Add New Store') }}
                </button>
            @endif
        </div>
    </div>

    <div class="table-responsive datatable-custom">
        <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
            <thead class="thead-light">
                <tr>
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.SL'), 'sortKey' => 'id'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Store')])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('Added Date'), 'sortKey' => 'date'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('Selling Price'), 'sortKey' => 'price'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Discount'), 'sortKey' => 'discount'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Stock'), 'sortKey' => 'stock'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('Total Order')])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Action'), 'class' => 'text-center'])
                </tr>
            </thead>
            <tbody>
                @foreach ($storeItems as $key => $storeItem)
                    @include('admin-views.product.pharmacy-item.partials._store-row', ['serial' => $key + $storeItems->firstItem()])
                @endforeach
            </tbody>
        </table>
    </div>

    @if (count($storeItems) !== 0)
        <div class="page-area px-4 pb-3">{!! $storeItems->links() !!}</div>
    @else
        <div class="empty--data">
            <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
            <h5>{{ translate('messages.No store sells this item yet.') }}</h5>
        </div>
    @endif
</div>
