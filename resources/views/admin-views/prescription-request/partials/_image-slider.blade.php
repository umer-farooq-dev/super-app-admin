{{--
    The prescription images, one at a time in a fixed-height frame. Shared by the admin request
    panel and the vendor request page.

    The frame used to take each image's own height: a tall phone screenshot filled the panel, a
    wide banner left a gap under it, and the arrows -- centred on that height -- jumped about with
    every slide. Now every image is fitted inside the same box, the arrows stay put, and a
    thumbnail strip shows how many there are and which one is open. Clicking an image opens it
    full size in a new tab, which is how a pharmacist actually reads a prescription.

    Expects `$images` (a list of URLs).
--}}
@php($images = array_values(array_filter((array) $images)))
@if ($images)
    <div class="rx-slider" data-rx-slider>
        <div class="rx-slider__frame">
            @foreach ($images as $index => $image)
                <div class="rx-slide {{ $index === 0 ? '' : 'd-none' }}" data-rx-slide>
                    <a href="{{ $image }}" target="_blank" rel="noopener" class="rx-slide__link" title="{{ translate('messages.View') }}">
                        <img src="{{ $image }}" alt="{{ translate('messages.Prescription') }} {{ $index + 1 }}">
                    </a>
                    <a href="{{ $image }}" download class="btn btn--primary btn-sm rx-download" title="{{ translate('messages.Download') }}"><i class="tio-download-to"></i></a>
                </div>
            @endforeach

            @if (count($images) > 1)
                <button type="button" class="rx-nav rx-nav--prev" data-rx-prev disabled aria-label="{{ translate('messages.Previous') }}"><i class="tio-chevron-left"></i></button>
                <button type="button" class="rx-nav rx-nav--next" data-rx-next aria-label="{{ translate('messages.Next') }}"><i class="tio-chevron-right"></i></button>
                <span class="rx-slider__count" data-rx-count>1 / {{ count($images) }}</span>
            @endif
        </div>

        @if (count($images) > 1)
            <div class="rx-slider__thumbs">
                @foreach ($images as $index => $image)
                    <button type="button" class="rx-slider__thumb {{ $index === 0 ? 'is-active' : '' }}" data-rx-thumb="{{ $index }}"
                            aria-label="{{ translate('messages.Prescription') }} {{ $index + 1 }}">
                        <img src="{{ $image }}" alt="">
                    </button>
                @endforeach
            </div>
        @endif
    </div>
@endif
