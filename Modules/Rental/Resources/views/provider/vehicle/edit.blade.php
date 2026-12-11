@extends('layouts.vendor.app')

@section('title', translate('Update vehicle'))

@php($openai_enabled = data_get(\App\CentralLogics\Helpers::get_business_settings('openai_config'), 'status') == 1)
@php($aiRoutePrefix = 'vendor.vehicle.ai')
@php($aiRequestType = 'vendor')

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('Modules/Rental/public/assets/css/provider/vehicle.css') }}">
    <link rel="stylesheet" href="{{asset('public/assets/admin/css/custom.css')}}">
    @if ($openai_enabled)<link rel="stylesheet" href="{{ asset('public/assets/admin/css/AI/animation/product/ai-sidebar.css') }}">@endif
@endpush

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/delivery-rule.css') }}?v={{ @filemtime(public_path('assets/admin/css/delivery-rule.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <div class="d-flex justify-content-between flex-wrap gap-3">
                <div>
                    <h1 class="page-header-title text-break">
                        <span class="page-header-icon">
                            <img src="{{ asset('public/assets/admin/img/outline/car.svg') }}" alt="">
                        </span>
                        <span>{{ translate('Update vehicle') }}
                    </h1>
                </div>
            </div>
        </div>
        @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)

        <form action="" method="post" enctype="multipart/form-data" class="vehicle-wizard-form" data-identity-check-url="{{ route('vendor.vehicle.check-identities', $vehicle->id) }}">
            @csrf

            <div class="row g-3">
                @include('rental::shared._vehicle-wizard-stepper', ['editing' => true])
                <div class="col-lg-12 vehicle-wizard-step" data-step="1">
                    <div class="card">
                        <div class="card-header">
                            <div>
                                <h5 class="text-title mb-1">
                                    {{ translate('General information') }}
                                </h5>
                                <p class="fs-12 mb-0">
                                    {{ translate('messages.Update the basic information of the vehicle') }}
                                </p>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-lg-6">
                                    <div class="card __bg-FAFAFA border-0">
                                        <div class="card-body">
                                            @if ($language)
                                                <ul class="nav nav-tabs border-0 mb-4">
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
                                            @if ($language)
                                                <div class="lang_form" id="default-form">
                                                    <div class="form-group mb-20">
                                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-1">
                                                            <label class="input-label font-semibold mb-0"
                                                                   for="default_name">{{ translate('Vehicle name') }}
                                                                ({{ translate('Default') }})<span class="text-danger">*</span>
                                                            </label>
                                                            @include('rental::admin.vehicle.partials._ai_generate_btn', ['section' => 'title'])
                                                        </div>
                                                        @if ($openai_enabled)<div class="outline-wrapper">@endif
                                                        <input type="text" name="name[]" id="default_name"
                                                               class="form-control char-counter" data-target="#default_name_counter" maxlength="{{ \Modules\Rental\Support\VehicleFormInput::NAME_MAX }}"
                                                               value="{{ old('name.0', $vehicle?->getRawOriginal('name')) }}"
                                                               placeholder="{{ translate('messages.Type vehicle name') }}"
                                                               required>
                                                        @if ($openai_enabled)</div>@endif
                                                        <div id="default_name_counter" class="color-A7A7A7 mt-1 fs-12 text-right">0/{{ \Modules\Rental\Support\VehicleFormInput::NAME_MAX }}</div>
                                                    </div>
                                                    <input type="hidden" name="lang[]" value="default">
                                                    <div class="form-group mb-0">
                                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-1">
                                                            <label class="input-label font-semibold mb-0"
                                                                   for="exampleFormControlInput1">{{ translate('Short description') }}
                                                                ({{ translate('Default') }})</label>
                                                            @include('rental::admin.vehicle.partials._ai_generate_btn', ['section' => 'generate-description'])
                                                        </div>
                                                        @if ($openai_enabled)<div class="outline-wrapper">@endif
                                                        <textarea type="text" name="description[]" id="default_description" placeholder="{{ translate('messages.Type short description') }}"
                                                                  maxlength="{{ \Modules\Rental\Support\VehicleFormInput::DESCRIPTION_MAX }}" data-target="#default_description_counter"
                                                                  class="form-control min-h-90px ckeditor char-counter">{{ old('description.0', $vehicle?->getRawOriginal('description')) }}</textarea>
                                                        @if ($openai_enabled)</div>@endif
                                                        <div id="default_description_counter" class="color-A7A7A7 mt-1 fs-12 text-right">0/{{ \Modules\Rental\Support\VehicleFormInput::DESCRIPTION_MAX }}</div>
                                                    </div>
                                                </div>
                                                @foreach (json_decode($language) as $lang)
                                                        <?php
                                                        if(count($vehicle['translations'])){
                                                            $translate = [];
                                                            foreach($vehicle['translations'] as $t)
                                                            {
                                                                if($t->locale == $lang && $t->key=="name"){
                                                                    $translate[$lang]['name'] = $t->value;
                                                                }
                                                                if($t->locale == $lang && $t->key=="description"){
                                                                    $translate[$lang]['description'] = $t->value;
                                                                }
                                                            }
                                                        }
                                                        ?>
                                                    <div class="d-none lang_form" id="{{ $lang }}-form">
                                                        <div class="form-group mb-0">
                                                            <label class="input-label font-semibold"
                                                                   for="{{ $lang }}_name">{{ translate('Vehicle name') }}
                                                                ({{ strtoupper($lang) }})
                                                            </label>
                                                            <input type="text" name="name[]"
                                                                   id="{{ $lang }}_name" class="form-control char-counter" value="{{$translate[$lang]['name']??''}}"
                                                                   maxlength="{{ \Modules\Rental\Support\VehicleFormInput::NAME_MAX }}" data-target="#{{ $lang }}_name_counter"
                                                                   placeholder="{{ translate('messages.Type vehicle name') }}">
                                                            <div id="{{ $lang }}_name_counter" class="color-A7A7A7 mt-1 fs-12 text-right">0/{{ \Modules\Rental\Support\VehicleFormInput::NAME_MAX }}</div>
                                                        </div>
                                                        <input type="hidden" name="lang[]" value="{{ $lang }}">
                                                        <div class="form-group mb-0">
                                                            <label class="input-label font-semibold"
                                                                   for="exampleFormControlInput1">{{ translate('Short description') }}
                                                                ({{ strtoupper($lang) }})</label>
                                                            <textarea type="text" name="description[]" placeholder="{{ translate('messages.Type short description') }}"
                                                                      maxlength="{{ \Modules\Rental\Support\VehicleFormInput::DESCRIPTION_MAX }}" data-target="#{{ $lang }}_description_counter"
                                                                      class="form-control min-h-90px ckeditor char-counter">{{$translate[$lang]['description']??''}}</textarea>
                                                            <div id="{{ $lang }}_description_counter" class="color-A7A7A7 mt-1 fs-12 text-right">0/{{ \Modules\Rental\Support\VehicleFormInput::DESCRIPTION_MAX }}</div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            @endif
                                        </div>
                                    </div>

                                </div>
                                <div class="col-lg-6">
                                    <div class="text-center">
                                        <label class="text--title fs-16 font-semibold mb-1">
                                            {{ translate('Vehicle thumbnail') }}<span class="text-danger">*</span>
                                        </label>
                                        <div class="mb-20">
                                            <p class="fs-12">
                                                {{ strtoupper(IMAGE_FORMAT) }}, {{ translate('messages.max') }} {{ \Modules\Rental\Support\VehicleFormInput::IMAGE_MAX_MB }} MB <strong class="font-semibold">(Ratio 2:1)</strong>
                                            </p>
                                        </div>
                                        <div class="upload-file image-general d-inline-block w-auto">
                                            <a href="javascript:void(0);" class="remove-btn opacity-0 z-index-99">
                                                <i class="tio-clear"></i>
                                            </a>
                                            <input type="file" name="thumbnail" class="upload-file__input single_file_input"
                                                   accept="{{ IMAGE_EXTENSION }}" data-max-size="{{ \Modules\Rental\Support\VehicleFormInput::IMAGE_MAX_MB }}"
                                                   data-type="{{ translate('messages.Image must be in format') . ': ' . IMAGE_FORMAT }}"
                                                   data-size="{{ translate('messages.Image must be less than') . ' ' . \Modules\Rental\Support\VehicleFormInput::IMAGE_MAX_MB . 'mb' }}"  value="{{ $vehicle['thumbnail_full_url'] ?? '' }}">
                                            <label
                                                    class="upload-file-wrapper height-150px max-w-300px aspect-2-1">
                                                <div class="upload-file-textbox text-center w-100">
                                                    <img width="34" height="34" src="{{ asset('public/assets/admin/img/document-upload.svg') }}" alt="">
                                                    <h6 class="mt-2 font-semibold text-center">
                                                        <span>{{ translate('Click to upload') }}</span>
                                                        <br>
                                                        {{ translate('or drag and drop') }}
                                                    </h6>
                                                </div>
                                                <img class="upload-file-img ratio-2 display-none" data-src="{{ $vehicle['thumbnail_full_url'] ?? '' }}"  width="300" height="150" loading="lazy"  src="{{ $vehicle['thumbnail_full_url'] ?? '' }}" alt="">
                                            </label>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-12 vehicle-wizard-step" data-step="1">
                    <div class="card">
                        <div class="card-header">
                            <div>
                                <h5 class="text-title mb-1">
                                    {{ translate('messages.Images') }}
                                </h5>
                                <p class="fs-12 mb-0">
                                    {{ strtoupper(IMAGE_FORMAT) }}, {{ translate('messages.max') }} {{ \Modules\Rental\Support\VehicleFormInput::IMAGE_MAX_MB }} MB
                                    <span class="font-semibold"> ({{ translate('Ratio') }} 2:1)</span>
                                </p>
                            </div>
                        </div>
                        <div class="card-body py-1">
                            <div class="d-flex pt-20 pb-2 overflow-x-auto">
                                <div class="d-flex gap-3 flex-shrink-0" id="image_container">
                                     <div class="upload-file text-wrapper h--100px w--200px flex-shrink-0"
                                         id="image_upload_wrapper">
                                        <input type="file" name="images[]" class="upload-file__input multiple_image_input" accept="{{ IMAGE_EXTENSION }}" data-max-size="{{ \Modules\Rental\Support\VehicleFormInput::IMAGE_MAX_MB }}"
                                                   data-type="{{ translate('messages.Image must be in format') . ': ' . IMAGE_FORMAT }}"
                                                   data-size="{{ translate('messages.Image must be less than') . ' ' . \Modules\Rental\Support\VehicleFormInput::IMAGE_MAX_MB . 'mb' }}" multiple>
                                        <input type="hidden" name="removed_images" id="removed_images" value="">
                                        <div
                                            class="upload-file__img d-flex gap-0 justify-content-center align-items-center h-100 max-w-300px p-0">
                                            <div class="upload-file__textbox">
                                                <img width="34" height="34"
                                                     src="{{ asset('public/assets/admin/img/document-upload.png') }}"
                                                     alt="" class="svg">
                                                <h6 class="mt-2 font-semibold">
                                                    <span class="text-info">{{ translate('Click to upload') }}</span><br>
                                                    {{ translate('or drag and drop') }}
                                                </h6>
                                            </div>
                                        </div>
                                    </div>
                                     @foreach($vehicle['images_full_url'] as $img)
                                        <div class="image-single h-100 max-w-200px p-0" data-existing="true" data-url="{{ $img }}">
                                            <a href="javascript:void(0);" class="remove-btn" data-file-name="{{ $img }}"
                                            >
                                                <i class="tio-clear"></i>
                                            </a>
                                            <img class="img--vertical-2 rounded-10" width="200" height="100" loading="lazy" src="{{ $img }}" alt="">
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-12 vehicle-wizard-step" data-step="1">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-start flex-wrap gap-2">
                            <div>
                                <h5 class="text-title mb-1">
                                    {{ translate('Vehicle information') }}
                                </h5>
                                <p class="fs-12 mb-0">
                                    {{ translate('Update the vehicle\'s general informations') }}
                                </p>
                            </div>
                            @include('rental::admin.vehicle.partials._ai_generate_btn', ['section' => 'vehicle-info'])
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label" for="choice_brand">{{ translate('messages.Brand') }}<span class="text-danger">*</span>
                                        </label>
                                        <select name="brand_id" id="choice_brand" class="form-control js-select2-custom"
                                                data-placeholder="{{ translate('messages.Select vehicle brand') }}" required>
                                            <option value="" selected disabled>{{ translate('messages.Select vehicle brand') }}</option>
                                            @foreach($brands as $brand)
                                                <option value="{{ $brand->id }}" {{ $vehicle->brand_id == $brand->id ? 'selected' : '' }}>{{ $brand->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label"
                                               for="choice_category">{{ translate('messages.Category') }}<span class="text-danger">*</span>
                                        </label>
                                        <select name="category_id" id="choice_category" class="form-control js-select2-custom" data-placeholder="{{ translate('messages.Select vehicle category') }}" required>
                                            <option value="" selected disabled>{{ translate('messages.Select vehicle category') }}</option>
                                            @foreach($categories as $category)
                                                <option value="{{ $category->id }}" {{ $vehicle->category_id == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label" for="choice_type">{{ translate('Type') }}<span class="text-danger">*</span>
                                        </label>
                                        <select name="type" id="choice_type" class="form-control js-select2-custom"
                                                data-placeholder="{{ translate('messages.Select vehicle type') }}" required>
                                            <option value="" selected disabled>
                                                {{ translate('messages.Select vehicle type') }}</option>
                                            <option value="family" {{ $vehicle->type == 'family' ? 'selected' : '' }}>{{ translate('messages.family') }}</option>
                                            <option value="luxury" {{ $vehicle->type == 'luxury' ? 'selected' : '' }}>{{ translate('messages.Luxury') }}</option>
                                            <option value="affordable" {{ $vehicle->type == 'affordable' ? 'selected' : '' }}>{{ translate('messages.Affordable') }}</option>
                                            <option value="executives" {{ $vehicle->type == 'executives' ? 'selected' : '' }}>{{ translate('messages.Executives') }}</option>
                                            <option value="compact" {{ $vehicle->type == 'compact' ? 'selected' : '' }}>{{ translate('messages.Compact') }}</option>
                                            <option value="full_size" {{ $vehicle->type == 'full_size' ? 'selected' : '' }}>{{ translate('messages.Full-Size') }}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label"
                                               for="">{{ translate('Air condition') }}
                                        </label>
                                        <div class="resturant-type-group border">
                                            <label class="form-check form--check mr-2 mr-md-4">
                                                <input class="form-check-input" type="radio" value="1"
                                                       name="air_condition" id="order_confirmation_model"
                                                    {{ $vehicle->air_condition == 1 ? 'checked' : ''}}>
                                                <span class="form-check-label">
                                                    {{ translate('messages.Yes') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check mr-2 mr-md-4">
                                                <input class="form-check-input" type="radio" value="0"
                                                       name="air_condition" id="order_confirmation_model2"
                                                    {{ $vehicle->air_condition == 0 ? 'checked' : ''}}>
                                                <span class="form-check-label">
                                                    {{ translate('messages.No') }}
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label"
                                               for="choice_transmission_type">{{ translate('messages.Transmission type') }}<span class="text-danger">*</span>
                                        </label>
                                        <select name="transmission_type" id="choice_transmission_type"
                                                class="form-control js-select2-custom"
                                                data-placeholder="{{ translate('messages.Select vehicle transmission') }}" required>
                                            <option value="" selected disabled>
                                                {{ translate('messages.Select vehicle transmission') }}</option>
                                            <option value="automatic" {{ $vehicle->transmission_type == 'automatic' ? 'selected' : '' }}>{{ translate('Automatic') }}</option>
                                            <option value="manual" {{ $vehicle->transmission_type == 'manual' ? 'selected' : '' }}>{{ translate('Manual') }}</option>
                                            <option value="continuously_variable" {{ $vehicle->transmission_type == 'continuously_variable' ? 'selected' : '' }}>{{ translate('Continuously variable') }}</option>
                                            <option value="dual_clutch" {{ $vehicle->transmission_type == 'dual_clutch' ? 'selected' : '' }}>{{ translate('Dual-Clutch') }}</option>
                                            <option value="semi_automatic" {{ $vehicle->transmission_type == 'semi_automatic' ? 'selected' : '' }}>{{ translate('Semi-Automatic') }}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label"
                                               for="">{{ translate('Seating capacity') }}<span class="text-danger">*</span>
                                        </label>
                                        <input type="number" name="seating_capacity" class="form-control" min="1" step="1" required
                                               placeholder="{{ translate('messages.Input how many person can seat') }}" value="{{ old('seating_capacity', $vehicle->seating_capacity) }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label" for="bag_capacity">{{ translate('messages.Bag capacity') }}<span class="text-danger">*</span></label>
                                        <input type="number" name="bag_capacity" id="bag_capacity" class="form-control" min="1" max="{{ \Modules\Rental\Support\VehicleFormInput::BAG_CAPACITY_MAX }}" step="1" required placeholder="{{ translate('messages.How many bags fit') }}" value="{{ old('bag_capacity', $vehicle->bag_capacity) }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label"
                                               for="choice_fuel_type">{{ translate('Fuel type') }}<span class="text-danger">*</span>
                                        </label>
                                        <select name="fuel_type" id="choice_fuel_type"
                                                class="form-control js-select2-custom"
                                                data-placeholder="{{ translate('messages.Select fuel type') }}" required>
                                            <option value="" selected disabled>
                                                {{ translate('messages.Select vehicle fuel type') }}</option>
                                            <option value="octan" {{ $vehicle->fuel_type == 'octan' ? 'selected' : '' }}>{{ translate('Octane') }}</option>
                                            <option value="diesel" {{ $vehicle->fuel_type == 'diesel' ? 'selected' : '' }}>{{ translate('messages.diesel') }}</option>
                                            <option value="CNG" {{ $vehicle->fuel_type == 'CNG' ? 'selected' : '' }}>CNG</option>
                                            <option value="petrol" {{ $vehicle->fuel_type == 'petrol' ? 'selected' : '' }}>{{ translate('messages.Petrol') }}</option>
                                            <option value="electric" {{ $vehicle->fuel_type == 'electric' ? 'selected' : '' }}>{{ translate('messages.Electric') }}</option>
                                            <option value="jet_fuel" {{ $vehicle->fuel_type == 'jet_fuel' ? 'selected' : '' }}>{{ translate('Jet fuel') }}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label"
                                               for="">{{ translate('messages.Model') }}<span class="text-danger">*</span>
                                        </label>
                                        <input type="text" name="model" class="form-control" maxlength="255" placeholder="{{ translate('messages.Model name') }}"
                                               value="{{ old('model', $vehicle->model) }}" required>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label"
                                               for="">{{ translate('Engine capacity (cc)') }}
                                        </label>
                                        <input type="number" name="engine_capacity" class="form-control" min="0.01" step="any" placeholder="Ex: 450"
                                               value="{{ old('engine_capacity', $vehicle->engine_capacity) }}">
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label"
                                               for="">{{ translate('Engine power (hp)') }}
                                        </label>
                                        <input type="number" name="engine_power" class="form-control" min="0.01" step="any" placeholder="Ex: 100"
                                               value="{{ old('engine_power', $vehicle->engine_power) }}">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-12 vehicle-wizard-step" data-step="1">
                    <div class="card">
                        <div class="card-header flex-wrap gap-3">
                            <div class="flex-grow-1">
                                <h5 class="text-title mb-1">
                                    {{ translate('Vehicle identity') }}
                                </h5>
                                <p class="fs-12 mb-0">
                                    {{ translate('Update the vehicle\'s unique informations') }}
                                </p>
                            </div>
                            <label class="d-flex align-items-center gap-2">
                                <span class="text--title">
                                    {{ translate('Same model multiple vehicles') }}
                                </span>
                                <input class="form-check-input single-select position-relative m-0" type="checkbox" name="multiple_vehicles"
                                    {{ (old('multiple_vehicles', $vehicle->multiple_vehicles) == 1 || $vehicle->vehicleIdentities->count() > 1) ? 'checked' : '' }}>
                            </label>
                        </div>
                        <div class="card-body d-flex flex-column gap-20px">
                            @include('rental::shared._vehicle-wizard-identity-rows', [
                                'identities' => old('vehicle.vin_number')
                                    ? collect(old('vehicle.vin_number'))->map(fn ($vin, $i) => [$vin, old('vehicle.license_plate_number.'.$i)])->all()
                                    : $vehicle->vehicleIdentities->map(fn ($unit) => [$unit->vin_number, $unit->license_plate_number])->all(),
                            ])
                        </div>
                    </div>
                </div>

                <div class="col-lg-12 vehicle-wizard-step" data-step="2">
                    @include('rental::shared._vehicle-pricing-step', ['vehicle' => $vehicle, 'distanceUnitLabel' => $distanceUnitLabel, 'aiButton' => $openai_enabled ?? false, 'allowedTripTypes' => $allowedTripTypes])
                </div>
                <div class="col-lg-12 vehicle-wizard-step" data-step="1">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-start flex-wrap gap-2">
                            <div>
                                <h5 class="text-title mb-1">
                                    {{ translate('Search tags') }}
                                </h5>
                                <p class="fs-12 mb-0">
                                    {{ translate('Update the tags for appear in user\'s search list') }}
                                </p>
                            </div>
                            @include('rental::admin.vehicle.partials._ai_generate_btn', ['section' => 'tags'])
                        </div>
                        <div class="card-body">
                            <div class="form-group mb-0 pickup-zone-tag">
                                <select name="tag[]" id="pickup_zones12"
                                        class="form-control js-select2-custom select2-hidden-accessible" multiple="multiple">
                                    @if(!empty(json_decode($vehicle->tag)))
                                        @foreach(json_decode($vehicle->tag) as $tag)
                                            <option value="{{ $tag }}" selected>{{ $tag }}</option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-12 vehicle-wizard-step" data-step="1">
                    <div class="card">
                        <div class="card-header">
                            <div>
                                <h5 class="text-title mb-1">
                                    {{ translate('Vehicle documents') }}
                                </h5>
                                <p class="fs-12 mb-0">
                                    {{ translate('Update vehicle\'s important documents') }}
                                    <span class="font-semibold">(PDF, JPG, JPEG, PNG, {{ translate('messages.max') }} {{ MAX_FILE_SIZE }} MB)</span>
                                </p>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="d-flex py-3 overflow-x-auto">
                                <div class="d-flex gap-3 flex-shrink-0" id="pdf-container">
                                    <div class="upload-file text-wrapper document-wrapper" id="upload-wrapper">
                                        <input type="file" name="documents[]"
                                               class="upload-file__input multiple_document_input" accept=".pdf,.jpg,.jpeg,.png"
                                               data-type-error="{{ translate('messages.Vehicle documents must be PDF, JPG, JPEG or PNG files') }}"
                                               multiple>
                                        <input type="hidden" name="removed_documents" id="removed_documents" value="">
                                        <div
                                            class="upload-file__img d-flex justify-content-center align-items-center h-100 max-w-300px p-0">
                                            <div class="upload-file__textbox pdf">
                                                <img width="34" height="34"
                                                     src="{{ asset('public/assets/admin/img/document-upload.png') }}"
                                                     alt="" class="svg">
                                                <h6 class="font-semibold">
                                                    <span class="text-info">{{ translate('Click to upload') }}</span><br>
                                                    {{ translate('or drag and drop') }}
                                                </h6>
                                            </div>
                                        </div>
                                    </div>
                                    @foreach($vehicle['documents_full_url'] as $doc)
                                        <div class="pdf-single" data-pdf-url="{{ $doc }}" data-existing="true">
                                            <div class="pdf-frame">
                                                <canvas class="pdf-preview display-none"></canvas>
                                                <img class="pdf-thumbnail" src="{{ $doc }}" alt="File Thumbnail">
                                            </div>
                                            <div class="overlay">
                                                <a href="javascript:void(0);" class="remove-btn" data-file-name="{{ $doc }}">
                                                    <i class="tio-clear"></i>
                                                </a>
                                                <div class="pdf-info d-flex gap-10px align-items-center">
                                                    <img src="{{ asset('public/assets/admin/img/document.svg') }}" width="34" alt="Document Logo">
                                                    <div class="fs-13 text--title d-flex flex-column">
                                                        <span class="file-name js-filename-truncate">demo.pdf</span>
                                                        <span class="opacity-50">{{translate('Click to view the file')}}</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                    
                </div>
                <div class="col-lg-12 vehicle-wizard-step" data-step="3">
                    <div id="vehicle-meta-section">
                        @if ($openai_enabled)
                            @include('rental::admin.vehicle.partials._ai_generate_btn', ['section' => 'seo'])
                        @endif
                        @include('admin-views.business-settings.landing-page-settings.partial._meta_data',['submit' => false,'item'=>$vehicle])
                    </div>
                </div>
                @include('rental::shared._vehicle-wizard-nav')
            </div>
        </form>


    </div>
    <div id="vehicle_edit_url" data-url="{{ route('vendor.vehicle.edit', $vehicle->id)}}"></div>
    <div id="default_image" data-url="{{ asset('public/assets/admin/img/picture.svg')}}"></div>
    <div id="default_document" data-url="{{ asset('public/assets/admin/img/document.svg')}}"></div>
    <div id="default_blank" data-url="{{ asset('public/assets/admin/img/blank2.png')}}"></div>
    <div id="default_blank_icon" data-url="{{ asset('public/assets/admin/img/icons')}}"></div>

    @if ($openai_enabled)
        @include('rental::admin.vehicle.partials._ai_assistant')
    @endif
@endsection

@push('script_2')
    @include('rental::shared._vehicle-image-rules')
    <script src="{{ asset('Modules/Rental/public/assets/js/view-pages/vehicle-image-rules.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/spartan-multi-image-picker.js') }}"></script>
    <script src="{{ asset('Modules/Rental/public/assets/js/view-pages/provider/pdf.min.js') }}"></script>
    <script src="{{ asset('Modules/Rental/public/assets/js/admin/view-pages/vehicle-edit.js') }}"></script>
    @if ($openai_enabled)<script src="{{ asset('Modules/Rental/public/assets/js/admin/view-pages/vehicle-ai.js') }}"></script>@endif
    @include('rental::shared._vehicle-wizard-script')
@endpush
