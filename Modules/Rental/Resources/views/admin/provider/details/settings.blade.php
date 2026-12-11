@extends('layouts.admin.app')

@section('title',$store->name."'s ".translate('Settings'))

@push('css_or_js')
    <link href="{{asset('public/assets/admin/css/croppie.css')}}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">

@endpush

@section('content')
@php
    // `delivery_time` reads "10-20 min". A provider saved without one holds null, and the
    // explode() chains each field used to run straight on it took the whole page down.
    [$pickupMin, $pickupRest] = array_pad(explode('-', (string) $store->delivery_time, 2), 2, '');
    [$pickupMax, $pickupUnit] = array_pad(explode(' ', trim($pickupRest), 2), 2, 'min');
@endphp
<div class="content container-fluid">
    @include('rental::admin.provider.details.partials._header',['store'=>$store])
    <div class="tab-content">
        <div class="tab-pane fade show active tps" id="vendor">
            {{-- Figma: Release Content 28792:8904 — general setup and both rental flows save together. --}}
            <form action="{{ route('admin.rental.provider.update_settings', [$store['id']]) }}" method="post" id="provider_settings_form" class="row g-3">
                @csrf
                <div class="col-12">
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('messages.General setup') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('messages.Manage the basic settings that control how this provider operates in your platform.') }}</p>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            <div class="bg--secondary rounded p-20">
                                <div class="row g-3">
                                    <div class="col-md-6 col-lg-4">
                                        <div class="tps-field form-group mb-0">
                                            <span class="tps-field__label">
                                                {{ translate('Scheduled trip') }}
                                                <span data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('messages.When on, customers can book this provider for a later pickup date and time. When off, only instant trips (pickup now) can be booked.') }}">
                                                    <i class="tio-info text-muted"></i>
                                                </span>
                                            </span>
                                            <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control mb-0" for="schedule_order">
                                                <span class="pr-1 d-flex align-items-center switch--label">
                                                    <span class="line--limit-1">{{ translate('messages.Status') }}</span>
                                                </span>
                                                <input type="checkbox"
                                                       data-id="schedule_order"
                                                       data-type="toggle"
                                                       data-image-on="{{ asset('/public/assets/admin/img/status-ons.png') }}"
                                                       data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                                                       data-title-on="{{ translate('Are you sure you want to turn it on?') }}"
                                                       data-title-off="{{ translate('Are you sure you want to turn it off?') }}"
                                                       data-text-on="<p>{{ translate('This will allow the vendor to take scheduled trips from customers.') }}</p>"
                                                       data-text-off="<p>{{ translate('This will stop the vendor from taking scheduled trips from customers.') }}</p>"
                                                       class="toggle-switch-input dynamic-checkbox-toggle"
                                                       name="schedule_order" id="schedule_order" value="1" {{ $store->getRawOriginal('schedule_order') ? 'checked' : '' }}>
                                                <span class="toggle-switch-label text">
                                                    <span class="toggle-switch-indicator"></span>
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-lg-4">
                                        <div class="tps-field form-group mb-0">
                                            <label class="tps-field__label" for="minimum_pickup_time">
                                                {{ translate('Approximate pickup time') }}
                                                <span data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('messages.How long the provider needs before a vehicle is ready for pickup.') }}">
                                                    <i class="tio-info text-muted"></i>
                                                </span>
                                            </label>
                                            <div class="input-group">
                                                <input type="number" name="minimum_pickup_time" id="minimum_pickup_time" class="form-control h--45px" placeholder="{{ translate('Min') }}: 10" value="{{ old('minimum_pickup_time', $pickupMin) }}" min="1" max="99" step="1" required>
                                                <input type="number" name="maximum_pickup_time" class="form-control h--45px" placeholder="{{ translate('Max') }}: 20" value="{{ old('maximum_pickup_time', $pickupMax) }}" min="1" max="99" step="1" required>
                                                <select name="pickup_time_type" class="custom-select h--45px w-auto text-capitalize" required>
                                                    <option value="min" {{ old('pickup_time_type', $pickupUnit) == 'min' ? 'selected' : '' }}>{{ translate('messages.minutes') }}</option>
                                                    <option value="hours" {{ old('pickup_time_type', $pickupUnit) == 'hours' ? 'selected' : '' }}>{{ translate('messages.hours') }}</option>
                                                    <option value="days" {{ old('pickup_time_type', $pickupUnit) == 'days' ? 'selected' : '' }}>{{ translate('messages.days') }}</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    @if ($store->store_business_model == 'commission')
                                        <div class="col-md-6 col-lg-4">
                                            <div class="tps-field form-group mb-0">
                                                <span class="tps-field__label">
                                                    {{ translate('Show reviews in vendor panel') }}
                                                    <span data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('When enabled, vendor owners can see customer feedback in the vendor panel & vendor app.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </span>
                                                <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control mb-0" for="reviews_section">
                                                    <span class="pr-1 d-flex align-items-center switch--label">
                                                        <span class="line--limit-1">{{ translate('messages.Status') }}</span>
                                                    </span>
                                                    <input type="checkbox"
                                                           data-id="reviews_section"
                                                           data-type="toggle"
                                                           data-image-on="{{ asset('/public/assets/admin/img/status-ons.png') }}"
                                                           data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                                                           data-title-on="{{ translate('Are you sure you want to turn it on?') }}"
                                                           data-title-off="{{ translate('Are you sure you want to turn it off?') }}"
                                                           data-text-on="<p>{{ translate('This will show customer reviews in the vendor panel and vendor app.') }}</p>"
                                                           data-text-off="<p>{{ translate('This will hide customer reviews from the vendor panel and vendor app.') }}</p>"
                                                           class="toggle-switch-input dynamic-checkbox-toggle"
                                                           name="reviews_section" id="reviews_section" value="1" {{ $store->reviews_section ? 'checked' : '' }}>
                                                    <span class="toggle-switch-label text">
                                                        <span class="toggle-switch-indicator"></span>
                                                    </span>
                                                </label>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                @foreach (['driver', 'self'] as $flow)
                    <div class="col-12">
                        @include('rental::shared._flow-card', [
                            'flow' => $flow,
                            'status' => $rentalOptions[$flow]['status'],
                            'types' => $rentalOptions[$flow]['types'],
                            'allowedTypes' => $rentalOptions[$flow]['platform_types'],
                            'flowAllowed' => (bool) $rentalOptions[$flow]['platform_status'],
                        ])
                    </div>
                @endforeach

                <div class="col-12">
                    <div class="btn--container justify-content-end">
                        <button type="reset" class="btn btn--reset min-w-120px">{{ translate('messages.Reset') }}</button>
                        <button type="submit" class="btn btn--primary min-w-120px">{{ translate('messages.Save') }}</button>
                    </div>
                </div>
            </form>

            @if($admin_website_builder_status == 1)

            <div class="card mt-3" id="admin_website_builder_section">
                <div class="card-body">
                    <div class="mb-20">
                        <div class="row g-1 align-items-center">
                            <div class="col-xxl-9 col-lg-8 col-md-7 col-sm-6">
                                <div>
                                    <h4 class="mb-1">
                                        {{ translate('Vendor website builder') }}
                                    </h4>
                                    <p class="mb-0 fs-12">
                                        {{ translate('Enable this option to allow vendors to set up and manage their own website.') }}
                                    </p>
                                </div>
                            </div>
                            <div class="col-xxl-3 col-lg-4 col-md-5 col-sm-6">
                                <div class="">
                                    <div class="form-group mb-0">
                                        <label
                                            class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control">
                                            <span class="pr-1 d-flex align-items-center switch--label">
                                                <span class="line--limit-1">
                                                    {{translate('Status') }}
                                                </span>
                                            </span>
                                            <input type="checkbox"
                                                data-id="website_builder_status"
                                                data-type="toggle"
                                                data-image-on="{{ asset('/public/assets/admin/img/modal/store-reg-on.png') }}"
                                                data-image-off="{{ asset('/public/assets/admin/img/modal/store-reg-off.png') }}"
                                                data-title-on="<strong>{{translate('Are you sure to enable vendor website setup?')}}</strong>"
                                                data-title-off="<strong>{{translate('Are you sure to disable vendor website setup?')}}</strong>"
                                                data-text-on="<p>{{ translate('If enabled, vendors will have the freedom to create, edit, and manage their own websites independently.') }}</p>"
                                                data-text-off="<p>{{ translate('If disabled, vendors cannot create or manage their own websites.') }}</p>"
                                                class="status toggle-switch-input dynamic-checkbox"
                                                value="1"
                                                name="website_builder_status" id="website_builder_status"
                                                {{ $store->storeConfig?->website_builder_status == 1?'checked':'' }}>
                                            <span class="toggle-switch-label text">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                                </label>
                                                <form action="{{route('admin.store.website-builder-status',[$store->id,$store->storeConfig?->website_builder_status?0:1])}}"  method="get"  id="website_builder_status_form"></form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
            @endif
            @if (!config('module.'.$store->module_type)['always_open'])
                <div class="tps-card mt-3">
                    <div class="tps-card__head">
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('messages.Opening hours') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('messages.Set the hours this provider takes trips on each day.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body" id="schedule">
                        @include('rental::admin.provider.details.partials._schedule', $store)
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>


<div class="modal fade" id="exampleModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true" data-message="{{translate('Create schedule for') }}  ">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header modal-header--pro">
                <span class="modal-header__icon" aria-hidden="true"><i class="tio-calendar"></i></span>
                <h5 class="modal-title" id="exampleModalLabel">{{translate('Create schedule')}}</h5>
                <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="Close"><span class="tio-clear" aria-hidden="true"></span></button>
            </div>
            <div class="modal-body">
                <form action="javascript:" method="post" id="add-schedule" data-route="{{route('admin.store.add-schedule')}}">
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

<div id="title" data-title="{{ translate('Want to delete this schedule?') }}"></div>
<div id="subTitle" data-sub-title="{{ translate('If you select yes, the time schedule will be deleted.') }}"></div>
<div id="buttonNo" data-no="{{ translate('No') }}"></div>
<div id="buttonYes" data-yes="{{ translate('Yes') }}"></div>
<div id="removed" data-removed="{{ translate('Deleted successfully') }}"></div>
<div id="added" data-added="{{ translate('Added successfully') }}"></div>
<div id="notFound" data-not-found="{{ translate('No data found') }}"></div>

@endsection

@push('script_2')
    <script src="{{asset('Modules/Rental/public/assets/js/admin/view-pages/provider-setting.js')}}"></script>
    @include('rental::shared._flow-card-script')
@endpush
