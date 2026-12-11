@extends('layouts.vendor.app')

@section('title', translate('Business overview'))

@push('css_or_js')
    {{-- Welcome modal (design 025). Sizes read off the figma frame: a 500x400 card whose
         header art is the 500x120 svg, so the band keeps the svg's own height. --}}
    <style>
        #business-welcome-modal .modal-dialog {
            max-width: 500px;
        }

        #business-welcome-modal .modal-content {
            border: 0;
            border-radius: 16px;
            overflow: hidden;
            text-align: center;
            box-shadow: 0 20px 50px rgba(16, 24, 40, 0.12);
        }

        #business-welcome-modal .welcome-vendor__head {
            position: relative;
            height: 120px;
            background: #F0F2F5 url('{{ asset('public/assets/admin/img/svg/welocme-vendor-bg.svg') }}') center / cover no-repeat;
        }

        #business-welcome-modal .welcome-vendor__close {
            position: absolute;
            top: 10px;
            right: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            padding: 0;
            border: 0;
            border-radius: 50%;
            background: #fff;
            color: #222324;
            cursor: pointer;
        }

        [dir=rtl] #business-welcome-modal .welcome-vendor__close {
            right: auto;
            left: 10px;
        }

        #business-welcome-modal .welcome-vendor__body {
            /* Positioned so the avatar paints over the header: the header is relative (for the
               close button), which would otherwise draw its background on top of a static sibling. */
            position: relative;
            margin-top: -53px;
            padding: 0 40px 40px;
        }

        #business-welcome-modal .welcome-vendor__avatar {
            display: block;
            box-sizing: border-box;
            width: 100px;
            height: 100px;
            margin: 0 auto;
            border: 4px solid #fff;
            border-radius: 50%;
            background: #fff;
            object-fit: cover;
        }

        #business-welcome-modal .welcome-vendor__title {
            margin: 30px 0 0;
            font-size: 20px;
            line-height: 30px;
            font-weight: 700;
            color: #222324;
        }

        #business-welcome-modal .welcome-vendor__text {
            margin: 6px 0 0;
            font-size: 14px;
            line-height: 21px;
            color: #646566;
        }

        #business-welcome-modal .welcome-vendor__btn {
            display: inline-flex;
            box-sizing: border-box;
            align-items: center;
            justify-content: center;
            min-width: 117px;
            height: 45px;
            margin-top: 40px;
            padding: 0 20px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
        }
    </style>
@endpush

@section('content')
    {{-- Same components as the store dashboard (module-dashboard.css / .js), across all stores. --}}
    <div class="content container-fluid mdb" id="module-dashboard" data-currency="{{ $currencySymbol }}">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon"><i class="tio-dashboard-vs-outlined"></i></span>
                <span>{{ translate('Dashboard') }} - {{ translate('Business overview') }}</span>
            </h1>
        </div>

        @if($counters['stores'] + $counters['stores_requested'] === 0)
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 rounded p-3 mb-3" style="background:#FFF6E6">
                <div>
                    <h3 class="mb-1">{{ translate('Welcome') }}, {{ $vendor->f_name }}</h3>
                    <span class="fs-13">{{ translate('Create your first store & start selling. Click on the create store button') }}</span>
                </div>
                <div class="position-relative">
                    <a href="{{ route('vendor.business.stores.create') }}" class="btn btn--primary" id="create-store-btn"><i class="tio-add-circle"></i> {{ translate('Create store') }}</a>
                    {{-- First-visit tooltip (design 021), shown once per vendor per browser. --}}
                    @include('partials._coach-mark', [
                        'id' => 'create-store-tip',
                        'class' => 'd-none',
                        'side' => 'right',
                        // Centred on the button: the arrow sits in the tip's vertical middle.
                        'style' => 'inset-inline-end: calc(100% + 4px); top: 50%; transform: translateY(-50%);',
                        'title' => translate('Create store'),
                        'body' => translate('You can create a store from here. Without any store you can not see the store features & setting.'),
                        'skip' => translate('SKIP'),
                        'action' => translate('Got it!'),
                    ])
                </div>
            </div>

            {{-- Welcome for a vendor with no store yet (design 025), once per browser. --}}
            <div class="modal fade" id="business-welcome-modal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered" role="document">
                    <div class="modal-content">
                        <div class="welcome-vendor__head">
                            <button type="button" class="welcome-vendor__close" data-dismiss="modal" aria-label="{{ translate('Close') }}">
                                <svg width="8" height="8" viewBox="0 0 8 8" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                                    <path d="M0.75 0.75L7.25 7.25M7.25 0.75L0.75 7.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                                </svg>
                            </button>
                        </div>
                        <div class="welcome-vendor__body">
                            <img class="welcome-vendor__avatar onerror-image"
                                 src="{{ $vendor->image_full_url ?? asset('public/assets/admin/img/160x160/img1.jpg') }}"
                                 data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="">
                            <h2 class="welcome-vendor__title">{{ translate('Welcome') }}, {{ $vendor->f_name }}!</h2>
                            <p class="welcome-vendor__text">{{ translate('Currently your system looks empty because you do not have any store set up yet. Set up your store & grab customers.') }}</p>
                            <a href="{{ route('vendor.business.stores.create') }}" class="btn btn--primary welcome-vendor__btn">{{ translate('Let\'s start') }}</a>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <section class="mdb-card mb-3" id="business-overview-card" style="scroll-margin-top: 90px">
            <div class="mdb-card__head">
                <div class="mdb-card__heading">
                    <span class="mdb-card__heading-icon mdb-tone--blue"><i class="tio-chart-bar-4"></i></span>
                    <h2 class="mdb-card__title">{{ translate('Business overview') }}</h2>
                </div>
                @include('vendor-views.business._period_select', ['name' => 'period', 'value' => $period, 'anchor' => 'business-overview-card'])
            </div>
            <div class="mdb-card__body">
                <div class="mdb-kpis mdb-kpis--fit">
                    @foreach($kpis as $kpi)
                        <{{ $kpi['url'] ? 'a' : 'div' }} class="mdb-kpi mdb-tone--{{ $kpi['tone'] }}" @if($kpi['url']) href="{{ $kpi['url'] }}" @endif>
                            <span class="mdb-kpi__top">
                                <span class="mdb-kpi__icon"><i class="{{ $kpi['icon'] }}"></i></span>
                            </span>
                            <span class="mdb-kpi__label">{{ $kpi['label'] }}</span>
                            <span class="mdb-kpi__value">{{ $kpi['count'] }}</span>
                            @if($kpi['foot'])
                                <span class="mdb-kpi__foot">
                                    @foreach($kpi['foot'] as $footLabel => $footValue)
                                        <span>{{ $footLabel }}:</span>
                                        <span class="mdb-delta mdb-delta--tone">{{ $footValue }}</span>
                                    @endforeach
                                </span>
                            @endif
                        </{{ $kpi['url'] ? 'a' : 'div' }}>
                    @endforeach
                </div>

                {{-- One block per kind of sale; its tiles add up to the total on its label line. --}}
                @foreach($statusSections as $section)
                    <div class="mdb-status-group">
                        <div class="mdb-status-group__label">
                            {{ $section['label'] }} &middot; {{ $section['total'] }}
                            <span class="mdb-status-group__note"><i class="tio-calendar"></i> {{ $section['scheduled'] }}</span>
                        </div>
                        <div class="mdb-statuses">
                            @foreach($section['tiles'] as $status)
                                <div class="mdb-status mdb-tone--{{ $status['tone'] }}">
                                    <span class="mdb-status__row">
                                        <span class="mdb-status__icon"><i class="{{ $status['icon'] }}"></i></span>
                                        <span class="mdb-status__label">{{ $status['label'] }}</span>
                                        <span class="mdb-status__count">{{ number_format($status['count']) }}</span>
                                    </span>
                                    <span class="mdb-status__row">
                                        <span class="mdb-status__bar flex-grow-1"><span style="width: {{ $status['share'] }}%"></span></span>
                                        <span class="mdb-status__share">{{ $status['share'] }}%</span>
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="mdb-grid mdb-grid--charts">
            <section class="mdb-card" id="gross-earning-card" style="scroll-margin-top: 90px">
                <div class="mdb-card__head">
                    <div class="mdb-card__heading">
                        <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-chart-line-up"></i></span>
                        <h2 class="mdb-card__title">{{ translate('Gross earning') }}</h2>
                    </div>
                    @include('vendor-views.business._period_select', ['name' => 'chart_period', 'value' => $chartPeriod, 'anchor' => 'gross-earning-card'])
                </div>
                <div class="mdb-card__body">
                    <div class="mdb-sales-sum mdb-sales-sum--pair">
                        @foreach($chartSeries as $index => $series)
                            <div class="mdb-sales-sum__item mdb-tone--{{ $series['tone'] }}{{ $index === 0 ? ' mdb-sales-sum__item--lead' : '' }}">
                                <span class="mdb-sales-sum__label"><span class="mdb-dot"></span>{{ $series['name'] }}</span>
                                <span class="mdb-sales-sum__value">{{ $chartTotals[$index] }}</span>
                            </div>
                        @endforeach
                    </div>
                    <div class="mdb-chart mdb-chart--sales" data-mdb-chart="sales" data-type="area"
                         data-labels="{{ json_encode($chartLabels) }}"
                         data-series="{{ json_encode($chartSeries) }}"></div>
                </div>
            </section>

            <section class="mdb-card">
                <div class="mdb-card__head">
                    <div class="mdb-card__heading">
                        <span class="mdb-card__heading-icon mdb-tone--violet"><i class="tio-shop-outlined"></i></span>
                        <div>
                            <h2 class="mdb-card__title">{{ translate('Store wise earning') }}</h2>
                            <span class="d-block fs-12 text-muted">{{ translate('Share of total store earning contribution') }}</span>
                        </div>
                    </div>
                </div>
                <div class="mdb-card__body">
                    @if(empty($storeSegments))
                        {{-- The design keeps the ring with a zero total rather than swapping it for
                             an icon (QA Vendor-4), so the card reads the same before and after a
                             store starts earning. $storeTotal is already currency-formatted. --}}
                        <div class="mdb-donut mdb-donut--empty">
                            <span class="mdb-donut__ring" aria-hidden="true"></span>
                            <div class="mdb-donut__center">
                                <span class="mdb-donut__total">{{ $storeTotal }}</span>
                                <span class="mdb-donut__caption">{{ translate('Total value') }}</span>
                            </div>
                        </div>
                        <div class="mdb-empty mdb-empty--rich mdb-empty--inline">
                            <p class="mdb-empty__text">{{ translate('No earnings data yet') }}</p>
                            <p class="mdb-empty__sub">{{ translate('Data will appear here once stores start contributing.') }}</p>
                        </div>
                    @else
                        <div class="mdb-donut">
                            <div class="mdb-chart" data-mdb-chart="users" data-series="{{ json_encode($storeSegments) }}"></div>
                            <div class="mdb-donut__center">
                                <span class="mdb-donut__total">{{ $storeTotal }}</span>
                                <span class="mdb-donut__caption">{{ translate('Total value') }}</span>
                            </div>
                        </div>
                        <ul class="mdb-legend">
                            @foreach($storeSegments as $segment)
                                <li class="mdb-legend__item mdb-tone--{{ $segment['tone'] }}">
                                    <span class="mdb-dot"></span>
                                    <span class="mdb-legend__label">{{ $segment['name'] }}</span>
                                    <span class="mdb-legend__value">{{ $segment['label'] }}</span>
                                    <span class="mdb-legend__share">{{ $segment['share'] }}%</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        </div>

        {{-- No links: the Business level has no item pages to open. --}}
        @if ($hasPharmacy && $hasRatedStores)
            <div class="info-notes-bg px-3 py-2 rounded fz-11 gap-2 align-items-center d-flex mb-3">
                <img src="{{ asset('public/assets/admin/img/info-idea.svg') }}" alt="">
                <span>{{ translate('Most rated does not include pharmacy stores.') }}</span>
            </div>
        @endif
        <div class="mdb-grid mdb-grid--halves">
            <section class="mdb-card">
                @include('partials._dashboard-list-card', [
                    'title' => translate('Top performer'),
                    'icon' => 'tio-shopping-basket-outlined',
                    'tone' => 'teal',
                    'placeholder' => asset('public/assets/admin/img/placeholder-2.png'),
                    'metric_icon' => 'tio-shopping-cart',
                    'metric_label' => translate('Sold'),
                    'empty_icon' => 'tio-shopping-cart-outlined',
                    'empty_text' => translate('No top performers yet'),
                    'empty_sub' => translate('Best sellers from all your stores will appear here once customers start ordering'),
                    'rows' => $topSelling,
                ])
            </section>
            @if ($hasRatedStores)
            <section class="mdb-card">
                @include('partials._dashboard-list-card', [
                    'title' => translate('Most rated'),
                    'icon' => 'tio-star-outlined',
                    'tone' => 'amber',
                    'placeholder' => asset('public/assets/admin/img/100x100/2.png'),
                    'metric_icon' => 'tio-star',
                    'metric_label' => translate('Ratings'),
                    'empty_icon' => 'tio-star-outlined',
                    'empty_text' => translate('No rated items yet'),
                    'empty_sub' => translate('Top rated items from all your stores will appear here once customers leave reviews'),
                    'rows' => $topRated,
                ])
            </section>
            @else
            <section class="mdb-card">
                @include('vendor-views.partials._recent-orders', ['recent_orders' => $recentOrders, 'hide_view_all' => true])
            </section>
            @endif
        </div>
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/apex-charts/apexcharts.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/view-pages/module-dashboard.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/module-dashboard.js')) }}"></script>
    <script>
        "use strict";
        // The welcome modal, then the Create Store tooltip — each once per vendor per browser,
        // so a second vendor signing in on the same browser still gets its own welcome.
        $(function () {
            const vendorKey = key => key + '_{{ $vendor->id }}';
            const seen = key => { try { return localStorage.getItem(vendorKey(key)) === '1'; } catch (e) { return true; } };
            const remember = key => { try { localStorage.setItem(vendorKey(key), '1'); } catch (e) {} };
            // Remembered as soon as it shows, so a reload or leaving without SKIP / Got it! does not bring it back.
            const showTip = () => {
                if (seen('vendor_create_store_tip')) return;
                $('#create-store-tip').removeClass('d-none');
                remember('vendor_create_store_tip');
            };

            if ($('#business-welcome-modal').length && ! seen('vendor_business_welcome')) {
                $('#business-welcome-modal').modal('show').on('hidden.bs.modal', function () {
                    remember('vendor_business_welcome');
                    showTip();
                });
            } else {
                showTip();
            }
            $('#create-store-tip').on('click', '.js-coach-dismiss', function () {
                $('#create-store-tip').addClass('d-none');
            });
        });
    </script>
@endpush
