@extends('layouts.landing.app')
@section('title', translate('Vendor registration'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/vendor-registration.css') }}">
    <style>
        /* This page's fields are 40px via `.form-group > input`, which the captcha's own
           input sits one level too deep to match. */
        .captcha-field { --captcha-field-height: 40px; }

        /*
          The shared .reg-* shell is sized for the 960px rider and deliveryman forms. This page's
          design is 1140 wide with a 536 + 536 split, so the measurements are overridden here
          instead of in landing.css, which those two forms also read.
        */
        .reg-section .reg-container { max-width: 1188px; }  /* 1140 of card inside 24px gutters */
        .reg-section .reg-card { padding: 24px; }
        .reg-section .reg-card.mb-4 { margin-bottom: 20px !important; }
        .reg-section .row-2 { gap: 20px; }
        /* Every word of a field title starts capital, the section headings included -- the
           form's own titles, so the rule lives with them rather than in the stored text.
           Retyping the labels would have been the other way to do it, and worse: three of them
           ("Business phone", "Profile image", "Confirm password") are the same translate() key
           that 9 to 17 other views use, so new wording here would fork each into a second key,
           leave the Arabic and Bengali translations of the old one orphaned, and make the same
           field read differently on this page than on the panel's. A transform cannot do any of
           that, and it is a no-op in scripts that have no letter case.

           Scoped to .form-group, which leaves the terms sentence in .terms-check alone -- it is
           also a <label>, and "I Agree To The Privacy Policy And..." is not what anyone wants. */
        .reg-section .sec-head { line-height: 1.25; margin-bottom: 12px; text-transform: capitalize; }
        /* 19px, not 20: it is what puts the three stacked fields on the map's 253px row. */
        .reg-section .form-group { margin-bottom: 19px; }
        /* last-of-type, not last-child: an open select2 list is appended to the card as a <span>,
           which made the last field lose :last-child, take its 19px back and push the rest down. */
        .reg-section .form-group:last-of-type { margin-bottom: 0; }
        .reg-section .form-group label { line-height: 1.25; text-transform: capitalize; }
        .reg-section .form-group > input,
        .reg-section .form-group > select,
        .reg-section .form-group .pw-wrap > input { height: 40px; padding-block: 0; }
        /* display:block drops the inline-block baseline gap under the textarea. */
        .reg-section .form-group > textarea { display: block; height: 70px; min-height: 70px; }
        /* landing.css sizes the select2 box at 42px for the rider and deliveryman forms; here
           it has to sit level with the 40px fields beside it. */
        .reg-section .select2-container--default .select2-selection--single { height: 40px; }

        /* The validator's own error element (form-validation.js). It carries Bootstrap's
           text-danger and small, which this page does not load, so the colour and size are set
           here rather than left to chance. */
        .reg-section .form-validation-error { display: block; margin-top: 4px; font-size: 12px; line-height: 1.4; color: #e74c3c; }

        .vendor-reg-map { position: relative; height: 253px; border-radius: 10px; overflow: hidden; }
        .vendor-reg-map #map { height: 253px; }

        /*
          The buttons are a row of two fixed sizes, so the reset cannot be left to stretch to the
          row height the way a flex item does by default, and the submit drops the full-width
          block styling it carries for the single-button forms.
        */
        .reg-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 20px; }
        .reg-actions .btn-reset,
        .reg-actions .submit-btn { height: 40px; padding: 0; margin: 0; display: inline-flex; align-items: center; justify-content: center; }
        .reg-actions .btn-reset { width: 100px; }
        .reg-actions .submit-btn { width: 188px; }

        /* The owner's photo: the 1:1 box itself is .upload-area--square in landing.css, shared
           with the delivery man and rider sign-up forms. */
        .vendor-reg-photo { margin-top: 20px; }
        .vendor-reg-photo__hint { font-weight: 400; color: var(--text); font-size: .75rem; }

        /* The panel's info notice. It is .rule-hint in delivery-rule.css, which the admin
           chrome loads and this page does not, so the same measurements are repeated here
           rather than pulling a whole admin stylesheet onto the landing layout. */
        .reg-hint {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin: 0 0 16px;
            padding: 14px 16px;
            border-radius: 8px;
            background: #EFF3FE;
            color: var(--title);
            font-size: 13px;
            line-height: 1.6;
        }
        .reg-hint > img { flex-shrink: 0; width: 15px; height: 15px; margin-top: 3px; }

        /* OTP step */
        .otp-modal {
            position: fixed;
            inset: 0;
            z-index: 1080;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: rgba(255, 255, 255, .72);
            backdrop-filter: blur(3px);
        }
        .otp-modal[hidden] { display: none; }

        .otp-modal__card {
            position: relative;
            width: 100%;
            max-width: 440px;
            padding: 36px 36px 28px;
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 18px 48px rgba(51, 66, 87, .18);
        }

        .otp-modal__close {
            position: absolute;
            top: 16px;
            inset-inline-end: 16px;
            width: 28px;
            height: 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 0;
            border-radius: 50%;
            background: transparent;
            color: #8a94a6;
            cursor: pointer;
        }
        .otp-modal__close:hover { color: var(--title); }

        .otp-modal__title { margin: 0 0 6px; font-size: 1.3rem; font-weight: 700; color: var(--title); }
        .otp-modal__lead { margin: 0 0 30px; font-size: .9rem; color: var(--text); }

        /* Six boxes, so they share the row rather than each claiming a fixed width: 56px apiece
           would overrun the card. flex-basis sets the ideal and max-width keeps them from
           stretching into letterboxes on a wide card. */
        .otp-modal__boxes { display: flex; justify-content: center; gap: 10px; }

        .otp-modal__box {
            flex: 1 1 0;
            min-width: 0;
            max-width: 52px;
            aspect-ratio: 1 / 1;
            padding: 0;
            border: 1px solid var(--border);
            border-radius: 10px;
            background: #fff;
            color: var(--title);
            font-size: 1.35rem;
            font-weight: 600;
            text-align: center;
            outline: none;
            transition: .2s;
        }
        .otp-modal__box:focus { border-color: var(--green); box-shadow: 0 0 0 3px rgba(var(--primary-rgb), .1); }
        .otp-modal .is-invalid .otp-modal__box { border-color: #e74c3c; }

        .otp-modal__error {
            min-height: 20px;
            margin: 12px 0 0;
            font-size: .82rem;
            color: #e74c3c;
            text-align: center;
        }

        .otp-modal__verify {
            width: 100%;
            height: 52px;
            margin-top: 18px;
            border: 0;
            border-radius: 10px;
            background: var(--green);
            color: #fff;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: .25s;
        }
        .otp-modal__verify:hover:not(:disabled) { background: var(--primary-dark); }
        .otp-modal__verify:disabled { opacity: .6; cursor: not-allowed; }

        .otp-modal__resend {
            display: block;
            margin: 14px auto 0;
            padding: 4px 8px;
            border: 0;
            background: transparent;
            color: var(--green);
            font-size: .85rem;
            font-weight: 600;
            cursor: pointer;
        }
        .otp-modal__resend:disabled { color: var(--text); cursor: default; }

        @media (max-width: 575.98px) {
            .otp-modal__card { padding: 30px 20px 22px; }
            .otp-modal__boxes { gap: 7px; }
            .otp-modal__box { font-size: 1.15rem; }
        }
    </style>
@endpush

{{--
    Vendor sign-up (multi-store plan, decision #1): the vendor's ACCOUNT only — owner, phone,
    operating zone and address, sign-in. No store and no business plan here; after the admin
    approves the account the vendor adds stores, and each store is reviewed on its own.
--}}
@section('content')
    <section class="page-hero">
        <div class="container">
            <h1>{{ translate('Vendor registration') }}</h1>
            <div class="breadcrumb">
                <a href="{{ route('home') }}">{{ translate('messages.home') }}</a> / {{ translate('Vendor registration') }}
            </div>
        </div>
    </section>

    <section class="reg-section">
        <div class="reg-container">
            <form class="validate-form" action="{{ route('restaurant.store') }}" method="post" id="form-id" autocomplete="off" enctype="multipart/form-data">
                @csrf
                <div class="reg-card mb-4">
                    <h3 class="sec-head">
                        <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        {{ translate('Basic information') }}
                    </h3>

                    <div class="row-2">
                        <div>
                            <div class="form-group error-wrapper">
                                <label for="name">{{ translate('Owner full name') }} <span class="req">*</span></label>
                                <input type="text" name="name" id="name" maxlength="191" required autocomplete="name"
                                       placeholder="{{ translate('Type owner full name') }}" value="{{ old('name') }}">
                                @error('name')<div class="form-validation-error text-danger small" data-for="name">{{ $message }}</div>@enderror
                            </div>
                            <div class="row-2">
                                <div class="form-group error-wrapper">
                                    <label for="phone">{{ translate('Business phone') }} <span class="req">*</span></label>
                                    <input type="tel" name="phone" id="phone" required autocomplete="tel"
                                           placeholder="{{ translate('messages.Ex') }}: 017********" value="{{ old('phone') }}">
                                    @error('phone')<div class="form-validation-error text-danger small" data-for="phone">{{ $message }}</div>@enderror
                                </div>
                                <div class="form-group error-wrapper">
                                    <label for="choice_zones">{{ translate('Operation zone') }} <span class="req">*</span></label>
                                    <select name="zone_id" id="choice_zones" required>
                                        <option value="" hidden>{{ translate('Select from dropdown') }}</option>
                                        @foreach($zones as $zone)
                                            <option value="{{ $zone->id }}" {{ (string) old('zone_id') === (string) $zone->id ? 'selected' : '' }}>{{ $zone->display_name ?: $zone->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('zone_id')<div class="form-validation-error text-danger small" data-for="zone_id">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <div class="form-group error-wrapper">
                                <label for="address">{{ translate('Operation address') }} <span class="req">*</span></label>
                                <textarea name="address" id="address" rows="2" maxlength="1000" required autocomplete="street-address"
                                          placeholder="{{ translate('messages.Ex') }}: House#38, Road#04, Demo City">{{ old('address') }}</textarea>
                                @error('address')<div class="form-validation-error text-danger small" data-for="address">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div class="vendor-reg-map map-for-vndor map_custom-controls error-wrapper">
                            <input id="pac-input" class="controls rounded initial-8" title="{{ translate('Search your location') }}" type="text" placeholder="{{ translate('Search here') }}"/>
                            <div id="map"></div>
                            <div class="d-flex bg-white align-items-center gap-1 laglng-controller">
                                <div id="latlng" class="d-flex">
                                    <input type="text" id="latitude" name="latitude" readonly required autocomplete="off" aria-label="{{ translate('Location on map') }}" class="border-0 p-0 m-0 text-center outline-0"
                                           placeholder="{{ translate('messages.Ex') }}: -94.22213" value="{{ old('latitude') }}">
                                    <span class="text-gray1">|</span>
                                    <input type="text" id="longitude" name="longitude" readonly autocomplete="off" class="border-0 p-0 m-0 text-center outline-0"
                                           placeholder="{{ translate('messages.Ex') }}: 103.344322" value="{{ old('longitude') }}">
                                </div>
                            </div>
                            <div id="outOfZone" class="map-alert bg-dark d-flex align-items-center rounded-8 py-2 px-2 fs-12 text-white mb-2">
                                {{ translate('messages.Please select a location within the selected zone.') }}
                            </div>
                        </div>
                        @error('latitude')<div class="form-validation-error text-danger small" data-for="latitude">{{ $message }}</div>@enderror
                    </div>

                    <div class="form-group error-wrapper vendor-reg-photo">
                        <label for="vendorImage">
                            {{ translate('Profile image') }} <span class="req">*</span>
                            <span class="vendor-reg-photo__hint">({{ translate('messages.Ratio') }} 1:1)</span>
                        </label>
                        <div class="upload-area upload-area--square" id="vendorImageArea">
                            <img id="vendorImagePreview" class="preview-img" src="" alt="" style="display:none">
                            <div class="upload-placeholder">
                                <div class="upload-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                </div>
                                <p><strong>{{ translate('Drop here') }}</strong></p>
                                <div class="upload-note">{{ translate('Drag & drop or click to upload') }} &middot; JPG, PNG ({{ translate('Max') }} 2MB)</div>
                            </div>
                            <div class="upload-change">{{ translate('Click to change image') }}</div>
                            <input type="file" name="image" id="vendorImage" class="single_file_input" required aria-label="{{ translate('Profile image') }}"
                                   accept=".webp, .jpg, .png, .jpeg, .gif, .bmp, .tif, .tiff|image/*">
                        </div>
                        @error('image')<div class="form-validation-error text-danger small" data-for="image">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="reg-card mb-4">
                    <h3 class="sec-head">
                        <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                        {{ translate('Login credential') }}
                    </h3>
                    <div class="row-3" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:20px">
                        <div class="form-group error-wrapper">
                            <label for="email">{{ translate('messages.email') }} <span class="req">*</span></label>
                            <input type="email" name="email" id="email" required autocomplete="username" placeholder="{{ translate('messages.Ex') }}: ex@example.com" value="{{ old('email') }}">
                            @error('email')<div class="form-validation-error text-danger small" data-for="email">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-group error-wrapper">
                            <label for="passwordWithRules">{{ translate('messages.password') }} <span class="req">*</span></label>
                            <div class="pw-wrap">
                                <input type="password" name="password" id="passwordWithRules" required autocomplete="new-password"
                                       pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}"
                                       title="{{ translate('Use at least one uppercase letter, one lowercase letter, one number and one symbol.') }} {{ translate('Minimum characters') }}: 8"
                                       placeholder="{{ translate('Type your password') }}">
                                <button type="button" class="eye-btn"><svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                            </div>
                            @error('password')<div class="form-validation-error text-danger small" data-for="password">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-group error-wrapper">
                            <label for="vendor-confirm-password">{{ translate('Confirm password') }} <span class="req">*</span></label>
                            <div class="pw-wrap">
                                <input type="password" name="confirm_password" id="vendor-confirm-password" required autocomplete="new-password"
                                       placeholder="{{ translate('Confirm your password') }}">
                                <button type="button" class="eye-btn"><svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                            </div>
                            <div id="pw-match-error" class="form-hint" style="color:#e74c3c;display:none">{{ translate('messages.Password does not match.') }}</div>
                            @error('confirm_password')<div class="form-validation-error text-danger small" data-for="confirm_password">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="form-group">
                        @include('admin-views.partials._recaptcha')
                    </div>

                    <div class="reg-hint">
                        <img src="{{ asset('public/assets/admin/img/svg/bulb.svg') }}" alt="" aria-hidden="true">
                        <span>{{ translate('We’ll send an OTP to the phone number you provided for verification. This number will also be used for future communication.') }}</span>
                    </div>

                    <div class="terms-check">
                        <input type="checkbox" id="vendorTerms"/>
                        <label for="vendorTerms">{{ translate('messages.I agree to the') }} <a href="{{ route('privacy-policy') }}" target="_blank">{{ translate('Privacy policy') }}</a> {{ translate('messages.and') }} <a href="{{ route('terms-and-conditions') }}" target="_blank">{{ translate('messages.Terms and condition') }}</a></label>
                    </div>
                </div>

                {{-- Filled by the OTP modal, and the only thing that lets store() create the account. --}}
                <input type="hidden" name="otp" id="vendorOtp">

                <div class="reg-actions">
                    <button type="reset" class="btn-reset">{{ translate('Reset') }}</button>
                    <button type="submit" class="submit-btn" id="signInBtn" disabled>{{ translate('Verify & registration') }}</button>
                </div>
            </form>
        </div>
    </section>

    {{--
        Step two. The form is not posted until the code typed here comes back from the server,
        and the server checks it again on submit -- this modal only collects it.
    --}}
    <div class="otp-modal" id="otpModal" role="dialog" aria-modal="true" aria-labelledby="otpTitle" hidden>
        <div class="otp-modal__card">
            <button type="button" class="otp-modal__close" aria-label="{{ translate('Close') }}">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                    <circle cx="12" cy="12" r="10"/><path d="M15 9l-6 6M9 9l6 6"/>
                </svg>
            </button>

            <h2 class="otp-modal__title" id="otpTitle">{{ translate('OTP verification') }}</h2>
            <p class="otp-modal__lead">{{ translate('Check your provided phone number sms to get OTP') }}</p>

            <div class="otp-modal__boxes" id="otpBoxes">
                @for($i = 0; $i < $otpLength; $i++)
                    <input type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="1"
                           class="otp-modal__box" aria-label="{{ translate('Digit') }} {{ $i + 1 }}">
                @endfor
            </div>

            <p class="otp-modal__error" id="otpError" role="alert"></p>

            <button type="button" class="otp-modal__verify" id="otpVerify">{{ translate('Verify') }}</button>

            <button type="button" class="otp-modal__resend" id="otpResend">{{ translate('Resend OTP') }}</button>
        </div>
    </div>
@endsection

@push('script_2')
    @if ($errors->any())
        <script>
            // Blade has already written each message into that field's own
            // .form-validation-error, so only an error whose field is not on this form gets a
            // toast -- otherwise every message would be said twice.
            @foreach ($errors->getMessages() as $field => $messages)
                if (!document.getElementsByName(@json($field)).length) {
                    toastr.error(@json($messages[0]));
                }
            @endforeach
        </script>
    @endif

    <script>
        // map-functionality.js also drives a module picker this form does not have.
        const getAllModules = null;
        const getModuleType = null;
        const checkModuleTypeUrl = null;
        const estimatedPickupText = '';
        const approxDeliveryText = '';

        window.mapConfig = {
            defaultLocation: {!! json_encode($default_location) !!},
            oldLat: parseFloat("{{ old('latitude') }}"),
            oldLng: parseFloat("{{ old('longitude') }}"),
            oldZoneId: "{{ old('zone_id') }}",
            oldAddress: @json(old('address')),
            translations: {
                selectedLocation: "{{ translate('Selected location') }}",
                clickMap: "{{ translate('Click the map to set the latitude and longitude') }}",
                selectZone: "{{ translate('Select zone from the dropdown') }}",
                geolocationError: "{{ translate('Error: your browser does not support geolocation.') }}",
                outOfZone: "{{ translate('messages.Please select a location within the selected zone.') }}",
            },
            urls: {
                zoneCoordinates: "{{ route('admin.zone.get-coordinates', ['id' => ':coordinatesZoneId']) }}",
                zoneGetZone: "{{ route('admin.zone.get-zone') }}",
            }
        };
    </script>
    <script src="{{ asset('public/assets/admin/js/view-pages/map-functionality.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/map-functionality.js')) }}"></script>
    @include('partials._google-maps', ['callback' => 'initMap'])

    <script>
        "use strict";
        document.querySelectorAll('.eye-btn').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                const input = btn.parentElement.querySelector('input');
                input.type = input.type === 'password' ? 'text' : 'password';
            });
        });

        (function () {
            const pw = document.getElementById('passwordWithRules');
            const cpw = document.getElementById('vendor-confirm-password');
            const err = document.getElementById('pw-match-error');
            function check() {
                const mismatch = cpw.value.length > 0 && pw.value !== cpw.value;
                err.style.display = mismatch ? 'block' : 'none';
                cpw.style.borderColor = mismatch ? '#e74c3c' : '';
            }
            cpw.addEventListener('input', check);
            pw.addEventListener('input', function () { if (cpw.value) check(); });
        })();

        document.getElementById('vendorTerms').addEventListener('change', function () {
            document.getElementById('signInBtn').disabled = !this.checked;
        });

        /* Reset. Six of these fields carry old(), so the browser's own reset puts the last rejected
           submission BACK rather than clearing, and it cannot touch the map pin, the photo preview,
           the zone's select2 or a stale OTP at all. It also left the submit button enabled, because
           unticking the terms box by reset fires no change event. So the clearing is explicit.
           Hung on the form's reset event rather than the button, so it fires however reset starts. */
        (function () {
            const form = document.getElementById('form-id');
            const phone = document.getElementById('phone');
            // Read while the page is untouched: with the country picker on, the vendor may change it.
            const defaultCountry = window.intlTelInputGlobals
                ?.getInstance(phone)?.getSelectedCountryData().iso2;

            form.addEventListener('reset', function () {
                // Queued behind the browser's own reset pass, so nothing it restores survives.
                setTimeout(function () {
                    ['name', 'phone', 'address', 'latitude', 'longitude', 'email',
                     'passwordWithRules', 'vendor-confirm-password', 'vendorOtp', 'pac-input']
                        .forEach(function (id) {
                            const field = document.getElementById(id);
                            if (field) field.value = '';
                        });
                    // Hides the password rule list (form-validation.js) and the mismatch note.
                    document.getElementById('passwordWithRules').dispatchEvent(new Event('input'));

                    const iti = window.intlTelInputGlobals?.getInstance(phone);
                    if (iti) {
                        if (defaultCountry) iti.setCountry(defaultCountry);
                        // The layout's own blur handler puts the dial code back on an empty field.
                        phone.dispatchEvent(new Event('blur'));
                    }

                    $('#choice_zones').val(null).trigger('change');

                    const preview = document.getElementById('vendorImagePreview');
                    preview.src = '';
                    preview.style.display = 'none';
                    document.getElementById('vendorImageArea').classList.remove('has-preview');

                    clearMapSelection();
                    // Set with !important in five places in map-functionality.js, so it has to be
                    // cleared the same way or the plain property loses.
                    document.getElementById('outOfZone').style.setProperty('display', 'none', 'important');
                    document.getElementById('pw-match-error').style.display = 'none';
                    form.querySelectorAll('.form-validation-error').forEach(function (el) { el.remove(); });

                    // Reset fires no change event, so the submit gate is closed by hand.
                    document.getElementById('vendorTerms').checked = false;
                    document.getElementById('signInBtn').disabled = true;
                });
            });
        })();

        /* The owner's photo: preview, and drop as well as click. */
        (function () {
            const area = document.getElementById('vendorImageArea');
            const input = document.getElementById('vendorImage');
            const preview = document.getElementById('vendorImagePreview');
            if (!area || !input) return;

            function show(file) {
                if (!file) return;
                const reader = new FileReader();
                reader.onload = function (e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                    area.classList.add('has-preview');
                };
                reader.readAsDataURL(file);
            }

            // The click goes on the area, but not when it started on the input itself -- that
            // would re-open the picker the browser is already opening.
            area.addEventListener('click', function (e) {
                if (e.target !== input) input.click();
            });
            input.addEventListener('change', function () { show(this.files[0]); });

            area.addEventListener('dragover', function (e) { e.preventDefault(); area.style.borderColor = 'var(--green)'; });
            area.addEventListener('dragleave', function () { area.style.borderColor = ''; });
            area.addEventListener('drop', function (e) {
                e.preventDefault();
                area.style.borderColor = '';
                if (!e.dataTransfer.files.length) return;
                input.files = e.dataTransfer.files;
                show(input.files[0]);
            });
        })();

        /*
          Sign-up in two steps.

          Submitting the form no longer posts it. It asks the server to check the whole form and
          text a code to the phone on it; only once the code is typed back does the form go. The
          code is checked server-side again on that post, so nothing here decides anything -- a
          browser that skips this script just posts without an `otp` and is turned away.
        */
        (function () {
            'use strict';

            const form = document.getElementById('form-id');
            const submitBtn = document.getElementById('signInBtn');
            const modal = document.getElementById('otpModal');
            const boxes = Array.prototype.slice.call(document.querySelectorAll('.otp-modal__box'));
            const errorBox = document.getElementById('otpError');
            const verifyBtn = document.getElementById('otpVerify');
            const resendBtn = document.getElementById('otpResend');
            const otpField = document.getElementById('vendorOtp');
            const sendUrl = @json(route('restaurant.otp.send'));
            const checkUrl = @json(route('restaurant.otp.check'));
            const resendLabel = @json(translate('Resend OTP'));
            const sendingLabel = @json(translate('Sending...'));
            const resendInLabel = @json(translate('Resend OTP in'));
            const RESEND_SECONDS = 60;  // same wait the server enforces between codes

            let otpRequested = false;   // set once the server has issued a code for this form
            let resendTimer = null;

            /* Keeps Resend locked and shows the seconds left; restores it when they run out. */
            function startResendCountdown(seconds) {
                clearInterval(resendTimer);
                // Counted against the clock, not by ticks, so a throttled background tab is not behind.
                const endsAt = Date.now() + seconds * 1000;

                function tick() {
                    const left = Math.ceil((endsAt - Date.now()) / 1000);
                    if (left <= 0) {
                        clearInterval(resendTimer);
                        resendBtn.disabled = false;
                        resendBtn.textContent = resendLabel;
                        return;
                    }
                    resendBtn.disabled = true;
                    resendBtn.textContent = resendInLabel + ' ' + Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
                }

                tick();
                resendTimer = setInterval(tick, 1000);
            }

            function setError(message) {
                errorBox.textContent = message || '';
                document.getElementById('otpBoxes').classList.toggle('is-invalid', !!message);
            }

            /* Verify stays out of reach until all six boxes hold a digit. */
            function syncVerifyState() {
                verifyBtn.disabled = code().length < boxes.length;
            }

            /* Whichever of the two the vendor can actually see right now. */
            function showFailure(message) {
                if (modal.hidden) {
                    toastr.error(message);
                    return;
                }

                setError(message);
            }

            function openModal() {
                modal.hidden = false;
                document.body.style.overflow = 'hidden';
                boxes.forEach(function (b) { b.value = ''; });
                setError('');
                syncVerifyState();
                boxes[0].focus();
            }

            function closeModal() {
                modal.hidden = true;
                document.body.style.overflow = '';

                // The reCAPTCHA v3 token was minted for the submit that opened this modal, and it
                // is good for one verification. Leaving it in the form -- along with the captcha
                // partial's `captchaCleared` flag, which is what tells that handler a token is
                // already attached -- meant the next attempt posted a spent token and came back
                // as a captcha failure the person could do nothing about. Clearing both sends the
                // next submit back through the captcha for a fresh token.
                const captchaToken = form.querySelector('#g-recaptcha-response');
                if (captchaToken) captchaToken.value = '';
                delete form.dataset.captchaCleared;
            }

            function code() {
                return boxes.map(function (b) { return b.value; }).join('');
            }

            /* Ask the server to validate the form and send a code. */
            function requestOtp(onSent, onFailed) {
                onFailed = onFailed || function () {};

                const data = new FormData(form);
                data.delete('otp');

                fetch(sendUrl, {
                    method: 'POST',
                    body: data,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    credentials: 'same-origin',
                })
                    .then(function (r) { return r.json().then(function (body) { return { ok: r.ok, body: body }; }); })
                    .then(function (res) {
                        if (res.ok && res.body.sent) {
                            otpRequested = true;
                            onSent();
                            return;
                        }

                        // Asked again inside the server's wait: not an error, just count it down.
                        if (res.body.retry_after && !modal.hidden) {
                            startResendCountdown(res.body.retry_after);
                            return;
                        }

                        onFailed();

                        // A field the server rejected: say so on the form, not in a modal the
                        // vendor cannot fix anything from.
                        const errors = res.body.errors;
                        if (errors) {
                            closeModal();
                            // Placed by the same validator that handles the client-side pass, so
                            // a server refusal reads identically. A field that is not on this form
                            // still has to be heard, so what cannot be placed is toasted.
                            Object.keys(errors).forEach(function (field) {
                                const input = form.querySelector('[name="' + field + '"]');
                                if (input && window.FormValidation) {
                                    window.FormValidation.showError(input, errors[field][0]);
                                } else {
                                    toastr.error(errors[field][0]);
                                }
                            });
                            const firstShown = form.querySelector('.form-validation-error');
                            if (firstShown) firstShown.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            return;
                        }

                        // The error line lives inside the modal, which is not open yet on the
                        // first request -- writing there would leave the vendor with no message
                        // at all. A resend fails with the modal open, so that one stays in place.
                        showFailure(res.body.message || '{{ translate('Failed to send OTP') }}');
                    })
                    .catch(function () {
                        onFailed();
                        showFailure('{{ translate('Failed to send OTP') }}');
                    });
            }

            form.addEventListener('submit', function (e) {
                // The second pass, once a code is in hand, is the real post.
                if (otpField.value) return;

                // With reCAPTCHA v3 the captcha partial takes the first submit, fetches a token
                // and re-submits. Let it: on that second pass the token is in the form and goes
                // up with the request below. An empty token with the built-in captcha showing
                // (set_default_captcha = 1) means v3 was given up on, so there is nothing to wait
                // for; with no token field at all the image captcha is the only one in play.
                const captchaToken = form.querySelector('#g-recaptcha-response');
                const builtInFlag = form.querySelector('#set_default_captcha_value');
                if (captchaToken && !captchaToken.value && !(builtInFlag && builtInFlag.value === '1')) {
                    return;
                }

                e.preventDefault();

                // The panel's own validator: a message beside every invalid field at once, and
                // the first one focused and scrolled to. The same call the admin forms make
                // through their `.global-ajax-form` handler. Run here as well as in the
                // validator's own submit listener, because this handler would otherwise ask for a
                // code on an invalid form.
                let formOk = ! window.FormValidation || window.FormValidation.validateForm(form);

                // The phone is judged separately, and after that sweep. intl-tel-input pre-fills
                // the dial code, so `required` sees '+880' and lets an untouched field through --
                // and blanking it first does not help, because the layout binds its OWN submit
                // handler that puts the dial code straight back (initTelInputs: restoreDialCode).
                // So rather than fight the order, the box is judged on what it holds and the
                // message written the same way the validator writes its own.
                const phoneBox = document.getElementById('phone');
                const phoneIti = window.intlTelInputGlobals?.getInstance(phoneBox);
                if (window.FormValidation && phoneIti
                    && phoneBox.value.trim() === '+' + phoneIti.getSelectedCountryData().dialCode) {
                    window.FormValidation.showError(phoneBox, window.FormValidation.requiredMessage(phoneBox));
                    phoneBox.classList.add('is-invalid');
                    formOk = false;
                }

                if (! formOk) {
                    window.FormValidation.notifyFirstInvalid(form);
                    // The validator binds its own submit listener too, and this one runs first.
                    // Letting it through would start a second pass whose clearError() wipes the
                    // phone message written just above -- the box holds '+880', so on its own
                    // terms it is valid. Stopping here keeps the one verdict that accounts for it.
                    e.stopImmediatePropagation();
                    return;
                }

                submitBtn.disabled = true;
                requestOtp(function () {
                    submitBtn.disabled = false;
                    openModal();
                    startResendCountdown(RESEND_SECONDS);
                });

                // A rejected request leaves the button stuck otherwise.
                setTimeout(function () { submitBtn.disabled = false; }, 8000);
            });

            /* One digit per box, moving along as they are typed. */
            boxes.forEach(function (box, i) {
                box.addEventListener('input', function () {
                    box.value = box.value.replace(/\D/g, '').slice(0, 1);
                    setError('');
                    syncVerifyState();
                    if (box.value && i < boxes.length - 1) boxes[i + 1].focus();
                });

                box.addEventListener('keydown', function (e) {
                    if (e.key === 'Backspace' && !box.value && i > 0) boxes[i - 1].focus();
                    if (e.key === 'ArrowLeft' && i > 0) boxes[i - 1].focus();
                    if (e.key === 'ArrowRight' && i < boxes.length - 1) boxes[i + 1].focus();
                    if (e.key === 'Enter') { e.preventDefault(); verifyBtn.click(); }
                });

                // A pasted code fills the row rather than landing one digit in one box.
                box.addEventListener('paste', function (e) {
                    e.preventDefault();
                    const digits = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
                    for (let k = 0; k < boxes.length - i; k++) boxes[i + k].value = digits[k] || '';
                    boxes[Math.min(i + digits.length, boxes.length - 1)].focus();
                    setError('');
                    syncVerifyState();
                });
            });

            verifyBtn.addEventListener('click', function () {
                if (code().length < boxes.length) {
                    setError('{{ translate('Please enter the complete OTP') }}');
                    return;
                }

                verifyBtn.disabled = true;

                // Asked here so a wrong digit is answered in the modal. The post that follows
                // checks it again and is what actually spends it -- this is not the gate.
                const body = new FormData();
                body.append('_token', form.querySelector('[name=_token]').value);
                body.append('phone', form.querySelector('[name=phone]').value);
                body.append('otp', code());

                fetch(checkUrl, {
                    method: 'POST',
                    body: body,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    credentials: 'same-origin',
                })
                    .then(function (r) { return r.json().then(function (b) { return { ok: r.ok, body: b }; }); })
                    .then(function (res) {
                        if (!res.ok || !res.body.verified) {
                            verifyBtn.disabled = false;
                            setError(res.body.message || '{{ translate('messages.OTP is not matched') }}');
                            boxes.forEach(function (b) { b.value = ''; });
                            boxes[0].focus();
                            return;
                        }

                        otpField.value = code();
                        form.submit();
                    })
                    .catch(function () {
                        verifyBtn.disabled = false;
                        setError('{{ translate('messages.OTP is not matched') }}');
                    });
            });

            resendBtn.addEventListener('click', function () {
                resendBtn.disabled = true;
                resendBtn.textContent = sendingLabel;
                setError('');
                requestOtp(function () {
                    boxes.forEach(function (b) { b.value = ''; });
                    boxes[0].focus();
                    startResendCountdown(RESEND_SECONDS);
                }, function () {
                    // Nothing was sent, so there is nothing to wait for.
                    resendBtn.disabled = false;
                    resendBtn.textContent = resendLabel;
                });
            });

            modal.querySelector('.otp-modal__close').addEventListener('click', closeModal);
            modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && !modal.hidden) closeModal();
            });
        })();
    </script>

@endpush
