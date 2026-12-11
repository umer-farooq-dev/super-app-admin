<nav class="tps-nav tps-nav--sub mb-0" aria-label="{{ translate('reCAPTCHA setup sections') }}">
    <div class="tps-nav__scroll">
        <a href="{{ route('admin.business-settings.third-party.recaptcha_index') }}"
           class="tps-nav__item {{ ($current ?? '') === 'config' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'config') aria-current="page" @endif>
            <span>{{ translate('reCAPTCHA config') }}</span>
        </a>
        <a href="{{ route('admin.business-settings.third-party.recaptcha_test') }}"
           class="tps-nav__item {{ ($current ?? '') === 'test' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'test') aria-current="page" @endif>
            <span>{{ translate('Test reCAPTCHA') }}</span>
        </a>
    </div>
</nav>
