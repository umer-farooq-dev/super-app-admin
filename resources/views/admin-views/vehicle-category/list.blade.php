@extends('layouts.admin.app')

@section('title', translate('Vehicles category'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <div class="row align-items-center">
                <div class="col-sm mb-2 mb-sm-0">
                    <h1 class="page-header-title">
                        <i class="tio-car"></i>
                        <span>{{ translate('Vehicles category') }}</span>
                    </h1>
                </div>
            </div>
        </div>

        @if ($vehicles->total() === 0 && !request()->has('search'))
            <div class="card">
                <div class="card-body empty-state">
                    <img class="empty-state__icon" src="{{ asset('public/assets/admin/img/price-emty.png') }}"
                        alt="{{ translate('Vehicles category') }}">
                    <h5 class="empty-state__title">
                        {{ translate('messages.Currently You Dont Have Any Vehicles Category Setup') }}</h5>
                    <p class="empty-state__text">
                        {{ translate('messages.A vehicle category sets the delivery range, weight and package sizes a delivery man can take, and routes orders to the right riders.') }}
                    </p>
                    <a href="{{ route('admin.business-settings.zone.vehicle-category.create') }}" class="btn btn--primary">
                        <i class="tio-add-circle-outlined"></i> {{ translate('Add new') }}
                    </a>
                </div>
            </div>
        @else
            <div class="card">
                <div class="card-header py-2 border-0">
                    <div class="search--button-wrapper">
                        <form class="mr-auto">
                            <div class="input--group input-group input-group-merge input-group-flush">
                                <input type="search" name="search" class="form-control"
                                    value="{{ request()?->search ?? null }}"
                                    placeholder="{{ translate('Search by name') }}"
                                    aria-label="{{ translate('Search') }}" required>
                                <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                            </div>
                        </form>

                        <div class="hs-unfold">
                            <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                                href="javascript:;"
                                data-hs-unfold-options='{"target": "#vehicleCategoryExportDropdown","type": "css-animation"}'>
                                <i class="tio-download-to mr-1"></i> {{ translate('Export') }}
                            </a>
                            <div id="vehicleCategoryExportDropdown"
                                class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                                <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                                <a class="dropdown-item"
                                    href="{{ route('admin.business-settings.zone.vehicle-category.export', ['type' => 'excel', 'search' => request()->search]) }}">
                                    <img class="avatar avatar-xss avatar-4by3 mr-2"
                                        src="{{ asset('public/assets/admin') }}/svg/components/excel.svg" alt="">
                                    Excel
                                </a>
                                <a class="dropdown-item"
                                    href="{{ route('admin.business-settings.zone.vehicle-category.export', ['type' => 'csv', 'search' => request()->search]) }}">
                                    <img class="avatar avatar-xss avatar-4by3 mr-2"
                                        src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                        alt="">
                                    CSV
                                </a>
                            </div>
                        </div>

                        <a href="{{ route('admin.business-settings.zone.vehicle-category.create') }}"
                            class="btn btn--primary">
                            <i class="tio-add-circle-outlined"></i> {{ translate('Add new vehicle') }}
                        </a>
                    </div>
                </div>

                <div class="table-responsive datatable-custom">
                    <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                        <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{ translate('Vehicle Category') }}</th>
                                <th class="border-0 col--numeric">{{ translate('Coverage area') }}</th>
                                <th class="border-0 col--numeric">{{ translate('messages.Max. Weight') }}</th>
                                <th class="border-0">{{ translate('messages.Dimension') }}</th>
                                <th class="border-0 col--numeric">{{ translate('Deliverymen') }}</th>
                                <th class="border-0">{{ translate('Last updated') }}</th>
                                <th class="border-0">{{ translate('messages.Status') }}</th>
                                <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                            </tr>
                        </thead>

                        <tbody id="set-rows">
                            @foreach ($vehicles as $vehicle)
                                <tr>
                                    <td>
                                        <span class="line--limit-2 max-w-220px text-title"
                                            title="{{ $vehicle->type }}">{{ $vehicle->type }}</span>
                                        <small class="d-block text-muted">ID #{{ $vehicle->id }}</small>
                                    </td>
                                    <td class="col--numeric">{{ $coverageLabels[$vehicle->id] }}</td>
                                    <td class="col--numeric {{ $vehicle->max_weight === null ? 'text-muted' : '' }}">{{ $weightLabels[$vehicle->id] }}</td>
                                    <td>
                                        @if ($vehicle->dimensions->isNotEmpty())
                                            <div class="cell-chips max-w-220px">
                                                @foreach ($vehicle->dimensions as $dimension)
                                                    <span class="cell-chip">{{ $dimension->name }}</span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-muted">{{ translate('messages.N/A') }}</span>
                                        @endif
                                    </td>
                                    <td class="col--numeric {{ $vehicle->delivery_men_count ? 'text-title' : 'text-muted' }}">
                                        {{ $vehicle->delivery_men_count }}
                                    </td>
                                    <td>
                                        @if ($vehicle->updated_at)
                                            <span class="table-when">
                                                <span class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($vehicle->updated_at) }}</span>
                                                <span class="table-when__ago" title="{{ \App\CentralLogics\Helpers::time_date_format($vehicle->updated_at) }}">
                                                    {{ $vehicle->updated_at->diffForHumans() }}
                                                </span>
                                            </span>
                                        @else
                                            <span class="text-muted">{{ translate('messages.N/A') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <label class="toggle-switch toggle-switch-sm" for="status-{{ $vehicle->id }}">
                                            <input type="checkbox" class="toggle-switch-input dynamic-checkbox"
                                                id="status-{{ $vehicle->id }}" {{ $vehicle->status ? 'checked' : '' }}
                                                data-id="status-{{ $vehicle->id }}" data-type="status"
                                                data-image-on="{{ asset('public/assets/admin/img/status-ons.png') }}"
                                                data-image-off="{{ asset('public/assets/admin/img/off-danger.png') }}"
                                                data-title-on="{{ translate('Turn on the status?') }}"
                                                data-title-off="{{ translate('Turn off the status?') }}"
                                                data-text-on="<p>{{ translate('messages.Deliverymen in this category can receive orders.') }}</p>"
                                                data-text-off="<p>{{ translate('messages.Deliverymen in this category cannot receive orders.') }}</p>">
                                            <span class="toggle-switch-label">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                        </label>
                                        <form action="{{ route('admin.business-settings.zone.vehicle-category.status', [$vehicle->id, $vehicle->status ? 0 : 1]) }}"
                                            method="get" id="status-{{ $vehicle->id }}_form"></form>
                                    </td>
                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="btn action-btn action-btn--edit"
                                                href="{{ route('admin.business-settings.zone.vehicle-category.edit', [$vehicle->id]) }}"
                                                title="{{ translate('messages.Edit vehicle category') }}">
                                                <i class="tio-edit"></i>
                                            </a>
                                            <a class="btn action-btn action-btn--delete vehicle-delete-btn"
                                                href="javascript:" data-id="vehicle-{{ $vehicle->id }}"
                                                title="{{ translate('messages.Delete vehicle category') }}">
                                                <i class="tio-delete-outlined"></i>
                                            </a>
                                            <form action="{{ route('admin.business-settings.zone.vehicle-category.delete', [$vehicle->id]) }}"
                                                method="post" id="vehicle-{{ $vehicle->id }}">
                                                @csrf @method('delete')
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if (count($vehicles) !== 0)
                    <div class="page-area px-4 pb-3">{!! $vehicles->withQueryString()->links() !!}</div>
                @else
                    <div class="empty--data">
                        <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                        <h5>{{ translate('No data found') }}</h5>
                    </div>
                @endif
            </div>
        @endif
    </div>

    @include('admin-views.vehicle-category.partials._delete-modal')
@endsection

@push('script_2')
    <script>
        "use strict";

        let pendingDeleteFormId = null;

        $(document).on('click', '.vehicle-delete-btn', function () {
            pendingDeleteFormId = $(this).data('id');
            $('#vehicle-delete-modal').modal('show');
        });

        $(document).on('click', '#vehicle-delete-confirm', function () {
            if (pendingDeleteFormId) {
                $('#' + pendingDeleteFormId).submit();
            }
        });
    </script>
@endpush
