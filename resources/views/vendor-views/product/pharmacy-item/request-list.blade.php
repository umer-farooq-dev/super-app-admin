@extends('layouts.vendor.app')

@section('title', translate('New Item Request'))

@include('vendor-views.product.pharmacy-item.partials._page-assets')

@section('content')
    @if (session('pharmacy_request_submitted'))
        <span id="pharmacy-request-submitted" class="d-none"
            data-title="{{ translate('messages.Items Request Successfully Submitted') }}"
            data-message="{{ translate('messages.Please wait for admin approval') }}"></span>
    @endif
    <div class="content container-fluid">
        @include('vendor-views.product.pharmacy-item.partials._page-header', [
            'title' => translate('New Item Request'),
            'subtitle' => translate('messages.Items you have submitted that are still waiting on the admin team.'),
        ])

        <ul class="nav nav-tabs mb-3 border-0">
            <li class="nav-item"><a class="nav-link {{ $approval === 'pending' ? 'active' : '' }}" href="{{ route('vendor.item.pending_item_list') }}">{{ translate('messages.Pending') }}</a></li>
            <li class="nav-item"><a class="nav-link {{ $approval === 'rejected' ? 'active' : '' }}" href="{{ route('vendor.item.pending_item_list', ['approval' => 'rejected']) }}">{{ translate('messages.Rejected') }}</a></li>
        </ul>

        <div class="card" id="vendor-pharmacy-request-list" data-ajax-region data-ajax-url="{{ url()->full() }}" data-ajax-links=".page-link, .list-reset-search" data-ajax-forms=".search-form">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    <h5 class="card-title">{{ translate('Total Requests') }} <span class="badge badge-soft-dark ml-2">{{ $items->total() }}</span></h5>
                    <form class="search-form">
                        <input type="hidden" name="approval" value="{{ $approval }}">
                        <div class="input--group input-group">
                            <input type="search" name="search" class="form-control" maxlength="191" value="{{ request()?->search }}" placeholder="{{ translate('messages.Search by item name') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if (\App\Support\Vendor\StoreContext::store()?->item_section)
                        <a href="{{ route('vendor.item.add-new') }}" class="btn btn--primary"><i class="tio-add"></i> {{ translate('messages.Add New') }}</a>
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
                            <th class="border-0">{{ translate('messages.Status') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $key => $item)
                            <tr>
                                <td>{{ $key + $items->firstItem() }}</td>
                                @include('admin-views.product.pharmacy-item.partials._item-cell', ['viewUrl' => route('vendor.item.edit', [$item->id])])
                                <td class="font-size-sm">@include('admin-views.product.pharmacy-item.partials._general-info')</td>
                                <td class="font-weight-bold">{{ \App\CentralLogics\Helpers::format_currency($item->price) }}</td>
                                <td>
                                    @if ($item->pharmacy_item_details?->is_rejected)
                                        <span class="badge badge-soft-danger">{{ translate('messages.Rejected') }}</span>
                                        <span class="d-block fs-12 text-danger max-w-220px text-wrap">{{ $item->pharmacy_item_details->note }}</span>
                                    @else
                                        <span class="badge badge-soft-warning">{{ translate('messages.Pending') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--container justify-content-center">
                                        <a class="btn action-btn action-btn--edit" href="{{ route('vendor.item.edit', [$item->id]) }}" title="{{ translate('messages.Edit') }}"><i class="tio-edit"></i></a>
                                        <a class="btn action-btn action-btn--delete pharmacy-item-delete-btn" href="javascript:" data-id="pharmacy-item-delete-{{ $item->id }}" title="{{ translate('messages.Delete') }}"><i class="tio-delete-outlined"></i></a>
                                        <form action="{{ route('vendor.item.delete', [$item->id]) }}" method="post" id="pharmacy-item-delete-{{ $item->id }}">@csrf @method('delete')</form>
                                    </div>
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

    @include('vendor-views.product.pharmacy-item.partials._confirm-modals')
@endsection
