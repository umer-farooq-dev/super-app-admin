<nav class="tps-nav tps-nav--sub mb-0" aria-label="{{ translate('SMS setup sections') }}">
    <div class="tps-nav__scroll">
        <a href="{{ route('admin.business-settings.third-party.sms-module') }}"
           class="tps-nav__item {{ ($current ?? '') === 'config' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'config') aria-current="page" @endif>
            <span>{{ translate('SMS config') }}</span>
        </a>
        <a href="{{ route('admin.business-settings.third-party.sms-test') }}"
           class="tps-nav__item {{ ($current ?? '') === 'test' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'test') aria-current="page" @endif>
            <span>{{ translate('Send test SMS') }}</span>
        </a>
    </div>
</nav>
