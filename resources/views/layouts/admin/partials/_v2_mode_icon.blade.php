{{-- Sidebar collapse / expand glyph.
     Drawn inline rather than pulled from lucide because it animates between
     its two states — the chevrons turn to point the way the next click will
     go. Swapping two lucide icons meant replacing the node and re-running
     createIcons() on every click, which could only ever pop.
     Styled by the .v2-mode-glyph block in admin-v2.css. Shared by the admin
     and vendor topbars. --}}
<svg class="v2-mode-glyph" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    <path class="v2-mode-glyph__rail" d="M4.25 4.75v14.5"/>
    <g class="v2-mode-glyph__chev">
        <path d="M14 16.5 9.5 12 14 7.5"/>
        <path d="M19 16.5 14.5 12 19 7.5"/>
    </g>
</svg>
