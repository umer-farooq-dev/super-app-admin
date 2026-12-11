@extends('layouts.admin.app')

@section('title', translate('React landing page'))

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

    @php($faq_section_status = \App\Models\DataSetting::where('type', 'react_landing_page')->where('key', "faq_section_status")->first())
    <div class="tps-card mb-3">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-help-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('FAQ Section') }}</h2>
                <p class="tps-card__subtitle">{{ translate('If you turn off the availability status, this section will not show on the website') }}</p>
            </div>
            <div class="tps-card__aside">
                <button type="button" class="btn btn-outline-primary offcanvas-trigger"
                        data-target="#faqPreview_section">
                    <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                </button>
                <form
                    action="{{ route('admin.business-settings.statusUpdate', ['type' => 'react_landing_page', 'key' => 'faq_section_status']) }}"
                    method="get" id="CheckboxStatus_form">
                </form>
                <label class="toggle-switch toggle-switch-sm m-0" for="CheckboxStatus">
                    <input type="checkbox" data-id="CheckboxStatus" data-type="status"
                           data-image-on="{{ asset('/public/assets/admin/img/status-ons.png') }}"
                           data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                           data-title-on="{{ translate('Do you want to turn on this section?') }}"
                           data-title-off="{{ translate('Do you want to turn off this section?') }}"
                           data-text-on="<p>{{ translate('If you turn this on, the section will be shown on the React landing page.') }}</p>"
                           data-text-off="<p>{{ translate('If you turn this off, the section will not be shown on the React landing page.') }}</p>"
                           class="toggle-switch-input  status dynamic-checkbox" id="CheckboxStatus"
                        {{ $faq_section_status?->value ? 'checked' : '' }}>
                    <span class="toggle-switch-label text">
                        <span class="toggle-switch-indicator"></span>
                    </span>
                </label>
            </div>
        </div>
    </div>

    @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
    @php($faq_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'faq_title')->first())

    <form action="{{ route('admin.business-settings.react-landing-page-settings-update', 'faq-section') }}"
          method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-text"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('FAQ Content Section') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Manage the main title and subtitle for the Frequently Asked Questions section.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                @if($language)
                    <ul class="nav nav-tabs mb-3 border-0">
                        <li class="nav-item">
                            <a class="nav-link lang_link active" href="#"
                               id="default-link">{{translate('Default')}}</a>
                        </li>
                        @foreach (json_decode($language) as $lang)
                            <li class="nav-item">
                                <a class="nav-link lang_link" href="#"
                                   id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($language)
                    <div class="lang_form default-form">
                        <label for="faq_title"
                               class="tps-field__label">{{translate('Title')}}
                            ({{ translate('Default') }})
                            <span class="form-label-secondary" data-toggle="tooltip"
                                  data-placement="right"
                                  data-original-title="{{ translate('Character limit') }}: 100">
                                <i class="tio-info color-A7A7A7"></i>
                            </span>
                            <span class="tps-req">*</span>
                        </label>
                        <input id="faq_title" type="text" maxlength="100"
                               name="faq_title[]"
                               value="{{ $faq_title?->getRawOriginal('value') ?? '' }}"
                               class="form-control"
                               placeholder="{{translate('Enter title')}}">
                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/100</span>
                    </div>
                    <input type="hidden" name="lang[]" value="default">

                    @foreach(json_decode($language) as $lang)
                            <?php
                            $faq_title_translate = [];
                            if (isset($faq_title->translations) && count($faq_title->translations)) {
                                foreach ($faq_title->translations as $t) {
                                    if ($t->locale == $lang && $t->key == 'faq_title') {
                                        $faq_title_translate[$lang]['value'] = $t->value;
                                    }
                                }
                            }
                            ?>
                        <div class="d-none lang_form" id="{{$lang}}-form">
                            <label for="faq_title{{$lang}}"
                                   class="tps-field__label">{{translate('Title')}}
                                ({{strtoupper($lang)}})
                                <span class="form-label-secondary"
                                      data-toggle="tooltip" data-placement="right"
                                      data-original-title="{{ translate('Character limit') }}: 100">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                            </label>
                            <input id="faq_title{{$lang}}" type="text"
                                   maxlength="100"
                                   name="faq_title[]"
                                   value="{{ $faq_title_translate[$lang]['value'] ?? '' }}"
                                   class="form-control"
                                   placeholder="{{translate('Enter title')}}">
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/100</span>
                        </div>
                        <input type="hidden" name="lang[]" value="{{$lang}}">
                    @endforeach
                @else
                    <div>
                        <label for="faq_title"
                               class="tps-field__label">{{translate('Title')}} <span class="tps-req">*</span></label>
                        <input id="faq_title" maxlength="100" type="text"
                               name="faq_title[]" class="form-control"
                               value="{{ $faq_title?->getRawOriginal('value') ?? '' }}"
                               placeholder="{{translate('Enter title')}}">
                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/100</span>
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                @endif
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
            </div>
        </div>
    </form>

    <form action="{{ route('admin.business-settings.react-landing-page-settings-update', 'faq-store') }}"
          method="POST">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-chat-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('FAQ Q&A Setup') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Add and manage individual questions and answers for each user type.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="form-group mb-3">
                    <label for="user_type" class="tps-field__label">{{ translate('User type') }} <span class="tps-req">*</span></label>
                    <select required name="user_type" class="custom-select" id="user_type">
                        <option disabled selected value="">
                            {{ translate('Select user type') }}
                        </option>
                        <option value="customer">
                            {{ translate('Customer') }}
                        </option>
                        <option value="vendor">
                            {{ translate('Vendor') }}
                        </option>
                        <option value="deliveryman">
                            {{ translate('Deliveryman') }}
                        </option>
                    </select>
                </div>
                @if($language)
                    <ul class="nav nav-tabs mb-3 border-0">
                        <li class="nav-item">
                            <a class="nav-link lang_link active" href="#"
                               id="default-link2">{{translate('Default')}}</a>
                        </li>
                        @foreach (json_decode($language) as $lang)
                            <li class="nav-item">
                                <a class="nav-link lang_link" href="#"
                                   id="{{ $lang }}-link2">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($language)
                    <div class="lang_form default-form" id="default-form2">
                        <div class="mb-3">
                            <label for="question"
                                   class="tps-field__label">{{translate('Question')}}
                                ({{ translate('Default') }})
                                <span class="form-label-secondary" data-toggle="tooltip"
                                      data-placement="right"
                                      data-original-title="{{ translate('Character limit') }}: 150">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                                <span class="tps-req">*</span>
                            </label>
                            <input id="question" type="text" maxlength="150"
                                   name="question[]"
                                   value=""
                                   class="form-control"
                                   placeholder="{{translate('Enter question')}}" required>
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/150</span>
                        </div>
                        <div>
                            <label for="answer"
                                   class="tps-field__label">{{translate('Answer')}}
                                ({{ translate('Default') }})
                                <span class="form-label-secondary" data-toggle="tooltip"
                                      data-placement="right"
                                      data-original-title="{{ translate('Character limit') }}: 500">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                                <span class="tps-req">*</span>
                            </label>
                            <textarea id="answer" rows="1" maxlength="500"
                                      name="answer[]"
                                      class="form-control min-h-45px"
                                      placeholder="{{translate('Enter answer')}}" required></textarea>
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/500</span>
                        </div>
                    </div>
                    <input type="hidden" name="lang[]" value="default">

                    @foreach(json_decode($language) as $lang)
                        <div class="d-none lang_form" id="{{$lang}}-form2">
                            <div class="mb-3">
                                <label for="question{{$lang}}"
                                       class="tps-field__label">{{translate('Question')}}
                                    ({{strtoupper($lang)}})
                                    <span class="form-label-secondary"
                                          data-toggle="tooltip"
                                          data-placement="right"
                                          data-original-title="{{ translate('Character limit') }}: 150">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span>
                                </label>
                                <input id="question{{$lang}}" type="text"
                                       maxlength="150"
                                       name="question[]"
                                       value=""
                                       class="form-control"
                                       placeholder="{{translate('Enter question')}}">
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/150</span>
                            </div>
                            <div>
                                <label for="answer{{$lang}}"
                                       class="tps-field__label">{{translate('Answer')}}
                                    ({{strtoupper($lang)}})
                                    <span class="form-label-secondary"
                                          data-toggle="tooltip"
                                          data-placement="right"
                                          data-original-title="{{ translate('Character limit') }}: 500">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span>
                                </label>
                                <textarea id="answer{{$lang}}" rows="1" maxlength="500"
                                          name="answer[]"
                                          class="form-control min-h-45px"
                                          placeholder="{{translate('Enter answer')}}"></textarea>
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/500</span>
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="{{$lang}}">
                    @endforeach
                @else
                    <div class="mb-3">
                        <label for="question"
                               class="tps-field__label">{{translate('Question')}} <span class="tps-req">*</span></label>
                        <input id="question" maxlength="150" type="text"
                               name="question[]" class="form-control"
                               placeholder="{{translate('Enter question')}}" required>
                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/150</span>
                    </div>
                    <div>
                        <label for="answer"
                               class="tps-field__label">{{translate('Answer')}} <span class="tps-req">*</span></label>
                        <textarea id="answer" rows="1" maxlength="500"
                                  name="answer[]"
                                  class="form-control min-h-45px"
                                  placeholder="{{translate('Enter answer')}}" required></textarea>
                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/500</span>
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

    @php($search = request('search', ''))
    @php($key = explode(' ', $search))
    @php(
            $faqs = App\Models\FAQ::latest()
            ->whereNull('faqable_id')
            ->where('page_type', 'react_landing_page')
            ->when($search, function($query) use($key) {
                $query->where(function($q) use($key) {
                    foreach($key as $value) {
                        $q->orWhere('question', 'like', "%{$value}%")
                          ->orWhere('answer', 'like', "%{$value}%");
                    }
                });
            })
            ->paginate(config('default_pagination'))
            ->withQueryString()
)
    @php($user_type_labels = ['customer' => translate('Customer'), 'vendor' => translate('Vendor'), 'deliveryman' => translate('Deliveryman')])

    <div class="card">
        <div class="card-header py-2 border-0">
            <div class="search--button-wrapper">
                @include('partials._table-head', [
                    'title'    => translate('FAQ list'),
                    'count'    => $faqs->total(),
                ])
                <form class="search-form">
                    <div class="input-group input--group">
                        <input name="search" value="{{ request('search') }}"
                               type="search" class="form-control h--40px"
                               placeholder="{{ translate('Search FAQs') }}"
                               aria-label="{{ translate('Search') }}">
                        <button type="submit" class="btn btn--secondary h--40px"><i class="tio-search"></i></button>
                    </div>
                </form>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                    <tr>
                        <th class="border-0">{{ translate('Question') }}</th>
                        <th class="border-0">{{ translate('Answer') }}</th>
                        <th class="border-0">{{ translate('User type') }}</th>
                        <th class="text-center border-0">{{ translate('Status') }}</th>
                        <th class="text-center border-0">{{ translate('Action') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($faqs as $faq)
                        <tr>
                            <td>
                                <div class="text--title word-break min-w-100px line-limit-2 max-w-220px text-wrap">
                                    {{ $faq?->question }}
                                </div>
                            </td>
                            <td>
                                <div class="word-break min-w-170px line-limit-3 max-w-300 text-wrap">
                                    {{ $faq?->answer }}
                                </div>
                            </td>
                            <td>
                                <div class="text--title word-break min-w-100px line-limit-2 max-w-220px text-wrap">
                                    {{ $user_type_labels[$faq?->user_type] ?? $faq?->user_type }}
                                </div>
                            </td>
                            <td class="text-center">
                                <label class="toggle-switch mx-auto toggle-switch-sm">
                                    <input type="checkbox"
                                           data-id="faq_status_{{ $faq->id }}"
                                           data-type="status"
                                           data-image-on="{{ asset('/public/assets/admin/img/feature-status-on.png') }}"
                                           data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                                           data-title-on="{{ translate('Want to Enable this') }} <strong>{{ translate('FAQ') }}</strong>"
                                           data-title-off="{{ translate('Want to Disable this') }} <strong>{{ translate('FAQ') }}</strong>"
                                           data-text-on="<p>{{ translate('If enabled, it will be shown on the React Landing page') }}</p>"
                                           data-text-off="<p>{{ translate('If disabled, it will be hidden from the React Landing page') }}</p>"
                                           class="status toggle-switch-input dynamic-checkbox"
                                           id="faq_status_{{ $faq->id }}"
                                        {{ $faq->status ? 'checked' : '' }}>
                                    <span class="toggle-switch-label mx-auto">
                                        <span class="toggle-switch-indicator"></span>
                                    </span>
                                </label>
                                <form
                                    action="{{ route('admin.business-settings.reactfaqStatus', [$faq->id, $faq->status ? 0 : 1]) }}"
                                    method="get" id="faq_status_{{ $faq->id }}_form">
                                </form>
                            </td>
                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn action-btn action-btn--edit offcanvas-trigger get_data data-info-show"
                                       data-target="#offcanvas__customBtn3"
                                       data-id="{{ $faq->id }}"
                                       data-url="{{ route('admin.business-settings.reactfaqEdit', [$faq['id']]) }}"
                                       href="javascript:" title="{{ translate('messages.Edit FAQ') }}">
                                        <i class="tio-edit"></i>
                                    </a>
                                    <a class="btn action-btn action-btn--delete form-alert-faq"
                                       href="javascript:"
                                       data-id="faq-{{ $faq->id }}"
                                       data-message="{{ translate('Want to delete this FAQ?') }}"
                                       data-message-2="{{ translate('If yes, the FAQ will be removed from this list') }}"
                                       title="{{ translate('messages.Delete faq') }}">
                                        <i class="tio-delete-outlined"></i>
                                    </a>
                                </div>
                                <form
                                    action="{{ route('admin.business-settings.reactfaqDestroy',[$faq['id']]) }}"
                                    method="post" id="faq-{{ $faq->id }}">
                                    @csrf @method('delete')
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if(count($faqs) !== 0)
            <hr>
        @endif
        <div class="page-area">
            {!! $faqs->links() !!}
        </div>
        @if(count($faqs) === 0)
            <div class="empty--data">
                <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
                <h5>
                    {{translate('No data found')}}
                </h5>
            </div>
        @endif
    </div>
</div>

<div id="faqPreview_section" class="custom-offcanvas offcanvas-750 d-flex flex-column justify-content-between">
    <form action="{{ route('taxvat.store') }}" method="post">
        <div>
            <div
                class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                <div class="py-1">
                    <h3 class="mb-0 line--limit-1">{{ translate('messages.Faq Section Preview') }}</h3>
                </div>
                <button type="button"
                        class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                        aria-label="Close">
                    &times;
                </button>
            </div>
            <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
                <section class="common-section-view bg-white border rounded-10 my-xl-2 mx-xl-2">
                    <div class="common-section-inner0">
                        <h2 class="mb-md-4 mb-3 fs-24 text-center">
                            {!! \App\CentralLogics\Helpers::highlightWords($faq_title?->value ?? 'Got Questions? We’ve Got $Answers$') !!}
                        </h2>
                        @php($customerTab = \App\CentralLogics\Helpers::faqs_by_user_type('customer'))
                        @php($sellerTab = \App\CentralLogics\Helpers::faqs_by_user_type('vendor'))
                        @php($riderTab = \App\CentralLogics\Helpers::faqs_by_user_type('deliveryman'))
                        <ul class="nav nav-tabs rounded-10 border-0 question-tabs max-w-595 mx-auto mb-20"
                            id="myTab"
                            role="tablist">
                            <li class="nav-item w-100" role="presentation">
                                <button
                                    class="nav-link text-nowrap text-xl-start text-center d-xl-flex flex-xl-nowrap flex-wrap align-items-center gap-2 active"
                                    id="home-tab" data-toggle="tab" data-target="#home" type="button" role="tab"
                                    aria-controls="home" aria-selected="true">
                                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none"
                                         xmlns="http://www.w3.org/2000/svg">
                                        <g clip-path="url(#clip0_12693_439)">
                                            <path
                                                d="M17.1126 10.6758H15.5659C15.7236 11.1074 15.8097 11.5732 15.8097 12.0588V17.9045C15.8097 18.1069 15.7745 18.3012 15.7104 18.4819H18.2674C19.2226 18.4819 19.9997 17.7048 19.9997 16.7496V13.5629C19.9998 11.9709 18.7046 10.6758 17.1126 10.6758Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                            <path
                                                d="M4.19005 12.0588C4.19005 11.5732 4.27618 11.1074 4.43384 10.6758H2.88712C1.29516 10.6758 0 11.9709 0 13.5629V16.7497C0 17.7048 0.777072 18.4819 1.73227 18.4819H4.28938C4.22528 18.3011 4.19005 18.1069 4.19005 17.9045V12.0588Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                            <path
                                                d="M11.7688 9.17188H8.23282C6.64086 9.17188 5.3457 10.467 5.3457 12.059V17.9047C5.3457 18.2236 5.60422 18.4821 5.92313 18.4821H14.0785C14.3974 18.4821 14.656 18.2236 14.656 17.9047V12.059C14.656 10.467 13.3608 9.17188 11.7688 9.17188Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                            <path
                                                d="M9.99946 1.51562C8.08493 1.51562 6.52734 3.07321 6.52734 4.98778C6.52734 6.28642 7.2441 7.4206 8.30262 8.01607C8.80469 8.29849 9.38352 8.4599 9.99946 8.4599C10.6154 8.4599 11.1942 8.29849 11.6963 8.01607C12.7549 7.4206 13.4716 6.28638 13.4716 4.98778C13.4716 3.07325 11.914 1.51562 9.99946 1.51562Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                            <path
                                                d="M3.90332 4.75391C2.47149 4.75391 1.30664 5.91875 1.30664 7.35059C1.30664 8.78243 2.47149 9.94728 3.90332 9.94728C4.26653 9.94728 4.61239 9.87204 4.92657 9.73681C5.46977 9.50294 5.91766 9.08895 6.19481 8.5704C6.38935 8.20645 6.50001 7.79126 6.50001 7.35059C6.50001 5.91879 5.33516 4.75391 3.90332 4.75391Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                            <path
                                                d="M16.0967 4.75391C14.6648 4.75391 13.5 5.91875 13.5 7.35059C13.5 7.79129 13.6107 8.20649 13.8052 8.5704C14.0823 9.08899 14.5302 9.50298 15.0734 9.73681C15.3876 9.87204 15.7335 9.94728 16.0967 9.94728C17.5285 9.94728 18.6934 8.78243 18.6934 7.35059C18.6934 5.91875 17.5285 4.75391 16.0967 4.75391Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                        </g>
                                        <defs>
                                            <clipPath id="clip0_12693_439">
                                                <rect width="20" height="20" fill="white"/>
                                            </clipPath>
                                        </defs>
                                    </svg>
                                    <span class="d-xl-inline-block d-block">I’m a Customer</span>
                                </button>
                            </li>
                            <li class="nav-item w-100" role="presentation">
                                <button
                                    class="nav-link text-nowrap text-xl-start text-center d-xl-flex flex-xl-nowrap flex-wrap align-items-center gap-2"
                                    id="profile-tab" data-toggle="tab" data-target="#profile" type="button"
                                    role="tab"
                                    aria-controls="profile" aria-selected="false">
                                    <svg width="17" height="20" viewBox="0 0 17 20" fill="none"
                                         xmlns="http://www.w3.org/2000/svg">
                                        <path
                                            d="M4.87537 8.4797C5.05757 9.66403 5.97274 11.1714 7.47592 11.7014C8.09293 11.9167 8.76792 11.9209 9.38493 11.6973C10.8633 11.1631 11.8074 9.65989 11.9938 8.4797C12.1925 8.46314 12.4534 8.18569 12.735 7.18771C13.1201 5.82531 12.7102 5.6224 12.3623 5.65553C12.4286 5.46919 12.4783 5.2787 12.5114 5.0965C13.0994 1.56421 11.3602 1.44413 11.3602 1.44413C11.3602 1.44413 11.0703 0.88923 10.3125 0.470988C9.80317 0.168694 9.09506 -0.0632022 8.16333 0.015477C7.86104 0.0279 7.57531 0.0900152 7.30614 0.176976C6.96244 0.292925 6.64772 0.462706 6.36199 0.661474C6.01415 0.880948 5.68287 1.15425 5.393 1.46483C4.93334 1.93691 4.52338 2.54563 4.34532 3.30344C4.19624 3.87076 4.22937 4.46292 4.3536 5.10064C4.38673 5.28698 4.43642 5.47333 4.50268 5.65967C4.15483 5.62654 3.74487 5.82945 4.12999 7.19185C4.41572 8.18569 4.6766 8.46314 4.87537 8.4797Z"
                                            fill="white"/>
                                        <path
                                            d="M4.87537 8.4797C5.05757 9.66403 5.97274 11.1714 7.47592 11.7014C8.09293 11.9167 8.76792 11.9209 9.38493 11.6973C10.8633 11.1631 11.8074 9.65989 11.9938 8.4797C12.1925 8.46314 12.4534 8.18569 12.735 7.18771C13.1201 5.82531 12.7102 5.6224 12.3623 5.65553C12.4286 5.46919 12.4783 5.2787 12.5114 5.0965C13.0994 1.56421 11.3602 1.44413 11.3602 1.44413C11.3602 1.44413 11.0703 0.88923 10.3125 0.470988C9.80317 0.168694 9.09506 -0.0632022 8.16333 0.015477C7.86104 0.0279 7.57531 0.0900152 7.30614 0.176976C6.96244 0.292925 6.64772 0.462706 6.36199 0.661474C6.01415 0.880948 5.68287 1.15425 5.393 1.46483C4.93334 1.93691 4.52338 2.54563 4.34532 3.30344C4.19624 3.87076 4.22937 4.46292 4.3536 5.10064C4.38673 5.28698 4.43642 5.47333 4.50268 5.65967C4.15483 5.62654 3.74487 5.82945 4.12999 7.19185C4.41572 8.18569 4.6766 8.46314 4.87537 8.4797Z"
                                            fill="#222324" fill-opacity="0.4"/>
                                        <path
                                            d="M15.2657 13.1147C13.1496 12.5764 11.4311 11.3672 11.4311 11.3672L10.0894 15.6117L9.8368 16.4109L9.83266 16.3985L9.61318 17.0776L8.90507 15.0693C10.6443 12.6426 8.55308 12.6675 8.43714 12.6716C8.32119 12.6675 6.22998 12.6426 7.9692 15.0693L7.26109 17.0776L7.04162 16.3985L7.03748 16.4109L6.78487 15.6117L5.43905 11.3672C5.43905 11.3672 3.72053 12.5764 1.60447 13.1147C0.0267462 13.5164 -0.047792 15.3384 0.0143232 16.237C0.0143232 16.237 0.105425 17.4586 0.196528 17.9969C0.196528 17.9969 3.27744 19.9971 8.43714 20.0012C13.5968 20.0012 16.6777 17.9969 16.6777 17.9969C16.7688 17.4586 16.8599 16.237 16.8599 16.237C16.9179 15.3384 16.8434 13.5164 15.2657 13.1147Z"
                                            fill="white"/>
                                        <path
                                            d="M15.2657 13.1147C13.1496 12.5764 11.4311 11.3672 11.4311 11.3672L10.0894 15.6117L9.8368 16.4109L9.83266 16.3985L9.61318 17.0776L8.90507 15.0693C10.6443 12.6426 8.55308 12.6675 8.43714 12.6716C8.32119 12.6675 6.22998 12.6426 7.9692 15.0693L7.26109 17.0776L7.04162 16.3985L7.03748 16.4109L6.78487 15.6117L5.43905 11.3672C5.43905 11.3672 3.72053 12.5764 1.60447 13.1147C0.0267462 13.5164 -0.047792 15.3384 0.0143232 16.237C0.0143232 16.237 0.105425 17.4586 0.196528 17.9969C0.196528 17.9969 3.27744 19.9971 8.43714 20.0012C13.5968 20.0012 16.6777 17.9969 16.6777 17.9969C16.7688 17.4586 16.8599 16.237 16.8599 16.237C16.9179 15.3384 16.8434 13.5164 15.2657 13.1147Z"
                                            fill="#222324" fill-opacity="0.4"/>
                                    </svg>
                                    <span class="d-xl-inline-block d-block">I’m a Seller</span>
                                </button>
                            </li>
                            <li class="nav-item w-100" role="presentation">
                                <button
                                    class="nav-link text-nowrap text-xl-start text-center d-xl-flex flex-xl-nowrap flex-wrap align-items-center gap-2"
                                    id="contact-tab" data-toggle="tab" data-target="#contact" type="button"
                                    role="tab"
                                    aria-controls="contact" aria-selected="false">
                                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none"
                                         xmlns="http://www.w3.org/2000/svg">
                                        <g clip-path="url(#clip0_17786_46463)">
                                            <path
                                                d="M4.04897 7.30627V7.7548C4.04897 8.17602 4.22072 8.5889 4.5203 8.8879C4.76121 9.12809 4.9767 9.34362 5.18968 9.55685V11.0147L4.26273 11.4968L5.34973 13.8115C5.46232 14.0513 5.75939 14.1385 5.98371 13.9976L7.53285 13.0249L5.63085 11.1229V9.99876L6.00267 10.3713C6.30124 10.6704 6.71398 10.8419 7.1349 10.8419H7.92577C8.3467 10.8419 8.75944 10.6704 9.05801 10.3714L9.43384 9.99479V11.1239L7.53285 13.0249L9.08207 13.9976C9.30639 14.1385 9.60338 14.0513 9.71597 13.8115L10.803 11.4968L9.87502 11.0142V9.55287C10.0867 9.34089 10.3009 9.12662 10.5404 8.88775C10.8399 8.5889 11.0117 8.17601 11.0117 7.7548V7.30989C11.4479 7.2156 11.7766 6.8266 11.7766 6.3579C11.7766 5.90145 11.4573 5.51945 11.0312 5.41779C11.048 5.3601 11.0574 5.29971 11.0574 5.23774V4.93679C8.70609 4.23461 6.35469 4.23461 4.0033 4.93679V5.23774C4.0033 5.301 4.01256 5.36277 4.03001 5.42155C3.60542 5.52647 3.29102 5.90511 3.29102 6.3579C3.29102 6.82269 3.61447 7.20827 4.04897 7.30627ZM4.49014 5.87592L4.99404 6.10486C5.2538 6.22287 5.54436 6.24086 5.8225 6.17708C6.96106 5.9159 8.09962 5.9159 9.23825 6.17708C9.51635 6.24086 9.80688 6.22287 10.0667 6.10486L10.5705 5.87594V7.7548C10.5705 8.05969 10.446 8.35883 10.2287 8.5754C9.81756 8.98562 9.42177 9.38241 8.7458 10.0596C8.52938 10.2763 8.23052 10.4007 7.92577 10.4007H7.1349C6.83016 10.4007 6.5313 10.2763 6.31488 10.0596C5.78989 9.53355 5.36484 9.10717 4.83194 8.57554C4.61465 8.35883 4.49014 8.05969 4.49014 7.7548V5.87592Z"
                                                fill="white"/>
                                            <path
                                                d="M4.04897 7.30627V7.7548C4.04897 8.17602 4.22072 8.5889 4.5203 8.8879C4.76121 9.12809 4.9767 9.34362 5.18968 9.55685V11.0147L4.26273 11.4968L5.34973 13.8115C5.46232 14.0513 5.75939 14.1385 5.98371 13.9976L7.53285 13.0249L5.63085 11.1229V9.99876L6.00267 10.3713C6.30124 10.6704 6.71398 10.8419 7.1349 10.8419H7.92577C8.3467 10.8419 8.75944 10.6704 9.05801 10.3714L9.43384 9.99479V11.1239L7.53285 13.0249L9.08207 13.9976C9.30639 14.1385 9.60338 14.0513 9.71597 13.8115L10.803 11.4968L9.87502 11.0142V9.55287C10.0867 9.34089 10.3009 9.12662 10.5404 8.88775C10.8399 8.5889 11.0117 8.17601 11.0117 7.7548V7.30989C11.4479 7.2156 11.7766 6.8266 11.7766 6.3579C11.7766 5.90145 11.4573 5.51945 11.0312 5.41779C11.048 5.3601 11.0574 5.29971 11.0574 5.23774V4.93679C8.70609 4.23461 6.35469 4.23461 4.0033 4.93679V5.23774C4.0033 5.301 4.01256 5.36277 4.03001 5.42155C3.60542 5.52647 3.29102 5.90511 3.29102 6.3579C3.29102 6.82269 3.61447 7.20827 4.04897 7.30627ZM4.49014 5.87592L4.99404 6.10486C5.2538 6.22287 5.54436 6.24086 5.8225 6.17708C6.96106 5.9159 8.09962 5.9159 9.23825 6.17708C9.51635 6.24086 9.80688 6.22287 10.0667 6.10486L10.5705 5.87594V7.7548C10.5705 8.05969 10.446 8.35883 10.2287 8.5754C9.81756 8.98562 9.42177 9.38241 8.7458 10.0596C8.52938 10.2763 8.23052 10.4007 7.92577 10.4007H7.1349C6.83016 10.4007 6.5313 10.2763 6.31488 10.0596C5.78989 9.53355 5.36484 9.10717 4.83194 8.57554C4.61465 8.35883 4.49014 8.05969 4.49014 7.7548V5.87592Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                            <path
                                                d="M12.3428 11.9596L11.2634 11.5537L10.1163 13.9949C9.89204 14.4754 9.29039 14.6503 8.84865 14.3684L7.53396 13.542L6.21922 14.3684C5.76375 14.6531 5.17275 14.4688 4.95159 13.9949L3.80453 11.5508L2.16337 12.1684C1.21628 12.5243 0.589844 13.4302 0.589844 14.442V18.2155C0.589844 18.7537 1.02513 19.189 1.56045 19.189H3.14571V16.4567C3.14571 16.3361 3.24574 16.2361 3.3663 16.2361C3.48984 16.2361 3.58689 16.3361 3.58689 16.4567V19.189H11.4781V19.1596C11.3134 18.9508 11.2192 18.6919 11.2192 18.4067V13.1743C11.2192 12.5331 11.7163 12.0067 12.3428 11.9596Z"
                                                fill="white"/>
                                            <path
                                                d="M12.3428 11.9596L11.2634 11.5537L10.1163 13.9949C9.89204 14.4754 9.29039 14.6503 8.84865 14.3684L7.53396 13.542L6.21922 14.3684C5.76375 14.6531 5.17275 14.4688 4.95159 13.9949L3.80453 11.5508L2.16337 12.1684C1.21628 12.5243 0.589844 13.4302 0.589844 14.442V18.2155C0.589844 18.7537 1.02513 19.189 1.56045 19.189H3.14571V16.4567C3.14571 16.3361 3.24574 16.2361 3.3663 16.2361C3.48984 16.2361 3.58689 16.3361 3.58689 16.4567V19.189H11.4781V19.1596C11.3134 18.9508 11.2192 18.6919 11.2192 18.4067V13.1743C11.2192 12.5331 11.7163 12.0067 12.3428 11.9596Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                            <path
                                                d="M5.67745 3.74357C5.67745 2.52886 5.98037 1.4818 6.448 0.890625C5.04506 1.21122 4.00391 2.46415 4.00391 3.96416V4.47592C4.55979 4.31416 5.11859 4.19062 5.67745 4.10827V3.74357Z"
                                                fill="white"/>
                                            <path
                                                d="M5.67745 3.74357C5.67745 2.52886 5.98037 1.4818 6.448 0.890625C5.04506 1.21122 4.00391 2.46415 4.00391 3.96416V4.47592C4.55979 4.31416 5.11859 4.19062 5.67745 4.10827V3.74357Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                            <path
                                                d="M6.11938 4.04978C6.58993 3.99389 7.06055 3.96743 7.53113 3.96743C7.99877 3.96743 8.47233 3.99389 8.94287 4.04978V3.7439C8.94287 2.01449 8.28994 0.808594 7.7017 0.808594H7.35761C6.77232 0.808594 6.11939 2.01449 6.11939 3.7439L6.11938 4.04978Z"
                                                fill="white"/>
                                            <path
                                                d="M6.11938 4.04978C6.58993 3.99389 7.06055 3.96743 7.53113 3.96743C7.99877 3.96743 8.47233 3.99389 8.94287 4.04978V3.7439C8.94287 2.01449 8.28994 0.808594 7.7017 0.808594H7.35761C6.77232 0.808594 6.11939 2.01449 6.11939 3.7439L6.11938 4.04978Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                            <path
                                                d="M9.38383 4.10827C9.9427 4.19062 10.5015 4.31416 11.0574 4.47592V3.96416C11.0574 2.46415 10.0162 1.21122 8.61328 0.890625C9.08092 1.4818 9.38383 2.52886 9.38383 3.74357L9.38383 4.10827Z"
                                                fill="white"/>
                                            <path
                                                d="M9.38383 4.10827C9.9427 4.19062 10.5015 4.31416 11.0574 4.47592V3.96416C11.0574 2.46415 10.0162 1.21122 8.61328 0.890625C9.08092 1.4818 9.38383 2.52886 9.38383 3.74357L9.38383 4.10827Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                            <path d="M14.834 12.3945H16.2387V14.276H14.834V12.3945Z" fill="white"/>
                                            <path d="M14.834 12.3945H16.2387V14.276H14.834V12.3945Z" fill="#222324"
                                                  fill-opacity="0.4"/>
                                            <path
                                                d="M18.6288 12.3945H16.678V14.4967C16.678 14.6185 16.5792 14.7173 16.4574 14.7173H14.6116C14.4898 14.7173 14.391 14.6185 14.391 14.4967V12.3945H12.4401C12.0083 12.3945 11.6582 12.7446 11.6582 13.1764V18.4073C11.6582 18.8391 12.0083 19.1892 12.4401 19.1892H18.6288C19.0606 19.1892 19.4107 18.8391 19.4107 18.4073V13.1764C19.4107 12.7446 19.0606 12.3945 18.6288 12.3945ZM17.2265 17.5796H13.6421C13.5203 17.5796 13.4215 17.4808 13.4215 17.359C13.4215 17.2372 13.5203 17.1384 13.6421 17.1384H17.2265C17.3483 17.1384 17.4471 17.2372 17.4471 17.359C17.4471 17.4808 17.3483 17.5796 17.2265 17.5796ZM17.2265 16.3512H13.6421C13.5203 16.3512 13.4215 16.2523 13.4215 16.1306C13.4215 16.0088 13.5203 15.91 13.6421 15.91H17.2265C17.3483 15.91 17.4471 16.0088 17.4471 16.1306C17.4471 16.2523 17.3483 16.3512 17.2265 16.3512Z"
                                                fill="white"/>
                                            <path
                                                d="M18.6288 12.3945H16.678V14.4967C16.678 14.6185 16.5792 14.7173 16.4574 14.7173H14.6116C14.4898 14.7173 14.391 14.6185 14.391 14.4967V12.3945H12.4401C12.0083 12.3945 11.6582 12.7446 11.6582 13.1764V18.4073C11.6582 18.8391 12.0083 19.1892 12.4401 19.1892H18.6288C19.0606 19.1892 19.4107 18.8391 19.4107 18.4073V13.1764C19.4107 12.7446 19.0606 12.3945 18.6288 12.3945ZM17.2265 17.5796H13.6421C13.5203 17.5796 13.4215 17.4808 13.4215 17.359C13.4215 17.2372 13.5203 17.1384 13.6421 17.1384H17.2265C17.3483 17.1384 17.4471 17.2372 17.4471 17.359C17.4471 17.4808 17.3483 17.5796 17.2265 17.5796ZM17.2265 16.3512H13.6421C13.5203 16.3512 13.4215 16.2523 13.4215 16.1306C13.4215 16.0088 13.5203 15.91 13.6421 15.91H17.2265C17.3483 15.91 17.4471 16.0088 17.4471 16.1306C17.4471 16.2523 17.3483 16.3512 17.2265 16.3512Z"
                                                fill="#222324" fill-opacity="0.4"/>
                                        </g>
                                        <defs>
                                            <clipPath id="clip0_17786_46463">
                                                <rect width="20" height="20" fill="white"/>
                                            </clipPath>
                                        </defs>
                                    </svg>
                                    <span class="d-xl-inline-block d-block">I’m a Rider</span>
                                </button>
                            </li>
                        </ul>
                        <div class="tab-content" id="myTabContent">
                            <div class="tab-pane fade show active" id="home" role="tabpanel"
                                 aria-labelledby="home-tab">
                                <div class="accordion d-flex flex-column gap-3 question-accordion"
                                     id="faqAccordion">
                                    @if(!empty($customerTab))
                                        @foreach($customerTab as $key => $customerFaq)
                                                <?php
                                                $headingId = 'customerHeading' . $key;
                                                $collapseId = 'customerCollapse' . $key;
                                                $isActive = $key == 0;
                                                ?>

                                            <div class="card {{ $key == 4 ? 'disabled' : '' }}">
                                                <div class="card-header-cus" id="{{ $headingId }}">
                                                    <button class="btn btn-link text-wrap text-title {{ $isActive ? '' : 'collapsed' }}"
                                                            type="button"
                                                            data-toggle="collapse"
                                                            data-target="#{{ $collapseId }}"
                                                            aria-expanded="{{ $isActive ? 'true' : 'false' }}"
                                                            aria-controls="{{ $collapseId }}">
                                                        {{ $customerFaq->question }}
                                                    </button>
                                                </div>

                                                <div id="{{ $collapseId }}"
                                                     class="collapse {{ $isActive ? 'show' : '' }}"
                                                     aria-labelledby="{{ $headingId }}"
                                                     data-parent="#faqAccordion">
                                                    <div class="card-body max-w-700 pt-0">
                                                        {{ $customerFaq->answer }}
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    @else
                                        <div class="card">
                                            <div class="card-header-cus" id="customerHeadingOne01">
                                                <button class="btn btn-link text-wrap text-title" type="button"
                                                        data-toggle="collapse" data-target="#customerCollapseOne01"
                                                        aria-expanded="true"
                                                        aria-controls="customerCollapseOne01">
                                                    How do I place an order on 6amMart from start to finish?
                                                </button>
                                            </div>

                                            <div id="customerCollapseOne01" class="collapse show" aria-labelledby="customerHeadingOne01"
                                                 data-parent="#faqAccordion">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search for the products you need, and add them to your cart. At checkout, enter your delivery address and payment details, then confirm your order to complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card">
                                            <div class="card-header-cus" id="customerHeadingTwo02">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#customerCollapseTwo02"
                                                        aria-expanded="false" aria-controls="customerCollapseTwo02">
                                                    What payment methods can I use, and are they secure?
                                                </button>
                                            </div>
                                            <div id="customerCollapseTwo02" class="collapse" aria-labelledby="customerHeadingTwo02"
                                                 data-parent="#faqAccordion">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card">
                                            <div class="card-header-cus" id="customerHeadingThree03">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#customerCollapseThree03"
                                                        aria-expanded="false" aria-controls="customerCollapseThree03">
                                                    Can I schedule my delivery for a specific date and time?
                                                </button>
                                            </div>
                                            <div id="customerCollapseThree03" class="collapse" aria-labelledby="customerHeadingThree03"
                                                 data-parent="#faqAccordion">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card">
                                            <div class="card-header-cus" id="customerHeadingFour04">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#customerCollapseFour04"
                                                        aria-expanded="false" aria-controls="customerCollapseFour04">
                                                    How can I track my order after placing it?
                                                </button>
                                            </div>
                                            <div id="customerCollapseFour04" class="collapse" aria-labelledby="customerHeadingFour04"
                                                 data-parent="#faqAccordion">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card disabled">
                                            <div class="card-header-cus" id="customerHeadingFive05">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#customerCollapseFive05"
                                                        aria-expanded="false" aria-controls="customerCollapseFive05">
                                                    What is the return and refund policy for my orders?
                                                </button>
                                            </div>
                                            <div id="customerCollapseFive05" class="collapse" aria-labelledby="customerHeadingFive05"
                                                 data-parent="#faqAccordion">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                    <div class="bg--secondary rounded-10 py-xl-4 py-3 px-xl-4 px-3">
                                        <div
                                            class="d-flex align-items-center gap-3 flex-wrap justify-content-xl-between justify-content-center text-xl-start text-center flex-xl-nowrap">
                                            <div
                                                class="d-xl-flex gap-xxl-20 align-items-center flex-xl-nowrap flex-wrap">
                                                <div
                                                    class="w-50px bg-white h-50px min-h-50 rounded-circle d-center mx-auto mb-xl-0 mb-2">
                                                    <img
                                                        src="{{ asset('/public/assets/admin/img/icons/faq-question.png') }}"
                                                        alt="" class="object-contain">
                                                </div>
                                                <div>
                                                    <h2 class="mb-lg-1 mb-1 fs-20 text-title">
                                                        Still have questions?
                                                    </h2>
                                                    <p class="fs-14 m-0 color-8a8a8a">
                                                        We’re just a click away if you have more questions.
                                                    </p>
                                                </div>
                                            </div>
                                            <a href="#0"
                                               class="btn btn-primary base-border-cmn base-bg-cmn rounded-10 fs-12 px-4 fw-medium">
                                                <i class="tio-email"></i> <span class="text-white py-1 d-block">Contact Us</span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="tab-pane fade" id="profile" role="tabpanel" aria-labelledby="profile-tab">
                                <div class="accordion d-flex flex-column gap-3 question-accordion"
                                     id="faqAccordion2">
                                    @if(!empty($sellerTab))
                                        @foreach($sellerTab as $key => $sellerFaq)
                                                <?php
                                                $headingId = 'sellerHeading' . $key;
                                                $collapseId = 'sellerCollapse' . $key;
                                                $isActive = $key == 0;
                                                ?>

                                            <div class="card {{ $key == 4 ? 'disabled' : '' }}">
                                                <div class="card-header-cus" id="{{ $headingId }}">
                                                    <button class="btn btn-link text-wrap text-title {{ $isActive ? '' : 'collapsed' }}"
                                                            type="button"
                                                            data-toggle="collapse"
                                                            data-target="#{{ $collapseId }}"
                                                            aria-expanded="{{ $isActive ? 'true' : 'false' }}"
                                                            aria-controls="{{ $collapseId }}">
                                                        {{ $sellerFaq->question }}
                                                    </button>
                                                </div>

                                                <div id="{{ $collapseId }}"
                                                     class="collapse {{ $isActive ? 'show' : '' }}"
                                                     aria-labelledby="{{ $headingId }}"
                                                     data-parent="#faqAccordion2">
                                                    <div class="card-body max-w-700 pt-0">
                                                        {{ $sellerFaq->answer }}
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    @else
                                        <div class="card">
                                            <div class="card-header-cus" id="sellerHeadingOne01">
                                                <button class="btn btn-link text-wrap text-title" type="button"
                                                        data-toggle="collapse" data-target="#sellerCollapseOne01"
                                                        aria-expanded="true"
                                                        aria-controls="sellerCollapseOne01">
                                                    How do I place an order on 6amMart from start to finish?
                                                </button>
                                            </div>

                                            <div id="sellerCollapseOne01" class="collapse show" aria-labelledby="sellerHeadingOne01"
                                                 data-parent="#faqAccordion2">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search for the products you need, and add them to your cart. At checkout, enter your delivery address and payment details, then confirm your order to complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card">
                                            <div class="card-header-cus" id="sellerHeadingTwo02">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#sellerCollapseTwo02"
                                                        aria-expanded="false" aria-controls="sellerCollapseTwo02">
                                                    What payment methods can I use, and are they secure?
                                                </button>
                                            </div>
                                            <div id="sellerCollapseTwo02" class="collapse" aria-labelledby="sellerHeadingTwo02"
                                                 data-parent="#faqAccordion2">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card">
                                            <div class="card-header-cus" id="sellerHeadingThree03">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#sellerCollapseThree03"
                                                        aria-expanded="false" aria-controls="sellerCollapseThree03">
                                                    Can I schedule my delivery for a specific date and time?
                                                </button>
                                            </div>
                                            <div id="sellerCollapseThree03" class="collapse" aria-labelledby="sellerHeadingThree03"
                                                 data-parent="#faqAccordion2">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card">
                                            <div class="card-header-cus" id="sellerHeadingFour04">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#sellerCollapseFour04"
                                                        aria-expanded="false" aria-controls="sellerCollapseFour04">
                                                    How can I track my order after placing it?
                                                </button>
                                            </div>
                                            <div id="sellerCollapseFour04" class="collapse" aria-labelledby="sellerHeadingFour04"
                                                 data-parent="#faqAccordion2">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card disabled">
                                            <div class="card-header-cus" id="sellerHeadingFive05">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#sellerCollapseFive05"
                                                        aria-expanded="false" aria-controls="sellerCollapseFive05">
                                                    What is the return and refund policy for my orders?
                                                </button>
                                            </div>
                                            <div id="sellerCollapseFive05" class="collapse" aria-labelledby="sellerHeadingFive05"
                                                 data-parent="#faqAccordion2">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                    <div class="bg--secondary rounded-10 py-xl-4 py-3 px-xl-4 px-3">
                                        <div
                                            class="d-flex align-items-center gap-3 flex-wrap justify-content-xl-between justify-content-center text-xl-start text-center flex-xl-nowrap">
                                            <div
                                                class="d-xl-flex gap-xxl-20 align-items-center flex-xl-nowrap flex-wrap">
                                                <div
                                                    class="w-50px bg-white h-50px min-h-50 rounded-circle d-center mx-auto mb-xl-0 mb-2">
                                                    <img
                                                        src="{{ asset('/public/assets/admin/img/icons/faq-question.png') }}"
                                                        alt="" class="object-contain">
                                                </div>
                                                <div>
                                                    <h2 class="mb-lg-1 mb-1 fs-20 text-title">
                                                        Still have questions?
                                                    </h2>
                                                    <p class="fs-14 m-0 color-8a8a8a">
                                                        We’re just a click away if you have more questions.
                                                    </p>
                                                </div>
                                            </div>
                                            <a href="#0"
                                               class="btn btn-primary base-border-cmn base-bg-cmn rounded-10 fs-12 px-4 fw-medium">
                                                <i class="tio-email"></i> <span class="text-white py-1 d-block">Contact Us</span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="tab-pane fade" id="contact" role="tabpanel" aria-labelledby="contact-tab">
                                <div class="accordion d-flex flex-column gap-3 question-accordion"
                                     id="faqAccordion3">
                                    @if(!empty($riderTab))
                                        @foreach($riderTab as $key => $riderFaq)
                                                <?php
                                                $headingId = 'riderHeading' . $key;
                                                $collapseId = 'riderCollapse' . $key;
                                                $isActive = $key == 0;
                                                ?>

                                            <div class="card {{ $key == 4 ? 'disabled' : '' }}">
                                                <div class="card-header-cus" id="{{ $headingId }}">
                                                    <button class="btn btn-link text-wrap text-title {{ $isActive ? '' : 'collapsed' }}"
                                                            type="button"
                                                            data-toggle="collapse"
                                                            data-target="#{{ $collapseId }}"
                                                            aria-expanded="{{ $isActive ? 'true' : 'false' }}"
                                                            aria-controls="{{ $collapseId }}">
                                                        {{ $riderFaq->question }}
                                                    </button>
                                                </div>

                                                <div id="{{ $collapseId }}"
                                                     class="collapse {{ $isActive ? 'show' : '' }}"
                                                     aria-labelledby="{{ $headingId }}"
                                                     data-parent="#faqAccordion3">
                                                    <div class="card-body max-w-700 pt-0">
                                                        {{ $riderFaq->answer }}
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    @else
                                        <div class="card">
                                            <div class="card-header-cus" id="riderHeadingOne01">
                                                <button class="btn btn-link text-wrap text-title" type="button"
                                                        data-toggle="collapse" data-target="#riderCollapseOne01"
                                                        aria-expanded="true"
                                                        aria-controls="riderCollapseOne01">
                                                    How do I place an order on 6amMart from start to finish?
                                                </button>
                                            </div>

                                            <div id="riderCollapseOne01" class="collapse show" aria-labelledby="riderHeadingOne01"
                                                 data-parent="#faqAccordion3">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search for the products you need, and add them to your cart. At checkout, enter your delivery address and payment details, then confirm your order to complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card">
                                            <div class="card-header-cus" id="riderHeadingTwo02">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#riderCollapseTwo02"
                                                        aria-expanded="false" aria-controls="riderCollapseTwo02">
                                                    What payment methods can I use, and are they secure?
                                                </button>
                                            </div>
                                            <div id="riderCollapseTwo02" class="collapse" aria-labelledby="riderHeadingTwo02"
                                                 data-parent="#faqAccordion3">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card">
                                            <div class="card-header-cus" id="riderHeadingThree03">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#riderCollapseThree03"
                                                        aria-expanded="false" aria-controls="riderCollapseThree03">
                                                    Can I schedule my delivery for a specific date and time?
                                                </button>
                                            </div>
                                            <div id="riderCollapseThree03" class="collapse" aria-labelledby="riderHeadingThree03"
                                                 data-parent="#faqAccordion3">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card">
                                            <div class="card-header-cus" id="riderHeadingFour04">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#riderCollapseFour04"
                                                        aria-expanded="false" aria-controls="riderCollapseFour04">
                                                    How can I track my order after placing it?
                                                </button>
                                            </div>
                                            <div id="riderCollapseFour04" class="collapse" aria-labelledby="riderHeadingFour04"
                                                 data-parent="#faqAccordion3">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card disabled">
                                            <div class="card-header-cus" id="riderHeadingFive05">
                                                <button class="btn btn-link text-wrap text-title collapsed"
                                                        type="button"
                                                        data-toggle="collapse" data-target="#riderCollapseFive05"
                                                        aria-expanded="false" aria-controls="riderCollapseFive05">
                                                    What is the return and refund policy for my orders?
                                                </button>
                                            </div>
                                            <div id="riderCollapseFive05" class="collapse" aria-labelledby="riderHeadingFive05"
                                                 data-parent="#faqAccordion3">
                                                <div class="card-body max-w-700 pt-0">
                                                    To place an order, open the 6amMart app or website, browse or search
                                                    for
                                                    the products you need, and add them to your cart. At checkout, enter
                                                    your delivery address and payment details, then confirm your order
                                                    to
                                                    complete the process.
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                    <div class="bg--secondary rounded-10 py-xl-4 py-3 px-xl-4 px-3">
                                        <div
                                            class="d-flex align-items-center gap-3 flex-wrap justify-content-xl-between justify-content-center text-xl-start text-center flex-xl-nowrap">
                                            <div
                                                class="d-xl-flex gap-xxl-20 align-items-center flex-xl-nowrap flex-wrap">
                                                <div
                                                    class="w-50px bg-white h-50px min-h-50 rounded-circle d-center mx-auto mb-xl-0 mb-2">
                                                    <img
                                                        src="{{ asset('/public/assets/admin/img/icons/faq-question.png') }}"
                                                        alt="" class="object-contain">
                                                </div>
                                                <div>
                                                    <h2 class="mb-lg-1 mb-1 fs-20 text-title">
                                                        Still have questions?
                                                    </h2>
                                                    <p class="fs-14 m-0 color-8a8a8a">
                                                        We’re just a click away if you have more questions.
                                                    </p>
                                                </div>
                                            </div>
                                            <a href="#0"
                                               class="btn btn-primary base-border-cmn base-bg-cmn rounded-10 fs-12 px-4 fw-medium">
                                                <i class="tio-email"></i> <span class="text-white py-1 d-block">Contact Us</span>
                                            </a>
                                        </div>
                                    </div>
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
<div id="offcanvas__customBtn3" class="custom-offcanvas d-flex flex-column justify-content-between">
    <div id="data-view" class="h-100">
    </div>
</div>
@include('admin-views.business-settings.landing-page-settings.partial.how-it-work-react')
@endsection

@push('script_2')
    <script>
        $(document).on('click', '.form-alert-faq', function () {
            Swal.fire({
                title: $(this).data('message'),
                text: $(this).data('message-2'),
                type: 'warning',
                showCancelButton: true,
                cancelButtonColor: 'default',
                confirmButtonColor: '#FC6A57',
                cancelButtonText: '{{ translate('messages.No') }}',
                confirmButtonText: '{{ translate('messages.Yes') }}',
                reverseButtons: true
            }).then((result) => {
                if (result.value) {
                    $('#' + $(this).data('id')).submit()
                }
            })
        });

        $(document).on('click', '.data-info-show', function() {
            let id = $(this).data('id');
            let url = $(this).data('url');
            fetch_data(id, url)
        })

        function fetch_data(id, url) {
            $.ajax({
                url: url,
                type: "get",
                beforeSend: function() {
                    $('#data-view').html('<div class="d-flex justify-content-center py-5"><span class="spinner-border text--primary" role="status"></span></div>');
                },
                success: function(data) {
                    $('#data-view').html(data.view);
                    initSelect2Dropdowns();
                    initTextMaxLimit();
                    checkPreExistingImages();
                },
                error: function () {
                    $('#data-view').empty();
                    $('.custom-offcanvas').removeClass('open');
                    $('#offcanvasOverlay').removeClass('show');
                    $('body').removeClass('modal-open');
                    $('#content-disable').removeClass('disabled');
                }
            })
        }

        function initSelect2Dropdowns() {
            $('.offcanvas-close, #offcanvasOverlay').on('click', function() {
                $('.custom-offcanvas').removeClass('open');
                $('#offcanvasOverlay').removeClass('show');
                $('body').removeClass('modal-open');
            });
        }
    </script>
@endpush
