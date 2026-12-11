@php($placeholderImage = asset('public/assets/admin/img/160x160/img2.jpg'))
@php($stateLabel = $reel->reel_status_label)

<div id="reelsDetailsOffcanvas{{ $reel->id }}" class="custom-offcanvas rld-offcanvas">
    <div class="tps tps-drawer rld">
        <div class="tps-drawer__head">
            <span class="tps-card__brand"><i class="tio-play-circle-outlined"></i></span>
            <div class="tps-card__titles">
                <h3 class="tps-card__title">{{ translate('Reels details') }} #{{ $reel->id }}</h3>
                <div class="rld__badges">
                    <span class="{{ $statusClasses[$stateLabel] ?? 'text-muted bg-light' }} rld__state">
                        {{ $reelStateLabels[$stateLabel] ?? $stateLabel }}
                    </span>
                </div>
            </div>
            <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('Close') }}"><i class="tio-clear"></i></button>
        </div>

        <div class="tps-drawer__body">
            <div class="tps-drawer__section">
                <div class="rld-player">
                    <video class="rld-player__video" preload="none" controls playsinline
                           poster="{{ $reel->thumbnail_full_url ?? $placeholderImage }}">
                        <source src="{{ $reel->video_full_url }}" type="video/mp4">
                        {{ translate('messages.Your browser does not support the video tag.') }}
                    </video>
                    <button type="button" class="rld-player__poster" aria-label="{{ translate('Play video') }}">
                        <img class="onerror-image" src="{{ $reel->thumbnail_full_url ?? $placeholderImage }}"
                             data-onerror-image="{{ $placeholderImage }}" alt="">
                        <span class="rld-player__play"><i class="tio-play"></i></span>
                    </button>
                </div>

                @if (filled($reel->description))
                    <h4 class="rld__label">{{ translate('Short description') }}</h4>
                    <p class="rld__desc">{{ $reel->description }}</p>
                @endif
            </div>

            <div class="tps-drawer__section">
                <h4 class="rld__label">{{ translate('Engagement') }}</h4>
                <div class="rld-stats">
                    <div class="rld-stat">
                        <span class="rld-stat__label"><i class="tio-visible-outlined"></i> {{ translate('messages.Views') }}</span>
                        <span class="rld-stat__value">{{ number_format($reel->total_views) }}</span>
                    </div>
                    <div class="rld-stat">
                        <span class="rld-stat__label"><i class="tio-thumbs-up"></i> {{ translate('messages.Likes') }}</span>
                        <span class="rld-stat__value">{{ number_format($reel->total_likes) }}</span>
                    </div>
                    <div class="rld-stat">
                        <span class="rld-stat__label"><i class="tio-shop-outlined"></i> {{ translate('Store visits') }}</span>
                        <span class="rld-stat__value">{{ number_format($reel->total_store_visits) }}</span>
                    </div>
                    <div class="rld-stat rld-stat--wide">
                        <span class="rld-stat__label"><i class="tio-shopping-cart"></i> {{ $isServiceModule ? translate('Total booking') : translate('Total sale') }}</span>
                        <span class="rld-stat__value">{{ number_format($reel->total_orders ?? 0) }}</span>
                    </div>
                    <div class="rld-stat rld-stat--wide rld-stat--accent">
                        <span class="rld-stat__label"><i class="tio-money"></i> {{ $isServiceModule ? translate('Total booking amount') : translate('Total sale amount') }}</span>
                        <span class="rld-stat__value">{{ \App\CentralLogics\Helpers::format_currency($reel->total_order_amount ?? 0) }}</span>
                    </div>
                </div>
            </div>

            <div class="tps-drawer__section">
                <h4 class="rld__label">{{ translate('Details') }}</h4>
                <div class="tps-drawer__panel">
                    <dl class="rld-facts">
                        <dt>{{ $productLabel }}</dt>
                        <dd>{{ $reel->productable?->name ?? translate('messages.N/A') }}</dd>

                        <dt>{{ $orderButtonLabel }}</dt>
                        <dd>
                            <span class="rld__chip {{ $reel->order_now_button ? 'rld__chip--on' : '' }}">
                                {{ $reel->order_now_button ? translate('messages.on') : translate('messages.off') }}
                            </span>
                        </dd>

                        <dt>{{ translate('Upload date') }}</dt>
                        <dd>{{ optional($reel->created_at)->format('d M Y') }}</dd>

                        @if ($reel->is_always_visible)
                            <dt>{{ translate('Visibility') }}</dt>
                            <dd>{{ translate('Always visible') }}</dd>
                        @else
                            <dt>{{ translate('Start date') }}</dt>
                            <dd>{{ optional($reel->start_date)->format('d M Y') ?? translate('messages.N/A') }}</dd>

                            <dt>{{ translate('End date') }}</dt>
                            <dd>{{ optional($reel->end_date)->format('d M Y') ?? translate('messages.N/A') }}</dd>
                        @endif
                    </dl>
                </div>
            </div>
        </div>

        <div class="tps-drawer__foot">
            <button type="button" class="btn btn--reset offcanvas-close">{{ translate('Close') }}</button>
            <a href="{{ route('vendor.reels.edit', $reel->id) }}" class="btn btn--primary">
                <i class="tio-edit"></i> {{ translate('Edit') }}
            </a>
        </div>
    </div>
</div>
