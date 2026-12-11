<nav class="tps-nav tps-nav--sub mb-0" aria-label="{{ $label }}">
    <div class="tps-nav__scroll">
        @foreach ($tabs as $tab)
            <a href="{{ route($tab['route']) }}"
               class="tps-nav__item {{ $tab['current'] ? 'is-active' : '' }}"
               @if ($tab['current']) aria-current="page" @endif>
                <span>{{ $tab['label'] }}</span>
            </a>
        @endforeach
    </div>
</nav>
