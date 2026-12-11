@extends('layouts.admin.app')

@section('title',translate('Admin landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
<div class="content container-fluid tps">
    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h1 class="page-header-title"> <span class="page-header-icon"><img src="{{asset('public/assets/admin/img/outline/landing.svg')}}" alt=""></span> <span>{{ translate('messages.Admin landing pages') }}</span> </h1>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
        </div>
    </div>
    <div class="js-nav-scroller hs-nav-scroller-horizontal mb-3">
        @include('admin-views.business-settings.landing-page-settings.top-menu-links.admin-landing-page-links')
    </div>
    @php($contact_us_image=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','contact_us_image')->first())
    @php($opening_time = \App\CentralLogics\Helpers::get_business_settings('opening_time', false) ?? '')
    @php($closing_time = \App\CentralLogics\Helpers::get_business_settings('closing_time', false) ?? '')
    @php($opening_day = \App\CentralLogics\Helpers::get_business_settings('opening_day', false) ?? '')
    @php($closing_day = \App\CentralLogics\Helpers::get_business_settings('closing_day', false) ?? '')
    @php($weekdays = ['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'])
    <form action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'contact-us-section') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-time"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Opening hours') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('The hours and days your office is open, as shown on the landing page.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="row g-3">
                    <div class="col-sm-6 col-lg-3">
                        <div class="tps-field">
                            <label for="opening_time" class="tps-field__label">{{ translate('Start time') }}</label>
                            <input type="time" value="{{ $opening_time }}" name="opening_time" class="form-control" id="opening_time">
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="tps-field">
                            <label for="closing_time" class="tps-field__label">{{ translate('End time') }}</label>
                            <input type="time" value="{{ $closing_time }}" name="closing_time" class="form-control" id="closing_time">
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="tps-field">
                            <label for="opening_day" class="tps-field__label">{{ translate('Start day') }}</label>
                            <select id="opening_day" name="opening_day" class="form-control">
                                @foreach ($weekdays as $weekday)
                                    <option value="{{ $weekday }}" {{ $opening_day == $weekday || ($weekday === 'thursday' && $opening_day === 'thrusday') ? 'selected' : '' }}>
                                        {{ \Carbon\Carbon::parse($weekday)->translatedFormat('l') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="tps-field">
                            <label for="closing_day" class="tps-field__label">{{ translate('End day') }}</label>
                            <select id="closing_day" name="closing_day" class="form-control">
                                @foreach ($weekdays as $weekday)
                                    <option value="{{ $weekday }}" {{ $closing_day == $weekday || ($weekday === 'thursday' && $closing_day === 'thrusday') ? 'selected' : '' }}>
                                        {{ \Carbon\Carbon::parse($weekday)->translatedFormat('l') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
            </div>
        </div>
    </form>
    <form id="contact_image_form" action="{{ route('admin.remove_image') }}" method="post">
        @csrf
        <input type="hidden" name="id" value="{{  $contact_us_image?->id}}" >
        <input type="hidden" name="model_name" value="DataSetting" >
        <input type="hidden" name="image_path" value="contact_us_image" >
        <input type="hidden" name="field_name" value="value" >
    </form>
</div>
    @include('admin-views.business-settings.landing-page-settings.partial.how-it-work')
@endsection
