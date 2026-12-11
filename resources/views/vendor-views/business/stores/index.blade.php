@extends('layouts.vendor.app')

@section('title', translate('Stores'))

@push('css_or_js')
    {{-- Store list, measured off the design frame (Figma 28626:10725): a 1348-wide table. --}}
    @include('vendor-views.business.stores._table_design', [
        'scope' => 'business-store-list',
        'minWidth' => 1348,
        'columns' => [70, 220, 288, 170, 120, 120, 120, 120, 120],
    ])
@endpush

@section('content')
    <div class="content container-fluid" id="business-store-list">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h1 class="page-header-title mb-0"><i class="tio-shop-outlined"></i> <span>{{ translate('Stores') }}</span></h1>
            <a href="{{ route('vendor.business.stores.create') }}" class="btn btn--primary"><i class="tio-add-circle"></i> {{ translate('Add new store') }}</a>
        </div>

        <div class="card">
            <div class="card-header border-0 py-2 search--button-wrapper">
                <h5 class="card-title">{{ translate('Stores list') }} <span class="badge badge-soft-dark ml-2">{{ $stores->total() }}</span></h5>
                @include('vendor-views.business.stores._search')
            </div>

            @if($stores->total() === 0 && ! request()->filled('search'))
                <div class="card-body text-center py-5 empty--data">
                    <img src="{{ asset('public/assets/admin/img/empty.png') }}" alt="">
                    <h5 class="mt-3">{{ translate('No store yet') }}</h5>
                    <p class="text-muted">{{ translate('Approved stores show up here. New ones wait in the requested list until the admin approves them.') }}</p>
                </div>
            @else
                <div class="table-responsive datatable-custom">
                    <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                        <thead class="thead-light">
                        <tr>
                            <th>{{ translate('messages.sl') }}</th>
                            <th>{{ translate('Store info') }}</th>
                            <th>{{ translate('Zone & address') }}</th>
                            <th>{{ translate('Business plan') }}</th>
                            <th class="text-center">{{ translate('Total item') }}</th>
                            <th class="text-center">{{ translate('messages.Orders') }}</th>
                            <th>{{ translate('Joined') }}</th>
                            <th>{{ translate('messages.Status') }}</th>
                            <th class="text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($stores as $key => $store)
                            <tr>
                                <td>{{ $stores->firstItem() + $key }}</td>
                                <td>@include('vendor-views.business.stores._store_cell')</td>
                                <td>
                                    <span class="d-block text-title">{{ $store->zone?->name ?? translate('messages.N/A') }}</span>
                                    <span class="d-block fs-12 text-muted max-w-200px text-truncate" title="{{ $store->address }}">{{ $store->address }}</span>
                                </td>
                                <td>
                                    <span class="d-block text-truncate" title="{{ $rows[$store->id]['plan'] }}">{{ $rows[$store->id]['plan'] }}</span>
                                    @if($rows[$store->id]['planNote'])
                                        <span class="d-block fs-12 text-muted text-truncate">{{ $rows[$store->id]['planNote'] }}</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    {{ $rows[$store->id]['catalogue'] }}
                                    <span class="d-block fs-12 text-muted">{{ $rows[$store->id]['catalogueLabel'] }}</span>
                                </td>
                                <td class="text-center">{{ $rows[$store->id]['orders'] }}</td>
                                <td>{{ $rows[$store->id]['createdAt'] }}</td>
                                <td>@include('vendor-views.business.stores._active_toggle')</td>
                                <td>@include('vendor-views.business.stores._actions')</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center py-5">{{ translate('No data found') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="page-area px-4 pb-3">{!! $stores->links() !!}</div>
            @endif
        </div>
    </div>
@endsection
