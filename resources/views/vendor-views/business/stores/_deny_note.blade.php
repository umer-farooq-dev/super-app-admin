{{-- The admin's deny reason on one line: a red warning icon beside the text, no fill.
     $note is the reason; $link ([url, label]) and $hint are the optional follow-ups. --}}
<div class="d-flex gap-2 {{ $class ?? '' }}">
    <span class="text-danger lh-1 fs-16"><i class="tio-warning"></i></span>
    <div class="fs-14 text-dark">
        <strong>{{ translate('Deny Note') }}:</strong>
        {{ $note ?: translate('messages.N/A') }}
        @isset($link)
            <a href="{{ $link[0] }}">{{ $link[1] }}</a>
        @endisset
        @isset($hint)
            <span class="d-block fs-12 text-muted mt-1">{{ $hint }}</span>
        @endisset
    </div>
</div>
