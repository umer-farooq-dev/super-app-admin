@extends('layouts.admin.app')

@section('title',translate('React landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
<div class="content container-fluid tps">
    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h1 class="page-header-title">
                <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/outline/landing.svg') }}" alt=""></span>
                <span>{{ translate('React landing page') }}</span>
            </h1>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
        </div>
    </div>
    <div class="mb-3">
        <div class="js-nav-scroller tabs-slide-wrap position-relative hs-nav-scroller-horizontal">
            @include('admin-views.business-settings.landing-page-settings.top-menu-links.react-landing-page-links')
            <div class="arrow-area">
                <div class="button-prev align-items-center">
                    <button type="button"
                        class="btn btn-click-prev mr-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                        <i class="tio-chevron-left fs-24"></i>
                    </button>
                </div>
                <div class="button-next align-items-center">
                    <button type="button"
                        class="btn btn-click-next ml-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                        <i class="tio-chevron-right fs-24"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="tps-card mb-3">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-layers-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Footer Section') }}</h2>
                <p class="tps-card__subtitle">{{ translate('See how this section will look to customers.') }}</p>
            </div>
            <div class="tps-card__aside">
                <button type="button" class="btn btn-outline-primary offcanvas-trigger" data-target="#footerPreview_section">
                    <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                </button>
            </div>
        </div>
    </div>

    @php($fixed_newsletter_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','react_landing_page')->where('key','fixed_newsletter_title')->first())
    @php($fixed_newsletter_sub_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','react_landing_page')->where('key','fixed_newsletter_sub_title')->first())
    @php($fixed_footer_description=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','react_landing_page')->where('key','fixed_footer_description')->first())
    @php($language=\App\CentralLogics\Helpers::get_business_settings('language', false))
    <form action="{{ route('admin.business-settings.react-landing-page-settings-update', 'fixed-newsletter') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-email-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Newsletter') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Manage the title and subtitle for the email newsletter sign-up section.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                @if($language)
                    <ul class="nav nav-tabs mb-3 border-0">
                        <li class="nav-item">
                            <a class="nav-link lang_link active"
                               href="#"
                               id="default-link">{{translate('Default')}}</a>
                        </li>
                        @foreach (json_decode($language) as $lang)
                            <li class="nav-item">
                                <a class="nav-link lang_link"
                                   href="#"
                                   id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($language)
                    <div class="lang_form default-form">
                        <div class="mb-3">
                            <label for="fixed_newsletter_title" class="tps-field__label">{{translate('Title')}} ({{ translate('Default') }})
                                <span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 30">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                                <span class="tps-req">*</span>
                            </label>
                            <input id="fixed_newsletter_title" type="text" maxlength="30" name="fixed_newsletter_title[]" class="form-control" value="{{$fixed_newsletter_title?->getRawOriginal('value')??''}}" placeholder="{{translate('Enter title')}}" required>
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/30</span>
                        </div>
                        <div class="mb-0">
                            <label for="fixed_newsletter_sub_title" class="tps-field__label">{{translate('Sub Title')}} ({{ translate('Default') }})
                                <span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 100">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                                <span class="tps-req">*</span>
                            </label>
                            <input id="fixed_newsletter_sub_title" type="text" maxlength="100" name="fixed_newsletter_sub_title[]" class="form-control" value="{{$fixed_newsletter_sub_title?->getRawOriginal('value')??''}}" placeholder="{{translate('Enter subtitle')}}" required>
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/100</span>
                        </div>
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                    @foreach(json_decode($language) as $lang)
                                <?php
                                if(isset($fixed_newsletter_title->translations)&&count($fixed_newsletter_title->translations)){
                                        $fixed_newsletter_title_translate = [];
                                        foreach($fixed_newsletter_title->translations as $t)
                                        {
                                            if($t->locale == $lang && $t->key=='fixed_newsletter_title'){
                                                $fixed_newsletter_title_translate[$lang]['value'] = $t->value;
                                            }
                                        }

                                    }
                                if(isset($fixed_newsletter_sub_title->translations)&&count($fixed_newsletter_sub_title->translations)){
                                        $fixed_newsletter_sub_title_translate = [];
                                        foreach($fixed_newsletter_sub_title->translations as $t)
                                        {
                                            if($t->locale == $lang && $t->key=='fixed_newsletter_sub_title'){
                                                $fixed_newsletter_sub_title_translate[$lang]['value'] = $t->value;
                                            }
                                        }

                                    }
                                    ?>
                        <div class="d-none lang_form" id="{{$lang}}-form">
                            <div class="mb-3">
                                <label for="fixed_newsletter_title{{$lang}}" class="tps-field__label">{{translate('Title')}} ({{strtoupper($lang)}})<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 30">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span></label>
                                <input id="fixed_newsletter_title{{$lang}}" type="text" maxlength="30" name="fixed_newsletter_title[]" class="form-control" value="{{ $fixed_newsletter_title_translate[$lang]['value']?? '' }}" placeholder="{{translate('Enter title')}}">
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/30</span>
                            </div>
                            <div class="mb-0">
                                <label for="fixed_newsletter_sub_title{{$lang}}" class="tps-field__label">{{translate('Sub Title')}} ({{strtoupper($lang)}})<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 100">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span></label>
                                <input id="fixed_newsletter_sub_title{{$lang}}" type="text" maxlength="100" name="fixed_newsletter_sub_title[]" class="form-control" value="{{ $fixed_newsletter_sub_title_translate[$lang]['value']?? '' }}" placeholder="{{translate('Enter subtitle')}}">
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/100</span>
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="{{$lang}}">
                    @endforeach
                @else
                    <div class="mb-3">
                        <label for="fixed_newsletter_title" class="tps-field__label">{{translate('Title')}} <span class="tps-req">*</span></label>
                        <input id="fixed_newsletter_title" type="text" maxlength="30" name="fixed_newsletter_title[]" class="form-control" value="{{$fixed_newsletter_title?->getRawOriginal('value')??''}}" placeholder="{{translate('Enter title')}}">
                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/30</span>
                    </div>
                    <div class="mb-0">
                        <label for="fixed_newsletter_sub_title" class="tps-field__label">{{translate('Sub Title')}} <span class="tps-req">*</span></label>
                        <input id="fixed_newsletter_sub_title" type="text" maxlength="100" name="fixed_newsletter_sub_title[]" class="form-control" value="{{$fixed_newsletter_sub_title?->getRawOriginal('value')??''}}" placeholder="{{translate('Enter subtitle')}}">
                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/100</span>
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                @endif
            </div>
        </div>
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-document-text-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Footer Article') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Set the main description or tagline for your company in the footer.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                @if($language)
                    <ul class="nav nav-tabs mb-3 border-0">
                        <li class="nav-item">
                            <a class="nav-link lang_link active"
                               href="#"
                               id="default-link1">{{translate('Default')}}</a>
                        </li>
                        @foreach (json_decode($language) as $lang)
                            <li class="nav-item">
                                <a class="nav-link lang_link"
                                   href="#"
                                   id="{{ $lang }}-link1">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($language)
                    <div class="lang_form default-form">
                        <label for="fixed_footer_description" class="tps-field__label">{{translate('Short description')}} ({{ translate('Default') }})<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 120">
                                <i class="tio-info color-A7A7A7"></i>
                            </span></label>
                        <input id="fixed_footer_description" type="text" maxlength="120" name="fixed_footer_description[]" class="form-control" value="{{$fixed_footer_description?->getRawOriginal('value')??''}}" placeholder="{{translate('Enter description')}}">
                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/120</span>
                    </div>
                    @foreach(json_decode($language) as $lang)
                                    <?php
                                    if(isset($fixed_footer_description->translations)&&count($fixed_footer_description->translations)){
                                            $fixed_footer_description_translate = [];
                                            foreach($fixed_footer_description->translations as $t)
                                            {
                                                if($t->locale == $lang && $t->key=='fixed_footer_description'){
                                                    $fixed_footer_description_translate[$lang]['value'] = $t->value;
                                                }
                                            }

                                        }
                                        ?>
                        <div class="d-none lang_form" id="{{$lang}}-form1">
                            <label for="fixed_footer_description{{$lang}}" class="tps-field__label">{{translate('Short description')}} ({{strtoupper($lang)}})<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 120">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span></label>
                            <input id="fixed_footer_description{{$lang}}" type="text" maxlength="120" name="fixed_footer_description[]" class="form-control" value="{{ $fixed_footer_description_translate[$lang]['value']?? '' }}" placeholder="{{translate('Enter description')}}">
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/120</span>
                        </div>
                    @endforeach
                @else
                    <label for="fixed_footer_description" class="tps-field__label">{{translate('Short description')}}</label>
                    <input id="fixed_footer_description" type="text" maxlength="120" name="fixed_footer_description[]" class="form-control" value="{{$fixed_footer_description?->getRawOriginal('value')??''}}" placeholder="{{translate('Enter description')}}">
                    <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/120</span>
                @endif
            </div>
        </div>
        <div class="tps-actions--sticky">
            <div class="tps-card">
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('Reset') }}</button>
                    <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                </div>
            </div>
        </div>
    </form>
</div>

<div id="footerPreview_section" class="custom-offcanvas offcanvas-750 d-flex flex-column justify-content-between">
    <form action="{{ route('taxvat.store') }}" method="post">
        <div>
            <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                <div class="py-1">
                    <h3 class="mb-0 line--limit-1">{{ translate('messages.Footer Section Preview') }}</h3>
                </div>
                <button type="button" class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0" aria-label="Close">
                    &times;
                </button>
            </div>
            <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
               <section class="common-section-view bg-white border rounded-10">
                    <div class="container p-0">
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="banner-thumb w-100 h-100 rounded-10">
                                    <img src="{{ asset('/public/assets/admin/img/400x400/footer-preview.png') }}" alt="" class="w-100">
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </form>
</div>
<div id="offcanvasOverlay" class="offcanvas-overlay"></div>

    @include('admin-views.business-settings.landing-page-settings.partial.how-it-work-react')
@endsection
