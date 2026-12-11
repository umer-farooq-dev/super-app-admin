@extends('layouts.admin.app')

@section('title',translate('Admin landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
<div class="content container-fluid tps">
    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h1 class="page-header-title"> <span class="page-header-icon"><img src="{{asset('public/assets/admin/img/outline/landing.svg')}}" alt=""></span> <span>{{ translate('messages.Admin landing pages') }}</span> </h1>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
        </div>
    </div>
    <div class="js-nav-scroller hs-nav-scroller-horizontal mb-3">
        @include('admin-views.business-settings.landing-page-settings.top-menu-links.admin-landing-page-links')
    </div>

    @php($testimonial_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key','testimonial_title')->first())
    @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
    @if($language)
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
    @endif
    <form action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'testimonial-title') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-text"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Section Title') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Manage the main title for the customer reviews section.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                @if ($language)
                    <div class="row g-3 lang_form" id="default-form">
                        <div class="col-sm-12">
                            <label for="testimonial_title" class="tps-field__label">{{translate('Title')}} ({{ translate('Default') }})<span
                                class="form-label-secondary" data-toggle="tooltip"
                                data-placement="right"
                                data-original-title="{{ translate('Character limit') }}: 30">
                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                    alt="">
                            </span>
                                <span class="tps-req">*</span></label>
                            <input required id="testimonial_title" type="text" maxlength="30" name="testimonial_title[]" class="form-control" value="{{$testimonial_title?->getRawOriginal('value')}}" placeholder="{{translate('Enter title')}}">
                        </div>
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                    @foreach(json_decode($language) as $lang)
                        <?php
                        if(isset($testimonial_title->translations)&&count($testimonial_title->translations)){
                            $testimonial_title_translate = [];
                            foreach($testimonial_title->translations as $t)
                            {
                                if($t->locale == $lang && $t->key=='testimonial_title'){
                                    $testimonial_title_translate[$lang]['value'] = $t->value;
                                }
                            }

                        }
                        ?>
                        <div class="row g-3 d-none lang_form" id="{{$lang}}-form">
                            <div class="col-sm-12">
                                <label for="testimonial_title{{$lang}}" class="tps-field__label">{{translate('Title')}} ({{strtoupper($lang)}})<span
                                    class="form-label-secondary" data-toggle="tooltip"
                                    data-placement="right"
                                    data-original-title="{{ translate('Character limit') }}: 30">
                                    <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                        alt="">
                                </span></label>
                                <input id="testimonial_title{{$lang}}" type="text" maxlength="30" name="testimonial_title[]" class="form-control" value="{{ $testimonial_title_translate[$lang]['value']?? '' }}" placeholder="{{translate('Enter title')}}">
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="{{$lang}}">
                    @endforeach
                @else
                    <div class="row g-3">
                        <div class="col-sm-12">
                            <label for="testimonial_title" class="tps-field__label">{{translate('Title')}}<span
                                class="form-label-secondary" data-toggle="tooltip"
                                data-placement="right"
                                data-original-title="{{ translate('Character limit') }}: 30">
                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                    alt="">
                            </span></label>
                            <input type="text" id="testimonial_title" maxlength="30" name="testimonial_title[]" class="form-control" placeholder="{{translate('Enter title')}}">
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
    <form action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'testimonial-list') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-chat-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Add Testimonial') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Add and manage individual customer testimonials.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="name" class="tps-field__label">{{translate('Reviewer Name')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 30">
                                        <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}" alt="">
                                    </span>
                                    <span class="tps-req">*</span>
                                </label>
                                <input required id="name" type="text" maxlength="30" name="name" class="form-control" placeholder="{{ translate('Ex') }}: John Doe">
                            </div>
                            <div class="col-md-6">
                                <label for="designation" class="tps-field__label">{{translate('Designation')}}<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 30">
                                        <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}" alt="">
                                    </span>
                                    <span class="tps-req">*</span>
                                </label>
                                <input required id="designation" type="text" maxlength="30" name="designation" class="form-control" placeholder="{{translate('Ex') . ':  CTO'}}">
                            </div>
                            <div class="col-md-12">
                                <label for="review" class="tps-field__label">{{translate('messages.review')}}<span
                                    class="form-label-secondary" data-toggle="tooltip"
                                    data-placement="right"
                                    data-original-title="{{ translate('Character limit') }}: 250">
                                    <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                        alt="">
                                </span>
                                    <span class="tps-req">*</span>
                                </label>
                                <textarea required id="review" name="review" maxlength="250" placeholder="{{translate('Very Good Company')}}" class="form-control h92px"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex gap-40px">
                            <div>
                                <label class="tps-field__label">
                                    {{translate('Reviewer Image')}}  <span class="text--primary">(1:1)</span>
                                    <span class="tps-req">*</span>
                                </label>
                                <label class="upload-img-3 m-0 d-block">
                                    <div class="img">
                                        <img src="{{asset("/public/assets/admin/img/aspect-1.png")}}"
                                        data-onerror-image="{{asset("/public/assets/admin/img/aspect-1.png")}}" class="img__aspect-1 min-w-187px max-w-187px onerror-image" alt="">
                                    </div>
                                    <input accept="{{IMAGE_EXTENSION}}" class="upload-file__input single_file_input" type="file"  name="reviewer_image" hidden="">
                                </label>
                                <span class="tps-field__hint">{{ IMAGE_FORMAT.' ' . 'Less Than 2MB' }}</span>
                            </div>
                            <div class="d-flex flex-column">
                                <label class="tps-field__label">
                                    {{translate('Company Logo')}}  <span class="text--primary">(3:1)</span>
                                    <span class="tps-req">*</span>
                                </label>
                                <label class="upload-img-4 m-0 d-block my-auto">
                                    <div class="img">
                                        <img src="{{asset("/public/assets/admin/img/aspect-3-1.png")}}" data-onerror-image="{{asset("/public/assets/admin/img/aspect-3-1.png")}}" class="vertical-img max-w-187px onerror-image" alt="">
                                    </div>
                                    <input accept="{{IMAGE_EXTENSION}}" class="upload-file__input single_file_input" type="file" id="image-upload-2" name="company_image" hidden="">
                                </label>
                                <span class="tps-field__hint">{{ IMAGE_FORMAT.' ' . 'Less Than 2MB' }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-add-circle"></i> {{ translate('Add') }}</button>
            </div>
        </div>
    </form>
    @php($reviews=\App\CentralLogics\Helpers::cached_list(\App\Models\AdminTestimonial::class))
    <div class="card">
        <div class="card-header py-2">
            <div class="search--button-wrapper">
                @include('partials._table-head', [
                    'title'    => translate('Testimonial List'),
                    'count'    => null,
                ])
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-align-middle table-nowrap card-table m-0">
                    <thead class="thead-light">
                        <tr>
                            <th class="border-top-0">{{translate('Reviewer Name')}}</th>
                            <th class="border-top-0">{{translate('Designation')}}</th>
                            <th class="border-top-0">{{translate('Reviews')}}</th>
                            <th class="text-center border-top-0">{{translate('Reviewer Image')}}</th>
                            <th class="text-center border-top-0">{{translate('Company Image')}}</th>
                            <th class="text-center border-top-0">{{translate('Status')}}</th>
                            <th class="text-center border-top-0">{{translate('Action')}}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($reviews as $review)
                        <tr>
                            <td>
                                <div class="text--title">
                                {{ $review->name }}
                                </div>
                            </td>
                            <td>
                                <div class="text--title">
                                {{ $review->designation }}
                                </div>
                            </td>
                            <td>
                                <div class="word-break max-w-200px text-truncate min-w-220" data-toggle="tooltip" data-placement="top" title="{{ $review->review }}">
                                    {{ Str::limit($review->review, 50) }}
                                </div>
                            </td>
                            <td class="text-center">
                                <img src="{{ $review?->reviewer_image_full_url ?? asset('/public/assets/admin/img/upload-3.png') }}"
                                data-onerror-image="{{asset('/public/assets/admin/img/upload-3.png')}}" class="__size-105 onerror-image" alt="">
                            </td>
                            <td class="text-center">
                                <img src="{{ $review?->company_image_full_url ?? asset('/public/assets/admin/img/upload-3.png') }}"
                                data-onerror-image="{{asset('/public/assets/admin/img/upload-3.png')}}" class="__size-105 onerror-image" alt="">
                            </td>
                            <td class="text-center">
                                <label class="toggle-switch toggle-switch-sm">
                                    <input type="checkbox"
                                           data-id="status-{{$review->id}}"
                                           data-type="status"
                                           data-image-on="{{ asset('/public/assets/admin/img/modal/testimonial-on.png') }}"
                                           data-image-off="{{ asset('/public/assets/admin/img/modal/testimonial-off.png') }}"
                                           data-title-on="{{ translate('By Turning ON') }}  <strong>{{ translate('This review') }}</strong>"
                                           data-title-off="{{ translate('By Turning OFF') }}  <strong>{{ translate('This review') }}</strong>"
                                           data-text-on="<p>{{ translate('This section will be enabled. You can see this section on your landing page.') }}</p>"
                                           data-text-off="<p>{{ translate('This section will be disabled. You can enable it in the settings') }}</p>"
                                           class="status toggle-switch-input dynamic-checkbox"
                                           id="status-{{$review->id}}" {{$review->status?'checked':''}}>
                                    <span class="toggle-switch-label">
                                        <span class="toggle-switch-indicator"></span>
                                    </span>
                                </label>
                                <form action="{{route('admin.business-settings.review-status',[$review->id,$review->status?0:1])}}" method="get" id="status-{{$review->id}}_form">
                                </form>
                            </td>
                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn action-btn action-btn--edit" href="{{route('admin.business-settings.review-edit',[$review['id']])}}">
                                        <i class="tio-edit"></i>
                                    </a>
                                    <a class="btn action-btn action-btn--delete form-alert" href="javascript:"
                                       data-id="review-{{$review['id']}}"
                                       data-message="{{ translate('Want to delete this review?') }}"><i class="tio-delete-outlined"></i>
                                    </a>
                                    <form action="{{route('admin.business-settings.review-delete',[$review['id']])}}" method="post" id="review-{{$review['id']}}">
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
        @if(count($reviews) === 0)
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
