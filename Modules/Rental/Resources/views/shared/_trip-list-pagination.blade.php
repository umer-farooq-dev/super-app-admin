{{-- Page links for the trip lists. Expects $trips (paginator). --}}
<div class="page-area">
    {!! $trips->withQueryString()->links() !!}
</div>
