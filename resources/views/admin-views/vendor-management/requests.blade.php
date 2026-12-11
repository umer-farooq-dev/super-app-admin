@extends('layouts.admin.app')

@section('title', translate('Vendor request'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <i class="tio-user-add"></i>
                <span>{{ translate('Vendor request') }}</span>
            </h1>
            <p class="page-header-desc">{{ translate('New vendor accounts waiting for approval, and the ones you denied.') }}</p>
        </div>

        <ul class="nav nav-tabs mb-3 border-0 nav--tabs">
            @foreach($tabs as $key => $label)
                <li class="nav-item">
                    <a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('admin.users.vendor.requests', ['tab' => $key]) }}">{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        <div class="card">
            <div class="card-header border-0 py-2 search--button-wrapper">
                <h5 class="card-title">
                    {{ translate('Request list') }}
                    <span class="badge badge-soft-dark ml-2">{{ $vendors->total() }}</span>
                </h5>
                <form action="{{ url()->current() }}" method="GET">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="input--group input-group input-group-merge input-group-flush">
                        <input type="search" name="search" value="{{ request('search') }}" class="form-control"
                               placeholder="{{ translate('Search by name, email or phone') }}" aria-label="{{ translate('Search') }}">
                        <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                    </div>
                </form>
                <a href="{{ route('admin.users.vendor.add-new') }}" class="btn btn--primary">
                    <i class="tio-add-circle"></i> {{ translate('Add new') }}
                </a>
            </div>

            <div class="table-responsive datatable-custom">
                <table class="font-size-sm table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                    <thead class="thead-light">
                    <tr>
                        <th>{{ translate('messages.sl') }}</th>
                        <th>{{ translate('Vendor info') }}</th>
                        <th>{{ translate('Contact info') }}</th>
                        <th>{{ translate('Date') }}</th>
                        <th>{{ translate('messages.Status') }}</th>
                        <th class="text-center">{{ translate('messages.Action') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($vendors as $key => $vendor)
                        <tr>
                            <td>{{ $vendors->firstItem() + $key }}</td>
                            <td>
                                <div class="table-rest-info">
                                    <img class="img--60 rounded onerror-image" data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                                         src="{{ $vendor->image_full_url ?? asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="">
                                    <div class="info"><div class="text--title">{{ trim($vendor->f_name.' '.$vendor->l_name) }}</div></div>
                                </div>
                            </td>
                            <td>
                                <span class="d-block">{{ $vendor->email }}</span>
                                <span class="d-block fs-12 text-muted">{{ $vendor->phone }}</span>
                            </td>
                            <td>
                                <span class="d-block">{{ translate('Requested') }}: {{ \App\CentralLogics\Helpers::date_format($vendor->created_at) }}</span>
                                @if($vendor->isDenied() && $vendor->denied_at)
                                    <span class="d-block fs-12 text-muted">{{ translate('Denied') }}: {{ \App\CentralLogics\Helpers::date_format($vendor->denied_at) }}</span>
                                @endif
                            </td>
                            <td>
                                @if($vendor->isDenied())
                                    <span class="badge badge-soft-danger">{{ translate('Denied') }}</span>
                                @elseif($vendor->isPendingApproval())
                                    <span class="badge badge-soft-info">{{ translate('messages.Pending') }}</span>
                                @else
                                    <span class="badge badge-soft-success">{{ translate('Approved') }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn btn-sm action-btn action-btn--view" href="javascript:"
                                       data-drawer-url="{{ route('admin.users.vendor.request-drawer', $vendor->id) }}" title="{{ translate('View') }}">
                                        <i class="tio-visible-outlined"></i>
                                    </a>
                                    {{-- An approved row has nothing left to decide here: it keeps View only, and the
                                         status switch on All Vendors is what takes an approved vendor back off. --}}
                                    @unless($vendor->isApproved())
                                        <a class="btn btn-sm action-btn action-btn--edit form-alert" href="javascript:" title="{{ translate('Approve') }}"
                                           data-id="approve-vendor-{{ $vendor->id }}" data-message="{{ translate('Want to approve this vendor?') }}">
                                            <i class="tio-done"></i>
                                        </a>
                                        <form action="{{ route('admin.users.vendor.approve', $vendor->id) }}" method="post" id="approve-vendor-{{ $vendor->id }}">@csrf</form>
                                    @endunless
                                    @if($vendor->isDenied())
                                        <a class="btn btn-sm action-btn action-btn--delete form-alert" href="javascript:" title="{{ translate('Delete') }}"
                                           data-id="delete-vendor-{{ $vendor->id }}" data-message="{{ translate('Want to delete this vendor request?') }}">
                                            <i class="tio-delete-outlined"></i>
                                        </a>
                                        <form action="{{ route('admin.users.vendor.delete', $vendor->id) }}" method="post" id="delete-vendor-{{ $vendor->id }}">@csrf @method('delete')</form>
                                    @elseif($vendor->isPendingApproval())
                                        <a class="btn btn-sm action-btn action-btn--delete" href="javascript:" title="{{ translate('Deny') }}"
                                           data-deny-url="{{ route('admin.users.vendor.deny', $vendor->id) }}"
                                           data-deny-title="{{ translate('Deny The Vendor Request?') }}"
                                           data-deny-text="{{ translate('Are you sure to deny the vendor request? After you deny it, you will find it in the denied list.') }}">
                                            <i class="tio-clear"></i>
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5">{{ translate('No data found') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @include('admin-views.vendor-management.partials._pagination', ['paginator' => $vendors, 'keep' => ['tab', 'search']])
        </div>
    </div>

    @include('admin-views.vendor-management.partials._drawer_and_deny')
@endsection
