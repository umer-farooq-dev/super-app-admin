@if ($sortKey ?? null)
    <th class="border-0 {{ $class ?? '' }} {{ ($filters['sort'] ?? null) === $sortKey ? (($filters['direction'] ?? 'desc') === 'asc' ? 'sorting_asc' : 'sorting_desc') : 'sorting' }}">
        <a href="{{ request()->fullUrlWithQuery(['sort' => $sortKey, 'direction' => ($filters['sort'] ?? null) === $sortKey && ($filters['direction'] ?? 'desc') === 'asc' ? 'desc' : 'asc', 'page' => null]) }}"
            class="pharmacy-sort-link stretched-link text-reset">{{ $label }}</a>
        {{-- stretched-link spreads the click area over the whole (sticky, so positioned) cell: the
             sort arrow is the theme's th.sorting:after, outside this link, and is what people click. --}}
    </th>
@else
    <th class="border-0 {{ $class ?? '' }}">{{ $label }}</th>
@endif
