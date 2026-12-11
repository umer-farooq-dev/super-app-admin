@if (!empty($tabs))
    <div class="js-nav-scroller hs-nav-scroller-horizontal mb-20">
        <ul class="nav mb-0 nav-tabs border-0 nav--tabs nav--pills">
            @foreach ($tabs as $tabKey => $tabLabel)
                <li class="nav-item">
                    <a class="nav-link {{ $tab === $tabKey ? 'active' : '' }}"
                       href="{{ route($route, $tabKey === 'order' ? [] : ['tab' => $tabKey]) }}">
                        {{ $tabLabel }}
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
@endif
