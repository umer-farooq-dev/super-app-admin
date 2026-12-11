<div class="card" id="pharmacy-item-list-wrapper" data-ajax-region
    data-ajax-url="{{ url()->full() }}"
    data-ajax-links=".page-link, .list-reset-search, .pharmacy-sort-link"
    data-ajax-forms=".search-form">
    <div class="card-header py-2 border-0">
        <div class="search--button-wrapper">
            <h5 class="card-title">
                {{ translate('Total Items') }}
                <span class="badge badge-soft-dark ml-2">{{ $items->total() }}</span>
            </h5>

            <form class="search-form">
                @foreach (array_filter(\Illuminate\Support\Arr::only($filters, ['category_id', 'status', 'sort', 'direction', 'store_id']), fn ($value) => $value !== null && $value !== '') as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="input--group input-group">
                    <input type="search" name="search" class="form-control" maxlength="191"
                        value="{{ request()?->search }}"
                        placeholder="{{ translate('messages.Search by item ID or name') }}"
                        aria-label="{{ translate('messages.Search by item name') }}">
                    <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                </div>
            </form>

            @if (request()->input('search'))
                <a class="btn btn--primary list-reset-search" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
            @endif

            <div class="hs-unfold">
                <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
                    role="button" aria-controls="datatableFilterSidebar">
                    <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                    @if ($filterCount)
                        <span class="badge badge-success badge-pill ml-1">{{ $filterCount }}</span>
                    @endif
                </a>
            </div>

            <div class="hs-unfold">
                <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                    data-hs-unfold-options='{"target": "#pharmacyItemExportDropdown","type": "css-animation"}'>
                    <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                </a>
                <div id="pharmacyItemExportDropdown"
                    class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                    <span class="dropdown-header">{{ translate('messages.Download Options') }}</span>
                    <a class="dropdown-item"
                        href="{{ route('admin.item.export', array_merge(['type' => 'excel'], $filters)) }}">
                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                            src="{{ asset('public/assets/admin/svg/components/excel.svg') }}" alt="">
                        {{ translate('messages.Excel') }}
                    </a>
                    <a class="dropdown-item"
                        href="{{ route('admin.item.export', array_merge(['type' => 'csv'], $filters)) }}">
                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                            src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}" alt="">
                        {{ translate('messages.CSV') }}
                    </a>
                </div>
            </div>

            <a href="{{ route('admin.item.add-new') }}" class="btn btn--primary">
                <i class="tio-add"></i> {{ translate('messages.Add New') }}
            </a>
        </div>
    </div>

    <div class="table-responsive datatable-custom">
        <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
            <thead class="thead-light">
                <tr>
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.SL'), 'sortKey' => 'id'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Item'), 'sortKey' => 'name'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Category'), 'sortKey' => 'category'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('General Info')])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('Base Price'), 'sortKey' => 'price'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('Store Added'), 'sortKey' => 'stores', 'class' => 'text-center'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Order'), 'sortKey' => 'orders', 'class' => 'text-center'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Status'), 'sortKey' => 'status'])
                    @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Action'), 'class' => 'text-center'])
                </tr>
            </thead>
            <tbody>
                @foreach ($items as $key => $item)
                    @include('admin-views.product.pharmacy-item.partials._row', [
                        'serial' => $key + $items->firstItem(),
                    ])
                @endforeach
            </tbody>
        </table>
    </div>

    @if (count($items) !== 0)
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-4 pb-3 pt-2">
            <span class="text-muted font-size-sm">
                {{ $items->firstItem() }}-{{ $items->lastItem() }} {{ translate('messages.of') }} {{ $items->total() }}
            </span>
            <div class="page-area">
                {!! $items->links() !!}
            </div>
        </div>
    @else
        <div class="empty--data">
            <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
            <h5>{{ translate('messages.No data found') }}</h5>
        </div>
    @endif
</div>
