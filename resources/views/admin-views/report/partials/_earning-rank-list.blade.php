<div class="mdb-card__head">
    <div class="mdb-card__heading">
        <span class="mdb-card__heading-icon mdb-tone--{{ $tone }}"><i class="{{ $icon }}"></i></span>
        <h2 class="mdb-card__title">{{ $title }}</h2>
    </div>
</div>

@if (count($rows) > 0)
    <ol class="mdb-list mdb-list--scroll">
        @foreach ($rows as $row)
            <li>
                @if (!empty($row['url']))
                    <a class="mdb-list__item mdb-tone--{{ $tone }}" href="{{ $row['url'] }}" target="_blank" rel="noopener noreferrer">
                @else
                    <div class="mdb-list__item mdb-tone--{{ $tone }}">
                @endif
                    <span class="mdb-rank">{{ $loop->iteration }}</span>
                    @if (array_key_exists('image', $row))
                        <img class="mdb-list__media{{ !empty($round) ? ' mdb-list__media--round' : '' }} onerror-image"
                             src="{{ $row['image'] ?: $placeholder }}"
                             data-onerror-image="{{ $placeholder }}"
                             alt="" loading="lazy">
                    @endif
                    <span class="mdb-list__text">
                        <span class="mdb-list__name" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                        @if (!empty($row['sub']))
                            <span class="mdb-list__sub">{{ $row['sub'] }}</span>
                        @endif
                        @isset($row['share'])
                            <span class="mdb-status__bar mt-2"><span style="width: {{ min(100, max(0, (float) $row['share'])) }}%"></span></span>
                        @endisset
                    </span>
                    <span class="d-flex flex-column align-items-end gap-1">
                        <span class="mdb-metric">{{ \App\CentralLogics\Helpers::format_currency($row['amount']) }}</span>
                        @isset($row['share'])
                            <span class="mdb-status__share">{{ $row['share'] }}% {{ translate('Of total') }}</span>
                        @endisset
                    </span>
                @if (!empty($row['url']))
                    </a>
                @else
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
@else
    <div class="mdb-empty">
        <span class="mdb-empty__icon"><i class="{{ $icon }}"></i></span>
        <p class="mdb-empty__text">{{ translate('No data found') }}</p>
    </div>
@endif
