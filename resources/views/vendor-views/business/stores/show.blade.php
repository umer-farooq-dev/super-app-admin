@extends('layouts.vendor.app')

@section('title', $labels['title'])

@push('css_or_js')
    @include('vendor-views.business.stores._page_design')

    {{-- Store Details — built from the design's own CSS (Figma 28626:12075, the Pending state).
         The three states share everything but the ribbon's tone and wording.

         Tokens: Primary #107980 · Text/Primary #222324 · Info Base #5C8FFC / Dark #245BD1 ·
                 Danger Base #FF4040 / Dark #CB2020 · Warning Base #FFBB38 · Success Base #04BB7B ·
                 System Background #F7F8FA · Section Secondary #F0F2F5 --}}
    <style>
        .sd-head {
            display: flex;
            align-items: center;
            height: 35px;
            margin-bottom: 16px;
        }

        .sd-head__left {
            display: flex;
            flex: 1 1 auto;
            gap: 6px;
            align-items: flex-start;
            min-width: 0;
        }

        .sd-head__title {
            display: flex;
            gap: 10px;
            align-items: center;
            height: 24px;
            margin: 0;
            font-size: 20px;
            font-weight: 600;
            line-height: 24px;
            color: #1E2022;
            text-transform: capitalize;
        }

        .sd-head__title img { width: 20px; height: 20px; }

        .sd-chip {
            display: flex;
            flex: none;
            gap: 10px;
            align-items: center;
            justify-content: center;
            height: 23px;
            padding: 4px 6px;
            font-size: 12px;
            font-weight: 500;
            line-height: 15px;
            border-radius: 4px;
        }

        .sd-chip--pending { color: #5C8FFC; background: #EFF4FF; }
        .sd-chip--denied { color: #CB2020; background: rgba(255, 64, 64, 0.1); }

        .sd-head__actions {
            display: flex;
            flex: none;
            gap: 16px;
            align-items: center;
            justify-content: flex-end;
        }

        .sd-action {
            display: flex;
            gap: 10px;
            align-items: center;
            justify-content: center;
            height: 35px;
            padding: 9px 16px;
            margin: 0;
            font-size: 14px;
            font-weight: 600;
            line-height: 17px;
            text-align: center;
            text-decoration: none;
            text-transform: capitalize;
            border: 0;
            border-radius: 5px;
        }

        .sd-action i { flex: none; font-size: 16px; line-height: 1; }

        .sd-action--status { color: #222324; background: #F0F2F5; }
        .sd-action--manage { color: #04BB7B; background: rgba(4, 187, 123, 0.1); }
        .sd-action--manage:hover { color: #04BB7B; }
        .sd-action--edit { color: #245BD1; background: rgba(92, 143, 252, 0.1); }
        .sd-action--edit:hover { color: #245BD1; }
        .sd-action--delete { color: #CB2020; background: rgba(255, 64, 64, 0.1); }
        .sd-action--delete:hover { color: #CB2020; }

        /* The panel's own toggle, resized to the design's 36x22. It keeps the theme's mechanism
           -- an absolutely placed knob slid by translate3d with a .3s transition -- so it
           animates like every other switch here; only the travel is recomputed for this track,
           because .toggle-switch-sm hard-codes a distance meant for its own. */
        .sd-action--status .toggle-switch { width: 36px; height: 22px; margin: 0; }

        .sd-action--status .toggle-switch-label {
            width: 36px;
            height: 22px;
            background-clip: border-box;
            border: 0;
            border-radius: 24px;
        }

        .sd-action--status .toggle-switch-indicator {
            left: 2px;
            width: 18px;
            height: 18px;
            background: #fff;
            box-shadow: 0 7px 15px rgba(0, 0, 0, 0.08);
        }

        /* 36 of track, less 2 of inset either side and the 18 knob, leaves 14 to travel. */
        .sd-action--status .toggle-switch-input:checked + .toggle-switch-label .toggle-switch-indicator {
            transform: translate3d(14px, 50%, 0) !important;
        }

        /* Cards — 1062 and 523 wide, over the same soft shadow. */
        .sd-card {
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 3px 8px rgba(0, 0, 0, 0.05);
        }

        .sd-card__body {
            display: flex;
            flex-direction: column;
            gap: 20px;
            padding: 20px;
        }

        /* Ribbon — 28626:12162. Warning here; the other states swap the two colours. */
        .sd-ribbon {
            display: flex;
            gap: 8px;
            align-items: flex-start;
            min-height: 36px;
            padding: 12px;
            border-radius: 10px;
        }

        .sd-ribbon--warning { background: #FFF9EC; }
        .sd-ribbon--warning svg { color: #FFBB38; }
        .sd-ribbon--success { background: #F0FFF3; }
        .sd-ribbon--success svg { color: #04BB7B; }

        .sd-ribbon svg {
            flex: none;
            width: 14px;
            height: 14px;
            margin-top: 2px;
        }

        .sd-ribbon__text {
            margin: 0;
            font-size: 12px;
            font-weight: 400;
            line-height: 18px;
            color: #222324;
        }

        .sd-ribbon__text a { color: #245BD1; }

        /* Cover, its scrim and the white panel the details sit on. */
        .sd-hero {
            position: relative;
            border-radius: 10px;
            filter: drop-shadow(0 2px 5px rgba(0, 0, 0, 0.05));
        }

        .sd-hero__cover {
            display: block;
            width: 100%;
            height: 267px;
            object-fit: cover;
            border-radius: 10px;
        }

        .sd-hero__scrim {
            position: absolute;
            inset: 0;
            background: #222324;
            border-radius: 10px;
            opacity: 0.25;
        }

        .sd-hero__panel {
            position: absolute;
            inset-inline: 0;
            bottom: 0;
            display: flex;
            gap: 20px;
            align-items: center;
            height: 140px;
            padding: 0 20px 20px;
            background: #fff;
            -webkit-backdrop-filter: blur(15px);
            backdrop-filter: blur(15px);
            border-radius: 0 0 10px 10px;
        }

        .sd-hero__logo {
            display: flex;
            flex: none;
            align-items: center;
            justify-content: center;
            width: 120px;
            height: 120px;
            margin-top: -34px;
            background: #F7F8FA;
            border-radius: 5.53571px;
            box-shadow: 0 0 2px rgba(28, 30, 32, 0.08), 0 8px 15px rgba(28, 30, 32, 0.03);
        }

        .sd-hero__logo img {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 5px;
        }

        .sd-hero__body {
            display: flex;
            flex: 1 1 auto;
            flex-direction: column;
            gap: 21px;
            min-width: 0;
        }

        .sd-hero__top {
            display: flex;
            gap: 16px;
            align-items: flex-start;
        }

        .sd-hero__names {
            display: flex;
            flex: 1 1 auto;
            flex-direction: column;
            gap: 5px;
            min-width: 0;
        }

        .sd-hero__name {
            margin: 0;
            overflow: hidden;
            font-size: 20px;
            font-weight: 700;
            line-height: 24px;
            color: #222324;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sd-hero__address {
            overflow: hidden;
            font-size: 13px;
            font-weight: 400;
            line-height: 16px;
            color: #245BD1;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sd-rating {
            display: flex;
            flex: none;
            gap: 6px;
            align-items: center;
            justify-content: center;
            height: 33px;
            padding: 8px 12px;
            background: #F7F8FA;
            border-radius: 8px;
        }

        .sd-rating__score {
            display: flex;
            gap: 4px;
            align-items: center;
            font-size: 14px;
            font-weight: 700;
            line-height: 17px;
            color: #E6A832;
            letter-spacing: 0.007em;
        }

        .sd-rating__score svg { width: 16px; height: 16px; }
        .sd-rating__of { font-weight: 500; color: #758590; }

        .sd-rating__label {
            font-size: 13px;
            font-weight: 400;
            line-height: 16px;
            color: #222324;
        }

        /* The four facts under the name, each an icon disc beside two lines. */
        .sd-facts {
            display: flex;
            gap: 20px;
            align-items: flex-start;
        }

        .sd-fact {
            display: flex;
            flex: 1 1 0;
            gap: 10px;
            align-items: center;
            min-width: 0;
        }

        .sd-fact__icon {
            display: flex;
            flex: none;
            align-items: center;
            justify-content: center;
            width: 35px;
            height: 35px;
            color: #fff;
            border-radius: 200px;
        }

        .sd-fact__icon svg { width: 20px; height: 20px; }
        .sd-fact__icon--plan { background: #2196F3; }
        .sd-fact__icon--zone { background: #019463; }
        .sd-fact__icon--phone { background: #FF6500; }
        .sd-fact__icon--email { background: #FF161A; }

        .sd-fact__text {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 0;
        }

        .sd-fact__title {
            font-size: 14px;
            font-weight: 600;
            line-height: 17px;
            color: #222324;
        }

        .sd-fact__value {
            overflow: hidden;
            font-size: 13px;
            font-weight: 400;
            line-height: 16px;
            color: #222324;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* Four counters, each tinted with its own meaning. */
        .sd-stats {
            display: flex;
            gap: 20px;
            align-items: center;
        }

        .sd-stat {
            display: flex;
            flex: 1 1 0;
            gap: 16px;
            align-items: center;
            justify-content: space-between;
            height: 54px;
            padding: 16px;
            border-radius: 8px;
        }

        .sd-stat__label {
            font-size: 14px;
            font-weight: 400;
            line-height: 17px;
            color: #222324;
        }

        .sd-stat__value {
            flex: none;
            font-size: 18px;
            font-weight: 700;
            line-height: 22px;
        }

        .sd-stat--total { background: rgba(92, 143, 252, 0.1); }
        .sd-stat--total .sd-stat__value { color: #5C8FFC; }
        .sd-stat--ongoing { background: #FFF9F0; }
        .sd-stat--ongoing .sd-stat__value { color: #FFBB38; }
        .sd-stat--delivered { background: #F0FFF3; }
        .sd-stat--delivered .sd-stat__value { color: #04BB7B; }
        .sd-stat--earning { background: #F7F8FA; }
        .sd-stat--earning .sd-stat__value { color: #222324; }

        /* The pair of cards below. */
        .sd-pair {
            display: flex;
            gap: 16px;
            /* Stretch, so the pair ends on one line however much each card holds. */
            align-items: stretch;
            margin-top: 16px;
        }

        .sd-pair > .sd-card { display: flex; flex: 1 1 0; min-width: 0; }

        .sd-pair > .sd-card > .sd-card__body { flex: 1 1 auto; }

        .sd-panel__title {
            margin: 0;
            font-size: 16px;
            font-weight: 600;
            line-height: 19px;
            color: #222324;
        }

        .sd-rows {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .sd-row {
            display: flex;
            gap: 16px;
            align-items: center;
            justify-content: space-between;
            height: 20px;
        }

        /* The design states a colour for the values only; the labels inherit, which is what
           sets them apart from the value beside them. Business Information's values are Medium,
           the TIN card's Regular. */
        .sd-row__label {
            font-size: 14px;
            font-weight: 400;
            line-height: 20px;
        }

        .sd-row__value {
            font-size: 14px;
            font-weight: 500;
            line-height: 20px;
            color: #222324;
            text-align: right;
        }

        /* TIN's two facts sit side by side, then the certificate. */
        .sd-tin {
            display: flex;
            gap: 6px;
            align-items: flex-start;
        }

        .sd-tin__item {
            display: flex;
            flex: 1 1 0;
            gap: 4px;
            align-items: center;
            min-width: 0;
        }

        .sd-tin__item span {
            font-size: 14px;
            font-weight: 400;
            line-height: 20px;
        }

        .sd-tin__item span + span {
            color: #222324;
            text-align: right;
        }

        .sd-tin__file {
            box-sizing: border-box;
            display: flex;
            gap: 44px;
            align-items: center;
            height: 54px;
            padding: 12px;
            text-decoration: none;
            background: #F7F8FA;
            border: 1px solid rgba(34, 35, 36, 0.1);
            border-radius: 8px;
        }

        .sd-tin__doc {
            display: flex;
            flex: 1 1 auto;
            gap: 8px;
            align-items: center;
            min-width: 0;
        }

        .sd-tin__doc img { flex: none; width: 25px; height: 30px; object-fit: cover; }

        .sd-tin__name {
            overflow: hidden;
            font-size: 12px;
            font-weight: 700;
            line-height: 15px;
            color: #222324;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sd-tin__file i { flex: none; font-size: 28px; line-height: 1; color: #107980; }

        /* The two lower cards hold their contents 16 apart, not the body's 20. */
        .sd-panel {
            display: flex;
            flex-direction: column;
            gap: 16px;
            align-self: stretch;
        }

        @media (max-width: 991.98px) {
            .sd-head { flex-wrap: wrap; height: auto; gap: 12px; }
            .sd-facts, .sd-stats { flex-wrap: wrap; }
            .sd-fact, .sd-stat { flex-basis: calc(50% - 10px); }
            .sd-hero__panel { position: static; height: auto; padding: 20px; border-radius: 0 0 10px 10px; }
            .sd-hero__logo { margin-top: -60px; }
            .sd-pair { flex-wrap: wrap; }
            .sd-pair > .sd-card { flex-basis: 100%; }
        }
    </style>
@endpush

@section('content')
    <div class="content container-fluid">
        {{-- Page header — 28626:12077 --}}
        <div class="sd-head">
            <div class="sd-head__left">
                <h1 class="sd-head__title">
                    <img src="{{ asset('public/assets/admin/img/svg/page-shop.svg') }}" alt="">
                    <span>{{ $labels['title'] }}</span>
                </h1>
                @if($store->isPendingApproval())
                    <span class="sd-chip sd-chip--pending">{{ translate('messages.Pending') }}</span>
                @elseif($store->isDenied())
                    <span class="sd-chip sd-chip--denied">{{ translate('Denied') }}</span>
                @endif
            </div>
            <div class="sd-head__actions">
                <span class="sd-action sd-action--status">
                    {{ translate('messages.Status') }}
                    @include('vendor-views.business.stores._active_toggle')
                </span>
                {{-- The way into the store itself. It used to sit inside the green welcome ribbon,
                     which now retires once the store is established, so it lives here instead. The
                     condition is the one the link already carried: approved, and a plan chosen. --}}
                @if($store->isApproved() && ! $needsPlan)
                    <a href="{{ route('vendor.switch', $store->id) }}" class="sd-action sd-action--manage">
                        <i class="tio-shop" aria-hidden="true"></i>
                        {{ $labels['manage'] }}
                    </a>
                @endif
                <a class="sd-action sd-action--delete form-alert" href="javascript:"
                   data-id="delete-store-{{ $store->id }}" data-message="{{ $labels['deleteConfirm'] }}"
                   data-title="{{ $labels['deleteTitle'] }}"
                   data-confirm-btn="{{ $labels['deleteConfirmButton'] }}"
                   data-cancel-btn="{{ $labels['deleteCancelButton'] }}">
                    <i class="tio-delete-outlined" aria-hidden="true"></i>
                    {{ $labels['delete'] }}
                </a>
                <form action="{{ route('vendor.business.stores.destroy', $store->id) }}" method="post" id="delete-store-{{ $store->id }}">@csrf @method('delete')</form>
            </div>
        </div>

        <div class="sd-card">
            <div class="sd-card__body">
                @if($store->isDenied())
                    @include('vendor-views.business.stores._deny_note', ['note' => $store->rejection_note])
                @elseif($store->isPendingApproval())
                    <div class="sd-ribbon sd-ribbon--warning">
                        @include('vendor-views.business.stores._ribbon_icon')
                        <p class="sd-ribbon__text">
                            {{ $labels['reviewing'] }}
                            {{-- See the requested list: offered only while no plan has been chosen,
                                 since savePlan() refuses to swap one that was paid for (Vendor-9). --}}
                            @if($needsPlan)
                                <a href="{{ route('vendor.business.stores.plan', $store->id) }}">{{ translate('Choose business plan') }}</a>
                            @endif
                        </p>
                    </div>
                @elseif($needsPlan)
                    <div class="sd-ribbon sd-ribbon--warning">
                        @include('vendor-views.business.stores._ribbon_icon')
                        <p class="sd-ribbon__text">
                            {{ translate('No business plan is active yet, so customers can not order from here. If the plan payment was not completed, choose a plan again.') }}
                            <a href="{{ route('vendor.business.stores.plan', $store->id) }}">{{ translate('Choose business plan') }}</a>
                        </p>
                    </div>
                @elseif(! $store->active)
                    {{-- The vendor's own open/closed switch, flipped from Status just above. It is a
                         different column from approval_status, and the welcome ribbon below does not
                         read it -- so without this branch a store the vendor had closed still read
                         "your store is active now". --}}
                    <div class="sd-ribbon sd-ribbon--warning">
                        @include('vendor-views.business.stores._ribbon_icon')
                        <p class="sd-ribbon__text">
                            {{ $labels['closed'] }}. {{ translate('Customers cannot order until you reopen.') }}
                        </p>
                    </div>
                @elseif($isNewlyActive)
                    {{-- Only while the store is still new: no orders yet, and approved within the
                         last month. It carried no such condition before, so an established store
                         kept showing first-day setup advice for ever. --}}
                    <div class="sd-ribbon sd-ribbon--success">
                        @include('vendor-views.business.stores._ribbon_icon')
                        <p class="sd-ribbon__text">
                            {{ $labels['active'] }}
                            {{ translate('Make sure everything is set up properly before you begin taking orders.') }}
                        </p>
                    </div>
                @endif

                {{-- Cover, scrim and the panel the details sit on — 28626:12163 --}}
                <div class="sd-hero">
                    <img class="sd-hero__cover onerror-image" alt=""
                         data-onerror-image="{{ asset('public/assets/admin/img/900x400/img1.jpg') }}"
                         src="{{ $store->cover_photo_full_url ?? asset('public/assets/admin/img/900x400/img1.jpg') }}">
                    <span class="sd-hero__scrim"></span>
                    <div class="sd-hero__panel">
                        <span class="sd-hero__logo">
                            <img class="onerror-image" alt=""
                                 data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                                 src="{{ $store->logo_full_url ?? asset('public/assets/admin/img/160x160/img1.jpg') }}">
                        </span>
                        <div class="sd-hero__body">
                            <div class="sd-hero__top">
                                <div class="sd-hero__names">
                                    {{-- The name clips; the badge beside it always shows. --}}
                                    <div class="d-flex align-items-center gap-1" style="min-width: 0">
                                        <h3 class="sd-hero__name" style="min-width: 0">{{ $store->name }}</h3>
                                        <span class="flex-shrink-0" style="font-size: 18px; line-height: 1">@include('partials._verified_store_badge', ['store' => $store])</span>
                                    </div>
                                    <span class="sd-hero__address" title="{{ $store->address }}">{{ $store->address }}</span>
                                </div>
                                <span class="sd-rating">
                                    <span class="sd-rating__score">
                                        <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 1.6l1.9 3.9 4.3.6-3.1 3 .7 4.3L8 11.4l-3.8 2 .7-4.3-3.1-3 4.3-.6z"/></svg>
                                        {{ $rating }}<span class="sd-rating__of">/5</span>
                                    </span>
                                    <span class="sd-rating__label">{{ translate('Ratings') }}</span>
                                </span>
                            </div>
                            <div class="sd-facts">
                                <span class="sd-fact">
                                    <span class="sd-fact__icon sd-fact__icon--plan">
                                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M3 4h14v3H3zm0 5h14v7H3zm3 2h8v3H6z"/></svg>
                                    </span>
                                    <span class="sd-fact__text">
                                        <span class="sd-fact__title">{{ translate('Business plan') }}</span>
                                        <span class="sd-fact__value">{{ $planLabel }}</span>
                                    </span>
                                </span>
                                <span class="sd-fact">
                                    <span class="sd-fact__icon sd-fact__icon--zone">
                                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.7a5.8 5.8 0 00-5.8 5.8c0 4.4 5.8 10.8 5.8 10.8s5.8-6.4 5.8-10.8A5.8 5.8 0 0010 1.7zm0 7.9a2.1 2.1 0 110-4.2 2.1 2.1 0 010 4.2z"/></svg>
                                    </span>
                                    <span class="sd-fact__text">
                                        <span class="sd-fact__title">{{ translate('Business zone') }}</span>
                                        <span class="sd-fact__value">{{ $store->zone?->name ?? translate('messages.N/A') }}</span>
                                    </span>
                                </span>
                                <span class="sd-fact">
                                    <span class="sd-fact__icon sd-fact__icon--phone">
                                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.6 3.3l2 3-1.6 1.6a9.6 9.6 0 004.1 4.1l1.6-1.6 3 2-1.2 2.4a1.6 1.6 0 01-1.8.8C8.9 14.4 5.6 11.1 4.2 6.9a1.6 1.6 0 01.8-1.8z"/></svg>
                                    </span>
                                    <span class="sd-fact__text">
                                        <span class="sd-fact__title">{{ translate('messages.Phone') }}</span>
                                        <span class="sd-fact__value">{{ $store->phone }}</span>
                                    </span>
                                </span>
                                <span class="sd-fact">
                                    <span class="sd-fact__icon sd-fact__icon--email">
                                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M3 5h14v10H3zm1.6 1.3L10 10.2l5.4-3.9"/></svg>
                                    </span>
                                    <span class="sd-fact__text">
                                        <span class="sd-fact__title">{{ translate('messages.Email') }}</span>
                                        <span class="sd-fact__value" title="{{ $store->email }}">{{ $store->email }}</span>
                                    </span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Counters — 28626:12231 --}}
                <div class="sd-stats">
                    @foreach($stats as $stat)
                        <span class="sd-stat sd-stat--{{ $stat['tone'] }}">
                            <span class="sd-stat__label">{{ $stat['label'] }}</span>
                            <span class="sd-stat__value">{{ $stat['value'] }}</span>
                        </span>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Business Information and Business TIN — 28626:12247 --}}
        <div class="sd-pair">
            <div class="sd-card">
                <div class="sd-card__body">
                    <div class="sd-panel">
                    <h4 class="sd-panel__title">{{ translate('Business Information') }}</h4>
                    <div class="sd-rows">
                        <div class="sd-row">
                            <span class="sd-row__label">{{ translate('Created at') }}</span>
                            <span class="sd-row__value">{{ $createdAt }}</span>
                        </div>
                        <div class="sd-row">
                            <span class="sd-row__label">{{ translate('Business Type') }}</span>
                            <span class="sd-row__value">{{ $store->module?->module_name }}</span>
                        </div>
                        <div class="sd-row">
                            <span class="sd-row__label">{{ translate('Approx. Delivery Time') }}</span>
                            <span class="sd-row__value">{{ $store->delivery_time }}</span>
                        </div>
                    </div>
                    </div>
                </div>
            </div>
            <div class="sd-card">
                <div class="sd-card__body">
                    <div class="sd-panel">
                        <h4 class="sd-panel__title">{{ translate('Business TIN') }}</h4>
                        <div class="sd-tin">
                            <span class="sd-tin__item">
                                <span>{{ translate('TIN Number') }} :</span>
                                <span>{{ $store->tin ?: translate('messages.N/A') }}</span>
                            </span>
                            <span class="sd-tin__item">
                                <span>{{ translate('Expiry Date') }} :</span>
                                <span>{{ $tinExpiry }}</span>
                            </span>
                        </div>
                        @if($store->tin_certificate_image)
                            {{-- download, so the row saves the certificate rather than opening it. --}}
                            <a class="sd-tin__file" download="{{ $store->tin_certificate_image }}"
                               href="{{ $store->tin_certificate_image_full_url ?? '#' }}">
                                <span class="sd-tin__doc">
                                    <img src="{{ $tinIcon }}" alt="">
                                    <span class="sd-tin__name">{{ $store->tin_certificate_image }}</span>
                                </span>
                                {{-- The panel's own solid mark, matching the design's
                                     download-for-offline-rounded. --}}
                                <i class="tio-download-to" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        @if($discountRows)
            <div class="sd-pair">
                <div class="sd-card">
                    <div class="sd-card__body">
                        <h4 class="sd-panel__title">{{ translate('Discount info') }}</h4>
                        <div class="sd-stats">
                            @foreach($discountRows as [$label, $value])
                                <span class="sd-stat sd-stat--earning">
                                    <span class="sd-stat__label">{{ $label }}</span>
                                    <span class="sd-stat__value">{{ $value }}</span>
                                </span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
