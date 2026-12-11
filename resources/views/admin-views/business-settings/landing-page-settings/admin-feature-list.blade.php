@extends('layouts.admin.app')

@section('title', translate('Admin landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title"> <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/outline/landing.svg') }}" alt=""></span> <span>{{ translate('messages.Admin landing pages') }}</span> </h1>
            </div>
            <div class="page-header-actions">
                <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
            </div>
        </div>
        <div class="js-nav-scroller hs-nav-scroller-horizontal mb-3">
            @include('admin-views.business-settings.landing-page-settings.top-menu-links.admin-landing-page-links')
        </div>
        @php($feature_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key', 'feature_title')->first())
        @php($feature_short_description = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type','admin_landing_page')->where('key', 'feature_short_description')->first())
        @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)

        @if ($language)
            <ul class="nav nav-tabs mb-4 border-0">
                <li class="nav-item">
                    <a class="nav-link lang_link active" href="#"
                        id="default-link">{{ translate('Default') }}</a>
                </li>
                @foreach (json_decode($language) as $lang)
                    <li class="nav-item">
                        <a class="nav-link lang_link" href="#"
                            id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
        <form action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'feature-title') }}"
            method="POST" enctype="multipart/form-data">
            @csrf
            <div class="tps-card mb-3">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-text"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Feature Title & Short Description') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('The heading and short intro shown above the feature cards.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    @if ($language)
                        <div class="row g-3 lang_form default-form">
                            <div class="col-sm-6">
                                <label for="feature_title" class="tps-field__label">{{ translate('Title') }}
                                    ({{ translate('Default') }})<span class="form-label-secondary"
                                        data-toggle="tooltip" data-placement="right"
                                        data-original-title="{{ translate('Character limit') }}: 80">
                                        <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                            alt="">
                                    </span>
                                    <span class="tps-req">*</span></label>
                                <input id="feature_title" type="text" maxlength="80" name="feature_title[]"
                                    value="{{ $feature_title?->getRawOriginal('value') }}" class="form-control"
                                    placeholder="{{ translate('Ex') . ' : ' . translate('Remarkable Features that You Can Count') }}" required>
                            </div>
                            <div class="col-sm-6">
                                <label for="feature_short_description" class="tps-field__label">{{ translate('Short description') }}
                                    ({{ translate('Default') }})<span class="form-label-secondary"
                                        data-toggle="tooltip" data-placement="right"
                                        data-original-title="{{ translate('Character limit') }}: 240">
                                        <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                            alt="">
                                    </span>
                                    <span class="tps-req">*</span></label>
                                <input id="feature_short_description" type="text" maxlength="240" name="feature_short_description[]"
                                    value="{{ $feature_short_description?->getRawOriginal('value') }}" class="form-control"
                                    placeholder="{{ translate('Ex') . ' : ' . translate('Jam-packed with outstanding features…') }}" required>
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="default">
                        @foreach (json_decode($language) as $lang)
                            <?php
                            if (isset($feature_title->translations) && count($feature_title->translations)) {
                                $feature_title_translate = [];
                                foreach ($feature_title->translations as $t) {
                                    if ($t->locale == $lang && $t->key == 'feature_title') {
                                        $feature_title_translate[$lang]['value'] = $t->value;
                                    }
                                }
                            }
                            if (isset($feature_short_description->translations) && count($feature_short_description->translations)) {
                                $feature_short_description_translate = [];
                                foreach ($feature_short_description->translations as $t) {
                                    if ($t->locale == $lang && $t->key == 'feature_short_description') {
                                        $feature_short_description_translate[$lang]['value'] = $t->value;
                                    }
                                }
                            }
                            ?>
                            <div class="row g-3 d-none lang_form" id="{{ $lang }}-form">
                                <div class="col-sm-6">
                                    <label for="feature_title{{ $lang }}" class="tps-field__label">{{ translate('Title') }}
                                        ({{ strtoupper($lang) }})<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 80">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                    <input id="feature_title{{ $lang }}" type="text"  maxlength="80" name="feature_title[]"
                                        value="{{ $feature_title_translate[$lang]['value'] ?? '' }}"
                                        class="form-control"
                                        placeholder="{{ translate('Ex') . ' : ' . translate('Remarkable Features that You Can Count') }}">
                                </div>
                                <div class="col-sm-6">
                                    <label for="feature_short_description{{ $lang }}" class="tps-field__label">{{ translate('Short description') }}
                                        ({{ strtoupper($lang) }})<span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Character limit') }}: 240">
                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                    </span></label>
                                    <input type="text" id="feature_short_description{{ $lang }}" maxlength="240" name="feature_short_description[]"
                                        value="{{ $feature_short_description_translate[$lang]['value'] ?? '' }}"
                                        class="form-control"
                                        placeholder="{{ translate('Ex') . ' : ' . translate('Jam-packed with outstanding features…') }}">
                                </div>
                            </div>
                            <input type="hidden" name="lang[]" value="{{ $lang }}">
                        @endforeach
                    @else
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label for="feature_title" class="tps-field__label">{{ translate('Title') }}<span
                                        class="form-label-secondary" data-toggle="tooltip" data-placement="right"
                                        data-original-title="{{ translate('Character limit') }}: 80">
                                        <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                            alt="">
                                    </span></label>
                                <input id="feature_title" type="text" maxlength="80" name="feature_title[]" class="form-control"
                                    placeholder="{{ translate('Ex') . ' : ' . translate('Remarkable Features that You Can Count') }}">
                            </div>
                            <div class="col-sm-6">
                                <label for="feature_short_description" class="tps-field__label">{{ translate('Short description') }}<span
                                        class="form-label-secondary" data-toggle="tooltip" data-placement="right"
                                        data-original-title="{{ translate('Character limit') }}: 240">
                                        <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                            alt="">
                                    </span></label>
                                <input id="feature_short_description" type="text" maxlength="240" name="feature_short_description[]"
                                    class="form-control"
                                    placeholder="{{ translate('Ex') . ' : ' . translate('Jam-packed with outstanding features…') }}">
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
        <form action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'feature-list') }}"
            method="POST" enctype="multipart/form-data">
            @csrf
            <div class="tps-card mb-3">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-add-circle-outlined"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Add feature') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('Each feature card shows a title, a sub title and an image.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <div class="row g-4">
                        @if ($language)
                            <div class="col-md-6 lang_form default-form">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label for="title" class="tps-field__label">{{ translate('Title') }}
                                            ({{ translate('Default') }})<span
                                                class="form-label-secondary" data-toggle="tooltip"
                                                data-placement="right"
                                                data-original-title="{{ translate('Character limit') }}: 20">
                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                    alt="">
                                            </span>
                                            <span class="tps-req">*</span></label>
                                        <input id="title" type="text" maxlength="20" name="title[]" class="form-control"
                                            placeholder="{{ translate('Ex') . ' : ' . translate('Shopping') }}" required>
                                    </div>
                                    <div class="col-12">
                                        <label for="sub_title" class="tps-field__label">{{ translate('Sub Title') }}
                                            ({{ translate('Default') }})<span
                                                class="form-label-secondary" data-toggle="tooltip"
                                                data-placement="right"
                                                data-original-title="{{ translate('Character limit') }}: 80">
                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                    alt="">
                                            </span>
                                            <span class="tps-req">*</span></label>
                                        <input id="sub_title" type="text" maxlength="80" name="sub_title[]"
                                            class="form-control"
                                            placeholder="{{ translate('Ex') . ' : ' . translate('Best shopping experience') }}" required>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" name="lang[]" value="default">
                            @foreach (json_decode($language) as $lang)
                                <div class="col-md-6 d-none lang_form" id="{{ $lang }}-form1">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label for="title{{ $lang }}" class="tps-field__label">{{ translate('Title') }}
                                                ({{ strtoupper($lang) }})<span
                                                class="form-label-secondary" data-toggle="tooltip"
                                                data-placement="right"
                                                data-original-title="{{ translate('Character limit') }}: 20">
                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                    alt="">
                                            </span></label>
                                            <input id="title{{ $lang }}" type="text" maxlength="20" name="title[]" class="form-control"
                                                placeholder="{{ translate('Ex') . ' : ' . translate('Shopping') }}">
                                        </div>
                                        <div class="col-12">
                                            <label for="sub_title{{ $lang }}" class="tps-field__label">{{ translate('Sub Title') }}
                                                ({{ strtoupper($lang) }})<span
                                                class="form-label-secondary" data-toggle="tooltip"
                                                data-placement="right"
                                                data-original-title="{{ translate('Character limit') }}: 80">
                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                    alt="">
                                            </span></label>
                                            <input id="sub_title{{ $lang }}" type="text" maxlength="80" name="sub_title[]" class="form-control"
                                                placeholder="{{ translate('Ex') . ' : ' . translate('Best shopping experience') }}">
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" name="lang[]" value="{{ $lang }}">
                            @endforeach
                        @else
                            <div class="col-md-6">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label for="title" class="tps-field__label">{{ translate('Title') }}<span
                                                class="form-label-secondary" data-toggle="tooltip"
                                                data-placement="right"
                                                data-original-title="{{ translate('Character limit') }}: 50">
                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                    alt="">
                                            </span></label>
                                        <input id="title" type="text" maxlength="50" name="title[]" class="form-control"
                                            placeholder="{{ translate('Ex') . ' : ' . translate('Shopping') }}">
                                    </div>
                                    <div class="col-12">
                                        <label for="sub_title" class="tps-field__label">{{ translate('Sub Title') }}<span
                                                class="form-label-secondary" data-toggle="tooltip"
                                                data-placement="right"
                                                data-original-title="{{ translate('Character limit') }}: 50">
                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                    alt="">
                                            </span></label>
                                        <input id="sub_title" type="text" maxlength="50" name="sub_title[]"
                                            class="form-control"
                                            placeholder="{{ translate('Ex') . ' : ' . translate('Best shopping experience') }}">
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" name="lang[]" value="default">
                        @endif

                        <div class="col-md-6">
                            <label class="tps-field__label">
                                {{ translate('messages.Image') }} <span class="text--primary">({{ translate('size') }}: 1:1)</span>
                                <span class="tps-req">*</span>
                            </label>
                            <label class="upload-img-3 m-0">
                                <div class="img">
                                    <img src="{{ asset('/public/assets/admin/img/aspect-1.png') }}"
                                    data-onerror-image="{{ asset('/public/assets/admin/img/aspect-1.png') }}"
                                        alt="image" class="img__aspect-1 min-w-187px max-w-187px onerror-image">
                                </div>
                                <input class="upload-file__input single_file_input" accept="{{IMAGE_EXTENSION}}" type="file" name="image" hidden>
                            </label>
                            <span class="tps-field__hint">{{ IMAGE_FORMAT.' ' . 'Less Than 2MB' }}</span>
                        </div>
                    </div>
                </div>
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                    <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-add-circle"></i> {{ translate('Add') }}</button>
                </div>
            </div>
        </form>
        @php($features = \App\CentralLogics\Helpers::cached_list(\App\Models\AdminFeature::class))
        <div class="card">
            <div class="card-header py-2">
                <div class="search--button-wrapper">
                    @include('partials._table-head', [
                        'title'    => translate('Features List'),
                        'count'    => null,
                    ])
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive datatable-custom">
                    <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                        <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{ translate('Title') }}</th>
                                <th class="border-0">{{ translate('Sub Title') }}</th>
                                <th class="border-0">{{ translate('Image') }}</th>
                                <th class="border-0">{{ translate('Status') }}</th>
                                <th class="text-center border-0">{{ translate('messages.Action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($features as $feature)
                                <tr>
                                    <td>
                                        <div class="text--title">
                                            {{ $feature->title }}
                                        </div>
                                    </td>
                                    <td>
                                        <span class="d-block font-size-sm text-body">
                                            {{ $feature->sub_title }}
                                        </span>
                                    </td>
                                    <td>
                                        <img src="{{ $feature?->image_full_url ?? asset('/public/assets/admin/img/upload-3.png') }}"
                                            class="__size-105 onerror-image" data-onerror-image="{{ asset('/public/assets/admin/img/upload-3.png') }}" alt="image">
                                    </td>
                                    <td>
                                        <label class="toggle-switch toggle-switch-sm">
                                            <input type="checkbox"
                                                id="status-{{ $feature->id }}"
                                                data-id="status-{{ $feature->id }}"
                                                data-type="toggle"
                                                data-image-on="{{ asset('/public/assets/admin/img/modal/feature-list-on.png') }}"
                                                data-image-off="{{ asset('/public/assets/admin/img/modal/feature-list-off.png') }}"
                                                data-title-on="{{ translate('By Turning ON') }}  <strong>{{ translate('Feature List Section') }}</strong>"
                                                data-title-off="{{ translate('By Turning OFF') }}  <strong>{{ translate('Feature List Section') }}</strong>"
                                                data-text-on="<p>{{ translate('Feature list is enabled. You can now access its features and functionality') }}</p>"
                                                data-text-off="<p>{{ translate('Feature list will be disabled. You can enable it in the settings to access its features and functionality') }}</p>"
                                                class="status toggle-switch-input dynamic-checkbox"
                                                {{ $feature->status ? 'checked' : '' }}>
                                            <span class="toggle-switch-label">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                        </label>
                                        <form
                                            action="{{ route('admin.business-settings.feature-status', [$feature->id, $feature->status ? 0 : 1]) }}"
                                            method="get" id="status-{{ $feature->id }}_form">
                                        </form>
                                    </td>
                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="btn action-btn action-btn--edit"
                                                href="{{ route('admin.business-settings.feature-edit', [$feature['id']]) }}">
                                                <i class="tio-edit"></i>
                                            </a>
                                            <a class="btn action-btn action-btn--delete form-alert" href="javascript:"
                                               data-id="banner-{{ $feature['id'] }}"
                                               data-message="{{ translate('Want to delete this banner?') }}"
                                               title="{{ translate('messages.Delete banner') }}"><i
                                                    class="tio-delete-outlined"></i>
                                            </a>
                                            <form action="{{ route('admin.business-settings.feature-delete', [$feature['id']]) }}"
                                                method="post" id="banner-{{ $feature['id'] }}">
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
            @if (count($features) === 0)
                <div class="empty--data">
                    <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                    <h5>
                        {{ translate('No data found') }}
                    </h5>
                </div>
            @endif
        </div>
    </div>
    @include('admin-views.business-settings.landing-page-settings.partial.how-it-work')
@endsection
