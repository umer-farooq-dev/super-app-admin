@extends('layouts.admin.app')

@section('title',translate('New package'))

@section('subscription_index')
active
@endsection

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/create-package-icon.png') }}" alt="">
                </span>
                <span>
                    {{ translate('Subscription Package') }}
                    @if ($module == 'rental')
                        <small class="ml-2">({{ translate('Rental module') }})</small>
                    @elseif ($module == 'service')
                        <small class="ml-2">({{ translate('Service module') }})</small>
                    @endif
                </span>
            </h1>
        </div>

        <form action="{{ route('admin.business-settings.subscriptionackage.store') }}" method="post" class="row g-3">
            @csrf
            <input type="hidden" value="{{ $module }}" name="module">

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head align-items-center">
                        <span class="tps-card__brand"><i class="tio-file-text-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Package information') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Give Subscriptions Package Information') }}</p>
                        </div>
                        <div class="tps-card__aside">
                            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#initial-modal">
                                <i class="tio-info-outined"></i> {{ translate('How it works') }}
                            </button>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        @if ($language)
                            <ul class="nav nav-tabs mb-3 border-0">
                                <li class="nav-item">
                                    <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('Default') }}</a>
                                </li>
                                @foreach ($language as $lang)
                                    <li class="nav-item">
                                        <a class="nav-link lang_link" href="#" id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <div class="row g-3">
                            <div class="col-lg-4 col-sm-6 lang_form" id="default-form">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="name">{{ translate('Package name') }} ({{ translate('Default') }}) <span class="tps-req">*</span></label>
                                    <input type="text" name="package_name[]" class="form-control" id="name" maxlength="191" value="{{ old('package_name.0') }}"
                                        placeholder="{{ translate('Package name') }}">
                                    <input type="hidden" name="lang[]" value="default">
                                </div>
                            </div>
                            @foreach ($language ?? [] as $key => $lang)
                                <div class="col-lg-4 col-sm-6 d-none lang_form" id="{{ $lang }}-form">
                                    <div class="tps-field form-group mb-0">
                                        <label class="tps-field__label" for="{{ $lang }}_title">{{ translate('Package name') }} ({{ strtoupper($lang) }})</label>
                                        <input type="text" name="package_name[]" class="form-control" id="{{ $lang }}_title" maxlength="191" value="{{ old('package_name.'.($key + 1)) }}"
                                            placeholder="{{ translate('Package name') }}">
                                        <input type="hidden" name="lang[]" value="{{ $lang }}">
                                    </div>
                                </div>
                            @endforeach

                            <div class="col-lg-4 col-sm-6">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="package_price">{{ translate('Package price') }} ({{ \App\CentralLogics\Helpers::currency_symbol() }}) <span class="tps-req">*</span></label>
                                    <input type="number" inputmode="decimal" name="package_price" id="package_price" value="{{ old('package_price') }}" required min="0.01" step="0.01" max="999999999" class="form-control no-spinner" placeholder="{{ translate('Ex') . ': 300' }}">
                                </div>
                            </div>
                            <div class="col-lg-4 col-sm-6">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="package_validity">{{ translate('Package Validity') }} ({{ translate('days') }}) <span class="tps-req">*</span></label>
                                    <input type="number" inputmode="numeric" min="1" step="1" max="999999999" value="{{ old('package_validity') }}" required name="package_validity" id="package_validity" class="form-control no-spinner" placeholder="{{ translate('Ex') . ': 365' }}">
                                </div>
                            </div>

                            <div class="col-lg-4 col-sm-6 lang_form" id="default-form1">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="package_info_default">{{ translate('messages.Package information') }}</label>
                                    <textarea class="form-control" placeholder="{{ translate('Ex') . ': ' . translate('Value for money') }}" name="text[]" id="package_info_default">{{ old('text.0') }}</textarea>
                                </div>
                            </div>
                            @foreach ($language ?? [] as $key => $lang)
                                <div class="col-lg-4 col-sm-6 d-none lang_form" id="{{ $lang }}-form1">
                                    <div class="tps-field form-group mb-0">
                                        <label class="tps-field__label" for="package_info_{{ $lang }}">{{ translate('messages.Package information') }} ({{ strtoupper($lang) }})</label>
                                        <textarea class="form-control" name="text[]" placeholder="{{ translate('Ex') . ': ' . translate('Value for money') }}" id="package_info_{{ $lang }}">{{ old('text.'.($key + 1)) }}</textarea>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head align-items-center">
                        <span class="tps-card__brand"><i class="tio-checkmark-square-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Package Available Features') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Mark the feature you want to give in this package') }}</p>
                        </div>
                        <div class="tps-card__aside">
                            <label class="tps-choice tps-choice--check tps-choice--compact">
                                <input type="checkbox" id="select-all">
                                <span class="tps-choice__box">
                                    <span class="tps-choice__mark"></span>
                                    <span class="tps-choice__title">{{ translate('Select all') }}</span>
                                </span>
                            </label>
                        </div>
                    </div>
                    <div class="tps-card__body">
                    <div class="row g-3">
                        @if ($module == 'all')
                            <div class="col-xl col-lg-4 col-sm-6">
                                <label class="tps-choice tps-choice--check">
                                    <input type="checkbox" class="package-available-feature" name="pos_system" value="1" @checked(old('pos_system') == 1)>
                                    <span class="tps-choice__box">
                                        <span class="tps-choice__mark"></span>
                                        <span class="tps-choice__title">{{ translate('messages.Pos system') }}</span>
                                    </span>
                                </label>
                            </div>
                            <div class="col-xl col-lg-4 col-sm-6">
                                <label class="tps-choice tps-choice--check">
                                    <input type="checkbox" class="package-available-feature" name="self_delivery" value="1" @checked(old('self_delivery') == 1)>
                                    <span class="tps-choice__box">
                                        <span class="tps-choice__mark"></span>
                                        <span class="tps-choice__title">{{ translate('messages.Self delivery') }}</span>
                                    </span>
                                </label>
                            </div>
                        @endif
                        <div class="col-xl col-lg-4 col-sm-6">
                            <label class="tps-choice tps-choice--check">
                                <input type="checkbox" class="package-available-feature" name="mobile_app" value="1" @checked(old('mobile_app') == 1)>
                                <span class="tps-choice__box">
                                    <span class="tps-choice__mark"></span>
                                    <span class="tps-choice__title">{{ translate('Mobile app') }}</span>
                                </span>
                            </label>
                        </div>
                        <div class="col-xl col-lg-4 col-sm-6">
                            <label class="tps-choice tps-choice--check">
                                <input type="checkbox" class="package-available-feature" name="review" value="1" @checked(old('review') == 1)>
                                <span class="tps-choice__box">
                                    <span class="tps-choice__mark"></span>
                                    <span class="tps-choice__title">{{ translate('messages.review') }}</span>
                                </span>
                            </label>
                        </div>
                        <div class="col-xl col-lg-4 col-sm-6">
                            <label class="tps-choice tps-choice--check">
                                <input type="checkbox" class="package-available-feature" name="chat" value="1" @checked(old('chat') == 1)>
                                <span class="tps-choice__box">
                                    <span class="tps-choice__mark"></span>
                                    <span class="tps-choice__title">{{ translate('messages.Chat') }}</span>
                                </span>
                            </label>
                        </div>
                    </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-poll"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Set limit') }}</h2>
                            <p class="tps-card__subtitle">{{ $module == 'rental' ? translate('Set maximum trips & vehicle limit for this package') : ($module == 'service' ? translate('Set maximum booking & service limit for this package') : translate('Set maximum order & product limit for this package')) }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                    <div class="d-flex flex-wrap gap-3">
                        <div class="__bg-F8F9FC-card p-0">
                            <div class="card-body">
                                <div class="limit-item-card">
                                    <div class="form-group mb-0">
                                        <label class="tps-field__label">{{  $module == 'rental' ? translate('Maximum Trip Limit') : ($module == 'service' ? translate('Maximum Booking Limit') : translate('Maximum Order Limit')) }}</label>
                                        <div class="d-flex flex-wrap items-center gap-2">
                                            <div class="resturant-type-group p-0">
                                                <label class="form-check form--check mr-2 mr-md-4">
                                                    <input class="form-check-input limit-input" type="radio" checked name="minimum_order_limit" >
                                                    <span class="form-check-label">
                                                        {{ translate('Unlimited') }} ({{ translate('Default') }})
                                                    </span>
                                                </label>
                                                <label class="form-check form--check mr-2 mr-md-4">
                                                    <input class="form-check-input limit-input" type="radio" name="minimum_order_limit" value="Use_Limit">
                                                    <span class="form-check-label">
                                                        {{ translate('Use Limit') }}
                                                    </span>
                                                </label>
                                            </div>
                                            <div class="custom-limit-box">
                                                <input id="max_order" type="number" name="max_order" min="1" step="1" max="999999999" class="form-control max_required" placeholder="{{ translate('Ex') . ': 1000' }}">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="__bg-F8F9FC-card p-0">
                            <div class="card-body">
                                <div class="limit-item-card">
                                    <div class="form-group mb-0">
                                        <label class="tps-field__label">{{ $module == 'rental' ? translate('Maximum Vehicle Limit') : ($module == 'service' ? translate('Maximum Service Limit') : translate('Maximum Item Limit')) }}</label>
                                        <div class="d-flex flex-wrap items-center gap-2">
                                            <div class="resturant-type-group p-0">
                                                <label class="form-check form--check mr-2 mr-md-4">
                                                    <input class="form-check-input limit-input" type="radio" checked name="maximum_item_limit" >
                                                    <span class="form-check-label">
                                                        {{ translate('Unlimited') }} ({{ translate('Default') }})
                                                    </span>
                                                </label>
                                                <label class="form-check form--check mr-2 mr-md-4">
                                                    <input class="form-check-input limit-input" type="radio" name="maximum_item_limit" value="Use_Limit" >
                                                    <span class="form-check-label">
                                                        {{ translate('Use Limit') }}
                                                    </span>
                                                </label>
                                            </div>
                                            <div class="custom-limit-box">
                                                <input  id="max_product" type="number" name="max_product" min="1" step="1" max="999999999" class="form-control max_required" placeholder="{{ translate('Ex') . ': 1000' }}">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    </div>
                </div>
            </div>

            <div class="col-12 tps-actions--sticky">
                <div class="tps-card">
                    <div class="tps-card__foot">
                        <button type="reset" id="reset_btn" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-checkmark-circle-outlined"></i> {{ translate('messages.Submit') }}</button>
                    </div>
                </div>
            </div>
        </form>

        <div class="modal fade show" id="initial-modal">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header pt-4">
                        <button type="button" class="position-absolute right-0 z-index-2 top-0 m-3 w-32 btn min-w-32 p-1 h-32px bg-light2 d-center rounded-pill" data-dismiss="modal">
                            <span aria-hidden="true" class="tio-clear"></span>
                        </button>
                    </div>
                    <div class="modal-body px-4 pb-4 pt-2">
                        <div>
                            <div>
                                <div class="text-center">
                                    <h2 class="modal-title">{{ translate('Subscription packages') }}</h2>
                                </div>
                                <div class="text-center text-14 mb-4 max-w-542 mx-auto">
                                    {{ translate('Preview how a package card appears in the app and website.') }}
                                </div>
                                <div class="text-center pt-2 text--base overflow-hidden">
                                    <img src="{{ asset('/public/assets/admin/img/standard-subscription.svg') }}" alt="" class="svg w-100">
                                </div>
                            </div>
                            <div class="btn--container justify-content-center pt-4 pb-3">
                                <div class="ps-xxl-24">
                                    <button type="reset" class="btn btn--primary min-w-120px" data-dismiss="modal">
                                        <i class="tio-checkmark-circle-outlined"></i> {{ translate('Okay') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>




@endsection

@push('script_2')

<script>
"use strict";
    $('#select-all').on('change', function () {
        $('.package-available-feature').prop('checked', $(this).is(':checked'));
    });

    function syncSelectAll() {
        let features = $('.package-available-feature');
        let checked = features.filter(':checked').length;
        $('#select-all').prop({
            checked: features.length > 0 && checked === features.length,
            indeterminate: checked > 0 && checked < features.length
        });
    }

    $('.package-available-feature').on('change', syncSelectAll);

    $('.limit-input').on('change', function(){
            if($(this).is(':checked')){
                if($(this).val() == 'Use_Limit'){
                $(this).closest('.limit-item-card').find('.custom-limit-box').show();
                $(this).closest('.limit-item-card').find('.max_required').prop('required', true);
            } else {
                $(this).closest('.limit-item-card').find('.custom-limit-box').hide();
                $(this).closest('.limit-item-card').find('.max_required').removeAttr('required');
            }
        }
    })




    $(document).on("click", ".btn--reset", function () {
        $('.custom-limit-box').hide();
        $('.max_required').removeAttr('required');
        setTimeout(syncSelectAll, 0);
    });

    $(document).on('keydown', 'input[name="package_validity"]', function (event) {
        if (['.', 'e', 'E', '+', '-'].includes(event.key)) {
            event.preventDefault();
        }
    });

    syncSelectAll();
</script>

@endpush

