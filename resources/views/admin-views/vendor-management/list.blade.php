@extends('layouts.admin.app')

@section('title', translate('All vendors'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <i class="tio-shop-outlined"></i>
                <span>{{ translate('All vendors') }}</span>
            </h1>
            <p class="page-header-desc">{{ translate('Every approved vendor account and how many stores each one owns.') }}</p>
        </div>

        <div class="card">
            @if($vendors->total() === 0 && ! request()->filled('search'))
                <div class="card-body empty-state">
                    <img class="empty-state__icon" src="{{ asset('public/assets/admin/img/empty.png') }}" alt="{{ translate('No vendors yet') }}">
                    <h5 class="empty-state__title">{{ translate('No vendors yet') }}</h5>
                    <p class="empty-state__text">{{ translate('Add a vendor account, then add their stores from the vendor\'s page.') }}</p>
                    <a href="{{ route('admin.users.vendor.add-new') }}" class="btn btn--primary">
                        <i class="tio-add-circle-outlined"></i> {{ translate('Add new vendor') }}
                    </a>
                </div>
            @else
                <div class="card-header border-0 py-2 search--button-wrapper">
                    <h5 class="card-title">
                        {{ translate('Vendor list') }}
                        <span class="badge badge-soft-dark ml-2">{{ $vendors->total() }}</span>
                    </h5>
                    <form action="{{ url()->current() }}" method="GET">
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
                            <th>{{ translate('Operating zone & address') }}</th>
                            <th>{{ translate('Joined') }}</th>
                            <th class="col--numeric">{{ translate('Total store') }}</th>
                            <th>{{ translate('messages.Status') }}</th>
                            <th class="text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($vendors as $key => $vendor)
                            <tr>
                                <td>{{ $vendors->firstItem() + $key }}</td>
                                <td>
                                    <a href="{{ route('admin.users.vendor.view', $vendor->id) }}" class="table-rest-info">
                                        <img class="img--60 rounded onerror-image"
                                             data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                                             src="{{ $vendor->image_full_url ?? asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="{{ $vendor->f_name }}">
                                        <div class="info">
                                            <div class="text--title">{{ trim($vendor->f_name.' '.$vendor->l_name) }}</div>
                                            <div class="font-light">{{ $vendor->phone }}</div>
                                        </div>
                                    </a>
                                </td>
                                <td>
                                    <span class="d-block text-title">{{ $vendor->zone?->name ?? translate('messages.N/A') }}</span>
                                    <span class="d-block fs-12 text-muted max-w-200px text-truncate" title="{{ $vendor->address }}">{{ $vendor->address }}</span>
                                </td>
                                <td data-order="{{ $vendor->created_at }}">{{ \App\CentralLogics\Helpers::date_format($vendor->created_at) }}</td>
                                <td class="col--numeric">
                                    <span class="d-block text-title font-semibold">{{ $vendor->stores_count }}</span>
                                    @if($vendor->pending_stores_count)
                                        <span class="d-block fs-12 text-muted">{{ translate('Pending') }}: {{ $vendor->pending_stores_count }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="status-toggle" data-status="{{ $vendor->status ? 1 : 0 }}">
                                        <label class="toggle-switch toggle-switch-sm mb-0" for="vendorStatus{{ $vendor->id }}">
                                            <input type="checkbox" class="toggle-switch-input status_change_alert" id="vendorStatus{{ $vendor->id }}"
                                                   data-url="{{ route('admin.users.vendor.status', [$vendor->id, $vendor->status ? 0 : 1]) }}"
                                                   data-message="{{ $vendor->status
                                                        ? translate('Turning this vendor off signs them out and hides all their stores.')
                                                        : translate('Want to turn this vendor on?') }}"
                                                   {{ $vendor->status ? 'checked' : '' }}>
                                            <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                        </label>
                                        <span class="status-toggle__text" aria-live="polite">
                                            {{ $vendor->status ? translate('messages.Active') : translate('messages.Inactive') }}
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div class="btn--container justify-content-center">
                                        <a class="btn btn-sm action-btn action-btn--view" href="{{ route('admin.users.vendor.view', $vendor->id) }}" title="{{ translate('View') }}">
                                            <i class="tio-visible-outlined"></i>
                                        </a>
                                        <a class="btn btn-sm action-btn action-btn--edit" href="{{ route('admin.users.vendor.edit', $vendor->id) }}" title="{{ translate('Edit') }}">
                                            <i class="tio-edit"></i>
                                        </a>
                                        <a class="btn btn-sm action-btn action-btn--delete form-alert" href="javascript:"
                                           data-id="vendor-{{ $vendor->id }}"
                                           data-message="{{ translate('Deleting a vendor removes all their stores too.') }}"
                                           title="{{ translate('Delete') }}">
                                            <i class="tio-delete-outlined"></i>
                                        </a>
                                        <form action="{{ route('admin.users.vendor.delete', $vendor->id) }}" method="post" id="vendor-{{ $vendor->id }}">
                                            @csrf @method('delete')
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5">{{ translate('No data found') }}</td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @include('admin-views.vendor-management.partials._pagination', ['paginator' => $vendors, 'keep' => ['search']])
            @endif
        </div>
    </div>
@endsection
