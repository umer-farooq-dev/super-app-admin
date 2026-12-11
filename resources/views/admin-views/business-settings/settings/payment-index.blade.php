@extends('layouts.admin.app')

@section('title',translate('Business setup'))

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
            <span>{{ translate('Business settings') }}</span>
        </h1>
        @include('admin-views.business-settings.partials.nav-menu')
    </div>

    <form action="{{ route('admin.business-settings.update-payment-setup') }}" method="post" class="row g-3">
        @csrf
        @php($partial_payment = \App\CentralLogics\Helpers::get_business_settings('partial_payment_status', false) ?? 0)
        @php($partial_payment_method = \App\CentralLogics\Helpers::get_business_settings('partial_payment_method', false))

        <div class="col-12">
            <div class="tps-card" id="payment_options_section">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-money"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Payment options') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('The ways customers can pay at checkout. Keep at least one turned on.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <div class="row g-3">
                        <div class="col-md-6 col-lg-4">
                            <div class="tps-toggle-row h-100">
                                <div class="custom-control custom-checkbox tps-toggle-row__head">
                                    <input type="checkbox" class="custom-control-input" id="CashOn_delivery" value="1"
                                        name="cash_on_delivery" {{ $cash_on_delivery_status ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="CashOn_delivery">
                                        <span class="tps-toggle-row__title d-block">{{ translate('Cash on delivery') }}</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-4">
                            <div class="tps-toggle-row h-100">
                                <div class="custom-control custom-checkbox tps-toggle-row__head">
                                    <input type="checkbox" class="custom-control-input" id="digital_payment" value="1"
                                        name="digital_payment" {{ $digital_payment_status ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="digital_payment">
                                        <span class="tps-toggle-row__title d-flex align-items-center gap-1">
                                            {{ translate('Digital payment') }}
                                            <span data-toggle="tooltip" data-placement="top"
                                                data-original-title="{{ translate('Enable customers to pay instantly using online payment gateways. To activate, please configure your payment gateway settings.') }}">
                                                <i class="tio-info text-muted"></i>
                                            </span>
                                            @if($digital_payment_methods_count == 0)
                                                <i class="tio-warning text-warning"></i>
                                            @endif
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-4">
                            <div class="tps-toggle-row h-100">
                                <div class="custom-control custom-checkbox tps-toggle-row__head">
                                    <input type="checkbox" class="custom-control-input" id="Offline_payment" value="1"
                                        name="offline_payment" {{ $offline_payment_status ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="Offline_payment">
                                        <span class="tps-toggle-row__title d-flex align-items-center gap-1">
                                            {{ translate('Offline payment') }}
                                            @if($offline_payment_methods_count == 0)
                                                <i class="tio-warning text-warning"></i>
                                            @endif
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="tps-card" id="combined_payment_section">
                <div class="tps-card__head align-items-center">
                    <span class="tps-card__brand"><i class="tio-wallet-outlined"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Combined payment') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('This feature enables customers to partially pay with their wallet balance and complete the payment using other available payment methods.') }}</p>
                    </div>
                    <div class="tps-card__aside">
                        <div class="tps-field form-group mb-0">
                            <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control">
                                <span class="pr-1 d-flex align-items-center switch--label">
                                    <span class="line--limit-1">{{ translate('messages.Status') }}</span>
                                </span>
                                <input type="checkbox" data-id="partial_payment" data-type="toggle"
                                    data-image-on="{{ asset('/public/assets/admin/img/modal/payment_on.png') }}"
                                    data-image-off="{{ asset('/public/assets/admin/img/modal/payment_off.png') }}"
                                    data-title-on="{{ translate('Are you sure you want to turn on combined payment?') }}"
                                    data-title-off="{{ translate('Are you sure you want to turn off combined payment?') }}"
                                    data-text-on="<p>{{ translate('Enabling partial payment will allow customers to pay partially.') }}</p>"
                                    data-text-off="<p>{{ translate('Disabling this feature will require customers to pay the full amount at checkout.') }}</p>"
                                    class="status toggle-switch-input dynamic-checkbox-toggle" value="1"
                                    name="partial_payment_status" id="partial_payment" {{ $partial_payment == 1 ? 'checked' : '' }}>
                                <span class="toggle-switch-label text">
                                    <span class="toggle-switch-indicator"></span>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="tps-card__body">
                    <div class="fs-12 text-dark px-3 py-2 rounded bg-warning-10">
                        <div class="d-flex gap-2">
                            <span class="text-warning lh-1 fs-14"><i class="tio-info"></i></span>
                            <span>{{ translate('To enable this feature, the following must be activated') }}</span>
                        </div>
                        <ul class="mb-0">
                            <li>
                                <a target="_blank" rel="noopener noreferrer" href="{{ route('admin.business-settings.business-setup', ['tab' => 'customer']) }}#customer-wallet" class="font-semibold text-primary text-underline">{{ translate('Customer wallet') }}</a>
                            </li>
                            <li>{{ translate('At least one payment method from the payment options above') }}</li>
                        </ul>
                    </div>
                    <div class="partial_payment-billbox">
                        <div class="tps-field form-group mb-0 mt-20">
                            <span class="tps-field__label">
                                {{ translate('Available options to pay the remaining bill') }} <span class="tps-req">*</span>
                                <span data-toggle="tooltip" data-placement="right"
                                    data-original-title="{{ translate('messages.Set the method(s) that customers can pay the remainder after partial payment.') }}">
                                    <i class="tio-info text-muted"></i>
                                </span>
                            </span>
                            <div class="d-flex flex-wrap gap-4">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" value="cod" id="partial_payment_cod"
                                        name="partial_payment_method[]" {{ in_array($partial_payment_method, ['cod', 'both']) ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="partial_payment_cod">{{ translate('Cash on Delivery (COD)') }}</label>
                                </div>
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" value="digital_payment" id="partial_payment_digital"
                                        name="partial_payment_method[]" {{ in_array($partial_payment_method, ['digital_payment', 'both']) ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="partial_payment_digital">{{ translate('Digital payment') }}</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="fs-12 text-dark px-3 py-2 rounded bg-danger-10 mt-20" id="partial_payment_warning" style="display:none;">
                        <div class="d-flex gap-2">
                            <span class="text-danger lh-1 fs-14"><i class="tio-warning"></i></span>
                            <span>{{ translate('Turn these on in Payment options before customers can pay the remainder with them') }}: <strong id="warning_payment_methods"></strong></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 tps-actions--sticky">
            <div class="tps-card">
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                    <button type="submit" class="btn btn--primary call-demo min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                </div>
            </div>
        </div>
    </form>
</div>

<div id="global_guideline_offcanvas"
    class="custom-offcanvas d-flex flex-column justify-content-between global_guideline_offcanvas">
    <div>
        <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
            <h3 class="mb-0">{{ translate('Payment Settings Guideline') }}</h3>
            <button type="button"
                class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary offcanvas-close fz-15px p-0"
                aria-label="Close">&times;</button>
        </div>

            <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
                <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                    <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0 collapsed"
                        type="button" data-toggle="collapse" data-target="#payment_options_guide" aria-expanded="true">
                        <div
                            class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                            <i class="tio-down-ui"></i>
                        </div>
                        <span class="font-semibold text-left fs-14 text-title">{{ translate('Payment Options') }}</span>
                    </button>
                    <a href="#payment_options_section"
                        class="text-info text-underline fs-12 text-nowrap offcanvas-close offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
                </div>
                <div class="collapse mt-3 show" id="payment_options_guide">
                    <div class="card card-body">
                        <div class="">
                            <h5 class="mb-3">{{ translate('Payment Options') }}</h5>
                            <p class="fs-12 mb-0">
                                {{ translate('Several payment methods are supported, keeping checkout flexible and settlement simple.') }}
                            </p>
                            <ul class="fs-12">
                                <li><strong>{{ translate('Cash on delivery') }}:</strong> {{ translate('Customers pay in cash when they receive their order.') }}</li>
                                <li><strong>{{ translate('Digital payment') }}:</strong> {{ translate('Customers pay online using cards, mobile banking, or digital wallets. Payment is completed before the order is confirmed.') }}</li>
                                <li><strong>{{ translate('Offline payment') }}:</strong> {{ translate('Customers pay by bank transfer or mobile banking and provide proof. Approval may be needed before the order confirms.') }}</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
                <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                    <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0 collapsed"
                        type="button" data-toggle="collapse" data-target="#combined_payment_guide" aria-expanded="true">
                        <div
                            class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                            <i class="tio-down-ui"></i>
                        </div>
                        <span class="font-semibold text-left fs-14 text-title">{{ translate('Combined Payment?') }}</span>
                    </button>
                    <a href="#combined_payment_section"
                        class="text-info text-underline fs-12 text-nowrap offcanvas-close offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
                </div>
                <div class="collapse mt-3" id="combined_payment_guide">
                    <div class="card card-body">
                        <div class="">
                            <h5 class="mb-3">{{ translate('Combined Payment?') }}</h5>
                            <p class="fs-12 mb-0">
                                {{ translate('The Partial Payment feature allows customers to split an order payment into two parts. An initial amount is paid using the customer\'s wallet balance, and the remaining amount can be paid using Cash on Delivery (COD) or Digital Payment. This feature provides greater payment flexibility and helps customers place orders even when their wallet balance is insufficient for the full amount.') }}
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
        $(document).ready(function () {
            $('#CashOn_delivery, #digital_payment, #Offline_payment').on('change', function() {
                if (!$('#CashOn_delivery').is(':checked') && !$('#digital_payment').is(':checked') && !$('#Offline_payment').is(':checked')) {
                    toastr.error('{{ translate("At least one payment option must be selected") }}');
                    $(this).prop('checked', true);
                }
            });

            const partialPaymentBillbox = $('.partial_payment-billbox');

            function togglePartialPaymentBillbox() {
                if ($('#partial_payment').is(':checked')) {
                    partialPaymentBillbox.show();
                } else {
                    partialPaymentBillbox.hide();
                }
            }

            togglePartialPaymentBillbox();

            $(document).on('change', '#partial_payment', function () {
                togglePartialPaymentBillbox();
            });

            $(document).on('click', '.confirm-Toggle', function() {
                let toggle_id = $("#toggle-ok-button").attr("toggle-ok-button");
                if (toggle_id === 'partial_payment') {
                    setTimeout(function() {
                        togglePartialPaymentBillbox();
                    }, 0);
                }
            });

            function checkPaymentMethodDependency() {
                let codChecked = $('#CashOn_delivery').is(':checked');
                let digitalChecked = $('#digital_payment').is(':checked');
                let warningMethods = [];

                if (codChecked) {
                    $('#partial_payment_cod').prop('disabled', false);
                } else {
                    $('#partial_payment_cod').prop('disabled', true).prop('checked', false);
                    warningMethods.push('{{ translate("Cash on Delivery (COD)") }}');
                }

                if (digitalChecked) {
                    $('#partial_payment_digital').prop('disabled', false);
                } else {
                    $('#partial_payment_digital').prop('disabled', true).prop('checked', false);
                    warningMethods.push('{{ translate('Digital payment') }}');
                }

                if (warningMethods.length > 0) {
                    $('#warning_payment_methods').text(warningMethods.join(' & '));
                    $('#partial_payment_warning').show();
                } else {
                    $('#partial_payment_warning').hide();
                }
            }

            checkPaymentMethodDependency();

            $('#CashOn_delivery, #digital_payment').on('change', function() {
                checkPaymentMethodDependency();
            });

            $('#partial_payment_cod, #partial_payment_digital').on('change', function () {
                if ($('#partial_payment').is(':checked')) {
                    if (!$('#partial_payment_cod').is(':checked') && !$('#partial_payment_digital').is(':checked')) {
                        toastr.error('{{ translate("At least one partial payment option must be selected") }}');
                        $(this).prop('checked', true);
                    }
                }
            });

            $('#payment_options_section').closest('form').on('reset', function () {
                setTimeout(function () {
                    togglePartialPaymentBillbox();
                    checkPaymentMethodDependency();
                });
            });
        });
    </script>
@endpush