{{--
    The flat shopfront of the dashboard welcome (design 029): a slate fascia over a five-lobe
    awning, the shop below it. Drawn here because the panel's store images are a line icon and a
    different illustration; the colours and the geometry are the design's own, in a 30x30 box.
--}}
<svg class="{{ $class ?? '' }}" viewBox="0 0 30 30" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    {{-- Fascia --}}
    <rect x="4" y="0.5" width="22" height="3.5" fill="#415A6B"/>

    {{-- Awning: five bands. Each flares from the fascia -- where the five meet at 3.5, 8.1,
         12.7, 17.3, 21.9 and 26.5 -- out to the full width, then ends in a half-round lobe. --}}
    <path d="M3.5 4H8.1L6 8H0Z" fill="#F3705A"/>
    <path d="M8.1 4H12.7L12 8H6Z" fill="#E8EAE9"/>
    <path d="M12.7 4H17.3L18 8H12Z" fill="#F3705A"/>
    <path d="M17.3 4H21.9L24 8H18Z" fill="#E8EAE9"/>
    <path d="M21.9 4H26.5L30 8H24Z" fill="#F3705A"/>

    <path d="M0 8h6v1.5a3 3 0 0 1-6 0Z" fill="#F05540"/>
    <path d="M6 8h6v1.5a3 3 0 0 1-6 0Z" fill="#CED6E0"/>
    <path d="M12 8h6v1.5a3 3 0 0 1-6 0Z" fill="#F05540"/>
    <path d="M18 8h6v1.5a3 3 0 0 1-6 0Z" fill="#CED6E0"/>
    <path d="M24 8h6v1.5a3 3 0 0 1-6 0Z" fill="#F05540"/>

    {{-- Shop --}}
    <rect x="1.5" y="12" width="27" height="16" fill="#F3F3F3"/>
    <rect x="4.5" y="17" width="8.5" height="11" fill="#415A6B"/>
    <rect x="15.5" y="17" width="11" height="9" fill="#415A6B"/>
    <rect x="17" y="18.3" width="8.5" height="6.4" fill="#8AD7F8"/>
    <path d="M22.3 18.9 18.6 22.6M23.6 20.2 20.6 23.2" stroke="#55C0EB" stroke-width="1.1" stroke-linecap="round"/>
    <rect y="28" width="30" height="2" fill="#CED6E0"/>
</svg>
