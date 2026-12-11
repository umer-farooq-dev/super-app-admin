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
    @php($fixed_header_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','fixed_header_title')->first())
    @php($fixed_header_sub_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','fixed_header_sub_title')->first())
    @php($fixed_module_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','fixed_module_title')->first())
    @php($fixed_module_sub_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','fixed_module_sub_title')->first())
    @php($fixed_referal_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','fixed_referal_title')->first())
    @php($fixed_referal_sub_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','fixed_referal_sub_title')->first())
    @php($fixed_newsletter_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','fixed_newsletter_title')->first())
    @php($fixed_newsletter_sub_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','fixed_newsletter_sub_title')->first())
    @php($fixed_footer_article_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','fixed_footer_article_title')->first())
    @php($fixed_link = \App\Models\DataSetting::where(['key'=>'fixed_link','type'=>'admin_landing_page'])->first())
    @php($fixed_link = isset($fixed_link->value)?json_decode($fixed_link->value, true):null)
    @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)

    <form action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'fixed-data') }}" method="POST">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-document-text-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Section titles') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('The headings shown above each block of the admin landing page.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                @if ($language)
                <ul class="nav nav-tabs mb-4 border-0">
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
                <div class="lang_form" id="default-form">
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Header section') }}</h3>
                        <div class="row g-3">
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_header_title" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_header_title" type="text" maxlength="50" name="fixed_header_title[]" value="{{$fixed_header_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Manage your daily life on one platform')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_header_sub_title" class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 100">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_header_sub_title" type="text" maxlength="100" name="fixed_header_sub_title[]" value="{{$fixed_header_sub_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('More than just a reliable eCommerce platform')}}">
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('messages.Module list section') }}</h3>
                        <div class="row g-3">
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_module_title" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_module_title" type="text" maxlength="50" name="fixed_module_title[]" value="{{$fixed_module_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Your eCommerce venture starts here')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_module_sub_title" class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 100">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_module_sub_title" type="text" maxlength="100" name="fixed_module_sub_title[]" value="{{$fixed_module_sub_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Enjoy all services in one platform')}}">
                            </div>
                        </div>
                        <div class="tps-note tps-note--info mt-3">
                            <i class="tio-info"></i>
                            <div>{{translate('Modules are added automatically from module setup. You only add the section title and subtitle.')}}</div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Referral earning') }}</h3>
                        <div class="row g-3">
                            <div class="col-12 tps-field">
                                <label for="fixed_referal_title" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 40">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_referal_title" type="text" maxlength="40" name="fixed_referal_title[]" value="{{$fixed_referal_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Earn Point')}}">
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Newsletter') }}</h3>
                        <div class="row g-3">
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_newsletter_title" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 40">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_newsletter_title" type="text" maxlength="40" name="fixed_newsletter_title[]" value="{{$fixed_newsletter_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Sign up to our newsletter')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_newsletter_sub_title" class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 80">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_newsletter_sub_title" type="text" maxlength="80" name="fixed_newsletter_sub_title[]" value="{{$fixed_newsletter_sub_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Receive latest news, updates and many other news every week')}}">
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Footer article') }}</h3>
                        <div class="row g-3">
                            <div class="col-12 tps-field">
                                <label for="fixed_footer_article_title" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 180">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_footer_article_title" type="text" maxlength="180" name="fixed_footer_article_title[]" value="{{$fixed_footer_article_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ': ' . translate('A complete package! It\'s time to empower your multivendor online business with powerful features!')}}">
                            </div>
                        </div>
                    </div>
                </div>
                <input type="hidden" name="lang[]" value="default">
                @foreach(json_decode($language) as $lang)
                    <?php
                    if(isset($fixed_header_title->translations)&&count($fixed_header_title->translations)){
                            $fixed_header_title_translate = [];
                            foreach($fixed_header_title->translations as $t)
                            {
                                if($t->locale == $lang && $t->key=='fixed_header_title'){
                                    $fixed_header_title_translate[$lang]['value'] = $t->value;
                                }
                            }

                        }
                    if(isset($fixed_header_sub_title->translations)&&count($fixed_header_sub_title->translations)){
                            $fixed_header_sub_title_translate = [];
                            foreach($fixed_header_sub_title->translations as $t)
                            {
                                if($t->locale == $lang && $t->key=='fixed_header_sub_title'){
                                    $fixed_header_sub_title_translate[$lang]['value'] = $t->value;
                                }
                            }

                        }
                    if(isset($fixed_module_title->translations)&&count($fixed_module_title->translations)){
                            $fixed_module_title_translate = [];
                            foreach($fixed_module_title->translations as $t)
                            {
                                if($t->locale == $lang && $t->key=='fixed_module_title'){
                                    $fixed_module_title_translate[$lang]['value'] = $t->value;
                                }
                            }

                        }
                    if(isset($fixed_module_sub_title->translations)&&count($fixed_module_sub_title->translations)){
                            $fixed_module_sub_title_translate = [];
                            foreach($fixed_module_sub_title->translations as $t)
                            {
                                if($t->locale == $lang && $t->key=='fixed_module_sub_title'){
                                    $fixed_module_sub_title_translate[$lang]['value'] = $t->value;
                                }
                            }

                        }
                    if(isset($fixed_referal_title->translations)&&count($fixed_referal_title->translations)){
                            $fixed_referal_title_translate = [];
                            foreach($fixed_referal_title->translations as $t)
                            {
                                if($t->locale == $lang && $t->key=='fixed_referal_title'){
                                    $fixed_referal_title_translate[$lang]['value'] = $t->value;
                                }
                            }

                        }
                    if(isset($fixed_referal_sub_title->translations)&&count($fixed_referal_sub_title->translations)){
                            $fixed_referal_sub_title_translate = [];
                            foreach($fixed_referal_sub_title->translations as $t)
                            {
                                if($t->locale == $lang && $t->key=='fixed_referal_sub_title'){
                                    $fixed_referal_sub_title_translate[$lang]['value'] = $t->value;
                                }
                            }

                        }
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
                    if(isset($fixed_footer_article_title->translations)&&count($fixed_footer_article_title->translations)){
                        $fixed_footer_article_title_translate = [];
                        foreach($fixed_footer_article_title->translations as $t)
                        {
                            if($t->locale == $lang && $t->key=='fixed_footer_article_title'){
                                $fixed_footer_article_title_translate[$lang]['value'] = $t->value;
                            }
                        }

                    }
                    ?>
                <div class="d-none lang_form" id="{{$lang}}-form">
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Header section') }}</h3>
                        <div class="row g-3">
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_header_title{{$lang}}" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_header_title{{$lang}}" type="text" maxlength="50" name="fixed_header_title[]" value="{{$fixed_header_title_translate[$lang]['value']??''}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Manage your daily life on one platform')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_header_sub_title{{$lang}}" class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 100">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_header_sub_title{{$lang}}" type="text" maxlength="100" name="fixed_header_sub_title[]" value="{{$fixed_header_sub_title_translate[$lang]['value']??''}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('More than just a reliable eCommerce platform')}}">
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('messages.Module list section') }}</h3>
                        <div class="row g-3">
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_module_title{{$lang}}" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_module_title{{$lang}}" type="text" maxlength="50" name="fixed_module_title[]" value="{{$fixed_module_title_translate[$lang]['value']??''}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Your eCommerce venture starts here')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_module_sub_title{{$lang}}" class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 100">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_module_sub_title{{$lang}}" type="text" maxlength="100" name="fixed_module_sub_title[]" value="{{$fixed_module_sub_title_translate[$lang]['value']??''}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Enjoy all services in one platform')}}">
                            </div>
                        </div>
                        <div class="tps-note tps-note--info mt-3">
                            <i class="tio-info"></i>
                            <div>{{translate('Modules are added automatically from module setup. You only add the section title and subtitle.')}}</div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Referral earning') }}</h3>
                        <div class="row g-3">
                            <div class="col-12 tps-field">
                                <label for="fixed_referal_title{{$lang}}" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 40">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_referal_title{{$lang}}" type="text" maxlength="40" name="fixed_referal_title[]" value="{{$fixed_referal_title_translate[$lang]['value']??''}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Earn Point')}}">
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Newsletter') }}</h3>
                        <div class="row g-3">
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_newsletter_title{{$lang}}" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 40">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_newsletter_title{{$lang}}" type="text" maxlength="40" name="fixed_newsletter_title[]" value="{{$fixed_newsletter_title_translate[$lang]['value']??''}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Sign up to our newsletter')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_newsletter_sub_title{{$lang}}" class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 80">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_newsletter_sub_title{{$lang}}" type="text" maxlength="80" name="fixed_newsletter_sub_title[]" value="{{$fixed_newsletter_sub_title_translate[$lang]['value']??''}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Receive latest news, updates and many other news every week')}}">
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Footer article') }}</h3>
                        <div class="row g-3">
                            <div class="col-12 tps-field">
                                <label for="fixed_footer_article_title{{$lang}}" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 180">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_footer_article_title{{$lang}}" type="text" maxlength="180" name="fixed_footer_article_title[]" value="{{$fixed_footer_article_title_translate[$lang]['value']??''}}" class="form-control" placeholder="{{translate('Ex') . ': ' . translate('A complete package! It\'s time to empower your multivendor online business with powerful features!')}}">
                            </div>
                        </div>
                    </div>
                </div>
                <input type="hidden" name="lang[]" value="{{$lang}}">
                @endforeach
                @else
                <div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Header section') }}</h3>
                        <div class="row g-3">
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_header_title" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_header_title" type="text" maxlength="50" name="fixed_header_title[]" value="{{$fixed_header_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Manage your daily life on one platform')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_header_sub_title" class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_header_sub_title" type="text" maxlength="50" name="fixed_header_sub_title[]" value="{{$fixed_header_sub_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('More than just a reliable eCommerce platform')}}">
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('messages.Module list section') }}</h3>
                        <div class="row g-3">
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_module_title" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_module_title" type="text" maxlength="50" name="fixed_module_title[]" value="{{$fixed_module_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Your eCommerce venture starts here')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_module_sub_title" class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_module_sub_title" type="text" maxlength="50" name="fixed_module_sub_title[]" value="{{$fixed_module_sub_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Enjoy all services in one platform')}}">
                            </div>
                        </div>
                        <div class="tps-note tps-note--info mt-3">
                            <i class="tio-info"></i>
                            <div>{{translate('Modules are added automatically from module setup. You only add the section title and subtitle.')}}</div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Referral earning') }}</h3>
                        <div class="row g-3">
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_ref_title" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_ref_title" type="text" maxlength="50" name="fixed_referal_title[]" value="{{$fixed_referal_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Earn Point')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_ref_sub_title" class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_ref_sub_title" type="text" maxlength="50" name="fixed_referal_sub_title[]" value="{{$fixed_referal_sub_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('By referring your friend')}}">
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Newsletter') }}</h3>
                        <div class="row g-3">
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_newsletter_title" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_newsletter_title" type="text" maxlength="50" name="fixed_newsletter_title[]" value="{{$fixed_newsletter_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Sign up to our newsletter')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="fixed_newsletter_sub_title" class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_newsletter_sub_title" type="text" maxlength="50" name="fixed_newsletter_sub_title[]" value="{{$fixed_newsletter_sub_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ' : ' . translate('Receive latest news, updates and many other news every week')}}">
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <h3 class="tps-group__label">{{ translate('Footer article') }}</h3>
                        <div class="row g-3">
                            <div class="col-12 tps-field">
                                <label for="fixed_footer_article_title" class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 50">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="fixed_footer_article_title" type="text" maxlength="50" name="fixed_footer_article_title[]" value="{{$fixed_footer_article_title?->getRawOriginal('value')}}" class="form-control" placeholder="{{translate('Ex') . ': ' . translate('A complete package! It\'s time to empower your multivendor online business with powerful features!')}}">
                            </div>
                        </div>
                    </div>
                </div>
                <input type="hidden" name="lang[]" value="default">
                @endif
            </div>
        </div>

        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-website"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Browse web button') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Show a button on the landing page that opens your web app.') }}</p>
                </div>
                <div class="tps-card__aside">
                    <label class="toggle-switch toggle-switch-sm m-0">
                        <input type="checkbox" name="web_app_url_status" id="apple-dm-status"
                               data-id="apple-dm-status"
                               data-type="status"
                               data-image-on="{{ asset('/public/assets/admin/img/modal/apple-on.png') }}"
                               data-image-off="{{ asset('/public/assets/admin/img/modal/apple-off.png') }}"
                               data-title-on="{{ translate('Browse Web Button Enabled for Landing Page') }}"
                               data-title-off="{{ translate('Browse Web Button Disabled for Landing Page') }}"
                               data-text-on="<p>{{ translate('Browse Web button is enabled now everyone can use or see the button') }}</p>"
                               data-text-off="<p>{{ translate('Browse Web button is disabled now no one can use or see the button') }}</p>"
                               class="status toggle-switch-input dynamic-checkbox"
                               value="1" {{(isset($fixed_link) && $fixed_link['web_app_url_status'])?'checked':''}}>
                        <span class="toggle-switch-label text mb-0">
                            <span class="toggle-switch-indicator"></span>
                        </span>
                    </label>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="form-group tps-field mb-0">
                    <label for="web_app_url" class="tps-field__label">{{translate('Web link')}}</label>
                    <input id="web_app_url" type="text" placeholder="{{translate('Ex') . ': https://6ammart-web.6amtech.com/'}}" class="form-control h--45px" name="web_app_url" value="{{ $fixed_link['web_app_url'] ?? ''}}">
                </div>
            </div>
        </div>

        <div class="tps-actions--sticky">
            <div class="tps-card">
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{translate('messages.Reset')}}</button>
                    <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{translate('Save information')}}</button>
                </div>
            </div>
        </div>
    </form>
    <div class="modal fade" id="section-view">
        <div class="modal-dialog modal-lg warning-modal">
            <div class="modal-content">
                <div class="modal-body">
                    <div class="mb-3">
                        <h3 class="modal-title mb-3">{{translate('Referral earning')}}</h3>
                    </div>
                    <img src="{{asset('/public/assets/admin/img/zone-instruction.png')}}" alt="admin/img" class="w-100">
                </div>
            </div>
        </div>
    </div>
</div>
@include('admin-views.business-settings.landing-page-settings.partial.how-it-work')
@endsection
