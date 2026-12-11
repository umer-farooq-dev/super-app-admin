@extends('layouts.admin.app')

@section('title',translate('Update campaign'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="{{ asset('public/assets/admin/css/tags-input.min.css') }}" rel="stylesheet">
    <link href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}" rel="stylesheet">
    <link href="{{ asset('public/assets/admin/css/view-pages/item-form.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/item-form.css')) }}" rel="stylesheet">
@endpush

@section('content')
    @php
        $is_service = config('module.current_module_type') === 'service';
        $module_type = $campaign->module->module_type;
        $module_data = config('module.'.$module_type) ?? [];
        unset($module_data['description']);
        $languages = \App\CentralLogics\Helpers::decodeJsonToArray(\App\CentralLogics\Helpers::get_business_settings('language', false));
        $lang_values = $campaign->translations->groupBy('locale')->map(fn ($rows) => $rows->pluck('value', 'key'));
        $food_variations = \App\CentralLogics\Helpers::decodeJsonToArray($campaign->food_variations);
        $selected_add_ons = \App\CentralLogics\Helpers::decodeJsonToArray($campaign->add_ons);
        $selected_attributes = \App\CentralLogics\Helpers::decodeJsonToArray($campaign->attributes);
        $campaign_nutritions = $campaign->nutritions->pluck('id');
        $campaign_allergies = $campaign->allergies->pluck('id');
        $saved_start = $campaign->start_date?->format('Y-m-d');
    @endphp

    <div class="content container-fluid tps itf">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/edit.png') }}" alt="">
                </span>
                <span>{{ translate('messages.Update campaign') }}</span>
            </h1>
        </div>

        <form id="campaign_form" enctype="multipart/form-data" class="custom-validation" data-ajax="true">
            <div class="row g-3">
                <div class="col-lg-8">
                    <div class="card h-100">
                        <div class="card-header">
                            <h5 class="card-title">
                                <span class="card-header-icon"><i class="tio-fastfood"></i></span>
                                <span>{{ $is_service ? translate('Service information') : translate('Item information') }}</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            @if(count($languages))
                                <div class="js-nav-scroller hs-nav-scroller-horizontal mb-3">
                                    <ul class="nav nav-tabs border-0">
                                        <li class="nav-item">
                                            <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('Default') }}</a>
                                        </li>
                                        @foreach($languages as $lang)
                                            <li class="nav-item">
                                                <a class="nav-link lang_link" href="#" id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . ' (' . strtoupper($lang) . ')' }}</a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="lang_form" id="default-form">
                                <input type="hidden" name="lang[]" value="default">
                                <div class="form-group error-wrapper">
                                    <label class="input-label text-capitalize" for="default_title">
                                        {{ translate('messages.Title') }} ({{ translate('Default') }}) <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" name="title[]" id="default_title" class="form-control" maxlength="191"
                                           placeholder="{{ translate('messages.New food') }}" value="{{ $campaign->getRawOriginal('title') }}" required>
                                </div>
                                <div class="form-group mb-0 error-wrapper">
                                    <label class="input-label text-capitalize" for="default_description">
                                        {{ translate('Short description') }} ({{ translate('Default') }}) <span class="text-danger">*</span>
                                    </label>
                                    <textarea name="description[]" id="default_description" maxlength="1000"
                                              class="form-control ckeditor min--height-200" required>{!! $campaign->getRawOriginal('description') !!}</textarea>
                                </div>
                            </div>

                            @foreach($languages as $lang)
                                <div class="d-none lang_form" id="{{ $lang }}-form">
                                    <input type="hidden" name="lang[]" value="{{ $lang }}">
                                    <div class="form-group error-wrapper">
                                        <label class="input-label text-capitalize" for="{{ $lang }}_title">{{ translate('messages.Title') }} ({{ strtoupper($lang) }})</label>
                                        <input type="text" name="title[]" id="{{ $lang }}_title" class="form-control" maxlength="191"
                                               placeholder="{{ translate('messages.New food') }}" value="{{ $lang_values[$lang]['title'] ?? '' }}">
                                    </div>
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="{{ $lang }}_description">{{ translate('Short description') }} ({{ strtoupper($lang) }})</label>
                                        <textarea name="description[]" id="{{ $lang }}_description" maxlength="1000"
                                                  class="form-control ckeditor min--height-200">{!! $lang_values[$lang]['description'] ?? '' !!}</textarea>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card h-100">
                        <div class="card-header">
                            <h5 class="card-title">
                                <span class="card-header-icon"><i class="tio-comment-image-outlined"></i></span>
                                <span>{{ $is_service ? translate('messages.Service image') : translate('Item image') }} <span class="text-danger">*</span></span>
                            </h5>
                        </div>
                        <div class="card-body d-flex align-items-center justify-content-center error-wrapper">
                            @include('admin-views.partials._image-uploader', [
                                'id' => 'campaign_image_input',
                                'name' => 'image',
                                'ratio' => '1:1',
                                'isRequired' => true,
                                'existingImage' => $campaign->image_full_url,
                                'imageExtension' => IMAGE_EXTENSION,
                                'imageFormat' => IMAGE_FORMAT,
                                'maxSize' => MAX_FILE_SIZE,
                            ])
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">
                                <span class="card-header-icon"><i class="tio-dashboard-outlined"></i></span>
                                <span>{{ $is_service ? translate('Service details') : translate('Item details') }}</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-lg-3 col-sm-6">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="store_id">{{ $is_service ? translate('messages.Provider') : translate('messages.Store') }}</label>
                                        <select name="store_id" class="js-data-example-ajax form-control" id="store_id" disabled>
                                            @if($campaign->store)
                                                <option value="{{ $campaign->store->id }}" selected>{{ $campaign->store->name }}</option>
                                            @else
                                                <option selected disabled>{{ $is_service ? translate('Select provider') : translate('Select store') }}</option>
                                            @endif
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="category_id">{{ translate('messages.Category') }} <span class="text-danger">*</span></label>
                                        <select name="category_id" class="js-data-example-ajax form-control" id="category_id" required>
                                            @if($category)
                                                <option value="{{ $category['id'] }}">{{ $category['name'] }}</option>
                                            @endif
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="sub-categories">
                                            {{ translate('Subcategory') }}
                                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('messages.Make sure you have selected a category first!') }}">
                                                <i class="tio-info-outined"></i>
                                            </span>
                                        </label>
                                        <select name="sub_category_id" class="js-data-example-ajax form-control" id="sub-categories">
                                            @if(isset($sub_category))
                                                <option value="{{ $sub_category['id'] }}">{{ $sub_category['name'] }}</option>
                                            @endif
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6" id="veg_input">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="campaign_veg">{{ translate('messages.Item type') }} <span class="text-danger">*</span></label>
                                        <select name="veg" id="campaign_veg" class="form-control js-select2-custom">
                                            <option value="0" {{ $campaign->veg == 0 ? 'selected' : '' }}>{{ translate('Non veg') }}</option>
                                            <option value="1" {{ $campaign->veg == 1 ? 'selected' : '' }}>{{ translate('Veg') }}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6" id="stock_input">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="quantity">{{ translate('messages.Total stock') }}</label>
                                        <input type="number" class="form-control" name="current_stock" min="0" value="{{ max((int) $campaign->stock, 0) }}" id="quantity">
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6" id="maximum_cart_quantity">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="cart_quantity">{{ translate('messages.Maximum cart quantity') }}</label>
                                        <input type="number" class="form-control" name="maximum_cart_quantity" value="{{ $campaign->maximum_cart_quantity }}" min="0" id="cart_quantity">
                                    </div>
                                </div>
                                <div class="col-lg-6" id="addon_input">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="add_on">
                                            {{ translate('Addon') }}
                                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                                  data-original-title="{{ $is_service ? translate('messages.Provider required warning') : translate('messages.Make sure you have selected a store first!') }}">
                                                <i class="tio-info-outined"></i>
                                            </span>
                                        </label>
                                        <select name="addon_ids[]" id="add_on" class="form-control js-select2-custom" multiple="multiple">
                                            @foreach(\App\CentralLogics\Helpers::store_addons() as $addon)
                                                <option value="{{ $addon['id'] }}" {{ in_array($addon->id, $selected_add_ons) ? 'selected' : '' }}>{{ $addon['name'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                @if($module_type === 'pharmacy')
                                    <div class="col-lg-6" id="generic_name">
                                        <label class="input-label text-capitalize" for="generic_name_input">
                                            {{ translate('Generic name') }}
                                            <span class="input-label-secondary" title="{{ translate('Specify the medicine\'s active ingredient that makes it work') }}" data-toggle="tooltip">
                                                <i class="tio-info-outined"></i>
                                            </span>
                                        </label>
                                        <div class="error-wrapper">
                                            <div class="dropdown suggestion_dropdown">
                                                <input type="text" id="generic_name_input" class="form-control" data-toggle="dropdown" autocomplete="off"
                                                       placeholder="{{ translate('messages.Type your content here') }}" name="generic_name"
                                                       value="{{ $campaign->generic->pluck('generic_name')->first() }}">
                                                @php($generic_names = \App\CentralLogics\Helpers::cached_list(\App\Models\GenericName::class))
                                                @if(count($generic_names) > 0)
                                                    <div class="dropdown-menu">
                                                        @foreach($generic_names as $generic_name)
                                                            <div class="dropdown-item">{{ $generic_name->generic_name }}</div>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                @if(in_array($module_type, ['grocery', 'food'], true))
                                    <div class="col-lg-6 error-wrapper" id="nutrition">
                                        <label class="input-label text-capitalize" for="nutrition_select">
                                            {{ translate('Nutrition') }}
                                            <span class="input-label-secondary" title="{{ translate('Specify the necessary keywords relating to energy values for the item.') }}" data-toggle="tooltip">
                                                <i class="tio-info-outined"></i>
                                            </span>
                                        </label>
                                        <select name="nutritions[]" id="nutrition_select" class="form-control multiple-select2" data-placeholder="{{ translate('messages.Type your content and press enter') }}" multiple>
                                            @foreach(\App\CentralLogics\Helpers::cached_list(\App\Models\Nutrition::class) as $nutrition)
                                                <option value="{{ $nutrition->nutrition }}" {{ $campaign_nutritions->contains($nutrition->id) ? 'selected' : '' }}>{{ $nutrition->nutrition }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-lg-6 error-wrapper" id="allergy">
                                        <label class="input-label text-capitalize" for="allergy_select">
                                            {{ translate('Allergen ingredients') }}
                                            <span class="input-label-secondary" title="{{ translate('Specify the ingredients of the item which can make a reaction as an allergen.') }}" data-toggle="tooltip">
                                                <i class="tio-info-outined"></i>
                                            </span>
                                        </label>
                                        <select name="allergies[]" id="allergy_select" class="form-control multiple-select2" data-placeholder="{{ translate('messages.Type your content and press enter') }}" multiple>
                                            @foreach(\App\CentralLogics\Helpers::cached_list(\App\Models\Allergy::class) as $allergy)
                                                <option value="{{ $allergy->allergy }}" {{ $campaign_allergies->contains($allergy->id) ? 'selected' : '' }}>{{ $allergy->allergy }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">
                                <span class="card-header-icon"><i class="tio-dollar-outlined"></i></span>
                                <span>{{ translate('Amount') }}</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-lg-3 col-sm-6">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="campaign_price">{{ translate('messages.price') }} <span class="text-danger">*</span></label>
                                        <input type="number" min="0.01" max="999999999" step="0.01" value="{{ $campaign->price }}" name="price" id="campaign_price"
                                               class="form-control" placeholder="{{ translate('messages.Ex') }}: 100" required>
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="campaign_discount">
                                            {{ translate('Discount') }}
                                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                                  data-original-title="{{ $is_service ? translate('Currently you need to manage discount with the Provider.') : translate('Currently you need to manage discount with the store.') }}">
                                                <i class="tio-info-outined"></i>
                                            </span>
                                        </label>
                                        <input type="number" min="0" max="999999999" step="0.01" value="{{ $campaign->discount }}" name="discount" id="campaign_discount"
                                               class="form-control" placeholder="{{ translate('messages.Ex') }}: 100">
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="campaign_discount_type">{{ translate('Discount type') }}</label>
                                        <select name="discount_type" id="campaign_discount_type" class="form-control js-select2-custom">
                                            <option value="percent" {{ $campaign->discount_type == 'percent' ? 'selected' : '' }}>{{ translate('Percent') }}</option>
                                            <option value="amount" {{ $campaign->discount_type == 'amount' ? 'selected' : '' }}>{{ translate('Amount') }}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6" id="unit_input">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="campaign_unit">{{ translate('Unit') }}</label>
                                        <select name="unit" id="campaign_unit" class="form-control js-select2-custom">
                                            @foreach(\App\CentralLogics\Helpers::cached_list(\App\Models\Unit::class) as $unit)
                                                <option value="{{ $unit->id }}" {{ $unit->id == $campaign->unit_id ? 'selected' : '' }}>{{ $unit->unit }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                @if($productWiseTax)
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">
                                    <span class="card-header-icon"><i class="tio-receipt-outlined"></i></span>
                                    <span>{{ translate('messages.Tax Information') }}</span>
                                </h5>
                            </div>
                            <div class="card-body error-wrapper">
                                <label class="input-label text-capitalize" for="tax__rate">{{ translate('Select tax rate') }} <span class="text-danger">*</span></label>
                                <select name="tax_ids[]" required id="tax__rate" class="form-control js-select2-custom" multiple="multiple">
                                    @foreach($taxVats as $taxVat)
                                        <option {{ in_array($taxVat->id, $taxVatIds) ? 'selected' : '' }} value="{{ $taxVat->id }}">{{ $taxVat->name }} ({{ $taxVat->tax_rate }}%)</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                @endif

                @if($module_type === 'food')
                    <div class="col-12" id="food_variation_section">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">
                                    <span class="card-header-icon"><i class="tio-canvas-text"></i></span>
                                    <span>{{ translate('messages.Food variations') }}</span>
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="error-wrapper">
                                    <div id="add_new_option">
                                        @foreach($food_variations as $key_choice_options => $item)
                                            @if(isset($item['price']))
                                                @break
                                            @endif
                                            @include('admin-views.product.partials._new_variations', ['item' => $item, 'key' => $key_choice_options + 1])
                                        @endforeach
                                    </div>
                                </div>
                                <button type="button" class="btn btn-outline-primary mt-3" id="add_new_option_button">
                                    <i class="tio-add-circle"></i> {{ translate('Add new variation') }}
                                </button>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="col-12" id="attribute_section">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">
                                    <span class="card-header-icon"><i class="tio-canvas-text"></i></span>
                                    <span>{{ translate('Add attribute') }}</span>
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="form-group error-wrapper">
                                    <label class="input-label text-capitalize" for="choice_attributes">{{ translate('Attribute') }}</label>
                                    <select name="attribute_id[]" id="choice_attributes" class="form-control js-select2-custom" multiple="multiple">
                                        @foreach(\App\CentralLogics\Helpers::cached_list(\App\Models\Attribute::class, orderBy: 'name') as $attribute)
                                            <option value="{{ $attribute['id'] }}" {{ in_array($attribute->id, $selected_attributes) ? 'selected' : '' }}>{{ $attribute['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="customer_choice_options error-wrapper" id="customer_choice_options">
                                    @include('admin-views.product.partials._choices', ['choice_no' => json_decode($campaign['attributes']), 'choice_options' => \App\CentralLogics\Helpers::decodeJsonToArray($campaign['choice_options'])])
                                </div>
                                <div class="variant_combination error-wrapper" id="variant_combination">
                                    @include('admin-views.product.partials._edit-combinations', ['combinations' => \App\CentralLogics\Helpers::decodeJsonToArray($campaign['variations']), 'stock' => $module_data['stock'] ?? false])
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">
                                <span class="card-header-icon"><i class="tio-date-range"></i></span>
                                <span>{{ translate('messages.Time schedule') }}</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-lg-3 col-sm-6">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="date_from">{{ translate('Start date') }} <span class="text-danger">*</span></label>
                                        <input type="date" id="date_from" class="form-control" required name="start_date" value="{{ $saved_start }}">
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="date_to">{{ translate('End date') }} <span class="text-danger">*</span></label>
                                        <input type="date" id="date_to" class="form-control" required name="end_date" value="{{ $campaign->end_date?->format('Y-m-d') }}">
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="start_time">{{ translate('messages.Start time') }}</label>
                                        <input type="time" id="start_time" class="form-control" name="start_time" value="{{ $campaign->start_time?->format('H:i') }}">
                                    </div>
                                </div>
                                <div class="col-lg-3 col-sm-6">
                                    <div class="form-group mb-0 error-wrapper">
                                        <label class="input-label text-capitalize" for="end_time">{{ translate('messages.End time') }}</label>
                                        <input type="time" id="end_time" class="form-control" name="end_time" value="{{ $campaign->end_time?->format('H:i') }}">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 tps-actions--sticky">
                    <div class="tps-card">
                        <div class="tps-card__foot">
                            <button type="reset" id="reset_btn" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                            <button type="submit" id="campaign_submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Update') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin') }}/js/tags-input.min.js"></script>
    <script>
        "use strict";

        let module_id = {{ (int) $campaign->module_id }};
        let parent_category_id = {{ $category ? (int) $category->id : 0 }};
        const module_data = @json($module_data);

        function toggleByModule() {
            $('#stock_input').toggle(!! module_data.stock);
            $('#addon_input').toggle(!! module_data.add_on);
            $('#veg_input').toggle(!! module_data.veg_non_veg);
            $('#unit_input').toggle(!! module_data.unit);
        }
        toggleByModule();

        const savedStart = '{{ $saved_start }}';
        const today = new Date().toISOString().split('T')[0];
        $('#date_from').attr('min', savedStart && savedStart < today ? savedStart : today);
        $('#date_to').attr('min', $('#date_from').val() || today);
        if ($('#date_to').val()) {
            $('#date_from').attr('max', $('#date_to').val());
        }

        $('#date_from').on('change', function () {
            $('#date_to').attr('min', $(this).val());
        });

        $('#date_to').on('change', function () {
            $('#date_from').attr('max', $(this).val());
        });

        function getStoreData(route, id) {
            $.get({
                url: route,
                dataType: 'json',
                success: function (data) {
                    $('#' + id).empty().append(data.options);
                },
            });
        }

        $(function () {
            @if(count($selected_add_ons) > 0)
                getStoreData('{{ url('/') }}/admin/store/get-addons?store_id={{ $campaign['store_id'] }}@foreach($selected_add_ons as $addon)&data[]={{ $addon }}@endforeach', 'add_on');
            @else
                getStoreData('{{ url('/') }}/admin/store/get-addons?data[]=0&store_id={{ $campaign['store_id'] }}', 'add_on');
            @endif

            $('.js-select2-custom').each(function () {
                $.HSCore.components.HSSelect2.init($(this));
            });
        });

        $('#choice_attributes').on('change', function () {
            $('#customer_choice_options').html(null);
            $('#variant_combination').html(null);
            $.each($('#choice_attributes option:selected'), function () {
                if ($(this).val().length > 50) {
                    toastr.error('{{ translate('Variation name is too long') }}. {{ translate('Character limit') }}: 50', {
                        CloseButton: true,
                        ProgressBar: true
                    });
                    return false;
                }
                add_more_customer_choice_option($(this).val(), $(this).text());
            });
        });

        function add_more_customer_choice_option(i, name) {
            let n = name.split(' ').join('');
            $('#customer_choice_options').append('<div class="row gy-1 mb-2"><div class="col-sm-3"><input type="hidden" name="choice_no[]" value="' + i + '"><input type="text" class="form-control" name="choice[]" value="' + n + '" readonly></div><div class="col-sm-9"><input type="text" class="form-control combination_update" name="choice_options_' + i + '[]" placeholder="{{ translate('messages.Enter choice values') }}" data-role="tagsinput"></div></div>');
            $('input[data-role=tagsinput], select[multiple][data-role=tagsinput]').tagsinput();
        }

        function combination_update() {
            $.ajaxSetup({headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')}});

            $.ajax({
                type: 'POST',
                url: '{{ route('admin.item.variant-combination') }}',
                data: $('#campaign_form').serialize() + '&stock=' + (!! module_data.stock),
                success: function (data) {
                    $('#variant_combination').html(data.view);
                    if (data.length < 1) {
                        $('input[name="current_stock"]').attr('readonly', false);
                    }
                }
            });
        }

        $(document).on('change', '.combination_update', combination_update);

        $('#category_id').on('change', function () {
            parent_category_id = $(this).val();
        });

        function categorySelect(selector, url, extra) {
            $(selector).select2({
                ajax: {
                    url: url,
                    data: function (params) {
                        return Object.assign({q: params.term, page: params.page, module_id: module_id}, extra ? extra() : {});
                    },
                    processResults: function (data) {
                        return {results: data};
                    }
                }
            });
        }

        categorySelect('#store_id', '{{ route('admin.store.get-stores') }}');
        categorySelect('#category_id', '{{ url('/') }}/admin/item/get-categories?parent_id=0');
        categorySelect('#sub-categories', '{{ url('/') }}/admin/item/get-categories', function () {
            return {parent_id: parent_category_id, sub_category: true};
        });

        $('#campaign_form').on('submit', function (e) {
            e.preventDefault();

            const $form = $(this);
            if (! $form.valid()) {
                return false;
            }

            const $submit = $('#campaign_submit').prop('disabled', true);
            $.ajaxSetup({headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')}});
            $.post({
                url: '{{ route('admin.campaign.update-item', [$campaign->id]) }}',
                data: new FormData(this),
                cache: false,
                contentType: false,
                processData: false,
                beforeSend: function () {
                    $('#loading').show();
                },
                success: function (data) {
                    if (data.errors) {
                        $submit.prop('disabled', false);
                        data.errors.forEach(function (error) {
                            toastr.error(error.message, {CloseButton: true, ProgressBar: true});
                        });
                        return;
                    }
                    toastr.success('{{ translate('Updated successfully') }}', {CloseButton: true, ProgressBar: true});
                    setTimeout(function () {
                        location.href = '{{ route('admin.campaign.list', 'item') }}';
                    }, 2000);
                },
                error: function () {
                    $submit.prop('disabled', false);
                    toastr.error('{{ translate('messages.Something went wrong') }}', {CloseButton: true, ProgressBar: true});
                },
                complete: function () {
                    $('#loading').hide();
                }
            });
        });

        $('.lang_link').on('click', function (e) {
            e.preventDefault();
            $('.lang_link').removeClass('active');
            $('.lang_form').addClass('d-none');
            $(this).addClass('active');
            $('#' + this.id.slice(0, -5) + '-form').removeClass('d-none');
        });

        $('#reset_btn').on('click', function () {
            location.reload();
        });

        function show_min_max(data) {
            $('#min_max1_' + data + ', #min_max2_' + data).removeAttr('readonly').attr('required', true);
        }

        function hide_min_max(data) {
            $('#min_max1_' + data + ', #min_max2_' + data).val(null).trigger('change').attr('readonly', true).removeAttr('required');
        }

        $(document).on('change', '.show_min_max', function () {
            show_min_max($(this).data('count'));
        });

        $(document).on('change', '.hide_min_max', function () {
            hide_min_max($(this).data('count'));
        });

        let count = {{ count($food_variations) }};

        $('#add_new_option_button').on('click', function () {
            count++;
            const add_option_view = `
                <div class="card view_new_option mb-3">
                    <div class="card-header">
                        <label class="m-0" id="new_option_name_${count}">{{ translate('Add new') }}</label>
                    </div>
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-lg-3 col-md-6">
                                <label class="input-label text-capitalize">{{ translate('Name') }}</label>
                                <input required name="options[${count}][name]" class="form-control new_option_name" type="text" data-count="${count}">
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <div class="form-group mb-0">
                                    <label class="input-label text-capitalize">{{ translate('messages.Selection type') }}</label>
                                    <div class="resturant-type-group border">
                                        <label class="form-check form--check mr-2 mr-md-4">
                                            <input class="form-check-input show_min_max" data-count="${count}" type="radio" value="multi" name="options[${count}][type]" id="type${count}_multi" checked>
                                            <span class="form-check-label">{{ translate('Multiple') }}</span>
                                        </label>
                                        <label class="form-check form--check mr-2 mr-md-4">
                                            <input class="form-check-input hide_min_max" data-count="${count}" type="radio" value="single" name="options[${count}][type]" id="type${count}_single">
                                            <span class="form-check-label">{{ translate('Single') }}</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-lg-6">
                                <div class="row g-2">
                                    <div class="col-sm-6 col-md-4">
                                        <label class="input-label text-capitalize">{{ translate('Min') }}</label>
                                        <input id="min_max1_${count}" required name="options[${count}][min]" class="form-control" type="number" min="1">
                                    </div>
                                    <div class="col-sm-6 col-md-4">
                                        <label class="input-label text-capitalize">{{ translate('Max') }}</label>
                                        <input id="min_max2_${count}" required name="options[${count}][max]" class="form-control" type="number" min="1">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="d-md-block d-none">&nbsp;</label>
                                        <div class="d-flex align-items-center justify-content-between">
                                            <div>
                                                <input id="options_${count}_required" name="options[${count}][required]" type="checkbox">
                                                <label for="options_${count}_required" class="m-0">{{ translate('Required.') }}</label>
                                            </div>
                                            <button type="button" class="btn btn-danger btn-sm delete_input_button" title="{{ translate('Delete') }}">
                                                <i class="tio-add-to-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div id="option_price_${count}">
                            <div class="border rounded p-3 pb-0 mt-3">
                                <div id="option_price_view_${count}">
                                    <div class="row g-3 add_new_view_row_class mb-3">
                                        <div class="col-md-4 col-sm-6">
                                            <label class="input-label text-capitalize">{{ translate('Option name') }}</label>
                                            <input class="form-control" required type="text" name="options[${count}][values][0][label]">
                                        </div>
                                        <div class="col-md-4 col-sm-6">
                                            <label class="input-label text-capitalize">{{ translate('Additional price') }}</label>
                                            <input class="form-control" required type="number" min="0" step="0.01" name="options[${count}][values][0][optionPrice]">
                                        </div>
                                    </div>
                                </div>
                                <div class="pb-3" id="add_new_button_${count}">
                                    <button type="button" class="btn btn-outline-primary add_new_row_button" data-count="${count}">
                                        <i class="tio-add-circle"></i> {{ translate('Add new option') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>`;

            $('#add_new_option').append(add_option_view);
        });

        $(document).on('click', '.delete_input_button', function () {
            $(this).parents('.view_new_option').remove();
        });

        $(document).on('click', '.deleteRow', function () {
            $(this).parents('.add_new_view_row_class').remove();
        });

        $(document).on('keyup', '.new_option_name', function () {
            $('#new_option_name_' + $(this).data('count')).text($(this).val());
        });

        $(document).on('click', '.add_new_row_button', function () {
            const data = $(this).data('count');
            const countRow = 1 + $('#option_price_view_' + data).children('.add_new_view_row_class').length;
            $('#option_price_view_' + data).append(`
                <div class="row add_new_view_row_class mb-3 position-relative pt-3 pt-sm-0">
                    <div class="col-md-4 col-sm-5">
                        <label class="input-label text-capitalize">{{ translate('Option name') }}</label>
                        <input class="form-control" required type="text" name="options[${data}][values][${countRow}][label]">
                    </div>
                    <div class="col-md-4 col-sm-5">
                        <label class="input-label text-capitalize">{{ translate('Additional price') }}</label>
                        <input class="form-control" required type="number" min="0" step="0.01" name="options[${data}][values][${countRow}][optionPrice]">
                    </div>
                    <div class="col-sm-2 max-sm-absolute">
                        <label class="d-none d-sm-block">&nbsp;</label>
                        <div class="mt-1">
                            <button type="button" class="btn btn-danger btn-sm deleteRow" title="{{ translate('Delete') }}">
                                <i class="tio-add-to-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>`);
        });
    </script>
@endpush
