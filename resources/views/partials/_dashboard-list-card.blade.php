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
    <ol class="mdb-list">
        @foreach($rows as $row)
            <li>
                <a class="mdb-list__item" @if(!empty($row['url'])) href="{{ $row['url'] }}" @endif>
                    <span class="mdb-rank">{{ $loop->iteration }}</span>
                    <img class="mdb-list__media{{ !empty($round) ? ' mdb-list__media--round' : '' }} onerror-image"
                         src="{{ $row['image'] ?? $placeholder }}"
                         data-onerror-image="{{ $placeholder }}"
                         alt="" loading="lazy">
                    <span class="mdb-list__text">
                        <span class="mdb-list__name" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                        @if(!empty($row['sub']))
                            <span class="mdb-list__sub">{{ $row['sub'] }}</span>
                        @endif
                    </span>
                    <span class="mdb-metric mdb-tone--{{ $tone }}" title="{{ $metric_label }}">
                        <i class="{{ $metric_icon }}"></i>
                        <span class="sr-only">{{ $metric_label }}:</span>
                        {{ $row['metric_text'] ?? number_format($row['metric']) }}
                    </span>
                </a>
            </li>
        @endforeach
    </ol>
@else
    {{-- `empty_sub` opts a card into the design's richer empty state (QA Vendor-4): a bare glyph
         instead of the tinted chip, a bold first line and a muted second one. Only the Business
         overview passes it, so the other dozen cards that include this partial are untouched.
         `empty_icon` is separate from `icon` because the heading keeps its own. --}}
    <div class="mdb-empty{{ !empty($empty_sub) ? ' mdb-empty--rich' : '' }}">
        <span class="mdb-empty__icon"><i class="{{ $empty_icon ?? $icon }}"></i></span>
        <p class="mdb-empty__text">{{ $empty_text ?? translate('No data found') }}</p>
        @if(!empty($empty_sub))
            <p class="mdb-empty__sub">{{ $empty_sub }}</p>
        @endif
    </div>
@endif
