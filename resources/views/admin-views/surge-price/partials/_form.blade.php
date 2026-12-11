<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-file-text-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Basic information') }}</h2>
                <p class="tps-card__subtitle">{{ translate('messages.Configure the basic details of the surge pricing rule.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
                @if ($languages)
                    <div class="js-nav-scroller hs-nav-scroller-horizontal">
                        <ul class="nav nav-tabs mb-3 border-0">
                            <li class="nav-item">
                                <a class="nav-link lang_link active" href="#"
                                    id="default-link">{{ translate('messages.Default') }}</a>
                            </li>
                            @foreach ($languages as $language)
                                <li class="nav-item">
                                    <a class="nav-link lang_link" href="#"
                                        id="{{ $language['code'] }}-link">{{ $language['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @foreach ($languages ? array_merge([['code' => 'default', 'suffix' => translate('messages.Default')]], array_map(fn ($l) => ['code' => $l['code'], 'suffix' => strtoupper($l['code'])], $languages)) : [['code' => 'default', 'suffix' => translate('messages.Default')]] as $index => $tab)
                    <div class="{{ $index === 0 ? '' : 'd-none' }} lang_form" id="{{ $tab['code'] }}-form">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="surge_price_name_{{ $tab['code'] }}">
                                        {{ translate('Surge price name') }} ({{ $tab['suffix'] }})
                                        @if ($index === 0)
                                            <span class="tps-req">*</span>
                                        @endif
                                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                            data-original-title="{{ translate('messages.A label for your own reference. It identifies this surge in the list and is never shown to customers.') }}"><i
                                                class="tio-info"></i></span>
                                    </label>
                                    <input type="text" name="surge_price_name[]" id="surge_price_name_{{ $tab['code'] }}"
                                        class="form-control" maxlength="191"
                                        placeholder="{{ translate('messages.Type your surge price name') }}"
                                        value="{{ $tab['code'] === 'default' ? old('surge_price_name.0', $surge?->getRawOriginal('surge_price_name')) : ($translated[$tab['code']]['surge_price_name'] ?? '') }}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="tps-field form-group mb-0">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <label class="tps-field__label mb-0" for="customer_note_{{ $tab['code'] }}">
                                            {{ translate('Note for customer') }} ({{ $tab['suffix'] }})
                                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('messages.Shown to the customer at checkout to explain why delivery costs more right now.') }}"><i
                                                    class="tio-info"></i></span>
                                        </label>
                                        @if ($index === 0)
                                            <label class="toggle-switch toggle-switch-sm mb-0" for="customer_note_status">
                                                <input type="checkbox" class="toggle-switch-input" name="customer_note_status"
                                                    id="customer_note_status" value="1" {{ $noteEnabled ? 'checked' : '' }}>
                                                <span class="toggle-switch-label">
                                                    <span class="toggle-switch-indicator"></span>
                                                </span>
                                            </label>
                                        @endif
                                    </div>
                                    <textarea name="customer_note[]" id="customer_note_{{ $tab['code'] }}" rows="2"
                                        class="form-control" maxlength="50"
                                        {{ $index === 0 && $noteEnabled ? 'required' : '' }}
                                        placeholder="{{ translate('messages.Type about the description') }}">{{ $tab['code'] === 'default' ? old('customer_note.0', $surge?->getRawOriginal('customer_note')) : ($translated[$tab['code']]['customer_note'] ?? '') }}</textarea>
                                    <div class="text-right"><span class="surge-char-count">0/50</span></div>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="{{ $tab['code'] }}">
                    </div>
                @endforeach
        </div>
    </div>
</div>

<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-trending-up"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Zone, module & surge price setup') }}</h2>
                <p class="tps-card__subtitle">{{ translate('messages.Choose where this surge pricing rule will be applied.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="tps-field__label" for="zone_id">{{ translate('Choose zone') }}
                            <span class="tps-req">*</span>
                        </label>
                        <select name="zone_id" id="zone_id" class="form-control js-select2-custom">
                            @foreach ($zones as $zone)
                                <option value="{{ $zone->id }}" {{ $selectedZoneId == $zone->id ? 'selected' : '' }}>
                                    {{ $zone->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="tps-field__label" for="module_ids">{{ translate('Choose module') }}
                            <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                data-original-title="{{ translate('messages.The modules this surge applies to in the chosen zone.') }}"><i
                                    class="tio-info"></i></span>
                        </label>
                        <select name="module_ids[]" id="module_ids" class="form-control js-select2-custom" multiple
                            data-hs-select2-options='@json(["placeholder" => translate('Choose module'), "closeOnSelect" => false, "tags" => false], JSON_HEX_APOS)'>
                            @foreach ($modules as $module)
                                <option value="{{ $module->id }}" {{ in_array($module->id, $selectedModuleIds) ? 'selected' : '' }}>
                                    {{ $module->module_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="tps-field__label" for="price">{{ translate('Price increase rate') }}
                            <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                data-original-title="{{ translate('messages.How much the delivery charge is raised by while the surge is running.') }}"><i
                                    class="tio-info"></i></span>
                        </label>
                        <div class="surge-rate">
                            <input type="number" step="0.01" min="0" name="price" id="price"
                                class="form-control surge-rate__value"
                                placeholder="{{ translate('Ex') }}: 50" value="{{ $price }}">
                            <select name="price_type" id="price_type" class="surge-rate__unit">
                                <option value="percent" {{ $priceType === 'percent' ? 'selected' : '' }}>%</option>
                                <option value="amount" {{ $priceType === 'amount' ? 'selected' : '' }}>
                                    {{ $currencySymbol }}</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="rule-hint mt-3">
                    <img src="{{ asset('public/assets/admin/img/svg/bulb.svg') }}" class="svg" alt="">
                    <span>{{ translate('messages.A surge price can share a zone and module with another one, but not an overlapping duration.') }}</span>
                </div>
        </div>
    </div>
</div>

@include('admin-views.surge-price.partials._duration')

<div class="col-12 tps-actions--sticky">
    <div class="tps-card">
        <div class="tps-card__foot">
            <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
            <button type="submit" class="btn btn--primary call-demo min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
        </div>
    </div>
</div>
