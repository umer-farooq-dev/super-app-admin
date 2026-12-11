{{--
    A dashboard rail drawn as item cards, in the POS item card's design (pos.css `.pos-card`): a
    square picture with the metric as a badge on it, the name in up to two lines and a muted line
    under it (the store, or a count), at most ten. Used by the vendor Business overview, the store
    dashboard and the service provider dashboard; `partials._dashboard-list-card` stays the list
    form for every other dashboard.

    @param string $title, $icon, $tone       the card head, as `partials._dashboard-list-card`
    @param string|null $view_all_url          optional "View all" link in the head
    @param string $metric_icon, $metric_label the metric badge
    @param string $placeholder                the picture when an item has none
    @param string $empty_icon, $empty_text, $empty_sub  the empty state
    @param iterable $rows                     [url?, image, name, sub?, metric, metric_text?]
--}}
<div class="mdb-card__head">
    <div class="mdb-card__heading">
        <span class="mdb-card__heading-icon mdb-tone--{{ $tone }}"><i class="{{ $icon }}"></i></span>
        <h2 class="mdb-card__title">{{ $title }}</h2>
    </div>
    @if(!empty($view_all_url))
        <a href="{{ $view_all_url }}" class="mdb-link">{{ translate('View all') }} <i class="tio-arrow-forward"></i></a>
    @endif
</div>

@if(count($rows) > 0)
    <ol class="mdb-icards">
        @foreach($rows as $row)
            <li>
                <a class="mdb-icard" @if(!empty($row['url'])) href="{{ $row['url'] }}" @endif title="{{ $row['name'] }}">
                <div class="mdb-icard__media">
                    <img class="onerror-image" src="{{ $row['image'] ?? $placeholder }}" data-onerror-image="{{ $placeholder }}"
                         alt="{{ $row['name'] }}" loading="lazy" width="160" height="160">
                    <span class="mdb-icard__metric mdb-tone--{{ $tone }}" title="{{ $metric_label }}">
                        <i class="{{ $metric_icon }}"></i>
                        <span class="sr-only">{{ $metric_label }}:</span>
                        {{ $row['metric_text'] ?? number_format($row['metric']) }}
                    </span>
                </div>
                <div class="mdb-icard__body">
                    <h3 class="mdb-icard__name">{{ $row['name'] }}</h3>
                    @if(!empty($row['sub']))
                        <p class="mdb-icard__sub">{{ $row['sub'] }}</p>
                    @endif
                </div>
                </a>
            </li>
        @endforeach
    </ol>
@else
    {{-- The rails' own empty state (module-dashboard.css `.mdb-empty--rail`): a plain grey glyph,
         a medium title and a lighter line, centred in the card. --}}
    <div class="mdb-empty mdb-empty--rail">
        <span class="mdb-empty__icon"><i class="{{ $empty_icon ?? $icon }}"></i></span>
        <p class="mdb-empty__text">{{ $empty_text ?? translate('No data found') }}</p>
        @if(!empty($empty_sub))
            <p class="mdb-empty__sub">{{ $empty_sub }}</p>
        @endif
    </div>
@endif
