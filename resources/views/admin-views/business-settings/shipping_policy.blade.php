@extends('layouts.admin.app')

@section('title', translate('Shipping policy'))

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
            <span>{{ translate('Shipping policy') }}</span>
        </h1>
    </div>

    @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
    @php($languages = $language ? json_decode($language) : [])

    <div class="row g-3">
        <div class="col-12">
            <div class="tps-card">
                <div class="tps-card__head align-items-center">
                    <span class="tps-card__brand"><i class="tio-visible-outlined"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('messages.Availability') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('Turn this off to hide the page from the apps and website.') }}</p>
                    </div>
                    <div class="tps-card__aside">
                        <div class="tps-field form-group mb-0">
                            <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control">
                                <span class="pr-1 d-flex align-items-center switch--label">
                                    <span class="line--limit-1">{{ translate('messages.Status') }}</span>
                                </span>
                                <input type="checkbox" id="data_status" class="toggle-switch-input" {{ $shipping_policy_status?->value == 1 ? 'checked' : '' }}>
                                <span class="toggle-switch-label text">
                                    <span class="toggle-switch-indicator"></span>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12">
            <form action="{{ route('admin.business-settings.shipping-policy') }}" method="post" id="tnc-form">
                @csrf
                <div class="tps-card tps-card--sticky-foot">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-document-text-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Shipping policy') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The delivery rules customers agree to, shown in the apps and on your website.') }}</p>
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

                        <div class="tps-field form-group mb-0 lang_form" id="default-form">
                            <input type="hidden" name="lang[]" value="default">
                            <label class="tps-field__label" for="shipping_policy_default">{{ translate('Description') }} ({{ translate('Default') }})</label>
                            <textarea class="ckeditor form-control" id="shipping_policy_default" name="shipping_policy[]">{!! $shipping_policy?->getRawOriginal('value') ?? '' !!}</textarea>
                        </div>

                        @foreach ($languages as $lang)
                            @php($translated = $shipping_policy?->translations?->last(fn ($t) => $t->locale == $lang && $t->key == 'shipping_policy')?->value)
                            <div class="tps-field form-group mb-0 d-none lang_form" id="{{ $lang }}-form">
                                <label class="tps-field__label" for="shipping_policy_{{ $lang }}">{{ translate('Description') }} ({{ strtoupper($lang) }})</label>
                                <textarea class="ckeditor form-control" id="shipping_policy_{{ $lang }}" name="shipping_policy[]">{!! $translated ?? null !!}</textarea>
                            </div>
                            <input type="hidden" name="lang[]" value="{{ $lang }}">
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
            $('#tnc-form textarea.ckeditor').each(function () {
                policyOriginalContent[this.id] = $(this).val();
            });
        });

        $('#tnc-form').on('reset', function () {
            setTimeout(function () {
                Object.keys(policyOriginalContent).forEach(function (id) {
                    const editor = CKEDITOR.instances[id];
                    if (editor) editor.setData(policyOriginalContent[id] || '');
                });
            }, 0);
        });

        $(document).ready(function () {
            $('body').on('change', '#data_status', function () {
                let status;
                if (this.checked) {
                    status = 1;
                } else {
                    status = 0;
                }

                $.ajax({
                    url: '{{ url('admin/business-settings/pages/shipping-policy') }}/' + status,
                    method: 'get',
                    success: function () {
                        toastr.success('{{ translate('messages.Status updated') }}', {
                            CloseButton: true,
                            ProgressBar: true
                        });
                    }
                });
            });
        });
    </script>
@endpush
