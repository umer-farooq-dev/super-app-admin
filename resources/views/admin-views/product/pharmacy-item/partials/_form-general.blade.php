<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('General Setup') }}</h2>
            </div>
            <div class="tps-card__aside">
                @include('admin-views.product.pharmacy-item.partials._ai-button', [
                    'class' => 'general_setup_auto_fill',
                    'route' => route('admin.product.general-setup-auto-fill'),
                    'error' => translate('messages.Please provide an item name and description so the AI can generate suitable data.'),
                ])
            </div>
        </div>
        <div class="tps-card__body">
            <div class="row g-3">
                <div class="col-sm-6 col-lg-4">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="category_id">{{ translate('Main Category') }} <span class="text-danger">*</span></label>
                        <select name="category_id" id="category_id" class="form-control"
                            data-placeholder="{{ translate('messages.Select Category') }}" required>
                            @if ($categories['main'])
                                <option value="{{ $categories['main']->id }}" selected>{{ $categories['main']->name }}</option>
                            @endif
                        </select>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="sub-categories">{{ translate('Main Sub Category') }}</label>
                        <select name="sub_category_id" id="sub-categories" class="form-control"
                            data-placeholder="{{ translate('messages.Select Sub Category') }}">
                            @if ($categories['sub'])
                                <option value="{{ $categories['sub']->id }}" selected>{{ $categories['sub']->name }}</option>
                            @endif
                        </select>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="strength">{{ translate('Strength') }} <span class="text-danger">*</span></label>
                        <input type="text" name="strength" id="strength" class="form-control" maxlength="100"
                            placeholder="{{ translate('messages.Enter Strength') }}"
                            value="{{ old('strength', $item?->pharmacy_item_details?->strength) }}" required>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="condition_id">{{ translate('Suitable For') }}</label>
                        <select name="condition_id" id="condition_id" class="form-control"
                            data-placeholder="{{ translate('messages.Select Condition') }}">
                            @if ($item?->pharmacy_item_details?->common_condition)
                                <option value="{{ $item->pharmacy_item_details->common_condition_id }}" selected>{{ $item->pharmacy_item_details->common_condition->name }}</option>
                            @endif
                        </select>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="manufacturer">{{ translate('messages.Manufacturer') }}</label>
                        <input type="text" name="manufacturer" id="manufacturer" class="form-control" maxlength="191"
                            placeholder="{{ translate('messages.Enter manufacturer name') }}"
                            value="{{ old('manufacturer', $item?->pharmacy_item_details?->manufacturer) }}">
                    </div>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="medicine_form_id">{{ translate('Medicine Form') }}</label>
                        <select name="medicine_form_id" id="medicine_form_id" class="form-control js-select2-custom">
                            <option value="" disabled {{ old('medicine_form_id', $item?->pharmacy_item_details?->medicine_form_id) ? '' : 'selected' }}>{{ translate('messages.Select Medicine Form') }}</option>
                            @foreach ($medicineForms as $medicineForm)
                                <option value="{{ $medicineForm->id }}" {{ old('medicine_form_id', $item?->pharmacy_item_details?->medicine_form_id) == $medicineForm->id ? 'selected' : '' }}>{{ $medicineForm->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="generic_name_input">{{ translate('Generic Name') }}</label>
                        <input type="text" name="generic_name" id="generic_name_input" class="form-control" maxlength="191"
                            list="generic-name-options" autocomplete="off"
                            placeholder="{{ translate('messages.Ex') }}: {{ translate('Paracetamol') }}"
                            value="{{ old('generic_name', $item?->generic->first()?->generic_name) }}">
                        <datalist id="generic-name-options">
                            @foreach ($genericNames as $genericName)
                                <option value="{{ $genericName->generic_name }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-4 d-flex align-items-end">
                    <label class="form-control d-flex justify-content-between align-items-center mb-0 cursor-pointer" for="is_basic_medicine">
                        <span>{{ translate('Is Basic Medicine') }}</span>
                        <input type="checkbox" name="basic" id="is_basic_medicine" value="1"
                            {{ old('basic', $item?->pharmacy_item_details?->is_basic) ? 'checked' : '' }}>
                    </label>
                </div>
                <div class="col-sm-6 col-lg-4 d-flex align-items-end">
                    <label class="form-control d-flex justify-content-between align-items-center mb-0 cursor-pointer" for="prescription_required">
                        <span>{{ translate('Is Prescription Required') }}</span>
                        <input type="checkbox" name="is_prescription_required" id="prescription_required" value="1"
                            {{ old('is_prescription_required', $item?->pharmacy_item_details?->is_prescription_required) ? 'checked' : '' }}>
                    </label>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Unit & Pricing') }}</h2>
            </div>
            <div class="tps-card__aside">
                @include('admin-views.product.pharmacy-item.partials._ai-button', [
                    'class' => 'price_others_auto_fill',
                    'route' => route('admin.product.price-others-auto-fill'),
                    'error' => translate('messages.Please provide an item name and description so the AI can generate suitable data.'),
                ])
            </div>
        </div>
        <div class="tps-card__body">
            <div class="row g-3">
                <div class="{{ $taxSetup['productWiseTax'] ? 'col-sm-6 col-lg-3' : 'col-sm-4' }}">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="unit">{{ translate('Unit') }}</label>
                        <select name="unit" id="unit" class="form-control js-select2-custom">
                            <option value="" disabled {{ old('unit', $item?->unit_id) ? '' : 'selected' }}>{{ translate('messages.Select Unit') }}</option>
                            @foreach ($units as $unit)
                                <option value="{{ $unit->id }}" {{ old('unit', $item?->unit_id) == $unit->id ? 'selected' : '' }}>{{ $unit->unit }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="{{ $taxSetup['productWiseTax'] ? 'col-sm-6 col-lg-3' : 'col-sm-4' }}">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="unit_value">{{ translate('Unit Value') }}</label>
                        <input type="text" name="unit_value" id="unit_value" class="form-control" maxlength="191"
                            placeholder="{{ translate('messages.Enter quantity per unit (e.g. 10)') }}"
                            value="{{ old('unit_value', $item?->pharmacy_item_details?->unit_value) }}">
                    </div>
                </div>
                <div class="{{ $taxSetup['productWiseTax'] ? 'col-sm-6 col-lg-3' : 'col-sm-4' }}">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="unit_price">{{ translate('Base Price') }} ({{ \App\CentralLogics\Helpers::currency_symbol() }}) <span class="text-danger">*</span></label>
                        <input type="number" name="price" id="unit_price" class="form-control" min="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}" max="999999999" step="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}"
                            placeholder="{{ translate('messages.Ex') }}: 100" value="{{ old('price', $item?->price) }}" required>
                    </div>
                </div>
                @if ($taxSetup['productWiseTax'])
                    <div class="col-sm-6 col-lg-3">
                        <div class="form-group mb-0 error-wrapper">
                            <label class="input-label" for="tax_ids">{{ translate('Select Tax Rate') }}</label>
                            <select name="tax_ids[]" id="tax_ids" class="form-control js-select2-custom" multiple
                                data-placeholder="{{ translate('Select Tax Rate') }}">
                                @foreach ($taxSetup['taxVats'] as $taxVat)
                                    <option value="{{ $taxVat->id }}" {{ in_array($taxVat->id, old('tax_ids', $taxVatIds) ?? []) ? 'selected' : '' }}>{{ $taxVat->name }} ({{ $taxVat->tax_rate }}%)</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
