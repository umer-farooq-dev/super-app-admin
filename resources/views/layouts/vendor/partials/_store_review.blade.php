{{--
    The notice over the dashboard of a store the admin has not decided on yet (decision #32).
    The dashboard itself still renders, blurred, behind it. Data: VendorLayoutService::storeReview().
--}}
@if($storeReview ?? null)
<div class="store-review-gate" role="alertdialog" aria-modal="true" aria-labelledby="store-review-title">
    <div class="store-review-card">
        {{-- The design's own store mark: a scalloped awning over the shopfront. Drawn here
             because the panel's icon set has no flat two-tone store. --}}
        <svg class="store-review-card__mark" viewBox="0 0 60 52" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path fill="#FF4B4B" d="M10 0h40a5 5 0 0 1 4.6 3.1L60 17v5
                Q51 30 44 22 Q37 30 29.8 22 Q22.7 30 15.6 22 Q8.5 30 1.4 22 L0 17 5.4 3.1A5 5 0 0 1 10 0Z"/>
            <path fill="#F8B22D" d="M3.5 28h53v22a2 2 0 0 1-2 2H37V37H23v15H5.5a2 2 0 0 1-2-2Z"/>
        </svg>

        <h2 class="store-review-card__title" id="store-review-title">{{ $storeReview['title'] }}</h2>
        <p class="store-review-card__text">{{ $storeReview['text'] }}</p>
        @if($storeReview['note'])
            @include('vendor-views.business.stores._deny_note', ['note' => $storeReview['note'], 'class' => 'mt-3 store-review-card__deny'])
        @endif

        <a class="store-review-card__action" href="{{ $storeReview['actionUrl'] }}">{{ $storeReview['actionLabel'] }}</a>
    </div>
</div>

@if($storeReview['tip'] ?? null)
    {{-- Shown once each time a pending store is selected (VendorLayoutService::pendingSetupTip):
         it points at the one menu the store can use until the admin decides. Placed beside its
         rail button below. --}}
    @include('partials._coach-mark', [
        'id' => 'pending-setup-tip',
        'class' => 'd-none',
        'side' => 'left',
        {{-- 1029: over the sidebar (1020) and the notice (1025), under the topbar (1030) so the
             store switcher's list opens over it. --}}
        'style' => 'position: fixed; z-index: 1029;',
        'title' => $storeReview['tip']['title'],
        'body' => $storeReview['tip']['body'],
        'action' => $storeReview['tip']['action'],
    ])
    <script>
        "use strict";
        document.addEventListener('DOMContentLoaded', function () {
            const rail = document.querySelector('.v2-rail-btn[data-section="{{ $storeReview['tip']['section'] }}"]');
            const tip = document.getElementById('pending-setup-tip');
            // No rail button (an employee without that menu) or a hidden rail (small screens): no tip.
            if (! rail || ! tip || rail.offsetParent === null) return;

            // Moved to the body so `position: fixed` is measured against the viewport.
            const place = function () {
                const box = rail.getBoundingClientRect();
                tip.style.insetInlineStart = (box.right + 4) + 'px';
                tip.style.top = (box.top + box.height / 2) + 'px';
                tip.style.transform = 'translateY(-50%)';
            };
            document.body.appendChild(tip);
            tip.classList.remove('d-none');
            place();
            window.addEventListener('resize', place);

            tip.querySelectorAll('.js-coach-dismiss').forEach(function (button) {
                button.addEventListener('click', function () {
                    window.removeEventListener('resize', place);
                    tip.remove();
                });
            });
        });
    </script>
@endif

<style>
    /* The page stays where it is: no scrolling behind a notice the vendor cannot dismiss. */
    body.store-review-lock { overflow: hidden; }

    body.store-review-lock main#content { position: relative; }

    body.store-review-lock main#content > .content {
        filter: blur(5px);
        pointer-events: none;
        user-select: none;
    }

    /* main#content starts one topbar below the viewport, so pulling the gate back up by that
       much and giving it the full viewport height centres the card on screen -- and taking its
       width from main keeps it centred over the content area in both compact mode and RTL. */
    .store-review-gate {
        position: absolute;
        inset-block-start: calc(-1 * var(--v2-topbar-h, 56px));
        inset-inline: 0;
        /* Under the topbar (1030) and the pending-setup tip (1029), over the blurred page. */
        z-index: 1025;
        display: flex;
        align-items: center;
        justify-content: center;
        height: 100vh;
        padding: 24px;
    }

    .store-review-card {
        box-sizing: border-box;
        display: flex;
        flex-direction: column;
        align-items: center;
        width: 500px;
        max-width: 100%;
        /* The design leaves 72px above the illustration and 40px below the button. */
        padding: 72px 40px 40px;
        text-align: center;
        background: #FFFFFF;
        border-radius: 16px;
        box-shadow: 0 8px 28px rgba(0, 0, 0, 0.16);
    }

    .store-review-card__mark {
        flex: none;
        width: 60px;
        height: 52px;
    }

    .store-review-card__title {
        margin: 25px 0 0;
        font-family: 'Inter', sans-serif;
        font-size: 18px;
        font-weight: 700;
        line-height: 22px;
        color: #222324;
    }

    .store-review-card__text {
        max-width: 400px;
        margin: 10px 0 0;
        font-family: 'Inter', sans-serif;
        font-size: 14px;
        font-weight: 400;
        line-height: 21px;
        color: #646566;
    }

    /* The card centres its text; the deny note reads from the start edge like everywhere else. */
    .store-review-card__deny {
        text-align: start;
    }

    .store-review-card__action {
        display: flex;
        align-items: center;
        justify-content: center;
        height: 45px;
        margin-top: 40px;
        padding: 0 24px;
        font-family: 'Inter', sans-serif;
        font-size: 14px;
        font-weight: 600;
        line-height: 18px;
        color: #FFFFFF;
        background: #107980;
        border-radius: 5px;
    }

    .store-review-card__action:hover,
    .store-review-card__action:focus {
        color: #FFFFFF;
        background: #006161;
        text-decoration: none;
    }
</style>
@endif
