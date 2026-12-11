@extends('layouts.admin.app')

@section('title',translate('Admin landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
<div class="content container-fluid tps">
    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/outline/landing.svg')}}" alt="">
                </span>
                <span>
                    {{ translate('messages.Admin landing pages') }}
                </span>
            </h1>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
        </div>
    </div>
    <div class="js-nav-scroller hs-nav-scroller-horizontal mb-3">
        @include('admin-views.business-settings.landing-page-settings.top-menu-links.admin-landing-page-links')
    </div>

    @php($backgroundChange = \App\Models\BusinessSetting::where(['key' => 'backgroundChange'])->first())
    @php($backgroundChange = isset($backgroundChange->value) ? json_decode($backgroundChange->value, true) : null)
    @php($currentColor = $backgroundChange['primary_1_hex'] ?? '#EF7822')

    <form action="{{ route('admin.business-settings.admin-landing-page-settings', 'background-color') }}" method="POST">
        @csrf
        <div class="tps-card">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-brush"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Primary color') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('This color will be applied to buttons, links, accents and other primary elements across the landing page.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="d-flex flex-wrap align-items-center gap-4 mb-4">
                    <div>
                        <label for="header-bg" style="display:block;width:72px;height:72px;border-radius:12px;border:2px solid #e7eaf3;cursor:pointer;overflow:hidden;box-shadow:0 2px 6px rgba(0,0,0,.08);position:relative">
                            <input id="header-bg" name="header-bg" type="color" value="{{ $currentColor }}"
                                   style="position:absolute;inset:0;width:100%;height:100%;border:none;padding:0;cursor:pointer;opacity:0" required>
                            <div id="colorSwatch" style="width:100%;height:100%;background:{{ $currentColor }};transition:background .15s"></div>
                        </label>
                    </div>

                    <div class="tps-field mb-0">
                        <label class="tps-field__label" for="hexInput">{{ translate('Hex code') }}</label>
                        <div class="input-group" style="max-width:200px">
                            <span class="input-group-text" style="background:#f8fafd;border-color:#e7eaf3;font-weight:700;color:#8c98a4">#</span>
                            <input type="text" id="hexInput" class="form-control" value="{{ ltrim($currentColor, '#') }}"
                                   maxlength="6" pattern="[0-9A-Fa-f]{6}" placeholder="EF7822"
                                   style="font-family:monospace;font-size:.9rem;font-weight:600;letter-spacing:.05em;border-color:#e7eaf3">
                        </div>
                    </div>
                </div>

                <div class="tps-field mb-4">
                    <span class="tps-field__label">{{ translate('Quick presets') }}</span>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach(['#279B59','#EF7822','#4CAF50','#2196F3','#9C27B0','#E91E63','#FF5722','#009688','#3F51B5','#FF9800','#607D8B'] as $preset)
                        <button type="button" class="color-preset {{ strtoupper($currentColor) === $preset ? 'active' : '' }}" data-color="{{ $preset }}"
                                style="width:32px;height:32px;border-radius:8px;border:2px solid transparent;background:{{ $preset }};cursor:pointer;transition:.2s;padding:0;outline:none"
                                title="{{ $preset }}"></button>
                        @endforeach
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <span class="text-muted fs-12">{{ translate('Current color') }}:</span>
                    <span id="currentColorBadge" style="display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:6px;background:#f8fafd;border:1px solid #e7eaf3;font-family:monospace;font-weight:600;font-size:.85rem">
                        <span id="badgeDot" style="width:12px;height:12px;border-radius:50%;background:{{ $currentColor }}"></span>
                        <span id="badgeHex">{{ $currentColor }}</span>
                    </span>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="button" id="resetColor" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('messages.Submit') }}</button>
            </div>
        </div>
    </form>
</div>

@include('admin-views.business-settings.landing-page-settings.partial.how-it-work')

@endsection

@push('script_2')
<style>
    .color-preset:hover { transform: scale(1.15); box-shadow: 0 2px 8px rgba(0,0,0,.15) }
    .color-preset.active { border-color: #1a2b49 !important; box-shadow: 0 0 0 2px #fff, 0 0 0 4px #1a2b49 }
</style>
<script>
    "use strict";
    $(document).ready(function() {
        var defaultColor = '{{ $currentColor }}';
        var colorInput = $('#header-bg');
        var hexInput = $('#hexInput');
        var swatch = $('#colorSwatch');
        var badgeDot = $('#badgeDot');
        var badgeHex = $('#badgeHex');

        function setColor(hex) {
            hex = hex.toUpperCase();
            colorInput.val(hex);
            hexInput.val(hex.replace('#', ''));
            swatch.css('background', hex);
            badgeDot.css('background', hex);
            badgeHex.text(hex);
            $('.color-preset').removeClass('active').css('border-color', 'transparent');
            $('.color-preset[data-color="' + hex + '"]').addClass('active').css('border-color', '#1a2b49');
        }

        colorInput.on('input', function() {
            setColor($(this).val());
        });

        hexInput.on('input', function() {
            var val = $(this).val().replace(/[^0-9A-Fa-f]/g, '').substring(0, 6);
            $(this).val(val);
            if (val.length === 6) {
                setColor('#' + val);
            }
        });

        $('.color-preset').on('click', function() {
            setColor($(this).data('color'));
        });

        $('#resetColor').on('click', function() {
            setColor(defaultColor);
        });
    });
</script>
@endpush
