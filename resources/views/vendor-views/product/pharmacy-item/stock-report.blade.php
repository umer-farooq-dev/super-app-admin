@extends('layouts.vendor.app')

@section('title', translate('Low Stock List'))

@include('vendor-views.product.pharmacy-item.partials._page-assets')

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/outline/report.svg') }}" alt=""></span>
                <span>{{ translate('Low Stock List') }} <span class="badge badge-soft-secondary">{{ $storeItems->total() }}</span></span>
            </h1>
        </div>
        <div class="card">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    <form class="search-form mr-auto">
                        <div class="input-group input--group">
                            <input type="search" name="search" class="form-control" maxlength="191" value="{{ request()->query('search') }}" placeholder="{{ translate('messages.Search by item name') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                        <tr>
                            <th class="border-0">{{ translate('messages.SL') }}</th>
                            <th class="border-0">{{ translate('messages.Item') }}</th>
                            <th class="border-0">{{ translate('Current Stock') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($storeItems as $key => $storeItem)
                            <tr>
                                <td>{{ $key + $storeItems->firstItem() }}</td>
                                <td>{{ $storeItem->item?->name }}</td>
                                <td>
                                    @if ($storeItem->stock <= 0)
                                        <span class="badge badge-soft-danger">{{ translate('messages.Out of stock') }}</span>
                                    @else
                                        <span class="text-title font-semibold">{{ $storeItem->stock }}</span>
                                    @endif
                                    @foreach ($storeItem->variations ?? [] as $variation)
                                        <span class="d-block fs-12 text-muted">{{ $variation['type'] }} : {{ $variation['stock'] }}</span>
                                    @endforeach
                                </td>
                                <td class="text-center">
                                    <a class="btn action-btn action-btn--edit pharmacy-stock-edit-btn" href="javascript:"
                                        data-url="{{ route('vendor.item.get_stock', ['id' => $storeItem->item_id]) }}"><i class="tio-edit"></i></a>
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

    <div class="modal fade" id="pharmacy-stock-modal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" id="pharmacy-stock-modal-content"></div>
        </div>
    </div>
@endsection
