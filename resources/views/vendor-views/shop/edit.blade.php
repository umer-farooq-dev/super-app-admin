@extends('layouts.vendor.app')
@section('title', $labels['edit'])
@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/shop-edit.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/shop-edit.css')) }}">
@endpush
@section('content')
    <div class="content container-fluid tps shpe">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/store.png') }}" alt="">
                </span>
                <span>{{ $labels['edit_info'] }}</span>
            </h1>
        </div>

        <form action="{{ route('vendor.shop.update') }}" method="post" enctype="multipart/form-data" id="shop_edit_form">
            @csrf
            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="tps-card h-100">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-shop-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Basic information') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('The name and address customers see, in every language you offer.') }}</p>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            @if ($language)
                                <div class="js-nav-scroller hs-nav-scroller-horizontal shpe-lang-tabs">
                                    <ul class="nav nav-tabs border-0">
                                        <li class="nav-item">
                                            <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('Default') }}</a>
                                        </li>
                                        @foreach ($language as $lang)
                                            <li class="nav-item">
                                                <a class="nav-link lang_link" href="#" id="{{ $lang }}-link">{{ $language_labels[$lang] }}</a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="lang_form" id="default-form">
                                <input type="hidden" name="lang[]" value="default">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="default_name">
                                        {{ translate('Name') }} ({{ translate('Default') }})
                                        <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                              data-original-title="{{ translate('messages.Required.') }}">*</span>
                                    </label>
                                    <input type="text" name="name[]" id="default_name" class="form-control" maxlength="191"
                                           placeholder="{{ $labels['name'] }}" value="{{ old('name.0', $shop->getRawOriginal('name')) }}" required>
                                </div>
                                <div class="tps-field mb-0">
                                    <label class="tps-field__label" for="default_address">
                                        {{ translate('messages.Address') }} ({{ translate('Default') }})
                                    </label>
                                    <textarea name="address[]" id="default_address" rows="3" maxlength="1000"
                                              class="form-control min-h-90px" placeholder="{{ $labels['entity'] }}">{{ old('address.0', $shop->getRawOriginal('address')) }}</textarea>
                                </div>
                            </div>

                            @foreach ($language ?? [] as $key => $lang)
                                <div class="d-none lang_form" id="{{ $lang }}-form">
                                    <input type="hidden" name="lang[]" value="{{ $lang }}">
                                    <div class="tps-field">
                                        <label class="tps-field__label" for="{{ $lang }}_name">
                                            {{ translate('Name') }} ({{ strtoupper($lang) }})
                                            <span class="tps-opt">{{ translate('Optional') }}</span>
                                        </label>
                                        <input type="text" name="name[]" id="{{ $lang }}_name" class="form-control" maxlength="191"
                                               placeholder="{{ $labels['name'] }}" value="{{ old('name.' . ($key + 1), $lang_values[$lang]['name'] ?? '') }}">
                                        <small class="tps-field__hint">{{ translate('Leave it empty to fall back to the default name.') }}</small>
                                    </div>
                                    <div class="tps-field mb-0">
                                        <label class="tps-field__label" for="{{ $lang }}_address">
                                            {{ translate('messages.Address') }} ({{ strtoupper($lang) }})
                                            <span class="tps-opt">{{ translate('Optional') }}</span>
                                        </label>
                                        <textarea name="address[]" id="{{ $lang }}_address" rows="3" maxlength="1000"
                                                  class="form-control min-h-90px" placeholder="{{ $labels['entity'] }}">{{ old('address.' . ($key + 1), $lang_values[$lang]['address'] ?? '') }}</textarea>
                                    </div>
                                </div>
                            @endforeach

                            <hr class="my-4">

                            <div class="tps-field mb-0">
                                <label class="tps-field__label" for="shop_contact">
                                    {{ translate('Contact number') }}
                                    <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                          data-original-title="{{ translate('messages.Required.') }}">*</span>
                                </label>
                                <input type="tel" name="contact" id="shop_contact" class="form-control"
                                       value="{{ old('contact', $shop->phone) }}" required>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="tps-card h-100">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-image"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Images') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('Your logo and cover photo, shown on your page and in search results.') }}</p>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            <div class="shpe-media">
                                <div class="shpe-media__item">
                                    <p class="shpe-media__label">
                                        {{ translate('Upload logo') }}
                                        <span class="tps-req">*</span>
                                    </p>
                                    @include('admin-views.partials._image-uploader', [
                                        'id' => 'shop_logo_input',
                                        'name' => 'image',
                                        'ratio' => '1:1',
                                        'isRequired' => true,
                                        'existingImage' => $shop->logo_full_url,
                                        'imageExtension' => IMAGE_EXTENSION,
                                        'imageFormat' => IMAGE_FORMAT,
                                        'maxSize' => MAX_FILE_SIZE,
                                    ])
                                </div>
                                <div class="shpe-media__item">
                                    <p class="shpe-media__label">
                                        {{ translate('Upload cover photo') }}
                                        <span class="tps-req">*</span>
                                    </p>
                                    @include('admin-views.partials._image-uploader', [
                                        'id' => 'shop_cover_input',
                                        'name' => 'photo',
                                        'ratio' => '2:1',
                                        'isRequired' => true,
                                        'existingImage' => $shop->cover_photo_full_url,
                                        'imageExtension' => IMAGE_EXTENSION,
                                        'imageFormat' => IMAGE_FORMAT,
                                        'maxSize' => MAX_FILE_SIZE,
                                    ])
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 tps-actions--sticky">
                    <div class="tps-card">
                        <div class="tps-card__foot">
                            <a class="btn btn--reset min-w-120px" href="{{ route('vendor.shop.view') }}"><i class="tio-clear"></i> {{ translate('messages.Cancel') }}</a>
                            <button type="submit" class="btn btn--primary min-w-120px" id="btn_update"><i class="tio-save"></i> {{ translate('Update') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection
