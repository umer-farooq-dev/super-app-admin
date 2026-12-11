{{-- Carries the trip list's column sort and page size through the filter sidebar submit. --}}
@foreach(request()->only(['sort', 'direction', 'per_page']) as $sortKey => $sortValue)
    @if(is_string($sortValue) && $sortValue !== '')
        <input type="hidden" name="{{ $sortKey }}" value="{{ $sortValue }}">
    @endif
@endforeach
