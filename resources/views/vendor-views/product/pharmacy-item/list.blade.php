@extends('layouts.vendor.app')

@section('title', translate('Item List'))

@include('vendor-views.product.pharmacy-item.partials._page-assets')

@section('content')
    <div class="content container-fluid">
        @include('vendor-views.product.pharmacy-item.partials._page-header', [
            'title' => translate('Item List'),
            'subtitle' => translate('messages.Everything your store sells, with your price and stock for each.'),
        ])

        <div class="card" id="vendor-pharmacy-item-list" data-ajax-region data-ajax-url="{{ url()->full() }}"
            data-ajax-links=".page-link, .list-reset-search, .pharmacy-sort-link" data-ajax-forms=".search-form">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    <h5 class="card-title">{{ translate('Total Items') }} <span class="badge badge-soft-dark ml-2">{{ $storeItems->total() }}</span></h5>
                    <form class="search-form">
                        @foreach (array_filter(\Illuminate\Support\Arr::only($filters, ['sort', 'direction'])) as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="input--group input-group">
                            <input type="search" name="search" class="form-control" maxlength="191" value="{{ request()?->search }}"
                                placeholder="{{ translate('messages.Search by item name') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if (request()->input('search'))
                        <a class="btn btn--primary list-reset-search" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif
                    <div class="hs-unfold">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                            data-hs-unfold-options='{"target": "#vendorPharmacyExport","type": "css-animation"}'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>
                        <div id="vendorPharmacyExport" class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <a class="dropdown-item" href="{{ route('vendor.pharmacy-item.export', ['type' => 'excel', 'search' => request()->search, 'sort' => request()->sort, 'direction' => request()->direction]) }}">{{ translate('messages.Excel') }}</a>
                            <a class="dropdown-item" href="{{ route('vendor.pharmacy-item.export', ['type' => 'csv', 'search' => request()->search, 'sort' => request()->sort, 'direction' => request()->direction]) }}">{{ translate('messages.CSV') }}</a>
                        </div>
                    </div>
                    @if (\App\Support\Vendor\StoreContext::store()?->item_section)
                        <a href="{{ route('vendor.item.add-new') }}" class="btn btn--primary"><i class="tio-add"></i> {{ translate('messages.Add New') }}</a>
                    @endif
                </div>
            </div>

            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                        <tr>
                            @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.SL'), 'sortKey' => 'id'])
                            @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Item')])
                            @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Category')])
                            @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('General Info')])
                            @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('Selling Price'), 'sortKey' => 'price'])
                            @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Discount'), 'sortKey' => 'discount'])
                            @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Stock'), 'sortKey' => 'stock'])
                            @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Recommended')])
                            @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Status'), 'sortKey' => 'status'])
                            @include('admin-views.product.pharmacy-item.partials._sort-header', ['label' => translate('messages.Action'), 'class' => 'text-center'])
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($storeItems as $key => $storeItem)
                            @php($stock = max((int) $storeItem->stock, 0))
                            @php($isLowStock = $stockWarningLevel !== null && $stock <= (int) $stockWarningLevel)
                            <tr>
                                <td>{{ $key + $storeItems->firstItem() }}</td>
                                @include('admin-views.product.pharmacy-item.partials._item-cell', ['item' => $storeItem->item, 'viewUrl' => route('vendor.item.view', [$storeItem->item_id])])
                                <td class="font-size-sm">@include('admin-views.product.pharmacy-item.partials._general-info', ['item' => $storeItem->item])</td>
                                <td class="font-weight-bold">{{ \App\CentralLogics\Helpers::format_currency($storeItem->price) }}</td>
                                <td>{{ $storeItem->discount_type === 'percent' ? (float) $storeItem->discount.'%' : \App\CentralLogics\Helpers::format_currency($storeItem->discount) }}</td>
                                <td>
                                    <span class="itm-stock {{ $stock === 0 ? 'itm-stock--out' : ($isLowStock ? 'itm-stock--low' : '') }}">
                                        <span class="itm-stock__value">{{ $stock }}</span>
                                    </span>
                                    @if ($isLowStock)
                                        <span class="badge {{ $stock === 0 ? 'badge-soft-danger' : 'badge-soft-warning' }} ml-1"
                                            data-low-stock-indicator="true" data-item-id="{{ $storeItem->item_id }}">
                                            {{ $stock === 0 ? translate('messages.Out of stock') : translate('Low stock') }}
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <label class="toggle-switch toggle-switch-sm" for="store-item-recommended-{{ $storeItem->id }}">
                                        <input type="checkbox" class="toggle-switch-input redirect-url" id="store-item-recommended-{{ $storeItem->id }}"
                                            data-url="{{ route('vendor.item.recommended', [$storeItem->item_id, $storeItem->recommended ? 0 : 1]) }}"
                                            data-confirm-on="{{ translate('Recommend this item to customers?') }}"
                                            data-confirm-off="{{ translate('Remove this item from recommended?') }}"
                                            {{ $storeItem->recommended ? 'checked' : '' }}>
                                        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                    </label>
                                </td>
                                <td>
                                    <label class="toggle-switch toggle-switch-sm" for="store-item-status-{{ $storeItem->id }}">
                                        <input type="checkbox" class="toggle-switch-input redirect-url" id="store-item-status-{{ $storeItem->id }}"
                                            data-url="{{ route('vendor.item.status', [$storeItem->item_id, $storeItem->status ? 0 : 1]) }}"
                                            data-confirm-on="{{ translate('Turn this item on? Customers will be able to see and order it.') }}"
                                            data-confirm-off="{{ translate('Turn this item off? Customers will not see or order it.') }}"
                                            {{ $storeItem->status ? 'checked' : '' }}>
                                        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                    </label>
                                </td>
                                <td>
                                    <div class="btn--container justify-content-center">
                                        <a class="btn action-btn action-btn--view" href="{{ route('vendor.item.view', [$storeItem->item_id]) }}" title="{{ translate('messages.View') }}"><i class="tio-invisible"></i></a>
                                        <a class="btn action-btn action-btn--edit pharmacy-store-drawer-open" href="javascript:"
                                            data-url="{{ route('vendor.pharmacy-item.store-item.edit', [$storeItem->id]) }}" title="{{ translate('messages.Edit') }}"><i class="tio-edit"></i></a>
                                        <a class="btn action-btn action-btn--delete pharmacy-store-item-delete-btn" href="javascript:"
                                            data-id="pharmacy-store-item-delete-{{ $storeItem->id }}" title="{{ translate('messages.Remove') }}"><i class="tio-delete-outlined"></i></a>
                                        <form action="{{ route('vendor.item.delete', [$storeItem->item_id]) }}" method="post" id="pharmacy-store-item-delete-{{ $storeItem->id }}">
                                            @csrf @method('delete')
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if (count($storeItems) !== 0)
                <div class="page-area px-4 pb-3">{!! $storeItems->links() !!}</div>
            @else
                <div class="empty--data">
                    <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                    <h5>{{ translate('messages.No data found') }}</h5>
                </div>
            @endif
        </div>
    </div>

    @include('vendor-views.product.pharmacy-item.partials._confirm-modals')
    @include('vendor-views.product.pharmacy-item.partials._store-drawer-shell')
@endsection
