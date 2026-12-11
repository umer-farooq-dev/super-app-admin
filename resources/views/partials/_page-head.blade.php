@php
    $title      = $title ?? null;
    $icon       = $icon ?? null;
    $icon_class = $icon_class ?? null;
    $subtitle   = $subtitle ?? null;
    $count      = $count ?? null;
    $count_id   = $count_id ?? null;
    $actions    = $actions ?? null;
@endphp

<div class="page-header{{ $actions ? ' d-flex justify-content-between align-items-center flex-wrap gap-2' : '' }}">
    <div>
        <h1 class="page-header-title">
            @if($icon)
                <span class="page-header-icon"><img src="{{ $icon }}" alt=""></span>
            @elseif($icon_class)
                <i class="{{ $icon_class }}"></i>
            @endif
            <span>
                {{ $title }}
                @if(!is_null($count))
                    <span class="badge badge-soft-dark ml-2" @if($count_id) id="{{ $count_id }}" @endif>{{ $count }}</span>
                @endif
            </span>
        </h1>
        @if($subtitle)
            <p class="page-header-text">{{ $subtitle }}</p>
        @endif
    </div>

    @if($actions)
        <div class="page-header-actions">@include($actions)</div>
    @endif
</div>
