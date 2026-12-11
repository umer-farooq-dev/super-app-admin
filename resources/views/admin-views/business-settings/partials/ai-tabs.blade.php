<nav class="tps-nav" aria-label="{{ translate('AI setup sections') }}">
    <div class="tps-nav__scroll">
        <a href="{{ route('admin.business-settings.openAI') }}"
           class="tps-nav__item {{ ($current ?? '') === 'config' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'config') aria-current="page" @endif>
            <span>{{ translate('AI configuration') }}</span>
        </a>
        <a href="{{ route('admin.business-settings.openAISettings') }}"
           class="tps-nav__item {{ ($current ?? '') === 'settings' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'settings') aria-current="page" @endif>
            <span>{{ translate('AI Settings') }}</span>
        </a>
        <a href="{{ route('admin.business-settings.openAITest') }}"
           class="tps-nav__item {{ ($current ?? '') === 'test' ? 'is-active' : '' }}"
           @if (($current ?? '') === 'test') aria-current="page" @endif>
            <span>{{ translate('Test AI') }}</span>
        </a>
    </div>
</nav>
