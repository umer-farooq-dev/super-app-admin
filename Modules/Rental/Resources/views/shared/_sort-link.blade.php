{{--
    A sortable column title, as on the other panel lists: toggles `sort` / `direction` in the query
    string and starts again from page one.

    @param string $column  the `sort` key (whitelisted by the service that reads it)
    @param string $title
--}}
@php($sorted = request('sort') === $column)
@php($nextDirection = $sorted && request('direction') !== 'desc' ? 'desc' : 'asc')
<a href="{{ request()->fullUrlWithQuery(['sort' => $column, 'direction' => $nextDirection, 'page' => null]) }}"
   class="d-inline-flex align-items-center gap-1 text-title" title="{{ translate('messages.Sort') }}">
    {{ $title }}
    <i class="{{ $sorted ? (request('direction') === 'desc' ? 'tio-arrow-downward' : 'tio-arrow-upward') : 'tio-arrow-upward opacity-50' }} fs-12"></i>
</a>
