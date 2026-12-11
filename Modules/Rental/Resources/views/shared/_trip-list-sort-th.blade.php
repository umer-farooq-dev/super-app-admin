{{-- A sortable trip list header (same pattern as the cancel reason list). Expects $column (a TripListFilter::SORTABLE key), $title and optional $thClass. --}}
@php($sortLink = \Modules\Rental\Services\Trip\TripListFilter::sortLink($column))
<th class="border-0 {{ $thClass ?? '' }}">
    <a href="{{ $sortLink['url'] }}" class="d-inline-flex align-items-center gap-1 text-title" title="{{ translate('messages.Sort') }}">
        {{ $title }}
        <i class="{{ $sortLink['direction'] ? ($sortLink['direction'] === 'desc' ? 'tio-arrow-downward' : 'tio-arrow-upward') : 'tio-arrow-upward opacity-50' }} fs-12"></i>
    </a>
</th>
