<form action="{{ url()->current() }}" method="GET">
    <div class="input--group input-group input-group-merge input-group-flush">
        <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="{{ translate('Search by name') }}">
        <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
    </div>
</form>
