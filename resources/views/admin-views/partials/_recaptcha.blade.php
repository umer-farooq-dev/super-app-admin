{{--
    The one captcha control, for every form that needs one.

    Drop it inside a <form> and it brings its own markup, styling and behaviour -- the host page
    wires nothing. Expects $captcha from RecaptchaService::viewData(), which the controller
    rendering the form passes down ready to print.

    Two checks can be on screen, never both:
      * Google reCAPTCHA v3, which is invisible and runs on submit;
      * the built-in image captcha, used when reCAPTCHA is switched off, and used automatically
        when reCAPTCHA is switched on but cannot verify -- wrong keys, keys registered to
        another domain, or Google unreachable. Without that second case a misconfigured key
        locks everyone out of an invisible check with nothing on screen to solve.
--}}
@if($captcha['google_enabled'])
    <input type="hidden" name="g-recaptcha-response" id="g-recaptcha-response">
    <input type="hidden" name="set_default_captcha" id="set_default_captcha_value" value="0">
@endif

<div class="captcha-field{{ $captcha['google_enabled'] ? ' captcha-field--idle' : '' }}"
     id="reload-captcha"
     data-captcha-field
     data-reload-url="{{ route('reload-captcha') }}"
     @if($captcha['preflight']) data-preflight-url="{{ route('recaptcha-preflight') }}" @endif
     @if($captcha['site_key']) data-site-key="{{ $captcha['site_key'] }}" @endif>
    @include('admin-views.partials._captcha_field')
</div>

@once
    <style>
        /* Self-contained so the row lines up the same on the admin login, the storefront
           contact form and the registration pages -- those sit on different stylesheets, and
           the old markup mixed Bootstrap 4 and 5 spacing utilities, which is why the box and
           the image used to sit at different heights. */
        .captcha-field {
            display: flex;
            align-items: stretch;
            gap: 12px;
            width: 100%;
            margin: 0 0 16px;
        }

        .captcha-field--idle { display: none; }

        /* Wrapped in the host's own field container: let that container own the spacing rather
           than adding ours underneath it. */
        .form-group > .captcha-field { margin-bottom: 0; }

        .captcha-field__input {
            flex: 1 1 auto;
            min-width: 0;
            margin: 0;
            align-self: stretch;
            /* Unset by default, so the host form's own input styling decides the height. A page
               whose fields are sized by a selector this input cannot match sets the variable
               instead of restyling the control. */
            height: var(--captcha-field-height, auto);
        }

        /* The image is taken out of flow so it cannot set a height floor of its own. That
           leaves the row's height decided by the text box alone, and the box beside it
           stretches to meet it -- so the two line up on any theme, whatever height that
           theme gives its inputs. Matching them by hardcoding a height instead would drift
           the moment one page styled its fields differently. */
        .captcha-field__media {
            position: relative;
            flex: 0 0 auto;
            width: 164px;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            padding: 4px;
            background: #fff;
            border: 1px solid rgba(0, 0, 0, .14);
            border-radius: 6px;
            overflow: hidden;
        }

        .captcha-field__image {
            position: absolute;
            left: 4px;
            top: 50%;
            transform: translateY(-50%);
            width: auto;
            max-width: calc(100% - 44px);
            max-height: calc(100% - 8px);
            border-radius: 4px;
            -webkit-user-select: none;
            user-select: none;
            pointer-events: none;
        }

        /* Stretches instead of carrying a fixed height, for the same reason the image is out
           of flow: a 32px button would put a 42px floor under the whole row and push the text
           box taller than the fields above it on themes whose inputs are shorter than that. */
        .captcha-field__reload {
            flex: 0 0 auto;
            align-self: stretch;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: auto;
            min-height: 0;
            padding: 0;
            margin: 0;
            border: 0;
            border-radius: 4px;
            background: transparent;
            color: #6b7280;
            cursor: pointer;
            transition: background-color .15s ease, color .15s ease;
        }

        .captcha-field__reload:hover,
        .captcha-field__reload:focus-visible { background: rgba(0, 0, 0, .06); color: #111827; }
        .captcha-field__reload:focus { outline: none; }
        .captcha-field__reload:focus-visible { outline: 2px solid currentColor; outline-offset: 1px; }
        .captcha-field__reload.is-busy { opacity: .5; pointer-events: none; }
        .captcha-field__reload.is-busy svg { animation: captcha-spin .6s linear infinite; }

        @keyframes captcha-spin { to { transform: rotate(360deg); } }

        /* Stacked on narrow screens: side by side, the image would squeeze the box below a
           usable width on a phone. */
        @media (max-width: 575.98px) {
            .captcha-field { flex-direction: column; gap: 8px; }
            .captcha-field__media { align-self: stretch; width: auto; height: 48px; }
        }
    </style>
@endonce

@if($captcha['google_enabled'])
    <script src="https://www.google.com/recaptcha/api.js?render={{ $captcha['site_key'] }}" async defer></script>
@endif

@once
    <script>
        (function () {
            'use strict';

            var GRACE_MS = 8000;

            function notify(message) {
                if (window.toastr && typeof window.toastr.error === 'function') {
                    window.toastr.error(message);
                }
            }

            // Stop asking for a reCAPTCHA this page cannot obtain, and show the image captcha
            // instead. The server reaches the same conclusion from Google's error codes; this
            // is the half that can be decided without a round trip.
            function showBuiltIn(field, form, message) {
                field.classList.remove('captcha-field--idle');
                var flag = form && form.querySelector('#set_default_captcha_value');
                if (flag) flag.value = '1';
                var input = field.querySelector('.captcha-field__input');
                if (input) input.focus();
                if (message) notify(message);
            }

            function reload(field, button) {
                var url = field.getAttribute('data-reload-url');
                if (!url) return;
                if (button) button.classList.add('is-busy');

                fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
                    .then(function (data) {
                        if (!data) return;
                        var image = field.querySelector('.captcha-field__image');
                        if (image && data.image) image.src = data.image;
                        var input = field.querySelector('.captcha-field__input');
                        if (input) input.value = data.prefill || '';
                    })
                    .catch(function () { /* the old image stays on screen and still works */ })
                    .then(function () { if (button) button.classList.remove('is-busy'); });
            }

            // Settle on page load whether these keys can verify, rather than letting the first
            // visitor find out by being turned away. Runs only while the answer is unknown: once
            // the server has recorded a verdict either way, the attribute is not rendered at all.
            // api.js is loaded async, so grecaptcha is typically still undefined when the page
            // fires DOMContentLoaded. Wait for it rather than giving up on the spot.
            function whenGrecaptchaReady(callback) {
                var waited = 0;
                (function poll() {
                    if (typeof grecaptcha !== 'undefined' && grecaptcha.ready) return callback();
                    if ((waited += 100) > GRACE_MS) return;   // never arrived; submit-time check covers it
                    setTimeout(poll, 100);
                })();
            }

            function preflight(field, form, siteKey) {
                var url = field.getAttribute('data-preflight-url');
                if (!url) return;

                var csrf = form.querySelector('input[name="_token"]');
                if (!csrf) return;

                whenGrecaptchaReady(function () {
                grecaptcha.ready(function () {
                    grecaptcha.execute(siteKey, { action: 'preflight' }).then(function (value) {
                        return fetch(url, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrf.value,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({ token: value }),
                        });
                    }).then(function (r) {
                        return r.ok ? r.json() : Promise.reject(r.status);
                    }).then(function (data) {
                        if (data && data.usable === false) {
                            showBuiltIn(field, form, null);
                        }
                    }).catch(function () {
                        // Inconclusive. The submit-time check still covers it.
                    });
                });
                });
            }

            function init(field) {
                if (field.dataset.captchaReady === '1') return;
                field.dataset.captchaReady = '1';

                var form = field.closest('form');

                field.addEventListener('click', function (e) {
                    var button = e.target.closest('.reloadCaptcha');
                    if (!button) return;
                    e.preventDefault();
                    reload(field, button);
                });

                var siteKey = field.getAttribute('data-site-key');
                var token = form && form.querySelector('#g-recaptcha-response');
                if (!form || !siteKey || !token) return; // image captcha only -- nothing to intercept

                preflight(field, form, siteKey);

                form.addEventListener('submit', function (e) {
                    // Something else already rejected this submit; leave its message standing.
                    if (e.defaultPrevented) return;
                    if (form.dataset.captchaCleared === '1') return; // token attached, let it through
                    var flag = form.querySelector('#set_default_captcha_value');
                    if (flag && flag.value === '1') return;          // on the image captcha now

                    e.preventDefault();

                    if (typeof grecaptcha === 'undefined') {
                        showBuiltIn(field, form, @json(translate('reCAPTCHA could not be loaded. Please use the captcha below.')));
                        return;
                    }

                    // execute() resolves even when the key is registered to another domain, so a
                    // rejection is not the only way this goes wrong -- hence the timer, and the
                    // server-side check that catches the token that looks fine but is not.
                    var settled = false;
                    var timer = setTimeout(function () {
                        if (settled) return;
                        settled = true;
                        showBuiltIn(field, form, @json(translate('reCAPTCHA did not respond. Please use the captcha below.')));
                    }, GRACE_MS);

                    grecaptcha.ready(function () {
                        grecaptcha.execute(siteKey, { action: 'submit' }).then(function (value) {
                            if (settled) return;
                            settled = true;
                            clearTimeout(timer);
                            token.value = value;
                            form.dataset.captchaCleared = '1';
                            // requestSubmit() re-runs the page's own submit validation;
                            // submit() would skip it.
                            if (typeof form.requestSubmit === 'function') form.requestSubmit();
                            else form.submit();
                        }).catch(function () {
                            if (settled) return;
                            settled = true;
                            clearTimeout(timer);
                            showBuiltIn(field, form, @json(translate('reCAPTCHA could not be verified. Please use the captcha below.')));
                        });
                    });
                });
            }

            function boot() {
                document.querySelectorAll('[data-captcha-field]').forEach(init);
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', boot);
            } else {
                boot();
            }
        })();
    </script>
@endonce
