@extends('layouts.admin.app')

@section('title', translate('Update parcel category'))

@push('css_or_js')
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
    @php($language = $language ? json_decode($language) : null)
    @php($translations = [])
    @foreach ($parcel_category->translations as $translation)
        @php($translations[$translation->locale][$translation->key] = $translation->value)
    @endforeach

    <div class="content container-fluid tps">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/package.svg') }}" alt="">
                </span>
                <span>
                    {{ translate('Update parcel category') }}
                </span>
            </h1>
            <div class="page-header-actions">
                <a href="{{ route('admin.parcel.category.index') }}" class="btn btn--primary-light">
                    <i class="tio-arrow-backward"></i> {{ translate('Back') }}
                </a>
            </div>
        </div>

        <form action="{{ route('admin.parcel.category.update', [$parcel_category->id]) }}" method="post"
            enctype="multipart/form-data" class="row g-3 custom-validation" id="parcel-category-edit-form">
            @csrf
            @method('PUT')

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-lg-8">
                                <div class="tps-group">
                                    <p class="tps-group__label">{{ translate('Category name') }}</p>

                                    @if ($language)
                                        <ul class="nav nav-tabs mb-3 border-0">
                                            <li class="nav-item">
                                                <a class="nav-link lang_link active" href="#"
                                                    id="default-link">{{ translate('Default') }}</a>
                                            </li>
                                            @foreach ($language as $lang)
                                                <li class="nav-item">
                                                    <a class="nav-link lang_link" href="#"
                                                        id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                                </li>
                                            @endforeach
                                        </ul>

                                        <div class="lang_form" id="default-form">
                                            <div class="tps-field">
                                                <div class="error-wrapper">
                                                    <label class="tps-field__label" for="default_name">
                                                        {{ translate('Name') }} ({{ translate('Default') }})
                                                        <span class="tps-req" data-toggle="tooltip"
                                                            data-placement="right"
                                                            data-original-title="{{ translate('Required.') }}">*</span>
                                                    </label>
                                                    <input type="text" name="name[]" id="default_name"
                                                        class="form-control" maxlength="191"
                                                        value="{{ $parcel_category?->getRawOriginal('name') }}" required>
                                                </div>
                                            </div>
                                            <div class="tps-field">
                                                <label class="tps-field__label" for="default_description">
                                                    {{ translate('Short description') }} ({{ translate('Default') }})
                                                </label>
                                                <textarea name="description[]" id="default_description" class="form-control ckeditor">{!! $parcel_category?->getRawOriginal('description') !!}</textarea>
                                            </div>
                                        </div>
                                        <input type="hidden" name="lang[]" value="default">

                                        @foreach ($language as $lang)
                                            <div class="d-none lang_form" id="{{ $lang }}-form">
                                                <div class="tps-field">
                                                    <label class="tps-field__label" for="{{ $lang }}_name">
                                                        {{ translate('Name') }} ({{ strtoupper($lang) }})
                                                        <span class="tps-opt">{{ translate('Optional') }}</span>
                                                    </label>
                                                    <input type="text" name="name[]" id="{{ $lang }}_name"
                                                        class="form-control" maxlength="191"
                                                        value="{{ $translations[$lang]['name'] ?? '' }}">
                                                </div>
                                                <div class="tps-field">
                                                    <label class="tps-field__label" for="{{ $lang }}_description">
                                                        {{ translate('Short description') }} ({{ strtoupper($lang) }})
                                                    </label>
                                                    <textarea name="description[]" id="{{ $lang }}_description" class="form-control ckeditor">{!! $translations[$lang]['description'] ?? '' !!}</textarea>
                                                </div>
                                            </div>
                                            <input type="hidden" name="lang[]" value="{{ $lang }}">
                                        @endforeach
                                    @else
                                        <div id="default-form">
                                            <div class="tps-field">
                                                <div class="error-wrapper">
                                                    <label class="tps-field__label" for="default_name">
                                                        {{ translate('Name') }}
                                                        <span class="tps-req">*</span>
                                                    </label>
                                                    <input type="text" name="name[]" id="default_name"
                                                        class="form-control" maxlength="191"
                                                        value="{{ $parcel_category?->getRawOriginal('name') }}" required>
                                                </div>
                                            </div>
                                            <div class="tps-field">
                                                <label class="tps-field__label" for="default_description">
                                                    {{ translate('Short description') }}
                                                </label>
                                                <textarea name="description[]" id="default_description" class="form-control ckeditor">{!! $parcel_category?->getRawOriginal('description') !!}</textarea>
                                            </div>
                                        </div>
                                        <input type="hidden" name="lang[]" value="default">
                                    @endif
                                </div>

                                <div class="tps-group">
                                    <p class="tps-group__label">{{ translate('Pricing') }}</p>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <div class="tps-field">
                                                <label class="tps-field__label" for="charge">
                                                    {{ translate('Additional charge') }}
                                                    ({{ \App\CentralLogics\Helpers::currency_symbol() }})
                                                </label>
                                                <input type="number" step=".01" min="0" id="charge"
                                                    class="form-control" name="charge"
                                                    placeholder="{{ translate('Ex') }}: 50"
                                                    value="{{ $parcel_category->charge }}">
                                            </div>
                                        </div>
                                        @if ($categoryWiseTax)
                                            <div class="col-md-6">
                                                <div class="tps-field">
                                                    <div class="error-wrapper">
                                                        <label class="tps-field__label" for="tax__rate">
                                                            {{ translate('Select tax rate') }}
                                                            <span class="tps-req">*</span>
                                                        </label>
                                                        <select name="tax_ids[]" id="tax__rate"
                                                            class="form-control js-select2-custom js-select2-counting"
                                                            multiple="multiple" required
                                                            data-placeholder="{{ translate('Type & select tax rate') }}">
                                                            @foreach ($taxVats as $taxVat)
                                                                <option value="{{ $taxVat->id }}"
                                                                    {{ in_array($taxVat->id, $taxVatIds) ? 'selected' : '' }}>
                                                                    {{ $taxVat->name }} ({{ $taxVat->tax_rate }}%)
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="col-lg-4">
                                <div class="tps-group h-100">
                                    <p class="tps-group__label">{{ translate('Artwork') }}</p>
                                    <div class="bg-light rounded p-20 text-center">
                                        <div class="mb-3">
                                            <h6 class="mb-1">{{ translate('Parcel category image') }}</h6>
                                        </div>
                                        @include('admin-views.partials._image-uploader', [
                                            'id' => 'parcel-category-image-input',
                                            'name' => 'image',
                                            'ratio' => '1:1',
                                            'isRequired' => false,
                                            'show_clear_button' => false,
                                            'existingImage' => $parcel_category->image_full_url,
                                            'imageExtension' => IMAGE_EXTENSION,
                                            'imageFormat' => IMAGE_FORMAT,
                                            'maxSize' => MAX_FILE_SIZE,
                                            'textPosition' => 'bottom',
                                        ])
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 tps-actions--sticky">
                <div class="tps-card">
                    <div class="tps-card__foot">
                        <a href="{{ route('admin.parcel.category.index') }}" class="btn btn--reset">
                            <i class="tio-clear-circle-outlined"></i> {{ translate('Cancel') }}
                        </a>
                        <button type="submit" class="btn btn--primary"><i class="tio-save"></i>
                            {{ translate('Update') }}</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection
