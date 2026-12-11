<nav class="tps-nav tps-nav--sub mb-0" aria-label="{{ translate('Social login setup sections') }}">
    <div class="tps-nav__scroll">
        <a href="{{ route('admin.business-settings.third-party.social-login.view') }}"
           class="tps-nav__item {{ ($current ?? '') === 'config' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'config') aria-current="page" @endif>
            <span>{{ translate('Social login config') }}</span>
        </a>
        <a href="{{ route('admin.business-settings.third-party.social-login.test') }}"
           class="tps-nav__item {{ ($current ?? '') === 'test' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'test') aria-current="page" @endif>
            <span>{{ translate('Test social login') }}</span>
        </a>
    </div>
</nav>
