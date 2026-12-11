@php
    $cashback = $cashback ?? null;
    $currencySymbol = \App\CentralLogics\Helpers::currency_symbol();
    $cashbackType = old('cashback_type', $cashback?->cashback_type ?? 'percentage');
    $isPercentage = $cashbackType !== 'amount';
    $customerIds = $cashback ? (json_decode($cashback->customer_id ?? '[]', true) ?: []) : (array) old('customer_id', []);
    $translated = [];

    foreach ($cashback?->translations ?? [] as $translation) {
        $translated[$translation->locale][$translation->key] = $translation->value;
    }
@endphp

<div class="tps-card tps-card--sticky-foot">
    <div class="tps-card__body">
        <div class="tps-group">
            <p class="tps-group__label">{{ translate('Offer details') }}</p>

            @if ($language)
                <ul class="nav nav-tabs mb-3 border-0">
                    <li class="nav-item">
                        <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('Default') }}</a>
                    </li>
                    @foreach ($language as $lang)
                        <li class="nav-item">
                            <a class="nav-link lang_link" href="#" id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="row g-3">
                <div class="col-12">
                    <div class="lang_form" id="default-form">
                        <div class="tps-field error-wrapper">
                            <label class="tps-field__label" for="default_title">
                                {{ translate('messages.Title') }} ({{ translate('Default') }})
                                <span class="tps-req">*</span>
                            </label>
                            <input type="text" name="title[]" id="default_title" class="form-control" maxlength="191"
                                placeholder="{{ translate('messages.Ex') . ': ' . translate('Eid dhamaka') }}"
                                value="{{ old('title.0', $cashback?->getRawOriginal('title')) }}">
                        </div>
                        <input type="hidden" name="lang[]" value="default">
                    </div>
                    @foreach ($language ?? [] as $key => $lang)
                        <div class="d-none lang_form" id="{{ $lang }}-form">
                            <div class="tps-field error-wrapper">
                                <label class="tps-field__label" for="{{ $lang }}_title">
                                    {{ translate('messages.Title') }} ({{ strtoupper($lang) }})
                                    <span class="tps-opt">({{ translate('Optional') }})</span>
                                </label>
                                <input type="text" name="title[]" id="{{ $lang }}_title" class="form-control" maxlength="191"
                                    placeholder="{{ translate('messages.Ex') . ': ' . translate('Eid dhamaka') }}"
                                    value="{{ old('title.' . ($key + 1), $translated[$lang]['title'] ?? '') }}">
                                <small class="tps-field__hint">{{ translate('Leave it empty to fall back to the default title.') }}</small>
                            </div>
                            <input type="hidden" name="lang[]" value="{{ $lang }}">
                        </div>
                    @endforeach
                </div>

                <div class="col-12">
                    <div class="tps-field pickup-zone-tag error-wrapper">
                        <label class="tps-field__label" for="select_customer">
                            {{ translate('Customers') }} <span class="tps-req">*</span>
                        </label>
                        <select name="customer_id[]" id="select_customer" required multiple="multiple"
                            class="form-control multiple-select2"
                            data-ajax-url="{{ route('admin.users.customer.select-list', ['all' => 1]) }}"
                            data-placeholder="{{ translate('Select customer') }}">
                            <option value="all" @selected(in_array('all', $customerIds, true))>{{ translate('All customers') }}</option>
                            @foreach ($selected_customers as $user)
                                <option class="select_customer_option" value="{{ $user->id }}" selected>{{ $user->f_name . ' ' . $user->l_name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="tps-group">
            <p class="tps-group__label">{{ translate('Cashback value') }}</p>

            <div class="row g-3">
                <div class="col-md-6">
                    <div class="tps-field">
                        <span class="tps-field__label">{{ translate('Cashback type') }} <span class="tps-req">*</span></span>
                        <div class="tps-seg">
                            <input type="radio" id="cashback_type_percentage" name="cashback_type" value="percentage"
                                class="js-cashback-type" @checked($isPercentage)>
                            <label for="cashback_type_percentage">{{ translate('messages.percentage') }} (%)</label>
                            <input type="radio" id="cashback_type_amount" name="cashback_type" value="amount"
                                class="js-cashback-type" @checked(!$isPercentage)>
                            <label for="cashback_type_amount">{{ translate('Amount') }} ({{ $currencySymbol }})</label>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="tps-field error-wrapper">
                        <label class="tps-field__label" for="cashback_amount">
                            {{ translate('Cashback amount') }}
                            <span class="cbk-unit" id="cashback_unit">{{ $isPercentage ? '(%)' : '(' . $currencySymbol . ')' }}</span>
                            <span class="tps-req">*</span>
                        </label>
                        <input type="number" name="cashback_amount" id="cashback_amount" class="form-control" required
                            min="0.01" step="0.01" max="{{ $isPercentage ? '100' : '999999999999.99' }}"
                            placeholder="{{ translate('messages.Ex') . ': 10' }}"
                            value="{{ old('cashback_amount', $cashback?->cashback_amount) }}">
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="tps-field error-wrapper">
                        <label class="tps-field__label" for="min_purchase">
                            {{ translate('Minimum purchase') }} ({{ $currencySymbol }})
                            <span class="tps-req">*</span>
                        </label>
                        <input type="number" name="min_purchase" id="min_purchase" class="form-control" required
                            min="0" step="0.01" max="999999999999.99"
                            placeholder="{{ translate('messages.Ex') . ': 100' }}"
                            value="{{ old('min_purchase', $cashback?->min_purchase) }}">
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="tps-field error-wrapper">
                        <label class="tps-field__label" for="max_discount">
                            {{ translate('Maximum cashback') }} ({{ $currencySymbol }})
                            <span class="tps-req" id="max_discount_req">*</span>
                        </label>
                        <input type="number" name="max_discount" id="max_discount" class="form-control"
                            min="0.01" step="0.01" max="999999999999.99"
                            placeholder="{{ translate('messages.Ex') . ': 100' }}"
                            value="{{ $isPercentage ? old('max_discount', $cashback?->max_discount ?: null) : '' }}"
                            {{ $isPercentage ? 'required' : 'disabled' }}>
                    </div>
                </div>
            </div>
        </div>

        <div class="tps-group">
            <p class="tps-group__label">{{ translate('Usage and validity') }}</p>

            <div class="row g-3">
                <div class="col-md-4">
                    <div class="tps-field error-wrapper">
                        <label class="tps-field__label" for="same_user_limit">
                            {{ translate('Uses per customer') }} <span class="tps-req">*</span>
                        </label>
                        <input type="number" name="same_user_limit" id="same_user_limit" class="form-control" required
                            min="1" step="1" max="9999999"
                            placeholder="{{ translate('messages.Ex') . ': 5' }}"
                            value="{{ old('same_user_limit', $cashback?->same_user_limit) }}">
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="tps-field error-wrapper">
                        <label class="tps-field__label" for="date_from">
                            {{ translate('Start date') }} <span class="tps-req">*</span>
                        </label>
                        <input type="date" name="start_date" id="date_from" class="form-control" required
                            value="{{ old('start_date', $cashback?->start_date ? \Carbon\Carbon::parse($cashback->start_date)->format('Y-m-d') : null) }}">
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="tps-field error-wrapper">
                        <label class="tps-field__label" for="date_to">
                            {{ translate('End date') }} <span class="tps-req">*</span>
                        </label>
                        <input type="date" name="end_date" id="date_to" class="form-control" required
                            value="{{ old('end_date', $cashback?->end_date ? \Carbon\Carbon::parse($cashback->end_date)->format('Y-m-d') : null) }}">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="tps-card__foot">
        <button type="reset" id="reset_btn" class="btn btn--reset min-w-120px">
            <i class="tio-refresh"></i> {{ translate('messages.Reset') }}
        </button>
        <button type="submit" class="btn btn--primary min-w-120px">
            <i class="{{ $submitIcon }}"></i> {{ $submitLabel }}
        </button>
    </div>
</div>
