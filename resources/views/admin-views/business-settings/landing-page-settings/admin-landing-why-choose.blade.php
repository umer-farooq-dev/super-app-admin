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
    @php($why_choose_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','why_choose_title')->first())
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

    <form action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'why-choose-title') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-star-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Why choose us') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('The heading shown above the reasons to choose you.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                @if ($language)
                    <div class="row g-3 lang_form" id="default-form">
                        <div class="col-sm-12 tps-field">
                            <label for="why_choose_title" class="tps-field__label">{{translate('Title')}} ({{ translate('Default') }})<span
                                    class="form-label-secondary" data-toggle="tooltip"
                                    data-placement="right"
                                    data-original-title="{{ translate('Character limit') }}: 80">
                                    <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                        alt="">
                                </span><span class="tps-req">*</span></label>
                            <input required id="why_choose_title" type="text" maxlength="80" name="why_choose_title[]" class="form-control" value="{{$why_choose_title?->getRawOriginal('value')}}" placeholder="{{translate('Enter title')}}">
                        </div>
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                    @foreach(json_decode($language) as $lang)
                        <?php
                        if(isset($why_choose_title->translations)&&count($why_choose_title->translations)){
                            $why_choose_title_translate = [];
                            foreach($why_choose_title->translations as $t)
                            {
                                if($t->locale == $lang && $t->key=='why_choose_title'){
                                    $why_choose_title_translate[$lang]['value'] = $t->value;
                                }
                            }

                        }
                        ?>
                        <div class="row g-3 d-none lang_form" id="{{$lang}}-form">
                            <div class="col-sm-12 tps-field">
                                <label for="why_choose_title{{$lang}}" class="tps-field__label">{{translate('Title')}} ({{strtoupper($lang)}})<span
                                    class="form-label-secondary" data-toggle="tooltip"
                                    data-placement="right"
                                    data-original-title="{{ translate('Character limit') }}: 80">
                                    <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                        alt="">
                                </span></label>
                                <input id="why_choose_title{{$lang}}" type="text" maxlength="80" name="why_choose_title[]" class="form-control" value="{{ $why_choose_title_translate[$lang]['value']?? '' }}" placeholder="{{translate('Enter title')}}">
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="{{$lang}}">
                    @endforeach
                @else
                    <div class="row g-3">
                        <div class="col-sm-12 tps-field">
                            <label for="why_choose_title" class="tps-field__label">{{translate('Title')}}<span
                                    class="form-label-secondary" data-toggle="tooltip"
                                    data-placement="right"
                                    data-original-title="{{ translate('Character limit') }}: 80">
                                    <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                        alt="">
                                </span></label>
                            <input id="why_choose_title" type="text" maxlength="80" name="why_choose_title[]" class="form-control" placeholder="{{translate('Enter title')}}">
                        </div>
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                @endif
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
            </div>
        </div>
    </form>

    <form action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'special-criteria-list') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-format-bullets"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Add special criteria') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Each criterion pairs a short title with an icon on the landing page.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="row g-3">
                    @if ($language)
                        <div class="col-sm-6 tps-field lang_form default-form">
                            <label for="title" class="tps-field__label">{{translate('Title')}} ({{ translate('Default') }})<span
                                    class="form-label-secondary" data-toggle="tooltip"
                                    data-placement="right"
                                    data-original-title="{{ translate('Character limit') }}: 40">
                                    <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                        alt="">
                                </span><span class="tps-req">*</span></label>
                            <input required id="title" type="text" maxlength="40" name="title[]" class="form-control char-count-input" placeholder="{{translate('Enter title')}}">
                            <small class="char-count text-muted d-block text-right mt-1"><span class="current">0</span>/40</small>
                        </div>
                        <input type="hidden" name="lang[]" value="default">
                        @foreach(json_decode($language) as $lang)
                            <div class="col-sm-6 tps-field d-none lang_form" id="{{$lang}}-form1">
                                <label for="title{{$lang}}" class="tps-field__label">{{translate('Title')}} ({{strtoupper($lang)}})<span
                                    class="form-label-secondary" data-toggle="tooltip"
                                    data-placement="right"
                                    data-original-title="{{ translate('Character limit') }}: 40">
                                    <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                        alt="">
                                </span></label>
                                <input id="title{{$lang}}" type="text" maxlength="40" name="title[]" class="form-control char-count-input" placeholder="{{translate('Enter title')}}">
                                <small class="char-count text-muted d-block text-right mt-1"><span class="current">0</span>/40</small>
                            </div>
                            <input type="hidden" name="lang[]" value="{{$lang}}">
                        @endforeach
                    @else
                        <div class="col-sm-6 tps-field">
                            <label for="title" class="tps-field__label">{{translate('Title')}}<span
                                    class="form-label-secondary" data-toggle="tooltip"
                                    data-placement="right"
                                    data-original-title="{{ translate('Character limit') }}: 40">
                                    <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                        alt="">
                                </span></label>
                            <input id="title" type="text" maxlength="40" name="title[]" class="form-control char-count-input" placeholder="{{translate('Enter title')}}">
                            <small class="char-count text-muted d-block text-right mt-1"><span class="current">0</span>/40</small>
                        </div>
                        <input type="hidden" name="lang[]" value="default">
                    @endif
                    <div class="col-sm-6 tps-field">
                        <label class="tps-field__label">{{translate('Criteria icon')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ IMAGE_FORMAT.' ' . 'Less Than 2MB' }}">
                                <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                            </span><span class="tps-req">*</span></label>
                        <span class="tps-field__hint mt-0 mb-2">{{ IMAGE_FORMAT.' ' . 'Less Than 2MB' }}</span>
                        <label class="upload-img-3 m-0">
                            <div class="img">
                                <img src="{{asset('/public/assets/admin/img/aspect-1.png')}}" alt="" class="img__aspect-1 min-w-187px max-w-187px">
                            </div>
                            <input class="upload-file__input single_file_input" accept="{{IMAGE_EXTENSION}}" type="file" name="image" hidden>
                        </label>
                    </div>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-add-circle"></i> {{ translate('Add') }}</button>
            </div>
        </div>
    </form>

    @php($criterias=\App\CentralLogics\Helpers::cached_list(\App\Models\AdminSpecialCriteria::class))
    <div class="card">
        <div class="card-header py-2">
            <div class="search--button-wrapper">
                @include('partials._table-head', [
                    'title'    => translate('Special criteria list'),
                    'count'    => count($criterias),
                ])
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                    <tr>
                        <th class="border-0">{{translate('Title')}}</th>
                        <th class="border-0">{{translate('Image')}}</th>
                        <th class="border-0">{{translate('Status')}}</th>
                        <th class="text-center border-0">{{translate('messages.Action')}}</th>
                    </tr>
                    </thead>
                    <tbody>
                        @foreach($criterias as $key=>$criteria)
                        <tr>
                            <td>
                                <div class="text--title">
                                {{ $criteria->title }}
                                </div>
                            </td>
                            <td>
                                <img  src="{{ $criteria->image_full_url ?? asset('/public/assets/admin/img/upload-3.png') }}"
                                data-onerror-image="{{asset('/public/assets/admin/img/upload-3.png')}}" class="__size-105 onerror-image" alt="">
                            </td>
                            <td>
                                <label class="toggle-switch toggle-switch-sm">
                                    <input type="checkbox"
                                          id="status-{{$criteria->id}}"
                                           data-id="status-{{$criteria->id}}"
                                           data-type="status"
                                           data-image-on="{{ asset('/public/assets/admin/img/modal/this-criteria-on.png') }}"
                                           data-image-off="{{ asset('/public/assets/admin/img/modal/this-criteria-off.png') }}"
                                           data-title-on="{{ translate('Want to enable this feature?') }}"
                                           data-title-off="{{ translate('Want to disable this feature?') }}"
                                           data-text-on="<p>{{ translate('It will be available on the landing page.') }}</p>"
                                           data-text-off="<p>{{ translate('It will be hidden from the landing page.') }}</p>"
                                           class="status toggle-switch-input dynamic-checkbox"

                                        {{$criteria->status?'checked':''}}>
                                    <span class="toggle-switch-label">
                                        <span class="toggle-switch-indicator"></span>
                                    </span>
                                </label>
                                <form action="{{route('admin.business-settings.criteria-status',[$criteria->id,$criteria->status?0:1])}}" method="get" id="status-{{$criteria->id}}_form">
                                </form>
                            </td>

                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn action-btn action-btn--edit" href="{{route('admin.business-settings.criteria-edit',[$criteria['id']])}}">
                                        <i class="tio-edit"></i>
                                    </a>
                                    <a class="btn action-btn action-btn--delete form-alert" href="javascript:"
                                       data-id="criteria-{{$criteria['id']}}"
                                       data-message="{{ translate('Want to delete this criteria?') }}"
                                       title="{{translate('messages.Delete criteria')}}"><i class="tio-delete-outlined"></i>
                                    </a>
                                    <form action="{{route('admin.business-settings.criteria-delete',[$criteria['id']])}}" method="post" id="criteria-{{$criteria['id']}}">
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
        @if(count($criterias) === 0)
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

@push('script_2')
<script>
    "use strict";
    $(function() {
        $('.char-count-input').each(function() {
            var $input = $(this);
            var $counter = $input.siblings('.char-count').find('.current');
            $counter.text($input.val().length);
        });
        $(document).on('input', '.char-count-input', function() {
            $(this).siblings('.char-count').find('.current').text($(this).val().length);
        });
    });
</script>
@endpush
