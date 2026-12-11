@extends('layouts.admin.app')

@section('title',$store->name."'s ".translate('Settings'))

@push('css_or_js')
    <link href="{{asset('public/assets/admin/css/croppie.css')}}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/store-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/store-setup.css')) }}">
    {{-- The week rows (.week-hours) live in admin-shared.css. --}}
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">
    <style>
        .tps.sts > .tps-card + .tps-card { margin-top: 1rem; }
        .vendor-hours-hint { display: flex; align-items: flex-start; gap: 10px; padding: 8px 12px; border-radius: 5px; background: #EFF4FF; color: #646566; font-size: 14px; line-height: 20px; }
        .vendor-hours-hint > img { flex-shrink: 0; width: 16px; height: 16px; margin-top: 2px; }
        .tps-card__subtitle .text-underline { text-decoration: underline; }
    </style>

@endpush

@section('content')
<div class="content container-fluid">
    @include('admin-views.vendor.view.partials._header',['store'=>$store])
    {{-- Laid out as the vendor settings: one card per group, an icon head with a line under the
         title, each switch a tile with its own description. Item setup, reviews, POS and
         store-managed delivery are this store's own (2026-10-08); only the website builder stays
         a vendor-wide switch, set on the vendor's page. --}}
    <div class="tps sts">
        <div class="tps-card">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-shop-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('messages.Store settings') }}</h2>
                    <p class="tps-card__subtitle">
                        {{ translate('These settings apply to this store only. The website builder is set once for the vendor.') }}
                        @if($store->vendor)
                            <a class="text-underline" href="{{ route('admin.users.vendor.view', [$store->vendor_id, 'tab' => 'settings']) }}">{{ translate('Open vendor settings') }}</a>
                        @endif
                    </p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="sts-options">
                    @foreach($switches as $switch)
                        <label class="sts-option" for="{{ $switch['id'] }}">
                            <span class="sts-option__text">
                                <span class="sts-option__title">{{ $switch['label'] }}</span>
                                <span class="sts-option__desc">{{ $switch['hint'] }}</span>
                            </span>
                            <span class="toggle-switch toggle-switch-sm">
                                <input type="checkbox"
                                       data-id="{{ $switch['id'] }}"
                                       data-type="status"
                                       data-image-on="{{ asset('/public/assets/admin/img/status-ons.png') }}"
                                       data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                                       data-title-on="{{ translate('Are you sure you want to turn it on?') }}"
                                       data-title-off="{{ translate('Are you sure you want to turn it off?') }}"
                                       data-text-on="<p>{{ translate('This will enable the feature for this store.') }}</p>"
                                       data-text-off="<p>{{ translate('This will disable the feature for this store.') }}</p>"
                                       class="toggle-switch-input dynamic-checkbox"
                                       id="{{ $switch['id'] }}" {{ $switch['on'] ? 'checked' : '' }}>
                                <span class="toggle-switch-label">
                                    <span class="toggle-switch-indicator"></span>
                                </span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @foreach($switches as $switch)
                    <form action="{{ route('admin.store.toggle-settings', [$store->id, $switch['on'] ? 0 : 1, $switch['id']]) }}" method="get" id="{{ $switch['id'] }}_form"></form>
                @endforeach
            </div>
        </div>

        <form action="{{ route('admin.store.update-settings', [$store['id']]) }}" method="post" enctype="multipart/form-data" class="tps-card">
            @csrf
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-receipt-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Orders') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('The minimum order and how long an order takes to reach the customer.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="row g-3">
                    @if ($toggle_veg_non_veg && $moduleConfig['veg_non_veg'])
                        <div class="col-12">
                            <div class="tps-field">
                                <label class="tps-field__label">{{ translate('store_type') }}</label>
                                <div class="sts-options">
                                    @foreach(['veg' => [translate('Veg'), $store->veg && ! $store->non_veg], 'non_veg' => [translate('messages.non_veg'), ! $store->veg && $store->non_veg], 'both' => [translate('messages.both'), $store->veg && $store->non_veg]] as $value => [$label, $checked])
                                        <label class="sts-option sts-option--check">
                                            <input type="radio" name="veg_non_veg" value="{{ $value }}" {{ $checked ? 'checked' : '' }}>
                                            <span class="sts-option__title">{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif
                    <div class="col-md-6 {{ $moduleConfig['order_place_to_schedule_interval'] ? 'col-lg-4' : '' }}">
                        <div class="tps-field">
                            <label class="tps-field__label" for="minimum_order">{{ translate('Minimum order amount') }} <span class="tps-req">*</span></label>
                            <input type="number" id="minimum_order" name="minimum_order" required step="0.01" min="0.01" max="999999999" class="form-control" placeholder="100" value="{{ $store->minimum_order > 0 ? $store->minimum_order : 0 }}">
                        </div>
                    </div>
                    @if ($moduleConfig['order_place_to_schedule_interval'])
                        <div class="col-md-6 col-lg-4">
                            <div class="tps-field">
                                <label class="tps-field__label" for="order_place_to_schedule_interval">{{ translate('messages.Minimum processing time') }}</label>
                                <input type="text" id="order_place_to_schedule_interval" name="order_place_to_schedule_interval" class="form-control" value="{{ $store->order_place_to_schedule_interval }}">
                            </div>
                        </div>
                    @endif
                    <div class="{{ $moduleConfig['order_place_to_schedule_interval'] ? 'col-lg-4' : 'col-md-6' }}">
                        <div class="tps-field">
                            <label class="tps-field__label" for="minimum_delivery_time">{{ translate('Approximate delivery time') }} <span class="tps-req">*</span></label>
                            <div class="sts-range">
                                <input type="number" id="minimum_delivery_time" name="minimum_delivery_time" min="0" class="form-control" placeholder="{{ translate('Min') }}: 10"
                                       value="{{ $deliveryTime['min'] }}" aria-label="{{ translate('Minimum delivery time') }}">
                                <span class="sts-range__sep">–</span>
                                <input type="number" name="maximum_delivery_time" min="0" class="form-control" placeholder="{{ translate('Max') }}: 20"
                                       value="{{ $deliveryTime['max'] }}" aria-label="{{ translate('Maximum delivery time') }}">
                                <select name="delivery_time_type" class="custom-select" required>
                                    <option value="min" {{ $deliveryTime['unit'] == 'min' ? 'selected' : '' }}>{{ translate('messages.minutes') }}</option>
                                    <option value="hours" {{ $deliveryTime['unit'] == 'hours' ? 'selected' : '' }}>{{ translate('messages.hours') }}</option>
                                    <option value="days" {{ $deliveryTime['unit'] == 'days' ? 'selected' : '' }}>{{ translate('messages.days') }}</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary"><i class="tio-save"></i> {{ translate('Save changes') }}</button>
            </div>
        </form>

        @if (! $moduleConfig['always_open'])
            <div class="tps-card">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-time"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Opening hours') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('Set the hours when customers can place orders from this store. A day with no hours is closed.') }}</p>
                    </div>
                    @if($vendorAllowsOwnHours)
                        <div class="tps-card__aside">
                            <form action="{{ route('admin.store.schedule-source', [$store->id, $followsVendor ? 0 : 1]) }}" method="post" class="m-0">
                                @csrf
                                <button type="submit" class="btn btn-sm btn--reset">
                                    {{ $followsVendor ? translate('Set custom hours for this store') : translate('Use the vendor\'s common hours') }}
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
                <div class="tps-card__body">
                    @if($followsVendor)
                        <div class="vendor-hours-hint mb-3">
                            <img src="{{ asset('public/assets/admin/img/svg/bulb.svg') }}" alt="">
                            <span>
                                {{ translate('This store follows the common opening hours. A change here applies to this store only, and it then keeps its own hours.') }}
                                @if($vendorAllowsOwnHours){{ translate('You can set custom hours for this store if needed.') }}@endif
                            </span>
                        </div>
                    @endif
                    <div id="schedule">
                        @include('admin-views.vendor-management.partials._schedule', ['slots' => $store->schedules->sortBy('opening_time'), 'removeRoute' => 'admin.store.remove-schedule', 'removeParam' => 'store_schedule', 'addable' => true])
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>


<div class="modal fade" id="exampleModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header modal-header--pro">
                <span class="modal-header__icon" aria-hidden="true"><i class="tio-calendar"></i></span>
                <h5 class="modal-title" id="exampleModalLabel">{{translate('Create schedule')}}</h5>
                <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="Close"><span class="tio-clear" aria-hidden="true"></span></button>
            </div>
            <div class="modal-body">
                <form action="javascript:" method="post" id="add-schedule">
                    @csrf
                    <input type="hidden" name="day" id="day_id_input">
                    <input type="hidden" name="store_id" value="{{$store->id}}">
                    <div class="form-group">
                        <label for="recipient-name" class="col-form-label">{{translate('messages.Start time')}}:</label>
                        <input type="time" class="form-control" name="start_time" required>
                    </div>
                    <div class="form-group">
                        <label for="message-text" class="col-form-label">{{translate('messages.End time')}}:</label>
                        <input type="time" class="form-control" name="end_time" required>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="tio-checkmark-circle-outlined"></i> {{translate('messages.Submit')}}</button>
                </form>
            </div>
        </div>
    </div>
</div>

@endsection

@push('script_2')
    <script>
        "use strict";
        // Call the dataTables jQuery plugin
        $(document).ready(function () {
            $('#dataTable').DataTable();


            // INITIALIZATION OF DATATABLES
            // =======================================================
            let datatable = $.HSCore.components.HSDatatables.init($('#columnSearchDatatable'));

            $('#column1_search').on('keyup', function () {
                datatable
                    .columns(1)
                    .search(this.value)
                    .draw();
            });

            $('#column2_search').on('keyup', function () {
                datatable
                    .columns(2)
                    .search(this.value)
                    .draw();
            });

            $('#column3_search').on('change', function () {
                datatable
                    .columns(3)
                    .search(this.value)
                    .draw();
            });

            $('#column4_search').on('keyup', function () {
                datatable
                    .columns(4)
                    .search(this.value)
                    .draw();
            });


            // INITIALIZATION OF SELECT2
            // =======================================================
            $('.js-select2-custom').each(function () {
                let select2 = $.HSCore.components.HSSelect2.init($(this));
            });


        });


        // The week rows (vendor-management _schedule) carry their own hooks: add opens the
        // create-schedule modal for that day, remove asks first.
        $(document).on('click', '.js-add-slot', function () {
            $('#add-schedule')[0].reset();
            $('#day_id_input').val($(this).data('day'));
            $('#exampleModal .modal-title').text('{{translate('Create schedule for')}}  ' + $(this).data('day-name'));
            $('#exampleModal').modal('show');
        });

        $(document).on('click', '.js-remove-slot', function () {
            let route = $(this).data('url');
            Swal.fire({
                title: '<?php echo e(translate('Want to delete this schedule?')); ?>',
                text: '<?php echo e(translate('If you select yes, the time schedule will be deleted.')); ?>',
                type: 'warning',
                showCancelButton: true,
                cancelButtonColor: 'default',
                confirmButtonColor: '#00868F',
                cancelButtonText: '<?php echo e(translate('messages.No')); ?>',
                confirmButtonText: '<?php echo e(translate('messages.Yes')); ?>',
                reverseButtons: true
            }).then((result) => {
                if (result.value) {
                    $.get({
                        url: route,
                        beforeSend: function () {
                            $('#loading').show();
                        },
                        success: function (data) {
                            if (data.errors) {
                                for (let i = 0; i < data.errors.length; i++) {
                                    toastr.error(data.errors[i].message, {
                                        CloseButton: true,
                                        ProgressBar: true
                                    });
                                }
                            } else {
                                $('#schedule').empty().html(data.view);
                                toastr.success('<?php echo e(translate('Deleted successfully')); ?>', {
                                    CloseButton: true,
                                    ProgressBar: true
                                });
                            }
                        },
                        error: function(XMLHttpRequest, textStatus, errorThrown) {
                            toastr.error('<?php echo e(translate('No data found')); ?>', {
                                CloseButton: true,
                                ProgressBar: true
                            });
                        },
                        complete: function () {
                            $('#loading').hide();
                        },
                    });
                }
            })
        });

        $('#add-schedule').on('submit', function (e) {
            e.preventDefault();
            let formData = new FormData(this);
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });
            $.post({
                url: '{{route('admin.store.add-schedule')}}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                beforeSend: function () {
                    $('#loading').show();
                },
                success: function (data) {
                    if (data.errors) {
                        for (let i = 0; i < data.errors.length; i++) {
                            toastr.error(data.errors[i].message, {
                                CloseButton: true,
                                ProgressBar: true
                            });
                        }
                    } else {
                        $('#schedule').empty().html(data.view);
                        $('#exampleModal').modal('hide');
                        toastr.success('{{translate('Added successfully')}}', {
                            CloseButton: true,
                            ProgressBar: true
                        });
                    }
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    toastr.error(XMLHttpRequest.responseText, {
                        CloseButton: true,
                        ProgressBar: true
                    });
                },
                complete: function () {
                    $('#loading').hide();
                },
            });
        });
    </script>
@endpush
