{{--
    The panel switcher (multi-store plan, decision #28): Business Overview, then each store the
    actor may open — module, item count, Pending / Denied. Data: VendorLayoutService::switcher().
--}}
<div class="v2-store-switcher position-relative">
    <button type="button" class="v2-brand v2-brand--switcher d-flex align-items-center" id="v2-store-switcher-btn"
            aria-haspopup="menu" aria-expanded="false">
        @if($switcher['current'] ?? null)
            <img class="v2-brand-mark" src="{{ $switcher['current']->logo_full_url ?: asset('public/assets/admin/img/160x160/img2.jpg') }}" alt=""
                 onerror="this.src='{{ asset('public/assets/admin/img/160x160/img2.jpg') }}'">
            <span class="v2-desktop-only v2-brand-text">
                <span class="v2-brand-titlerow">
                    <span class="d-block v2-brand-title">{{ $switcher['currentName'] }}</span>
                    @if($switcher['currentVerified'] ?? false)<i class="tio-verified text-success v2-verified" title="{{ translate('Verified') }}"></i>@endif
                </span>
                <span class="d-block v2-brand-sub">{{ $switcher['currentModule'] }}</span>
            </span>
        @else
            <span class="v2-brand-mark d-flex align-items-center justify-content-center">@include('layouts.vendor.partials._business_glyph')</span>
            <span class="v2-desktop-only v2-brand-text">
                <span class="d-block v2-brand-title">{{ translate('Business Overview') }}</span>
                <span class="d-block v2-brand-sub">{{ translate('View performance across all stores') }}</span>
            </span>
        @endif
        <i data-lucide="chevron-down"></i>
    </button>

    <div class="v2-switch-pop d-none" id="v2-store-switcher-pop" role="menu">
        @if($switcher['business'] ?? false)
            <a href="{{ route('vendor.switch', 'business') }}" class="v2-switch-row {{ ($switcher['current'] ?? null) ? '' : 'is-current' }}">
                <span class="v2-switch-mark v2-switch-mark--business">@include('layouts.vendor.partials._business_glyph')</span>
                <span class="v2-switch-body">
                    <span class="v2-switch-title v2-switch-title--business">{{ translate('Business Overview') }}</span>
                    <span class="v2-switch-sub">{{ translate('View performance across all stores') }}</span>
                </span>
            </a>
        @endif
        @forelse($switcher['stores'] ?? [] as $row)
            <a href="{{ route('vendor.switch', $row['id']) }}" class="v2-switch-row {{ ($switcher['current']?->id ?? null) === $row['id'] ? 'is-current' : '' }}">
                <img class="v2-switch-mark" alt="" src="{{ $row['logo'] ?: asset('public/assets/admin/img/160x160/img2.jpg') }}"
                     onerror="this.src='{{ asset('public/assets/admin/img/160x160/img2.jpg') }}'">
                <span class="v2-switch-body">
                    {{-- Name and chip together on the left, the status pill pushed to the right. --}}
                    <span class="v2-switch-head">
                        <span class="v2-switch-name">
                            <span class="v2-switch-title">{{ $row['name'] }}</span>
                            @if($row['verified'])<i class="tio-verified text-success v2-verified" title="{{ translate('Verified') }}"></i>@endif
                            @if($row['module'])<span class="v2-switch-chip">{{ $row['module'] }}</span>@endif
                        </span>
                        @if($row['state'] === 'pending')
                            <span class="v2-switch-state v2-switch-state--pending">{{ translate('messages.Pending') }}</span>
                        @elseif($row['state'] === 'denied')
                            <span class="v2-switch-state v2-switch-state--denied">{{ translate('Denied') }}</span>
                        @endif
                    </span>
                    {{-- "Items", "Services" or "Vehicles" — the service decides, since what a
                         store sells depends on its module. --}}
                    <span class="v2-switch-sub">{{ $row['catalogue'] }} {{ $row['catalogueLabel'] }}</span>
                </span>
            </a>
        @empty
            <div class="v2-switch-empty">
                <div class="v2-switch-empty__msg">
                    <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 6h24l2 6a4 4 0 0 1-8 0 4 4 0 0 1-8 0 4 4 0 0 1-8 0z"/>
                        <path d="M5 13v13h22V13"/>
                    </svg>
                    <div class="v2-switch-empty__text">
                        <h6>{{ translate('No Store Yet') }}</h6>
                        <p>{{ translate('You can add stores for your business') }}</p>
                    </div>
                </div>
                <a href="{{ route('vendor.business.stores.create') }}" class="v2-switch-create">{{ translate('Create Store') }}</a>
            </div>
        @endforelse
    </div>
</div>

@push('script_2')
<script>
    "use strict";
    (function () {
        const btn = document.getElementById('v2-store-switcher-btn');
        const pop = document.getElementById('v2-store-switcher-pop');
        if (! btn || ! pop) return;
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            const open = pop.classList.toggle('d-none') === false;
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        // Anything else that wants to open the switcher, such as a prompt to pick a store first.
        document.querySelectorAll('.js-open-store-switcher').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                pop.classList.remove('d-none');
                btn.setAttribute('aria-expanded', 'true');
            });
        });
        document.addEventListener('click', function (e) {
            if (! e.target.closest('#v2-store-switcher-pop, #v2-store-switcher-btn, .js-open-store-switcher')) {
                pop.classList.add('d-none');
                btn.setAttribute('aria-expanded', 'false');
            }
        });
    })();
</script>
@endpush
