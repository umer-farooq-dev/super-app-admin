@extends('layouts.admin.app')

@section('title', translate('About us'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <style>
        .cke_dialog_container,
        .cke_dialog_background_cover,
        .cke_dialog,
        .cke_panel,
        .cke_combopanel { z-index: 2147483640 !important; }
    </style>
@endpush

@section('content')
<div class="content container-fluid tps">
    <div class="page-header">
        <h1 class="page-header-title">
            <span class="page-header-icon">
                <img src="{{ asset('public/assets/admin/img/privacy-policy.png') }}" alt="">
            </span>
            <span>{{ translate('About us') }}</span>
        </h1>
    </div>

    @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
    @php($languages = $language ? json_decode($language) : [])

    <div class="row g-3">
        <div class="col-12">
            <form action="{{ route('admin.business-settings.about-us') }}" method="post" id="about_us-form">
                @csrf
                <div class="tps-card tps-card--sticky-foot">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-document-text-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('About us') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The about us text customers read in the apps and on your website.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        @if ($languages)
                            <div class="js-nav-scroller hs-nav-scroller-horizontal">
                                <ul class="nav nav-tabs mb-3 border-0">
                                    <li class="nav-item">
                                        <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('Default') }}</a>
                                    </li>
                                    @foreach ($languages as $lang)
                                        <li class="nav-item">
                                            <a class="nav-link lang_link" href="#" id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . ' (' . strtoupper($lang) . ')' }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="lang_form" id="default-form">
                            <div class="tps-field form-group mb-3">
                                <label class="tps-field__label" for="about_title_default">{{ translate('Title') }} ({{ translate('Default') }})</label>
                                <input type="text" id="about_title_default" name="about_title[]" class="form-control"
                                    value="{{ $about_title?->getRawOriginal('value') ?? '' }}">
                            </div>
                            <div class="tps-field form-group mb-0">
                                <label class="tps-field__label" for="about_us_default">{{ translate('Description') }} ({{ translate('Default') }})</label>
                                <textarea id="about_us_default" class="ckeditor form-control" name="about_us[]">{!! $about_us?->getRawOriginal('value') ?? '' !!}</textarea>
                            </div>
                            <input type="hidden" name="lang[]" value="default">
                        </div>

                        @foreach ($languages as $lang)
                            @php($translatedTitle = $about_title?->translations?->last(fn ($t) => $t->locale == $lang && $t->key == 'about_title')?->value)
                            @php($translatedDescription = $about_us?->translations?->last(fn ($t) => $t->locale == $lang && $t->key == 'about_us')?->value)
                            <div class="d-none lang_form" id="{{ $lang }}-form">
                                <div class="tps-field form-group mb-3">
                                    <label class="tps-field__label" for="about_title_{{ $lang }}">{{ translate('Title') }} ({{ strtoupper($lang) }})</label>
                                    <input type="text" id="about_title_{{ $lang }}" name="about_title[]" class="form-control"
                                        value="{{ $translatedTitle ?? null }}">
                                </div>
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="about_us_{{ $lang }}">{{ translate('Description') }} ({{ strtoupper($lang) }})</label>
                                    <textarea id="about_us_{{ $lang }}" class="ckeditor form-control" name="about_us[]">{!! $translatedDescription ?? null !!}</textarea>
                                </div>
                                <input type="hidden" name="lang[]" value="{{ $lang }}">
                            </div>
                        @endforeach
                    </div>
                    <div class="tps-card__foot">
                        <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/ckeditor/ckeditor.js') }}"></script>
    <script type="text/javascript">
        "use strict";

        const policyOriginalContent = {};

        $(document).ready(function () {
            $('#about_us-form textarea.ckeditor').each(function () {
                policyOriginalContent[this.id] = $(this).val();
            });
        });

        $('#about_us-form').on('reset', function () {
            setTimeout(function () {
                Object.keys(policyOriginalContent).forEach(function (id) {
                    const editor = CKEDITOR.instances[id];
                    if (editor) editor.setData(policyOriginalContent[id] || '');
                });
            }, 0);
        });
    </script>
@endpush
