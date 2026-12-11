@extends('layouts.admin.app')

@section('title', translate('Vendor setup'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
                </span>
                <span>{{ translate('Business setup') }}</span>
            </h1>
            @include('admin-views.business-settings.partials.nav-menu')
        </div>
        <form action="{{ route('admin.business-settings.update-vendor') }}" method="post" enctype="multipart/form-data" id="vendor_setup_form">
            @csrf
            <div class="row g-3">
                <div class="col-12">
                    <div class="tps-card" id="vendor_self_registration_section">
                        <div class="tps-card__head align-items-center">
                            <span class="tps-card__brand"><i class="tio-user-add"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Vendor self registration') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('Enable this option to allow vendors to register themselves on the platform.') }}</p>
                            </div>
                            <div class="tps-card__aside">
                                <div class="tps-field form-group mb-0">
                                    <label
                                        class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control">
                                        <span class="pr-1 d-flex align-items-center switch--label">
                                            <span class="line--limit-1">
                                                {{ translate('Status') }}
                                            </span>
                                        </span>
                                        <input type="checkbox" data-id="store_self_registration" data-type="toggle"
                                            data-image-on="{{ asset('/public/assets/admin/img/modal/info-warning.png') }}"
                                            data-image-off="{{ asset('/public/assets/admin/img/modal/info-warning.png') }}"
                                            data-title-on="<strong>{{ translate('Are you sure to enable vendor self registration?') }}</strong>"
                                            data-title-off="<strong>{{ translate('Are you sure to disable vendor self registration?') }}</strong>"
                                            data-text-on="{{ translate('This allows new business owners to sign up and apply to sell on your platform by themselves.') }}"
                                            data-text-off="{{ translate('The self-registration link is hidden and you add every vendor manually.') }}"
                                            data-footer-text-on="<div class='text-center text-info mt-5'>{{ translate('Note : Don\'t forget to save the information before leaving this page') }} </div>"
                                            data-footer-text-off="<div class='text-center text-info mt-5'>{{ translate('Note : Don\'t forget to save the information before leaving this page') }} </div>"
                                            class="status toggle-switch-input dynamic-checkbox-toggle"
                                            name="store_self_registration" id="store_self_registration" value="1"
                                            {{ ($data['toggle_store_registration'] ?? 0) ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                @if ($showWebsiteBuilder)
                <div class="col-12">
                    <div class="tps-card" id="admin_website_builder_section">
                        <div class="tps-card__head align-items-center">
                            <span class="tps-card__brand"><i class="tio-website"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Vendor website builder') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('Enable this option to allow vendors to set up and manage their own website.') }}</p>
                            </div>
                            <div class="tps-card__aside">
                                <div class="tps-field form-group mb-0">
                                    <label
                                        class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control">
                                        <span class="pr-1 d-flex align-items-center switch--label">
                                            <span class="line--limit-1">
                                                {{ translate('Status') }}
                                            </span>
                                        </span>
                                        <input type="checkbox"
                                            data-id="admin_website_builder_status"
                                            data-type="toggle"
                                            data-image-on="{{ asset('/public/assets/admin/img/modal/store-reg-on.png') }}"
                                            data-image-off="{{ asset('/public/assets/admin/img/modal/store-reg-off.png') }}"
                                            data-title-on="<strong>{{ translate('Are you sure to enable vendor website setup?') }}</strong>"
                                            data-title-off="<strong>{{ translate('Are you sure to disable vendor website setup?') }}</strong>"
                                            data-text-on="<p>{{ translate('If enabled, vendors will have the freedom to create, edit, and manage their own websites independently.') }}</p>"
                                            data-text-off="<p>{{ translate('If disabled, vendors cannot create or manage their own websites.') }}</p>"
                                            class="status toggle-switch-input dynamic-checkbox-toggle"
                                            value="1"
                                            name="admin_website_builder_status" id="admin_website_builder_status"
                                            {{ ($data['admin_website_builder_status'] ?? 0) == 1 ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                @endif

                <div class="col-12">
                    <div class="tps-card" id="cash_in_hand_section">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-money-vs"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Cash in Hand Controls') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('Setup your cash collection from here') }}</p>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            <div class="bg-light rounded p-3">
                                <div class="row g-3">
                                    <div class="col-lg-4 col-sm-6">
                                        <div class="tps-field form-group mb-0">
                                            <span class="mb-2 d-flex align-items-center">
                                                <span class="text-title">
                                                    {{ translate('Suspend on cash in hand overflow') }}
                                                </span>
                                                <span class="form-label-secondary text-danger d-flex align-items-center gap-1"
                                                        data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('If enabled, vendors will be automatically suspended by the system when their \'Cash in Hand\' limit is exceeded.') }}"><i class="tio-info text-muted ps--3"></i>
                                                </span>
                                            </span>
                                            <label
                                                class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control">
                                                <span class="pr-1 d-flex align-items-center switch--label">
                                                    <span class="line--limit-1 text-title">
                                                        {{ translate('Status') }}
                                                    </span>
                                                </span>
                                                <input type="checkbox" data-id="cash_in_hand_overflow_store" data-type="toggle"
                                                    class="status toggle-switch-input"
                                                    name="cash_in_hand_overflow_store" id="cash_in_hand_overflow_store" value="1"
                                                    {{ $cashInHandOverflow ? 'checked' : '' }}>
                                                <span class="toggle-switch-label text">
                                                    <span class="toggle-switch-indicator"></span>
                                                </span>
                                            </label>
                                        </div>
                                    </div>

                                    <div class="col-lg-4 col-sm-6">
                                        <div class="tps-field form-group mb-0">
                                            <label class="tps-field__label" for="cash_in_hand_overflow_store_amount">
                                                <span class="text-title">
                                                    {{ translate('Cash in hand max amount') }} ({{ $currencySymbol }})
                                                </span>
                                                <span class="form-label-secondary"
                                                      data-toggle="tooltip" data-placement="right"
                                                      data-original-title="{{ translate('Maximum cash a vendor can hold. Going over suspends them from receiving orders.') }}"><i class="tio-info text-muted ps--3"></i></span>
                                            </label>
                                            <input type="number" name="cash_in_hand_overflow_store_amount" class="form-control" data-toggle="tooltip"
                                                data-placement="top" data-original-title="{{ $cashInHandOverflow ? '' : translate('This field is disabled as Cash-in-Hand Overflow suspension is turned OFF') }}"
                                                id="cash_in_hand_overflow_store_amount" min="0" step="{{ $amountStep }}" placeholder="{{ translate('Ex: 1000') }}"
                                                value="{{ old('cash_in_hand_overflow_store_amount', $data['cash_in_hand_overflow_store_amount'] ?? '') }}" {{ $cashInHandOverflow ? 'required' : 'readonly' }}>
                                            <span class="fs-12 text-info mt-1 d-block" id="amount_warning">{{ translate('Amount must be greater than the minimum payable amount') }}</span>
                                        </div>
                                    </div>

                                    <div class="col-lg-4 col-sm-6">
                                        <div class="tps-field form-group mb-0">
                                            <label class="tps-field__label" for="min_amount_to_pay_store">
                                                <span class="text-title">
                                                    {{ translate('Minimum payable amount') }} ({{ $currencySymbol }})
                                                </span>
                                                <span class="form-label-secondary"
                                                      data-toggle="tooltip" data-placement="right"
                                                      data-original-title="{{ translate('Enter the minimum cash amount vendors can pay') }}"><i class="tio-info text-muted ps--3"></i></span>
                                            </label>
                                            <input type="number" name="min_amount_to_pay_store" class="form-control"
                                                id="min_amount_to_pay_store" min="0" step="{{ $amountStep }}" placeholder="{{ translate('Ex: 500') }}"
                                                value="{{ old('min_amount_to_pay_store', $data['min_amount_to_pay_store'] ?? '') }}" {{ $cashInHandOverflow ? 'required' : 'readonly' }}>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="info-notes-bg px-3 py-2 rounded fz-11 gap-2 align-items-center d-flex mt-20">
                                <img src="{{ asset('public/assets/admin/img/info-idea.svg') }}" alt="">
                                <span>
                                    {{ translate('To setup vendor cash withdraw method visit') }}
                                    <span class="fz-12px font-semibold info-dark"><a style="color: #245BD1;" href="{{ route('admin.transactions.withdraw-method.list') }}" target="_blank" rel="noopener noreferrer">{{ translate('Withdraw method list') }}</a></span>
                                    {{ translate('Page') }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 tps-actions--sticky">
                    <div class="tps-card">
                        <div class="tps-card__foot">
                            <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                            <button type="submit" class="btn btn--primary call-demo min-w-120px"><i class="tio-save"></i> {{ translate('messages.Save') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <div id="global_guideline_offcanvas"
        class="custom-offcanvas d-flex flex-column justify-content-between global_guideline_offcanvas">
        <div>
            <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                <h3 class="mb-0">{{ translate('messages.Vendor Setup Guideline') }}</h3>
                <button type="button"
                    class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary offcanvas-close fz-15px p-0"
                    aria-label="Close">&times;</button>
            </div>

            <div class="custom-offcanvas-body offcanvas-height-100 py-3 px-md-4 px-3">
                <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
                    <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                        <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0"
                            type="button" data-toggle="collapse" data-target="#vendor_registration_guide"
                            aria-expanded="true">
                            <div
                                class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                                <i class="tio-down-ui"></i>
                            </div>
                            <span
                                class="font-semibold text-left fs-14 text-title">{{ translate('Vendor self registration') }}</span>
                        </button>
                        <a href="#vendor_self_registration_section"
                            class="text-info text-underline fs-12 text-nowrap offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
                    </div>
                    <div class="collapse mt-3 show" id="vendor_registration_guide">
                        <div class="card card-body">
                            <p class="fs-12 mb-0">
                                {{ translate('A vendor can send a registration request from the vendor or customer app.') }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
                    <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                        <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0 collapsed"
                            type="button" data-toggle="collapse" data-target="#cash_in_hand_guide"
                            aria-expanded="true">
                            <div
                                class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                                <i class="tio-down-ui"></i>
                            </div>
                            <span
                                class="font-semibold text-left fs-14 text-title">{{ translate('messages.Cash in Hand Controls') }}</span>
                        </button>
                        <a href="#cash_in_hand_section"
                            class="text-info text-underline fs-12 text-nowrap offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
                    </div>
                    <div class="collapse mt-3" id="cash_in_hand_guide">
                        <div class="card card-body">
                            <h5 class="mb-3">{{ translate('Cash in Hand Controls') }}</h5>
                            <p class="fs-12 mb-3">
                                {{ translate('messages.Limits how much COD cash a vendor can hold, reducing risk and keeping settlements on time.') }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>

@endsection
@push('script_2')
    <script>
        $(document).ready(function() {
            $('#cash_in_hand_overflow_store').on('change', function() {
                if ($(this).is(':checked')) {
                    $('#cash_in_hand_overflow_store_amount').removeAttr('readonly').attr('required', true);
                    $('#cash_in_hand_overflow_store_amount').attr('data-original-title', '').tooltip('hide');
                    $('#min_amount_to_pay_store').removeAttr('readonly').attr('required', true);
                } else {
                    $('#cash_in_hand_overflow_store_amount').attr('readonly', true).removeAttr('required');
                    $('#cash_in_hand_overflow_store_amount').attr('data-original-title', "{{ translate('This field is disabled as Cash-in-Hand Overflow suspension is turned OFF') }}").tooltip('show');
                    $('#min_amount_to_pay_store').attr('readonly', true).removeAttr('required');
                }
            });

            // The hint stays under the field, as the design shows it; it turns red while the
            // two amounts break the rule.
            $('#cash_in_hand_overflow_store_amount, #min_amount_to_pay_store').on('change keyup', function() {
                let maxAmount = parseFloat($('#cash_in_hand_overflow_store_amount').val());
                let minAmount = parseFloat($('#min_amount_to_pay_store').val());
                $('#amount_warning').toggleClass('text-info', !(maxAmount <= minAmount)).toggleClass('text-danger', maxAmount <= minAmount);
            });

            $('#vendor_setup_form').on('submit', function(e) {
                let maxAmount = parseFloat($('#cash_in_hand_overflow_store_amount').val());
                let minAmount = parseFloat($('#min_amount_to_pay_store').val());
                if ($('#cash_in_hand_overflow_store').is(':checked') && maxAmount <= minAmount) {
                    e.preventDefault();
                    toastr.error("{{ translate('Amount must be greater than the minimum payable amount') }}");
                }
            });

            $('.offcanvas-close-btn').on('click', function() {
                $('.offcanvas-close').trigger('click');
            });
        });
    </script>
@endpush
