@extends('layouts.admin.app')

@section('title', translate('New Item Request'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/item-list.css') }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/items.png') }}" alt="">
                </span>
                <span>{{ translate('New Item Request') }}</span>
            </h1>
            <p class="text-muted font-size-sm mb-0 mt-1">
                {{ translate('messages.Items stores have submitted that are still waiting on the admin team.') }}
            </p>
        </div>

        <ul class="nav nav-tabs mb-3 border-0">
            <li class="nav-item">
                <a class="nav-link {{ $approval === 'pending' ? 'active' : '' }}" href="{{ route('admin.item.approval_list') }}">{{ translate('messages.Pending') }}</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $approval === 'rejected' ? 'active' : '' }}" href="{{ route('admin.item.approval_list', ['approval' => 'rejected']) }}">{{ translate('messages.Rejected') }}</a>
            </li>
        </ul>

        <div class="card" id="pharmacy-item-request-wrapper" data-ajax-region
            data-ajax-url="{{ url()->full() }}"
            data-ajax-links=".page-link, .list-reset-search"
            data-ajax-forms=".search-form">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    <h5 class="card-title">
                        {{ translate('Total Requests') }}
                        <span class="badge badge-soft-dark ml-2">{{ $items->total() }}</span>
                    </h5>
                    <form class="search-form">
                        <input type="hidden" name="approval" value="{{ $approval }}">
                        <div class="input--group input-group">
                            <input type="search" name="search" class="form-control" maxlength="191"
                                value="{{ request()?->search }}"
                                placeholder="{{ translate('messages.Search by item name') }}">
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
                            <th class="border-0">{{ translate('Requested By') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $key => $item)
                            @include('admin-views.product.pharmacy-item.partials._request-row', ['serial' => $key + $items->firstItem()])
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if (count($items) !== 0)
                <div class="page-area px-4 pb-3">
                    {!! $items->links() !!}
                </div>
            @else
                <div class="empty--data">
                    <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                    <h5>{{ translate('messages.No data found') }}</h5>
                </div>
            @endif
        </div>
    </div>

    @include('admin-views.product.pharmacy-item.partials._deny-modal')
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/pharmacy-item-list.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/pharmacy-item-list.js')) }}"></script>
@endpush
