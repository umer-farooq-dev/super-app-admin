@extends('layouts.vendor.app')

@section('title', translate('Item Gallery'))

@include('vendor-views.product.pharmacy-item.partials._page-assets')

@section('content')
    <div class="content container-fluid">
        @include('vendor-views.product.pharmacy-item.partials._page-header', [
            'title' => translate('Item Gallery'),
            'subtitle' => translate('messages.Approved medicines you can add to your store with your own price and stock.'),
        ])

        <div class="card" id="vendor-pharmacy-gallery-list" data-ajax-region data-ajax-url="{{ url()->full() }}" data-ajax-links=".page-link, .list-reset-search" data-ajax-forms=".search-form">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    <h5 class="card-title">{{ translate('Total Items') }} <span class="badge badge-soft-dark ml-2">{{ $items->total() }}</span></h5>
                    <form class="search-form">
                        <div class="input--group input-group">
                            <input type="search" name="search" class="form-control" maxlength="191" value="{{ request()?->search }}" placeholder="{{ translate('messages.Search by item name') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if (request()->input('search'))
                        <a class="btn btn--primary list-reset-search" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif
                </div>
            </div>
            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                        <tr>
                            <th class="border-0">{{ translate('messages.SL') }}</th>
                            <th class="border-0">{{ translate('messages.Item') }}</th>
                            <th class="border-0">{{ translate('messages.Category') }}</th>
                            <th class="border-0">{{ translate('General Info') }}</th>
                            <th class="border-0">{{ translate('Base Price') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $key => $item)
                            <tr>
                                <td>{{ $key + $items->firstItem() }}</td>
                                @include('admin-views.product.pharmacy-item.partials._item-cell', ['viewUrl' => 'javascript:'])
                                <td class="font-size-sm">@include('admin-views.product.pharmacy-item.partials._general-info')</td>
                                <td class="font-weight-bold">{{ \App\CentralLogics\Helpers::format_currency($item->price) }}</td>
                                <td class="text-center">
                                    @if (\App\Support\Vendor\StoreContext::store()?->item_section)
                                    <button type="button" class="btn btn-sm btn--primary pharmacy-store-drawer-open"
                                        data-url="{{ route('vendor.pharmacy-item.store-item.create', [$item->id]) }}">
                                        <i class="tio-add"></i> {{ translate('Add To My Store') }}
                                    </button>
                                    @else
                                    <span class="text-muted">&mdash;</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if (count($items) !== 0)
                <div class="page-area px-4 pb-3">{!! $items->links() !!}</div>
            @else
                <div class="empty--data">
                    <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                    <h5>{{ translate('messages.No data found') }}</h5>
                </div>
            @endif
        </div>
    </div>

    @include('vendor-views.product.pharmacy-item.partials._store-drawer-shell')
@endsection
