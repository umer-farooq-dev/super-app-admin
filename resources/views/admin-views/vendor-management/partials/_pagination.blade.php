{{--
    List footer: page links. $paginator, $keep -- query keys to carry over (search, tab).
--}}
<div class="page-area">
    {!! $paginator->appends(request()->only($keep))->links() !!}
</div>
