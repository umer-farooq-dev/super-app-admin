@extends('layouts.vendor.app')

@section('title', translate('Business plan'))

@push('css_or_js')
    @include('vendor-views.business.stores._page_design')

    {{-- `.admin-alert` (the notice under the plans) lives in admin-shared.css, which the layout
         does not load -- every page using the class loads it itself. --}}
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">

    {{-- Step two of Add New Store. Built from the design rather than the panel's card/radio
         styles, like step one.

         Tokens read off the design: panel #F7F8FA · card border and dividers #E9E9EA · plan name
         and tick #107980 · price #222324 · feature text #656566. --}}
    <style>
        .plan-panel {
            padding: 20px;
            background: #F7F8FA;
            border-radius: 8px;
        }

        /* The design fits four cards in the panel with the fourth meeting its edge: the row
           scrolls sideways rather than wrapping, so every card keeps the same width however
           many plans the admin publishes. */
        .plan-grid {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: 240px;
            padding: 4px 0 10px;
            /* Two rows the cards share, so every price tile is as tall as the tallest -- the
               Commission one, which carries a line of explanation. A browser without subgrid
               ignores the rule below and the tiles simply size to their own content. */
            grid-template-rows: auto auto;
            gap: 7px 16px;
            overflow-x: auto;
            scrollbar-width: thin;
            scrollbar-color: #D5D8DD transparent;
        }

        /* Drag to scroll — see script_2. The cards keep their own pointer cursor; only the
           grabbing state overrides it, so a press anywhere in the row reads as a drag. */
        .plan-grid,
        .pay-grid { cursor: grab; }

        .plan-grid.is-dragging,
        .pay-grid.is-dragging,
        .plan-grid.is-dragging .plan,
        .pay-grid.is-dragging .pay {
            cursor: grabbing;
            user-select: none;
        }

        /* Commission carries no feature list, so when it is the only plan on offer NOTHING fills
           the second row, it collapses to a few pixels and the card becomes a stub. A floor on
           that row keeps the card the shape it has beside real plans. Scoped to the case: with
           any plan present the row is sized by the longest feature list, as designed. */
        .plan-grid:not(:has(.plan__features)) { grid-template-rows: auto minmax(150px, auto); }

        .plan-grid::-webkit-scrollbar { height: 6px; }
        .plan-grid::-webkit-scrollbar-track { background: transparent; }
        .plan-grid::-webkit-scrollbar-thumb { background: #D5D8DD; border-radius: 3px; }

        .plan {
            position: relative;
            display: grid;
            grid-row: span 2;
            grid-template-rows: subgrid;
            padding: 10px;
            margin: 0;
            background: #fff;
            border: 1px solid #E9E9EA;
            border-radius: 10px;
            cursor: pointer;
            transition: background-color .15s ease, border-color .15s ease;
        }

        .plan__input {
            position: absolute;
            width: 1px;
            height: 1px;
            opacity: 0;
            pointer-events: none;
        }

        /* The price tile: 80 from border to border — 14 of padding either side of a 22 name line
           and a 28 price line — over a fainter border than the card's, with a soft shadow. */
        .plan__head {
            padding: 14px;
            background: #fff;
            border: 1px solid #EFEFEF;
            border-radius: 8px;
            box-shadow: 0 2px 6px rgba(140, 152, 164, 0.1);
        }


        .plan__name {
            display: block;
            font-size: 16px;
            font-weight: 600;
            line-height: 22px;
            color: #107980;
        }

        /* The design's prices are short enough to sit on one line with the term. A longer one
           (a currency written out, two decimals) drops the term to the next line instead of
           breaking the amount in half. */
        /* The term reads on its own line under the amount, so a long price keeps its size
           instead of being squeezed beside it. */
        .plan__price {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            margin: 0;
            font-size: 24px;
            font-weight: 700;
            line-height: 28px;
            color: #222324;
        }

        .plan__amount { white-space: nowrap; }

        .plan__term {
            font-size: 14px;
            font-weight: 400;
            line-height: 20px;
            color: #656566;
        }

        .plan__note {
            margin: 6px 0 0;
            font-size: 12px;
            line-height: 18px;
            color: #656566;
        }

        .plan__features {
            padding: 0 10px;
            margin: 0;
            list-style: none;
        }

        .plan__features li {
            display: flex;
            gap: 12px;
            align-items: center;
            height: 41px;
            font-size: 14px;
            line-height: 20px;
            color: #656566;
            border-bottom: 1px solid #E9E9EA;
        }

        .plan__features li:last-child {
            border-bottom: 0;
        }

        /* Each tick sits in its own 16px circle of Background/Section 2. */
        .plan__features span {
            display: flex;
            flex: none;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            background: #F7F8FA;
            border-radius: 50%;
        }

        .plan__features svg {
            width: 10px;
            height: 10px;
            color: #107980;
        }

        /* Chosen plan — the teal outline and the filled tick of the design's Pro card. */
        .plan__check {
            position: absolute;
            top: 25px;
            inset-inline-end: 25px;
            display: none;
            width: 20px;
            height: 20px;
            color: #fff;
            background: #107980;
            border-radius: 50%;
            padding: 3px;
        }

        .plan__input:checked ~ .plan__check { display: block; }

        /* Hover — the tinted card of the design: the body turns Background/Section 3, the border
           goes teal, the dividers cool to match and each tick circle flips to white so it still
           reads against the tint. The price tile stays white. */
        .plan:hover {
            background: #F0F2F5;
            border-color: #107980;
        }

        .plan:hover .plan__features li { border-bottom-color: #DBDDE0; }

        .plan:hover .plan__features span { background: #fff; }

        .plan:has(.plan__input:checked) {
            border-color: #107980;
            box-shadow: inset 0 0 0 1px #107980;
        }

        .plan-empty {
            padding: 40px 0;
            font-size: 14px;
            color: #656566;
            text-align: center;
        }

        /* Payment — no node of its own in the design, so it borrows the plan row's: the same
           tinted panel, the same card shell, hover tint and chosen state, scrolling sideways on
           a narrower column. */
        .pay-grid {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: 160px;
            gap: 16px;
            padding: 4px 0 10px;
            overflow-x: auto;
            scrollbar-width: thin;
            scrollbar-color: #D5D8DD transparent;
        }

        .pay-grid::-webkit-scrollbar { height: 6px; }
        .pay-grid::-webkit-scrollbar-track { background: transparent; }
        .pay-grid::-webkit-scrollbar-thumb { background: #D5D8DD; border-radius: 3px; }

        .pay {
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 4px;
            align-items: center;
            padding: 16px 14px;
            margin: 0;
            background: #fff;
            border: 1px solid #E9E9EA;
            border-radius: 10px;
            cursor: pointer;
            transition: background-color .15s ease, border-color .15s ease;
        }

        .pay__input {
            position: absolute;
            width: 1px;
            height: 1px;
            opacity: 0;
            pointer-events: none;
        }

        .pay__logo {
            width: 100%;
            height: 36px;
            margin-bottom: 6px;
            object-fit: contain;
        }

        .pay__name {
            max-width: 100%;
            overflow: hidden;
            font-size: 14px;
            font-weight: 500;
            line-height: 20px;
            color: #222324;
            text-align: center;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .pay__meta {
            font-size: 12px;
            line-height: 18px;
            color: #656566;
        }

        .pay:hover {
            background: #F0F2F5;
            border-color: #107980;
        }

        .pay:has(.pay__input:checked) {
            border-color: #107980;
            box-shadow: inset 0 0 0 1px #107980;
        }

        .pay .plan__check {
            top: 8px;
            inset-inline-end: 8px;
        }

        .pay__input:checked ~ .plan__check { display: block; }

    </style>
@endpush

@section('content')
    <div class="content container-fluid">
        {{-- Page header — Figma 28626:11168, the same one step one carries. --}}
        <div class="biz-page-head">
            <h1 class="biz-page-head__title">
                <img src="{{ asset('public/assets/admin/img/svg/page-shop.svg') }}" alt="">
                <span>{{ translate('Add new store') }}</span>
            </h1>
        </div>

        <form action="{{ $formAction }}" method="post" id="business-plan-form">
            @csrf

            <div class="biz-card">
                <div class="biz-card__head biz-card__head--section">
                    <h3 class="biz-card__title">{{ translate('Subscription Plan') }}</h3>
                    <p class="biz-card__subtitle">{{ translate('Here you setup your business plan.') }}</p>
                </div>
                <div class="biz-card__body">
                    <div class="plan-panel">
                        <div class="plan-grid">
                            @if($commissionOn)
                                <label class="plan">
                                    <input type="radio" name="business_plan" value="commission" class="plan__input plan-choice" data-paid="0"
                                           {{ $chosenPlan === 'commission' ? 'checked' : '' }}>
                                    @include('vendor-views.business.stores._plan_check')
                                    <div class="plan__head">
                                        <span class="plan__name">{{ translate('Commission') }}</span>
                                        <p class="plan__price"><span class="plan__amount">{{ $commission }}%</span></p>
                                        <p class="plan__note">{{ translate('Pay a commission on each order instead of a plan.') }}</p>
                                    </div>
                                </label>
                            @endif

                            @if($subscriptionOn)
                                @foreach($packages as $package)
                                    <label class="plan">
                                        <input type="radio" name="package_id" value="{{ $package['id'] }}" class="plan__input plan-choice" data-paid="1"
                                               {{ $chosenPlan === 'subscription' && $chosenPackageId === $package['id'] ? 'checked' : '' }}>
                                        @include('vendor-views.business.stores._plan_check')
                                        <div class="plan__head">
                                            <span class="plan__name">{{ $package['name'] }}</span>
                                            <p class="plan__price"><span class="plan__amount">{{ $package['price'] }}</span>
                                                <span class="plan__term">/ {{ $package['validity'] }} {{ translate('Days') }}</span></p>
                                        </div>
                                        @include('vendor-views.business.stores._plan_features', ['features' => $package['features']])
                                    </label>
                                @endforeach
                            @endif
                        </div>

                        @if(! $commissionOn && (! $subscriptionOn || ! $packages))
                            <div class="plan-empty">{{ translate('No business plan is available. Please contact the admin.') }}</div>
                        @endif
                    </div>

                    {{-- Outside the plan row, not inside it: subscription is switched on for the
                         platform but this module has no package published, so the row above holds
                         commission alone. Without saying so that reads as a bug -- the vendor knows
                         plans exist, because other modules show them. --}}
                    @if($commissionOn && $subscriptionOn && ! $packages)
                        <div class="admin-alert mt-3">
                            <span class="text-info fs-16">
                                <i class="tio-light-on"></i>
                            </span>
                            <span>{{ translate('No subscription plan has been published for this module yet. You can continue with commission, or ask the admin to add one.') }}</span>
                        </div>
                    @endif
                </div>
            </div>

            <div class="biz-card d-none" id="plan-payment">
                <div class="biz-card__head biz-card__head--section">
                    <h3 class="biz-card__title">{{ translate('Payment') }}</h3>
                    <p class="biz-card__subtitle">{{ translate('A paid plan is charged now and starts when the admin approves the store; if the store is denied, the payment goes back to your wallet.') }}</p>
                </div>
                <div class="biz-card__body">
                    <div class="plan-panel">
                        <div class="pay-grid">
                            {{-- A trial is how a package is paid for, not a plan of its own: the vendor
                                 picks the package they want and takes it free for the trial period
                                 (A5, settled 2026-10-12). --}}
                            @if($freeTrial['status'] === 1)
                                <label class="pay">
                                    <input type="radio" name="payment" value="free_trial" id="pay-trial" class="pay__input">
                                    @include('vendor-views.business.stores._plan_check')
                                    <svg class="pay__logo" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                                        <rect x="4" y="14" width="28" height="16" rx="2.5" fill="#107980"/>
                                        <rect x="2.5" y="9" width="31" height="6" rx="2" fill="#15A0A8"/>
                                        <rect x="15.5" y="9" width="5" height="21" fill="#FFBB38"/>
                                        <path d="M18 9c-1.4-3.2-3.2-4.6-5.2-4.2-1.9.4-2.6 2.5-1.3 3.6.9.8 3 1.2 6.5.6Z" fill="#FFBB38"/>
                                        <path d="M18 9c1.4-3.2 3.2-4.6 5.2-4.2 1.9.4 2.6 2.5 1.3 3.6-.9.8-3 1.2-6.5.6Z" fill="#FFBB38"/>
                                    </svg>
                                    <span class="pay__name">{{ translate('Free trial') }}</span>
                                    <span class="pay__meta">{{ $freeTrial['days'] }} {{ translate('Days') }}</span>
                                </label>
                            @endif
                            @if($walletBalance !== null)
                                <label class="pay">
                                    <input type="radio" name="payment" value="wallet" id="pay-wallet" class="pay__input">
                                    @include('vendor-views.business.stores._plan_check')
                                    <img class="pay__logo" src="{{ asset('public/assets/admin/img/wallet-in.svg') }}" alt="">
                                    <span class="pay__name">{{ translate('Wallet') }}</span>
                                    <span class="pay__meta">{{ $walletBalanceLabel }}</span>
                                </label>
                            @endif
                            @foreach($paymentMethods as $method)
                                <label class="pay">
                                    <input type="radio" name="payment" value="{{ $method['gateway'] }}" class="pay__input">
                                    @include('vendor-views.business.stores._plan_check')
                                    {{-- gateway_image_full_url already falls back to the payment placeholder
                                         when the admin uploaded no image for the gateway. --}}
                                    <img class="pay__logo" src="{{ $method['gateway_image_full_url'] }}" alt="">
                                    <span class="pay__name">{{ $method['gateway_title'] ?: ucwords(str_replace('_', ' ', $method['gateway'])) }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            {{-- Footer — Figma 28626:11469, as step one. --}}
            <div class="biz-actions">
                <div class="biz-actions__group">
                    <a href="{{ $backUrl }}" class="biz-act biz-act--secondary">{{ translate('messages.Back') }}</a>
                    <button type="submit" class="biz-act biz-act--primary">
                        <img src="{{ asset('public/assets/admin/img/svg/disk.svg') }}" alt="">
                        <span id="plan-submit-label">{{ $chosenPlan === 'commission' ? translate('Proceed') : translate('Pay and Proceed') }}</span>
                    </button>
                </div>
            </div>
            {{-- Watched by the script in _page_design: once this scrolls out of sight the
                 buttons above are floating, and only then do they take a surface. --}}
            <div class="biz-actions__end" aria-hidden="true"></div>
        </form>
    </div>
@endsection

@push('script_2')
    <script>
        "use strict";
        // Commission and a package are one choice; only a package needs paying for -- and the
        // free trial is one of the ways of paying.
        $(document).on('change', '.plan-choice', function () {
            $('.plan-choice').not(this).prop('checked', false);
            $('#plan-payment').toggleClass('d-none', $(this).data('paid') !== 1);
            // Commission has nothing to pay, so its button does not say "Pay".
            $('#plan-submit-label').text($(this).data('paid') === 1 ? @json(translate('Pay and Proceed')) : @json(translate('Proceed')));
        });
        // Drag the plan and payment rows sideways. Touch is left alone: the browser already
        // scrolls those, and taking the pointer over would break the native momentum.
        $(function () {
            document.querySelectorAll('.plan-grid, .pay-grid').forEach(grid => {
                let startX = 0, startScroll = 0, travelled = 0, pressed = false;

                grid.addEventListener('pointerdown', e => {
                    if (e.button !== 0 || e.pointerType === 'touch') return;
                    pressed = true;
                    travelled = 0;
                    startX = e.clientX;
                    startScroll = grid.scrollLeft;
                });

                grid.addEventListener('pointermove', e => {
                    if (! pressed) return;

                    const moved = e.clientX - startX;
                    travelled = Math.max(travelled, Math.abs(moved));

                    // A few pixels of slack so a plain click still picks a card.
                    if (travelled <= 3) return;

                    if (! grid.classList.contains('is-dragging')) {
                        grid.classList.add('is-dragging');
                        grid.setPointerCapture(e.pointerId);
                    }

                    grid.scrollLeft = startScroll - moved;
                    e.preventDefault();
                });

                const release = () => {
                    pressed = false;
                    grid.classList.remove('is-dragging');
                };

                grid.addEventListener('pointerup', release);
                grid.addEventListener('pointercancel', release);

                // The click that ends a drag must not also tick the card under the cursor.
                grid.addEventListener('click', e => {
                    if (travelled > 3) {
                        e.preventDefault();
                        e.stopPropagation();
                    }
                }, true);

                grid.addEventListener('dragstart', e => e.preventDefault());
            });
        });

        $(document).on('submit', '#business-plan-form', function (e) {
            const chosen = $('.plan-choice:checked');
            if (! chosen.length) {
                e.preventDefault();
                toastr.error(@json(translate('messages.Choose a business plan')));
            } else if (chosen.data('paid') === 1 && ! $('input[name=payment]:checked').length) {
                e.preventDefault();
                toastr.error(@json(translate('messages.Choose a payment method')));
            } else {
                $('#loading').show();
            }
        });
        // Back from a payment gateway restores this page from cache with the loader still up.
        $(window).on('pageshow', () => $('#loading').hide());
    </script>
@endpush
