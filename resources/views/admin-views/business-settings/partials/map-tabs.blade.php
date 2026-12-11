<nav class="tps-nav tps-nav--sub mb-0" aria-label="{{ translate('Map setup sections') }}">
    <div class="tps-nav__scroll">
        <a href="{{ route('admin.business-settings.third-party.config-setup') }}"
           class="tps-nav__item {{ ($current ?? '') === 'config' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'config') aria-current="page" @endif>
            <span>{{ translate('Map API config') }}</span>
        </a>
        <a href="{{ route('admin.business-settings.third-party.config-test') }}"
           class="tps-nav__item {{ ($current ?? '') === 'test' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'test') aria-current="page" @endif>
            <span>{{ translate('Test map APIs') }}</span>
        </a>
    </div>
</nav>
