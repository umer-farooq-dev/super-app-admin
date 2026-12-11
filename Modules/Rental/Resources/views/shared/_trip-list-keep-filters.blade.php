{{-- Carries the trip list's active sidebar filters through a search submit. --}}
@foreach(request()->except(['search', 'page', 'status']) as $filterKey => $filterValue)
    @foreach((array) $filterValue as $filterItem)
        @if(is_scalar($filterItem) && $filterItem !== '')
            <input type="hidden" name="{{ $filterKey }}{{ is_array($filterValue) ? '[]' : '' }}" value="{{ $filterItem }}">
        @endif
    @endforeach
@endforeach
