@extends('layouts.admin.app')

@section('title', translate('Parcel cancellation setup'))

@section('parcel_cancellation')
    active
@endsection

@push('css_or_js')
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    @php($cancellation_types = ['before_pickup' => translate('Before pickup'), 'after_pickup' => translate('After pickup')])
    @php($user_types = ['customer' => translate('Customer'), 'deliveryman' => translate('Deliveryman'), 'admin' => translate('Admin'), 'vendor' => translate('Vendor')])

    <div id="content-disable" class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/package.svg') }}" alt="">
                </span>
                <span>
                    {{ translate('Parcel cancellation setup') }}
                </span>
            </h1>
        </div>

        <div class="row g-3">
            @if ($parcel_cancellation_status)
                <div class="col-12">
                    <div class="tps-card">
                        <form action="{{ route('admin.parcel.cancellationSettingsUpdate') }}" method="post">
                            @csrf
                            @method('put')
                            <div class="tps-card__head">
                                <span class="tps-card__brand"><i class="tio-clear-circle-outlined"></i></span>
                                <div class="tps-card__titles">
                                    <h2 class="tps-card__title">{{ translate('Cancellation rules') }}</h2>
                                </div>
                            </div>
                            <div class="tps-card__body">
                                <div class="tps-group">
                                    <p class="tps-group__label">{{ translate('Basic setup') }}</p>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <div class="tps-field">
                                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                                    <label class="tps-field__label mb-0" for="return_fee">
                                                        {{ translate('Return fee') }} (%)
                                                        <span class="tps-req">*</span>
                                                    </label>
                                                    <label class="toggle-switch toggle-switch-sm m-0"
                                                        for="return_fee_status">
                                                        <input id="return_fee_status" type="checkbox" value="1"
                                                            name="return_fee_status" class="toggle-switch-input"
                                                            {{ $parcel_cancellation_basic_setup['return_fee_status'] ?? null ? 'checked' : '' }}>
                                                        <span class="toggle-switch-label">
                                                            <span class="toggle-switch-indicator"></span>
                                                        </span>
                                                    </label>
                                                </div>
                                                <input type="number" name="return_fee" id="return_fee" min="0"
                                                    max="100" step="0.01"
                                                    value="{{ $parcel_cancellation_basic_setup['return_fee'] ?? '' }}"
                                                    class="form-control {{ $parcel_cancellation_basic_setup['return_fee_status'] ?? null ? '' : 'disabled' }}"
                                                    placeholder="{{ translate('Ex') }}: 10"
                                                    {{ $parcel_cancellation_basic_setup['return_fee_status'] ?? null ? 'required' : '' }}>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="tps-field">
                                                <span class="tps-field__label">
                                                    {{ translate('If the deliveryman cancels the delivery after pickup') }}
                                                </span>
                                                <div class="tps-toggle-row">
                                                    <div class="custom-control custom-checkbox tps-toggle-row__head">
                                                        <input type="checkbox" value="1"
                                                            name="do_not_charge_return_fee_on_deliveryman_cancel"
                                                            class="custom-control-input"
                                                            id="do_not_charge_return_fee_on_deliveryman_cancel"
                                                            {{ $parcel_cancellation_basic_setup['do_not_charge_return_fee_on_deliveryman_cancel'] ?? null ? 'checked' : '' }}>
                                                        <label class="custom-control-label"
                                                            for="do_not_charge_return_fee_on_deliveryman_cancel">
                                                            <span class="tps-toggle-row__title">
                                                                {{ translate('Do not charge any return fee to customer') }}
                                                            </span>
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="tps-group">
                                    <div class="d-flex align-items-center gap-2 mb-3">
                                        <p class="tps-group__label mb-0">
                                            {{ translate('Parcel return time and fee') }}</p>
                                        <label class="toggle-switch toggle-switch-sm m-0"
                                            for="return_time_fee_status">
                                            <input id="return_time_fee_status" name="status" type="checkbox"
                                                value="1" class="toggle-switch-input"
                                                aria-label="{{ translate('Status') }}"
                                                {{ $parcel_return_time_fee['status'] ?? null ? 'checked' : '' }}>
                                            <span class="toggle-switch-label">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                        </label>
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <div class="tps-field">
                                                <label class="tps-field__label" for="parcel_return_time">
                                                    {{ translate('Set time') }}
                                                    <span class="tps-req">*</span>
                                                </label>
                                                <div class="input-group">
                                                    <input type="number" name="parcel_return_time"
                                                        id="parcel_return_time" min="0"
                                                        value="{{ $parcel_return_time_fee['parcel_return_time'] ?? '' }}"
                                                        class="form-control disableClass {{ $parcel_return_time_fee['status'] ?? null ? '' : 'disabled' }}"
                                                        placeholder="{{ translate('Ex') }}: 10">
                                                    <div class="input-group-append">
                                                        <span class="input-group-text">{{ translate('Day') }}</span>
                                                    </div>
                                                </div>
                                                <input type="hidden" name="return_time_type" value="day">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="tps-field">
                                                <label class="tps-field__label" for="return_fee_for_dm">
                                                    {{ translate('Return fee for driver if time exceeds') }}
                                                    ({{ \App\CentralLogics\Helpers::currency_symbol() }})
                                                    <span class="tps-req">*</span>
                                                </label>
                                                <input type="number" name="return_fee_for_dm" id="return_fee_for_dm"
                                                    min="0" max="999999999" step="0.01"
                                                    value="{{ $parcel_return_time_fee['return_fee_for_dm'] ?? '' }}"
                                                    class="form-control disableClass {{ $parcel_return_time_fee['status'] ?? null ? '' : 'disabled' }}"
                                                    placeholder="{{ translate('Ex') }}: 10">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="tps-card__foot">
                                <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i>
                                    {{ translate('Reset') }}</button>
                                <button type="submit" class="btn btn--primary"><i class="tio-save"></i>
                                    {{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <div class="col-12">
                <div class="tps-card">
                    <form action="{{ route('admin.parcel.cancellationReason') }}" method="post"
                        class="custom-validation">
                        @csrf
                        @method('post')
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-chat-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Add a cancellation reason') }}</h2>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            @if ($language)
                                <ul class="nav nav-tabs mb-3 border-0">
                                    <li class="nav-item">
                                        <a class="nav-link lang_link active" href="#"
                                            id="default-link">{{ translate('Default') }}</a>
                                    </li>
                                    @foreach ($language as $lang)
                                        <li class="nav-item">
                                            <a class="nav-link lang_link" href="#"
                                                id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            <div class="row g-3">
                                <div class="col-lg-6 lang_form default-form" id="default-form">
                                    <div class="tps-field">
                                        <div class="error-wrapper">
                                            <label class="tps-field__label" for="default_reason">
                                                {{ translate('Parcel cancellation reason') }}
                                                ({{ translate('Default') }})
                                                <span class="tps-req">*</span>
                                            </label>
                                            <textarea rows="1" name="reason[]" id="default_reason" data-target="#char-count" maxlength="150"
                                                class="form-control char-counter" placeholder="{{ translate('Type the reason') }}" required>{{ old('reason.0') }}</textarea>
                                        </div>
                                        <small id="char-count" class="tps-field__hint text-right d-block"></small>
                                    </div>
                                    <input type="hidden" name="lang[]" value="default">
                                </div>

                                @if ($language)
                                    @foreach ($language as $key => $lang)
                                        <div class="col-lg-6 d-none lang_form" id="{{ $lang }}-form">
                                            <div class="tps-field">
                                                <label class="tps-field__label" for="{{ $lang }}_reason">
                                                    {{ translate('Parcel cancellation reason') }}
                                                    ({{ strtoupper($lang) }})
                                                    <span class="tps-opt">{{ translate('Optional') }}</span>
                                                </label>
                                                <textarea rows="1" name="reason[]" id="{{ $lang }}_reason" data-target="#char-count-{{ $lang }}"
                                                    maxlength="150" class="form-control char-counter" placeholder="{{ translate('Type the reason') }}">{{ old('reason.' . ($key + 1)) }}</textarea>
                                                <small id="char-count-{{ $lang }}"
                                                    class="tps-field__hint text-right d-block"></small>
                                            </div>
                                            <input type="hidden" name="lang[]" value="{{ $lang }}">
                                        </div>
                                    @endforeach
                                @endif

                                <div class="col-sm-6 col-lg-3">
                                    <div class="tps-field">
                                        <label class="tps-field__label" for="cancellation_type">
                                            {{ translate('Cancellation type') }}
                                            <span class="tps-req">*</span>
                                        </label>
                                        <select name="cancellation_type" id="cancellation_type"
                                            class="custom-select" required>
                                            <option value="" selected disabled>
                                                {{ translate('Select cancellation type') }}</option>
                                            @foreach ($cancellation_types as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-6 col-lg-3">
                                    <div class="tps-field">
                                        <label class="tps-field__label" for="user_type">
                                            {{ translate('User type') }}
                                            <span class="tps-req">*</span>
                                        </label>
                                        <select name="user_type" id="user_type" class="custom-select" required>
                                            <option value="" selected disabled>{{ translate('Select user type') }}
                                            </option>
                                            <option value="customer">{{ $user_types['customer'] }}</option>
                                            <option value="deliveryman">{{ $user_types['deliveryman'] }}</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="tps-card__foot">
                            <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i>
                                {{ translate('Reset') }}</button>
                            <button type="submit" class="btn btn--primary"><i class="tio-add-circle"></i>
                                {{ translate('Add now') }}</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-12">
                <div class="card">
                    <div class="card-header py-2 border-0">
                        <div class="search--button-wrapper">
                            @include('partials._table-head', [
                                'title' => translate('Cancellation reason list'),
                                'count' => $cancellationReasons->total(),
                                'count_id' => 'itemCount',
                            ])
                            <form class="search-form w-340-lg">
                                <div class="input-group input--group">
                                    <input type="search" name="search" value="{{ request('search') }}"
                                        class="form-control h--40px" placeholder="{{ translate('Search reasons') }}"
                                        aria-label="{{ translate('Search reasons') }}">
                                    @if (request('module_id'))
                                        <input type="hidden" name="module_id" value="{{ request('module_id') }}">
                                    @endif
                                    <button type="submit" class="btn btn--primary h--40px"><i
                                            class="tio-search"></i></button>
                                </div>
                            </form>
                            @if (request('search'))
                                <a class="btn btn--primary ml-2"
                                    href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i
                                        class="tio-refresh"></i> {{ translate('Reset') }}</a>
                            @endif
                            <div class="hs-unfold mr-2">
                                <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                                    href="javascript:;"
                                    data-hs-unfold-options='{
                                        "target": "#usersExportDropdown",
                                        "type": "css-animation"
                                    }'>
                                    <i class="tio-download-to mr-1 text-title"></i> {{ translate('Export') }}
                                </a>
                                <div id="usersExportDropdown"
                                    class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                                    <span class="dropdown-header">{{ translate('Download options') }}</span>
                                    <a id="export-excel" class="dropdown-item"
                                        href="{{ route('admin.parcel.cancellationReasonExport', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                                            src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                            alt="Image Description">
                                        Excel
                                    </a>
                                    <a id="export-csv" class="dropdown-item"
                                        href="{{ route('admin.parcel.cancellationReasonExport', array_merge(request()->query(), ['type' => 'csv'])) }}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                                            src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                            alt="Image Description">
                                        CSV
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="table-responsive datatable-custom">
                        <table
                            class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                            <thead class="thead-light">
                                <tr>
                                    <th class="border-0">{{ translate('Reason') }}</th>
                                    <th class="border-0">{{ translate('Cancellation type') }}</th>
                                    <th class="border-0">{{ translate('User type') }}</th>
                                    <th class="border-0 text-center">{{ translate('Status') }}</th>
                                    <th class="border-0 text-center">{{ translate('Action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($cancellationReasons as $item)
                                    <tr>
                                        <td>
                                            <span class="d-block fs-14 text-title max-w-250 line--limit-2"
                                                title="{{ $item->reason }}">
                                                {{ Str::limit($item->reason, 60, '...') }}
                                            </span>
                                            <span class="text-muted font-size-sm">#{{ $item->id }}</span>
                                        </td>
                                        <td>
                                            <span class="cell-chip">
                                                {{ $cancellation_types[$item->cancellation_type] ?? translate('N/A') }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="cell-chip">
                                                {{ $user_types[$item->user_type] ?? translate('N/A') }}
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <label class="toggle-switch toggle-switch-sm"
                                                for="reasonStatus{{ $item->id }}">
                                                <input type="checkbox" id="reasonStatus{{ $item->id }}"
                                                    class="toggle-switch-input redirect-url" data-url-fixed
                                                    data-url="{{ route('admin.parcel.cancellationReasonStatus', [$item->id]) }}"
                                                    {{ $item->status == 1 ? 'checked' : '' }}>
                                                <span class="toggle-switch-label mx-auto">
                                                    <span class="toggle-switch-indicator"></span>
                                                </span>
                                            </label>
                                        </td>
                                        <td>
                                            <div class="btn--container justify-content-center">
                                                <a class="btn action-btn action-btn--edit offcanvas-trigger data-info-show"
                                                    href="javascript:" data-target="#offcanvas__customBtn3"
                                                    data-id="{{ $item->id }}"
                                                    data-url="{{ route('admin.parcel.cancellationReasonEdit', [$item->id]) }}"
                                                    title="{{ translate('Edit reason') }}"><i class="tio-edit"></i></a>
                                                <a class="btn action-btn action-btn--delete form-alert"
                                                    href="javascript:" data-id="reason-{{ $item->id }}"
                                                    data-message="{{ translate('Want to delete this cancellation reason?') }}"
                                                    title="{{ translate('Delete cancellation reason') }}"><i
                                                        class="tio-delete-outlined"></i></a>
                                                <form
                                                    action="{{ route('admin.parcel.cancellationReasonDelete', [$item->id]) }}"
                                                    method="post" id="reason-{{ $item->id }}">
                                                    @csrf @method('delete')
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($cancellationReasons) !== 0)
                        <hr>
                    @endif
                    <div class="page-area">
                        {!! $cancellationReasons->withQueryString()->links() !!}
                    </div>
                    @if (count($cancellationReasons) === 0)
                        <div class="empty--data">
                            <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                            <h5>{{ translate('No data found') }}</h5>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div id="offcanvas__customBtn3" class="custom-offcanvas d-flex flex-column justify-content-between">
        <div id="data-view" class="h-100"></div>
    </div>
    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>

@endsection

@push('script_2')
    <script>
        "use strict";

        initCharCounter();

        $('#return_fee_status').on('change', function() {
            let on = $(this).is(':checked');
            $('#return_fee').toggleClass('disabled', !on).prop('required', on);
        });

        $('#return_time_fee_status').on('change', function() {
            let on = $(this).is(':checked');
            $('.disableClass').toggleClass('disabled', !on).prop('required', on);
        });

        $(document).on('click', '.data-info-show', function() {
            $('#content-disable').addClass('disabled');
            fetch_data($(this).data('url'));
        });


        function fetch_data(url) {
            $.ajax({
                url: url,
                type: "get",
                beforeSend: function() {
                    $('#data-view').html('<div class="d-flex justify-content-center py-5"><span class="spinner-border text--primary" role="status"></span></div>');
                },
                success: function(data) {
                    $('#data-view').html(data.view);
                    initCharCounter();
                },
                error: function () {
                    $('#data-view').empty();
                    $('.custom-offcanvas').removeClass('open');
                    $('#offcanvasOverlay').removeClass('show');
                    $('body').removeClass('modal-open');
                    $('#content-disable').removeClass('disabled');
                }
            });
        }
    </script>
@endpush
