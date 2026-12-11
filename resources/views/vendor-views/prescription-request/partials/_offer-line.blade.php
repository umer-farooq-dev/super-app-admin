{{--
    One medicine line of a prescription offer, as the Figma lays it out: the name, the price on
    a line of its own in bold, and "per <unit>" muted underneath. It used to put the strength on
    its own line (a bare "250" with no unit read as a price) and squeeze price, struck-through
    price and "/ Pcs" into one small line.

    The strength now trails the name, muted, unless the name already carries it ("Napa 500mg").
    Shared by the admin offer panel and the vendor's read-only offer.
--}}
@php
    $strength = trim((string) ($line['strength'] ?? ''));
    $showStrength = $strength !== '' && ! str_contains(mb_strtolower($line['name'] ?? ''), mb_strtolower($strength));
@endphp
<div class="rx-line d-flex align-items-center gap-3">
    @if ($line['image_full_url'])
        <img class="rx-line-img" src="{{ $line['image_full_url'] }}" alt="">
    @endif
    <div class="flex-grow-1 min-w-0">
        <div class="rx-line__name text-truncate" title="{{ $line['name'] }}">
            {{ $line['name'] }}@if ($line['variant']) <span class="text-muted">({{ $line['variant'] }})</span>@endif
            @if ($showStrength)<span class="text-muted"> · {{ $strength }}</span>@endif
        </div>
        @if ($line['price'] !== null)
            <div class="rx-line__price">
                {{ \App\CentralLogics\Helpers::format_currency($line['price']) }}
                @if ($line['base_price'] > $line['price'])
                    <del class="rx-line__was">{{ \App\CentralLogics\Helpers::format_currency($line['base_price']) }}</del>
                @endif
            </div>
            @if ($line['unit_type'])
                <div class="rx-line__unit">{{ translate('messages.per') }} {{ mb_strtolower($line['unit_type']) }}</div>
            @endif
        @endif
    </div>
    @if ($line['quantity'])
        <span class="rx-line__qty">{{ $line['quantity'] }}</span>
    @endif
</div>
