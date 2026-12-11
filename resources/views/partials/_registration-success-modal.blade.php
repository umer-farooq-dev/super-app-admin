{{--
    "We got it" — shown over whatever page a finished registration lands on.

    It lives in the landing layout rather than in the home view because the page behind it is not
    the point: a flow that ends elsewhere later gets the same confirmation by flashing the same
    key. Nothing renders unless that key is there.

    Flash it as ['title' => ..., 'body' => ...].
--}}
@if(session()->has('registration_success'))
    @php($success = session('registration_success'))

    <div class="reg-done" id="regDoneModal" role="dialog" aria-modal="true" aria-labelledby="regDoneTitle">
        <div class="reg-done__card">
            <button type="button" class="reg-done__close" aria-label="{{ translate('Close') }}">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                    <circle cx="12" cy="12" r="10"/><path d="M15 9l-6 6M9 9l6 6"/>
                </svg>
            </button>

            <div class="reg-done__tick">
                <svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="20 6 9 17 4 12"/>
                </svg>
            </div>

            <h2 class="reg-done__title" id="regDoneTitle">{{ $success['title'] ?? translate('Registration submitted successfully!') }}</h2>
            <p class="reg-done__body">{{ $success['body'] ?? '' }}</p>

            <button type="button" class="reg-done__ok">{{ translate('Okay, got it') }}</button>
        </div>
    </div>

    <style>
        .reg-done {
            position: fixed;
            inset: 0;
            z-index: 1080;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: rgba(255, 255, 255, .72);
            backdrop-filter: blur(3px);
        }

        .reg-done__card {
            position: relative;
            width: 100%;
            max-width: 440px;
            padding: 40px 36px 32px;
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 18px 48px rgba(51, 66, 87, .18);
            text-align: center;
        }

        .reg-done__close {
            position: absolute;
            top: 16px;
            inset-inline-end: 16px;
            width: 28px;
            height: 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 0;
            border-radius: 50%;
            background: transparent;
            color: #8a94a6;
            cursor: pointer;
            transition: .2s;
        }

        .reg-done__close:hover { color: var(--title); background: #f2f4f7; }

        /* Solid brand disc with a soft halo: the white tick needs a coloured ground to be seen at all. */
        .reg-done__tick {
            width: 72px;
            height: 72px;
            margin: 6px auto 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--green);
            color: #fff;
            box-shadow: 0 0 0 10px var(--green-soft), 0 10px 24px rgba(var(--primary-rgb), .35);
            animation: reg-done-pop .45s cubic-bezier(.34, 1.56, .64, 1) both;
        }

        .reg-done__tick polyline {
            stroke-dasharray: 24;
            stroke-dashoffset: 24;
            animation: reg-done-draw .35s .3s ease-out forwards;
        }

        @keyframes reg-done-pop {
            from { transform: scale(.4); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }

        @keyframes reg-done-draw {
            to { stroke-dashoffset: 0; }
        }

        @media (prefers-reduced-motion: reduce) {
            .reg-done__tick, .reg-done__tick polyline { animation: none; stroke-dashoffset: 0; }
        }

        .reg-done__title {
            margin: 0 0 10px;
            font-size: 1.35rem;
            font-weight: 700;
            color: var(--title);
        }

        .reg-done__body {
            margin: 0 0 26px;
            font-size: .92rem;
            line-height: 1.55;
            color: var(--text);
        }

        .reg-done__ok {
            width: 100%;
            height: 52px;
            border: 0;
            border-radius: 10px;
            background: var(--green);
            color: #fff;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: .25s;
        }

        .reg-done__ok:hover { background: var(--primary-dark); }

        @media (max-width: 575.98px) {
            .reg-done__card { padding: 32px 22px 24px; }
        }
    </style>

    <script>
        (function () {
            'use strict';

            var modal = document.getElementById('regDoneModal');
            if (!modal) return;

            function close() {
                modal.remove();
                document.body.style.overflow = '';
            }

            document.body.style.overflow = 'hidden';
            modal.querySelector('.reg-done__ok').addEventListener('click', close);
            modal.querySelector('.reg-done__close').addEventListener('click', close);

            // Clicking the backdrop closes it; clicking inside the card must not.
            modal.addEventListener('click', function (e) {
                if (e.target === modal) close();
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') close();
            });
        })();
    </script>
@endif
