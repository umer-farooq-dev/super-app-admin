@extends('layouts.vendor.app')

@section('title',translate('Dashboard'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>
        /* The page title keeps its own line: the icon flush with the content edge in a
           20x30 box, 10px of air, then the name. */
        .page-header-title.dash-head__title {
            margin-block-end: 16px;
            color: #1E2022;
        }

        .dash-head__title .page-header-icon {
            inline-size: 20px;
            block-size: 30px;
            background: none;
            border-radius: 0;
        }

        .dash-head__title .page-header-icon i {
            font-size: 20px;
        }

        .dash-head__title > .page-header-icon + span {
            margin-inline-start: 10px;
        }

        /* Welcome and the advertisement invite, half the row each. Both columns are flex
           so the two cards end up the same height however long their text runs. */
        .dash-banners {
            row-gap: 16px;
        }

        .dash-banners > [class*="col-"] {
            display: flex;
        }

        .dash-banners .dash-welcome,
        .dash-banners .promo-card-2 {
            flex: 1 1 auto;
        }

        .dash-welcome {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            /* Centred, not top-aligned: the row it shares is as tall as the taller card. */
            justify-content: center;
            gap: 16px;
            padding: 12px 16px 12px 20px;
            background: rgba(255, 187, 56, 0.15);
            border-radius: 8px;
        }

        .dash-welcome__row {
            display: flex;
            align-self: stretch;
            align-items: center;
            gap: 24px;
            min-height: 42px;
        }

        .dash-welcome__main {
            display: flex;
            flex: 1 1 auto;
            align-items: center;
            gap: 14px;
            min-width: 0;
        }

        .dash-welcome__icon {
            flex: none;
            width: 30px;
            height: 30px;
            object-fit: contain;
        }

        .dash-welcome__text {
            display: flex;
            flex: 1 1 auto;
            flex-direction: column;
            align-items: flex-start;
            gap: 4px;
            min-width: 0;
        }

        .dash-welcome__title {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            line-height: 120%;
            text-transform: capitalize;
            color: #222324;
        }

        .dash-welcome__sub {
            margin: 0;
            font-size: 12px;
            font-weight: 400;
            line-height: 120%;
        }
    </style>
@endpush

@section('content')
    <div class="content container-fluid mdb" id="module-dashboard"
         data-order-url="{{ route('vendor.dashboard.order-stats') }}"
         data-error-text="{{ translate('messages.Could not load this data. Please try again.') }}"
         data-currency="{{ $currency_symbol }}">


         @if($can_dashboard)
        <div class="page-header">
            <h1 class="page-header-title dash-head__title">
                <span class="page-header-icon">
                    <i class="tio-dashboard-vs-outlined"></i>
                </span>
                <span>{{translate('Dashboard')}} - {{ $store_name }}</span>
            </h1>

            @if (isset($out_of_stock_count) &&   $out_of_stock_count  > 1 )
                    <div class="alert __alert-4 m-0 py-1 px-2  max-w-450px hide-warning d-none" role="alert">
                        <div class="alert-inner">
                            <img class="rounded mr-1"  width="25" src="{{ asset('/public/assets/admin/img/invalid-icon.png') }}" alt="">
                            <div class="cont">
                                <h4 class="mb-2">{{ translate('warning') }} </h4>{{  ( $out_of_stock_count -1).'+ '.  translate('More products are low on stock.') }}
                                <br>
                                <a data-id="stock_out_reminder_close_btn"  class="text-primary text-underline reming_me_later">{{ translate('Remind me later') }}</a>  &nbsp; &nbsp; <a href="{{ route('vendor.item.stock-limit-list') }}" class="text-primary text-underline">{{ translate('Click to view') }}</a>
                            </div>
                        </div>
                        <button class="position-absolute right-0 top-0 py-2 px-2 bg-transparent border-0 outline-none shadow-none reming_me_later"  type="button">
                            <i class="tio-clear fz--18"></i>
                        </button>
                    </div>

                    @elseif (isset($out_of_stock_count)  &&  $out_of_stock_count  == 1  && isset($item))
                    <div class="alert __alert-4 m-0 py-1 px-2  max-w-450px hide-warning d-none" role="alert">
                        <div class="alert-inner">
                            <img class="aspect-1-1 mr-1 object--contain rounded" width="100" src="{{ $item?->image_full_url ?? asset('/public/assets/admin/img/100x100/food-default-image.png') }}" alt="">
                            <div class="cont">
                                <h4 class="mb-2">{{ $item?->name }} </h4>{{  translate('This product is low stock.') }}
                                <br>
                                <a
                                data-id="stock_out_reminder_close_btn"  class="text-primary text-underline reming_me_later">{{ translate('Remind me later') }}</a>  &nbsp; &nbsp; <a href="{{ route('vendor.item.stock-limit-list') }}" class="text-primary text-underline">{{ translate('Click to view') }}</a>
                            </div>
                        </div>
                        <button class="position-absolute right-0 top-0 py-2 px-2 bg-transparent border-0 outline-none shadow-none reming_me_later"  type="button">
                            <i class="tio-clear fz--18"></i>
                        </button>
                    </div>

                @endif

            {{-- The store's welcome and the advertisement invite share one row, half each
                 (multi-store plan, design 029). --}}
            <div class="row dash-banners">
                <div class="col-12 col-xl-6">
                    <div class="dash-welcome">
                        <div class="dash-welcome__row">
                            <div class="dash-welcome__main">
                                @include('vendor-views.partials._store_glyph', ['class' => 'dash-welcome__icon'])
                                <div class="dash-welcome__text">
                                    <h4 class="dash-welcome__title">{{ $store_approved ? translate('Welcome! Your store is active now.') : translate('Welcome! Your store is under review.') }}</h4>
                                    <p class="dash-welcome__sub">{{ translate('Make sure everything is set up properly before you begin taking orders.') }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-xl-6">
                    <div class="promo-card-2">
                        <img src="{{asset('public/assets/admin/img/promo-arrow.png')}}" class="shapes" alt="">
                        <div class="left">
                            <img src="{{asset('public/assets/admin/img/promo.png')}}" width="40" class="mw-100" alt="">
                            <div class="inner">
                                <div class="d-flex flex-wrap flex-md-nowrap align-items-center justify-content-between gap-2">
                                    <div>
                                        <h4 class="m-0 text-white">{{ translate('Want to get highlighted?') }}</h4>
                                        <p class="m-0 text-white">
                                            {{ translate('Create ads to get highlighted on the app and web browser') }}
                                        </p>
                                    </div>
                                    <a href="{{ route('vendor.advertisement.create') }}" class="btn btn-white text-nowrap font-semibold text-dark"><i class="tio-add-circle"></i> {{ translate('Create advertisement') }}</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <section class="mdb-card mb-3">
            <div class="mdb-card__head">
                <div class="mdb-card__heading">
                    <span class="mdb-card__heading-icon mdb-tone--blue"><i class="tio-chart-bar-4"></i></span>
                    <h2 class="mdb-card__title">{{ translate('Dashboard order statistics') }}</h2>
                </div>
                <div class="mdb-segmented" role="radiogroup" aria-label="{{ translate('Dashboard order statistics') }}">
                    @foreach($stat_periods as $value => $text)
                        <label>
                            <input type="radio" name="statistics_type" value="{{ $value }}" class="order_stats_update sr-only" {{ $params['statistics_type'] == $value ? 'checked' : '' }}>
                            <span>{{ $text }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="mdb-card__body" id="order_stats">
                @include('vendor-views.partials._dashboard-order-stats', ['data' => $data])
            </div>
        </section>

        <section class="mdb-card mb-3">
            <div class="mdb-card__head">
                <div class="mdb-card__heading">
                    <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-chart-line-up"></i></span>
                    <h2 class="mdb-card__title">{{ translate('Yearly statistics') }}</h2>
                </div>
            </div>
            <div class="mdb-card__body">
                <div class="mdb-sales-sum mdb-sales-sum--pair">
                    @foreach($earning_series as $index => $series)
                        <div class="mdb-sales-sum__item mdb-tone--{{ $series['tone'] }}{{ $index === 0 ? ' mdb-sales-sum__item--lead' : '' }}">
                            <span class="mdb-sales-sum__label"><span class="mdb-dot"></span>{{ $series['name'] }}</span>
                            <span class="mdb-sales-sum__value">{{ $earning_totals[$index] }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="mdb-chart mdb-chart--sales" data-mdb-chart="sales" data-type="bar"
                     data-labels="{{ json_encode($earning_labels) }}"
                     data-series="{{ json_encode($earning_series) }}"></div>
            </div>
        </section>

        <div class="mdb-grid mdb-grid--halves">
            <section class="mdb-card" id="top-selling-items-view">
                @include('vendor-views.partials._top-selling-items', ['top_sell' => $data['top_sell'], 'ranked' => isset($data['recent_orders'])])
            </section>
            @if (isset($data['recent_orders']))
                <section class="mdb-card" id="recent-orders-view">
                    @include('vendor-views.partials._recent-orders', ['recent_orders' => $data['recent_orders']])
                </section>
            @else
                <section class="mdb-card" id="top-rated-items-view">
                    @include('vendor-views.partials._most-rated-items', ['most_rated_items' => $data['most_rated_items']])
                </section>
            @endif
        </div>
        @else
        <div class="page-header">
            <div class="row align-items-center">
                <div class="col-sm mb-2 mb-sm-0">
                    <h1 class="page-header-title">{{translate('messages.welcome')}}, {{$employee_first_name}}.</h1>
                </div>
            </div>
        </div>
        @endif
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/apex-charts/apexcharts.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/view-pages/module-dashboard.js') }}"></script>
    <script>
"use strict";
        $('#free-trial-modal').modal('show');

        $(document).on('click', '.reming_me_later', function () {
            $('.hide-warning').hide();
            document.cookie = "stock_out_reminder_close_btn=accepted; path=/";
        });
        if(document.cookie.indexOf("stock_out_reminder_close_btn=accepted") === -1){
            $('.hide-warning').removeClass('d-none')
        }
        if(document.cookie.indexOf("stock_out_reminder_close_btn=accepted") !== -1){
            $('.hide-warning').hide();
        }

    </script>
@endpush
