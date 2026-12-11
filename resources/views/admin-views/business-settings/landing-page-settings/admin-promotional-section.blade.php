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
                <span>{{ translate('messages.Admin landing pages') }}</span>
            </h1>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
        </div>
    </div>
    <div class="js-nav-scroller hs-nav-scroller-horizontal mb-3">
        @include('admin-views.business-settings.landing-page-settings.top-menu-links.admin-landing-page-links')
    </div>

    @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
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
    <form action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'promotional-section') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-gift"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Add new banner') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('A title and subtitle for one card in the landing page promotions block.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                @if ($language)
                    <div class="row g-3 lang_form" id="default-form">
                        <div class="col-sm-6 tps-field">
                            <label for="title" class="tps-field__label">{{translate('Title')}} ({{ translate('Default') }})<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 20">
                                    <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                </span><span class="tps-req">*</span></label>
                            <input id="title" required type="text"  maxlength="20" name="title[]" class="form-control" placeholder="{{translate('Enter title')}}">
                        </div>
                        <div class="col-sm-6 tps-field">
                            <label for="sub_title" class="tps-field__label">{{translate('Subtitle')}} ({{ translate('Default') }})<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 80">
                                    <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                </span><span class="tps-req">*</span></label>
                            <input id="sub_title" required type="text"  maxlength="80" name="sub_title[]" class="form-control" placeholder="{{translate('Enter subtitle')}}">
                        </div>
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                    @foreach(json_decode($language) as $lang)
                        <div class="row g-3 d-none lang_form" id="{{$lang}}-form">
                            <div class="col-sm-6 tps-field">
                                <label for="title{{$lang}}" class="tps-field__label">{{translate('Title')}} ({{strtoupper($lang)}})<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 20">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input id="title{{$lang}}" type="text"  maxlength="20" name="title[]" class="form-control" placeholder="{{translate('Enter title')}}">
                            </div>
                            <div class="col-sm-6 tps-field">
                                <label for="sub_title{{$lang}}" class="tps-field__label">{{translate('Subtitle')}} ({{strtoupper($lang)}})<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 80">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                <input type="text"  id="sub_title{{$lang}}" maxlength="80" name="sub_title[]" class="form-control" placeholder="{{translate('Enter subtitle')}}">
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="{{$lang}}">
                    @endforeach
                @else
                    <div class="row g-3">
                        <div class="col-sm-6 tps-field">
                            <label for="title" class="tps-field__label">{{translate('Title')}}</label>
                            <input id="title" type="text" name="title[]" class="form-control" placeholder="{{translate('Enter title')}}">
                        </div>
                        <div class="col-sm-6 tps-field">
                            <label for="sub_title" class="tps-field__label">{{translate('Subtitle')}}</label>
                            <input  id="sub_title" type="text" name="sub_title[]" class="form-control" placeholder="{{translate('Enter subtitle')}}">
                        </div>
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                @endif
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-add-circle"></i> {{ translate('Add') }}</button>
            </div>
        </div>
    </form>
    @php($banners=\App\CentralLogics\Helpers::cached_list(\App\Models\AdminPromotionalBanner::class))
    <div class="card">
        <div class="card-header py-2">
            <div class="search--button-wrapper">
                @include('partials._table-head', [
                    'title'    => translate('Promotional banners'),
                    'count'    => count($banners),
                ])
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                    <tr>
                        <th class="border-0">{{translate('Title')}}</th>
                        <th class="border-0">{{translate('Subtitle')}}</th>
                        <th class="border-0">{{translate('Status')}}</th>
                        <th class="text-center border-0">{{translate('messages.Action')}}</th>
                    </tr>
                    </thead>
                    <tbody>
                        @foreach($banners as $key=>$banner)
                        <tr>
                            <td>
                                <div class="text--title">
                                {{ $banner->title }}
                                </div>
                            </td>
                            <td>
                                <span class="d-block font-size-sm text-body">
                                    {{ $banner->sub_title }}
                                 </span>
                            </td>
                            <td>
                                <label class="toggle-switch toggle-switch-sm">
                                    <input type="checkbox"
                                           data-id="status-{{$banner->id}}"
                                           data-type="status"
                                           data-image-on="{{ asset('/public/assets/admin/img/modal/promotional-on.png') }}"
                                           data-image-off="{{ asset('/public/assets/admin/img/modal/promotional-off.png') }}"
                                           data-title-on="{{ translate('By Turning ON Promotional Banner Section') }}"
                                           data-title-off="{{ translate('By Turning OFF Promotional Banner Section') }}"
                                           data-text-on="<p>{{ translate('Promotional banner will be enabled. You can see promotional activity') }}</p>"
                                           data-text-off="<p>{{ translate('Promotional banner will be disabled. You will be unable to see promotional activity.') }}</p>"
                                           class="status toggle-switch-input dynamic-checkbox"
                                           id="status-{{$banner->id}}" {{$banner->status?'checked':''}}>
                                    <span class="toggle-switch-label">
                                        <span class="toggle-switch-indicator"></span>
                                    </span>
                                </label>
                                <form action="{{route('admin.business-settings.promotional-status',[$banner->id,$banner->status?0:1])}}" method="get" id="status-{{$banner->id}}_form">
                                </form>
                            </td>

                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn action-btn action-btn--edit" href="{{route('admin.business-settings.promotional-edit',[$banner['id']])}}">
                                        <i class="tio-edit"></i>
                                    </a>
                                    <a class="btn action-btn action-btn--delete form-alert" href="javascript:"
                                       data-id="banner-{{$banner['id']}}"
                                       data-message="{{ translate('Want to delete this banner?') }}"
                                       title="{{translate('messages.Delete banner')}}"><i class="tio-delete-outlined"></i>
                                    </a>
                                    <form action="{{route('admin.business-settings.promotional-delete',[$banner['id']])}}" method="post" id="banner-{{$banner['id']}}">
                                        @csrf @method('delete')
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if(count($banners) === 0)
        <div class="empty--data">
            <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
            <h5>
                {{translate('No data found')}}
            </h5>
        </div>
        @endif
    </div>
</div>
    @include('admin-views.business-settings.landing-page-settings.partial.how-it-work')
@endsection
