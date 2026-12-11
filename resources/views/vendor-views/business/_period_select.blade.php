{{-- A period filter that reloads the page with the choice, keeping the other filters. $anchor is the id of the card it sits in, so the reload lands back on that card. --}}
<form method="GET" action="{{ url()->current() }}#{{ $anchor }}" class="m-0">
    @foreach(request()->except($name) as $key => $value)
        @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
    @endforeach
    <select name="{{ $name }}" class="custom-select mdb-select" onchange="this.form.submit()">
        @foreach($periodLabels as $key => $label)
            <option value="{{ $key }}" {{ $value === $key ? 'selected' : '' }}>{{ $label }}</option>
        @endforeach
    </select>
</form>
