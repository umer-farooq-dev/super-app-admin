@php($plan_type = $plan?->plan_type ?? 'paid')
@php($plan_types = [
    'paid' => ['title' => translate('Paid')],
    'free_trial' => ['title' => translate('Free trial')],
])

<div class="tps-drawer__body">
    <div class="tps-drawer__section">
        <p class="tps-group__label">{{ translate('Plan type') }}</p>
        <div class="row g-3">
            @foreach ($plan_types as $type_value => $type)
                <div class="col-6">
                    <label class="tps-choice">
                        <input type="radio" name="plan_type" class="pro-plan-type" value="{{ $type_value }}"
                            {{ $plan_type === $type_value ? 'checked' : '' }}>
                        <span class="tps-choice__box">
                            <span class="tps-choice__mark"></span>
                            <span>
                                <span class="tps-choice__title">{{ $type['title'] }}</span>
                            </span>
                        </span>
                    </label>
                </div>
            @endforeach
        </div>
    </div>

    <div class="tps-drawer__section">
        <p class="tps-group__label">{{ translate('Plan name') }}</p>
        <div class="tps-drawer__panel">
            @if ($language ?? null)
                <div class="js-nav-scroller hs-nav-scroller-horizontal">
                    <ul class="nav nav-tabs mb-3 border-0">
                        <li class="nav-item">
                            <a class="nav-link lang_link active" href="#" id="default-link{{ $suffix }}">{{ translate('Default') }}</a>
                        </li>
                        @foreach ($language as $lang)
                            <li class="nav-item">
                                <a class="nav-link lang_link" href="#" id="{{ $lang }}-link{{ $suffix }}">
                                    {{ \App\CentralLogics\Helpers::get_language_name($lang) }} ({{ strtoupper($lang) }})
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <input type="hidden" name="lang[]" value="default">
            <div class="lang_form" id="default-form{{ $suffix }}">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="plan_name_default{{ $suffix }}">
                        {{ translate('Plan name') }} ({{ translate('Default') }})
                        <span class="tps-req">*</span>
                    </label>
                    <input type="text" name="plan_name[]" id="plan_name_default{{ $suffix }}" maxlength="70"
                        class="form-control plan-name-default"
                        value="{{ $plan?->getRawOriginal('plan_name') }}"
                        placeholder="{{ translate('Ex') }}: Monthly plan">
                    <small class="tps-field__hint text-right pro-plan-name-counter">0 / 70</small>
                </div>
            </div>

            @foreach ($language ?? [] as $lang)
                <input type="hidden" name="lang[]" value="{{ $lang }}">
                <div class="d-none lang_form" id="{{ $lang }}-form{{ $suffix }}">
                    <div class="tps-field form-group mb-0">
                        <label class="tps-field__label" for="plan_name_{{ $lang }}{{ $suffix }}">
                            {{ translate('Plan name') }} ({{ strtoupper($lang) }})
                        </label>
                        <input type="text" name="plan_name[]" id="plan_name_{{ $lang }}{{ $suffix }}" maxlength="70"
                            data-locale="{{ $lang }}"
                            class="form-control plan-name-lang"
                            value="{{ $plan?->translations->where('key', 'plan_name')->where('locale', $lang)->first()?->value }}"
                            placeholder="{{ translate('Ex') }}: Monthly plan">
                        <small class="tps-field__hint text-right pro-plan-name-counter">0 / 70</small>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="tps-drawer__section">
        <p class="tps-group__label">{{ translate('Pricing') }}</p>
        <div class="tps-drawer__panel">
            <div class="row g-3">
                <div class="col-sm-6">
                    <div class="tps-field form-group mb-0">
                        <label class="tps-field__label" for="plan_price{{ $suffix }}">
                            {{ translate('Plan price') }}
                            <span class="tps-req">*</span>
                        </label>
                        <div class="input-group">
                            <input type="number" name="price" id="plan_price{{ $suffix }}" min="0"
                                step="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}"
                                class="form-control" value="{{ $plan?->price }}"
                                placeholder="{{ translate('Ex') }}: 9.99" required>
                            <div class="input-group-append">
                                <span class="input-group-text">{{ \App\CentralLogics\Helpers::currency_symbol() }}</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="tps-field form-group mb-0">
                        <label class="tps-field__label" for="plan_duration{{ $suffix }}">
                            {{ translate('Duration') }}
                            <span class="tps-req">*</span>
                        </label>
                        <div class="input-group">
                            <input type="number" name="duration" id="plan_duration{{ $suffix }}" min="1" max="3650"
                                class="form-control" value="{{ $plan?->duration }}"
                                placeholder="{{ translate('Ex') }}: 30" required>
                            <div class="input-group-append">
                                <span class="input-group-text">{{ translate('days') }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <small class="tps-field__hint">
                {{ translate('Maximum duration') }}: {{ \Carbon\CarbonInterval::years(10)->forHumans() }}
            </small>
        </div>
    </div>
</div>

<div class="custom-offcanvas-footer tps-drawer__foot">
    <button type="button" class="btn btn--reset pro-plan-reset"><i class="tio-refresh"></i> {{ translate('Reset') }}</button>
    <button type="submit" class="btn btn--primary"><i class="{{ $submitIcon }}"></i> {{ $submitLabel }}</button>
</div>
