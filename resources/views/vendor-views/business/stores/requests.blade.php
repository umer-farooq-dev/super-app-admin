@extends('layouts.vendor.app')

@section('title', translate('Requested list'))

@push('css_or_js')
    {{-- Requested list, measured off the design frame (Figma 28626:10353), less the Status column:
         a store under review has nothing to open or close, so its toggle only ever sat disabled. --}}
    @include('vendor-views.business.stores._table_design', [
        'scope' => 'business-store-requests',
        'minWidth' => 902,
        'columns' => [70, 220, 232, 120, 140, 120],
    ])
@endpush

@section('content')
    <div class="content container-fluid" id="business-store-requests">
        <div class="page-header">
            <h1 class="page-header-title"><i class="tio-shop-outlined"></i> <span>{{ translate('Requested list') }}</span></h1>
        </div>

        <div class="card">
            <div class="card-header border-0 py-2 search--button-wrapper">
                <h5 class="card-title">{{ translate('Request list') }} <span class="badge badge-soft-dark ml-2">{{ $stores->total() }}</span></h5>
                @include('vendor-views.business.stores._search')
            </div>

            @if($stores->total() === 0 && ! request()->filled('search'))
                <div class="card-body text-center py-5 empty--data">
                    <img src="{{ asset('public/assets/admin/img/empty.png') }}" alt="">
                    <h5 class="mt-3">{{ translate('No store requests') }}</h5>
                    <p class="text-muted">{{ translate('Stores waiting for the admin show up here.') }}</p>
                </div>
            @else
                <div class="table-responsive datatable-custom">
                    <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                        <thead class="thead-light">
                        <tr>
                            <th>{{ translate('messages.sl') }}</th>
                            <th>{{ translate('Store info') }}</th>
                            <th>{{ translate('Zone & address') }}</th>
                            <th class="text-center">{{ translate('Total item') }}</th>
                            <th>{{ translate('Approval status') }}</th>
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
                                <td class="text-center">
                                    {{ $rows[$store->id]['catalogue'] }}
                                    <span class="d-block fs-12 text-muted">{{ $rows[$store->id]['catalogueLabel'] }}</span>
                                </td>
                                <td>
                                    <span class="badge badge-soft-info">{{ translate('messages.Pending') }}</span>
                                    {{-- Only offered to a store that has no plan yet. Swapping a plan that was
                                         already paid for is refused by StoreController::savePlan(), and a store
                                         cannot exist without one, so for every other store this link led to a
                                         form that could only ever error (Vendor-9). --}}
                                    @if($store->store_business_model === 'none')
                                        <a class="d-block fs-12 mt-1" href="{{ route('vendor.business.stores.plan', $store->id) }}">{{ translate('Choose business plan') }}</a>
                                    @endif
                                </td>
                                <td>@include('vendor-views.business.stores._actions')</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center py-5">{{ translate('No data found') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="page-area px-4 pb-3">{!! $stores->links() !!}</div>
            @endif
        </div>
    </div>
@endsection
