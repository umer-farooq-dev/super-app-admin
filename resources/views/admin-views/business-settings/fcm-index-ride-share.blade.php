@extends('layouts.admin.app')

@section('title',translate('FCM Settings'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/fcm-index.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/fcm-index.css')) }}">
@endpush

@section('content')
    @php($mod_type = 'ride-share')
    @php($languages = $langs ?? [])

    <div class="content container-fluid tps fcm">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/firebase.svg') }}" alt="">
                    </span>
                    <span>{{ translate('messages.Firebase push notification setup') }}</span>
                </h1>
            </div>
            <div class="page-header-actions">
                <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#push-notify-modal">
                    <i class="tio-info-outined"></i> {{ translate('Read Documentation') }}
                </button>
            </div>
        </div>

        <nav class="tps-nav" aria-label="{{ translate('Push notification') }}">
            <div class="tps-nav__scroll">
                <a href="{{ route('admin.business-settings.fcm-index') }}" class="tps-nav__item is-active" aria-current="page">
                    <i class="tio-notifications-on-outlined"></i>
                    <span>{{ translate('Push notification') }}</span>
                </a>
                <a href="{{ route('admin.business-settings.fcm-config') }}" class="tps-nav__item">
                    <i class="tio-settings-outlined"></i>
                    <span>{{ translate('Firebase Configuration') }}</span>
                </a>
            </div>
        </nav>

        <div class="tps-card mb-3">
            <div class="fcm-toolbar">
                <div class="fcm-toolbar__langs">
                    @if($languages)
                        <span class="fcm-toolbar__label">{{ translate('Language') }}</span>
                        <div class="js-nav-scroller hs-nav-scroller-horizontal">
                            <ul class="nav nav-tabs border-0">
                                @foreach($languages as $lang)
                                    <li class="nav-item">
                                        <a class="nav-link lang_link {{ $lang == $defaultLang ? 'active' : '' }}" href="#" id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . ' (' . strtoupper($lang) . ')' }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
                <div class="fcm-toolbar__module">
                    <label class="fcm-toolbar__label" for="fcm-module-type">{{ translate('Module') }}</label>
                    <select name="module_type" id="fcm-module-type" class="form-control js-select2-custom set-filter"
                        data-url="{{ url()->full() }}"
                        data-filter="module_type"
                        title="{{ translate('messages.Select modules') }}">
                        @foreach (config('module.module_type') as $module)
                            @continue($module === 'rental' && !addon_published_status('Rental'))
                            @continue($module === 'ride-share' && !addon_published_status('RideShare'))
                            <option value="{{ $module }}" {{ $mod_type == $module ? 'selected' : '' }}>
                                {{ ucfirst(translate($module)) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            @if (count($languages) > 1 && in_array('en', $languages))
                <p class="fcm-toolbar__note">
                    <i class="tio-info-outined" aria-hidden="true"></i>
                    {{ translate('Turn messages on or off on the English tab. Other languages only hold translations of the text.') }}
                </p>
            @endif
        </div>

        <form action="{{ route('admin.business-settings.update-fcm-messages-ride-share') }}" method="post"
            enctype="multipart/form-data" class="row g-3" id="push-notify">
            @csrf

            @if($language)
                {!! $formHtml !!}
            @endif

            <div class="col-12 tps-actions--sticky">
                <div class="tps-card">
                    <div class="tps-card__foot">
                        <span class="tps-foot-note">{{ translate('Messages that are off keep their text but are not sent.') }}</span>
                        <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                    </div>
                </div>
            </div>
        </form>

        <div class="modal fade" id="push-notify-modal">
            <div class="modal-dialog status-warning-modal">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="{{ translate('Close') }}">
                            <span aria-hidden="true" class="tio-clear"></span>
                        </button>
                    </div>
                    <div class="modal-body pb-5 pt-0">
                        <div class="single-item-slider owl-carousel">
                            <div class="item">
                                <div class="mb-20">
                                    <div class="text-center">
                                        <img src="{{ asset('/public/assets/admin/img/email-templates/3.png') }}" alt="" class="mb-20">
                                        <h5 class="modal-title">{{ translate('Write a message in the notification body') }}</h5>
                                    </div>
                                    <p>
                                        {{ translate('You can add your message using placeholders to include dynamic content. Here are some examples of placeholders you can use') }}:
                                    </p>
                                    <ul>
                                        <li>@{{userName}}: {{ translate('the name of the user.') }}</li>
                                        <li>@{{rideId}}: {{ translate('the ride id.') }}</li>
                                        <li>@{{paidAmount}}: {{ translate('the amount paid for the ride.') }}</li>
                                        <li>@{{methodName}}: {{ translate('the payment method used.') }}</li>
                                        <li>@{{tipsAmount}}: {{ translate('the tip given by the customer.') }}</li>
                                        <li>@{{levelName}}: {{ translate('the rider level reached.') }}</li>
                                        <li>@{{referralRewardAmount}}: {{ translate('the referral reward amount.') }}</li>
                                        <li>@{{walletAmount}}: {{ translate('the amount added to the wallet.') }}</li>
                                        <li>@{{withdrawNote}}: {{ translate('the note written on a withdraw decision.') }}</li>
                                        <li>@{{otp}}: {{ translate('the ride verification code.') }}</li>
                                        <li>@{{approximateAmount}}: {{ translate('the estimated fare.') }}</li>
                                    </ul>
                                    <p>
                                        {{ translate('Any other placeholder is removed from the message before it is sent.') }}
                                    </p>
                                </div>
                            </div>
                            <div class="item">
                                <div class="mb-20">
                                    <div class="text-center">
                                        <img src="{{ asset('/public/assets/admin/img/firebase/slide-4.png') }}" alt="" class="mb-20">
                                        <h5 class="modal-title">{{ translate('Please Visit the Docs to Set FCM on Mobile Apps') }}</h5>
                                    </div>
                                    <div class="text-center">
                                        <p>{{ translate('See the documentation below to set up FCM notifications in your mobile app.') }}</p>
                                        <a href="https://docs.6amtech.com/docs-six-am-mart/mobile-apps/mandatory-setup" target="_blank">{{ translate('Click Here') }}</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-center">
                            <div class="slide-counter"></div>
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
        $(function () {
            $(document).on('focusin', '.fcm-msg__input', function () {
                $(this).closest('.tps-card').data('fcmTarget', this);
            });

            $(document).on('click', '.fcm-token', function () {
                var card = $(this).closest('.tps-card');
                var target = card.data('fcmTarget') || card.find('.fcm-msg__input').get(0);
                if (!target) return;
                var token = $(this).data('token');
                var start = target.selectionStart ?? target.value.length;
                var end = target.selectionEnd ?? start;
                target.setRangeText(token, start, end, 'end');
                target.focus();
                target.dispatchEvent(new Event('input', {bubbles: true}));
            });

            function syncFcmRow(toggle) {
                var field = $(toggle).data('textarea-name');
                $('.fcm-msg[data-field="' + field + '"]').toggleClass('is-off', !toggle.checked);
                if ($(toggle).hasClass('add-required-attribute')) {
                    $('#en-form .' + field).prop('required', toggle.checked);
                }
            }

            $(document).on('change', '.fcm-msg__toggle', function () {
                syncFcmRow(this);
            });

            $('#toggle-modal').on('hidden.bs.modal', function () {
                $('.fcm-msg__toggle').each(function () {
                    syncFcmRow(this);
                });
            });

            $('#push-notify').on('reset', function () {
                var form = this;
                setTimeout(function () {
                    $(form).find('.fcm-msg__toggle').each(function () {
                        syncFcmRow(this);
                    });
                });
            });
        });
    </script>
@endpush
