<nav class="tps-nav tps-nav--sub mb-0" aria-label="{{ translate('Mail setup sections') }}">
    <div class="tps-nav__scroll">
        <a href="{{ route('admin.business-settings.third-party.mail-config') }}"
           class="tps-nav__item {{ ($current ?? '') === 'config' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'config') aria-current="page" @endif>
            <span>{{ translate('Mail Config') }}</span>
        </a>
        <a href="{{ route('admin.business-settings.third-party.test') }}"
           class="tps-nav__item {{ ($current ?? '') === 'test' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'test') aria-current="page" @endif>
            <span>{{ translate('Send Test Mail') }}</span>
        </a>
    </div>
</nav>
