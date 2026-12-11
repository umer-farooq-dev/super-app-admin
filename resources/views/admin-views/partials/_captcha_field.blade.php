{{--
    The inside of the captcha row: the text box, the image, and the reload button.

    It lives on its own because the reload endpoint re-renders exactly this much and drops it
    back into the row over AJAX. Keeping both sides on one file is what stops a reloaded
    captcha from coming back with different markup and a broken layout.

    Expects $captcha from RecaptchaService::viewData().
--}}
<input type="text"
       class="{{ $captcha['input_class'] }}"
       name="custome_recaptcha"
       id="custome_recaptcha"
       placeholder="{{ translate('Enter recaptcha value') }}"
       autocomplete="off"
       spellcheck="false"
       autocapitalize="none"
       value="{{ $captcha['prefill'] }}">

<div class="captcha-field__media">
    <img class="captcha-field__image" src="{{ $captcha['image'] }}" alt="{{ translate('Captcha image') }}">
    <button type="button" class="captcha-field__reload reloadCaptcha"
            aria-label="{{ translate('Reload captcha') }}"
            title="{{ translate('Reload captcha') }}">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
             stroke="currentColor" width="18" height="18" aria-hidden="true" focusable="false">
            <path stroke-linecap="round" stroke-linejoin="round"
                  d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
        </svg>
    </button>
</div>
