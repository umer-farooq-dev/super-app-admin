{{--
    The dark tooltip that points at a control on a first visit.

    Every one of these used to be written where it was needed, which is why no two of them
    matched. This is the markup; `.coach-tip` in admin-v2.css is the look. Dismissing is the
    caller's job -- these tips remember themselves in localStorage under keys only the caller
    knows (per vendor, per store), so there is nothing sensible to do here.

    $id     dom id, so the caller can find it
    $title  the heading
    $body   the sentence under it
    $action the button's label
    $skip   the quiet dismiss link's label, or null for a button-only tip
    $side   'right' when the tip sits LEFT of the control (arrow points right), 'left' when it
            sits right of it. Defaults to 'right'.
    $class  anything extra, e.g. d-none while the caller decides whether to show it
    $style  inline placement, since where a tip goes is the caller's business
--}}
<div class="coach-tip coach-tip--{{ $side ?? 'right' }} {{ $class ?? '' }}"
     @isset($id) id="{{ $id }}" @endisset
     @isset($style) style="{{ $style }}" @endisset
     role="dialog" aria-label="{{ $title }}">
    <div class="coach-tip__card">
        <div class="coach-tip__text">
            <h6 class="coach-tip__title">{{ $title }}</h6>
            <p class="coach-tip__body">{{ $body }}</p>
        </div>
        <div class="coach-tip__actions">
            @isset($skip)
                <button type="button" class="coach-tip__skip js-coach-dismiss">{{ $skip }}</button>
            @endisset
            <button type="button" class="coach-tip__btn js-coach-dismiss">{{ $action }}</button>
        </div>
    </div>
    <span class="coach-tip__arrow" aria-hidden="true"></span>
</div>
