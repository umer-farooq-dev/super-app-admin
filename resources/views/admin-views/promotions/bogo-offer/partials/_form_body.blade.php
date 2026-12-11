@php($offer = $offer ?? null)
@php($quantity_locked = $quantity_locked ?? false)
@php($language = $language ?? getWebConfig('language'))
@php($languages = $language ?: [])
@php($lang_values = $offer ? $offer->translations->groupBy('locale')->map(fn ($rows) => $rows->pluck('value', 'key')) : collect())
@php($selected_types = $offer?->order_types ?? ['delivery', 'take_away'])
@php($min_datetime = $offer?->start_date && $offer->start_date->isPast()
    ? $offer->start_date->format('Y-m-d\TH:i')
    : now()->format('Y-m-d\TH:i'))
@php($order_type_labels = ['delivery' => translate('Home delivery'), 'take_away' => translate('Take away'), 'dine_in' => translate('Dine in')])

<div class="col-lg-8">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-gift"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('General information') }}</h2>
                <p class="tps-card__subtitle">{{ translate('The name and description customers see on this offer.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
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
                <div class="tps-field mb-3">
                    <label class="tps-field__label text-capitalize" for="default_title">
                        {{ translate('Title') }} ({{ translate('Default') }}) <span class="tps-req">*</span>
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                              data-original-title="{{ translate('messages.The offer name customers will see') }}">
                            <i class="tio-info-outined"></i>
                        </span>
                    </label>
                    <input type="text" name="title[]" id="default_title" class="form-control" maxlength="100"
                           data-counter="count_title_default" placeholder="{{ translate('Type title') }}"
                           value="{{ $offer?->getRawOriginal('title') }}">
                    <small class="tps-field__hint text-right">
                        <span id="count_title_default">{{ strlen($offer?->getRawOriginal('title') ?? '') }}</span>/100
                    </small>
                </div>
                <div class="tps-field">
                    <label class="tps-field__label text-capitalize" for="default_description">
                        {{ translate('Description') }} ({{ translate('Default') }})
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                              data-original-title="{{ translate('messages.A short description shown with the offer') }}">
                            <i class="tio-info-outined"></i>
                        </span>
                    </label>
                    <textarea name="description[]" id="default_description" class="form-control" maxlength="150" rows="3"
                              data-counter="count_desc_default"
                              placeholder="{{ translate('messages.Type about the description') }}">{{ $offer?->getRawOriginal('description') }}</textarea>
                    <small class="tps-field__hint text-right">
                        <span id="count_desc_default">{{ strlen($offer?->getRawOriginal('description') ?? '') }}</span>/150
                    </small>
                </div>
            </div>

            @foreach($languages as $lang)
                <div class="d-none lang_form" id="{{ $lang }}-form">
                    <input type="hidden" name="lang[]" value="{{ $lang }}">
                    <div class="tps-field mb-3">
                        <label class="tps-field__label text-capitalize" for="{{ $lang }}_title">
                            {{ translate('Title') }} ({{ strtoupper($lang) }})
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('messages.The offer name customers will see') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <input type="text" name="title[]" id="{{ $lang }}_title" class="form-control" maxlength="100"
                               data-counter="count_title_{{ $lang }}" placeholder="{{ translate('Type title') }}"
                               value="{{ $lang_values[$lang]['title'] ?? '' }}">
                        <small class="tps-field__hint text-right">
                            <span id="count_title_{{ $lang }}">{{ strlen($lang_values[$lang]['title'] ?? '') }}</span>/100
                        </small>
                    </div>
                    <div class="tps-field">
                        <label class="tps-field__label text-capitalize" for="{{ $lang }}_description">
                            {{ translate('Description') }} ({{ strtoupper($lang) }})
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('messages.A short description shown with the offer') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <textarea name="description[]" id="{{ $lang }}_description" class="form-control" maxlength="150" rows="3"
                                  data-counter="count_desc_{{ $lang }}"
                                  placeholder="{{ translate('messages.Type about the description') }}">{{ $lang_values[$lang]['description'] ?? '' }}</textarea>
                        <small class="tps-field__hint text-right">
                            <span id="count_desc_{{ $lang }}">{{ strlen($lang_values[$lang]['description'] ?? '') }}</span>/150
                        </small>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>

<div class="col-lg-4">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-image"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('BOGO offer image') }} <span class="text-danger">*</span></h2>
                <p class="tps-card__subtitle">{{ translate('Upload your BOGO offer image') }}</p>
            </div>
        </div>
        <div class="tps-card__body d-flex align-items-center justify-content-center">
            @include('admin-views.partials._image-uploader', [
                'id' => 'image-input',
                'name' => 'image',
                'ratio' => '3:1',
                'isRequired' => true,
                'existingImage' => $offer && $offer->image ? $offer->image_full_url : null,
                'defaultImage' => $offer && $offer->image ? $offer->image_full_url : null,
                'imageExtension' => IMAGE_EXTENSION,
                'imageFormat' => IMAGE_FORMAT,
                'maxSize' => MAX_FILE_SIZE,
            ])
        </div>
    </div>
</div>

<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-shopping-cart-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Offer rules') }}</h2>
                <p class="tps-card__subtitle">{{ translate('How many items a customer buys, how many they get free, and how often the offer can be used.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
            @if($quantity_locked)
                <div class="tps-note tps-note--warn mb-3">
                    <i class="tio-error"></i>
                    <div>
                        <p>{{ translate('Buy and get quantity cannot be changed once a store has joined this offer') }}</p>
                    </div>
                </div>
            @endif

            <div class="row g-3">
                <div class="col-lg-3 col-sm-6">
                    <div class="tps-field">
                        <label class="tps-field__label text-capitalize" for="buy_qty">
                            {{ translate('Buy item quantity') }} <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('messages.How many items the customer must buy to qualify') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <input type="number" min="1" name="buy_qty" id="buy_qty" class="form-control" placeholder="{{ translate('Ex') }}: 2"
                               value="{{ $offer?->buy_qty }}" required {{ $quantity_locked ? 'readonly' : '' }}>
                    </div>
                </div>
                <div class="col-lg-3 col-sm-6">
                    <div class="tps-field">
                        <label class="tps-field__label text-capitalize" for="get_qty">
                            {{ translate('Get item quantity') }} <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('messages.How many items the customer receives free') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <input type="number" min="1" name="get_qty" id="get_qty" class="form-control" placeholder="{{ translate('Ex') }}: 1"
                               value="{{ $offer?->get_qty }}" required {{ $quantity_locked ? 'readonly' : '' }}>
                    </div>
                </div>
                <div class="col-lg-3 col-sm-6">
                    <div class="tps-field">
                        <label class="tps-field__label text-capitalize" for="usage_limit_total">
                            {{ translate('Usage limit total') }} <span class="tps-opt">({{ translate('Optional') }})</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('messages.Total times this offer can be used across all customers') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <input type="number" min="1" name="usage_limit_total" id="usage_limit_total" class="form-control"
                               placeholder="{{ translate('Ex') }}: 100" value="{{ $offer?->usage_limit_total }}">
                    </div>
                </div>
                <div class="col-lg-3 col-sm-6">
                    <div class="tps-field">
                        <label class="tps-field__label text-capitalize" for="usage_limit_per_customer">
                            {{ translate('Usage limit per customer') }} <span class="tps-opt">({{ translate('Optional') }})</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('messages.How many times one customer can use this offer') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <input type="number" min="1" name="usage_limit_per_customer" id="usage_limit_per_customer" class="form-control"
                               placeholder="{{ translate('Ex') }}: 20" value="{{ $offer?->usage_limit_per_customer }}">
                    </div>
                </div>
            </div>

            @if(\App\Models\BogoOffer::orderTypesEnabled())
                <div class="tps-field mt-3">
                    <span class="tps-field__label text-capitalize">{{ translate('Order type') }} <span class="tps-req">*</span></span>
                    <div class="row g-3">
                        @foreach($order_type_labels as $value => $label)
                            <div class="col-md-4">
                                <label class="tps-choice tps-choice--check" @if($value === 'dine_in') data-toggle="tooltip"
                                       title="{{ translate('messages.Dine in is not supported on this platform') }}" @endif>
                                    <input type="checkbox" @if($value !== 'dine_in') name="order_types[]" @endif value="{{ $value }}"
                                           id="order_type_{{ $value }}" {{ $value === 'dine_in' ? 'disabled' : '' }}
                                           {{ in_array($value, $selected_types) ? 'checked' : '' }}>
                                    <span class="tps-choice__box">
                                        <span class="tps-choice__mark"></span>
                                        <span class="tps-choice__title">{{ $label }}</span>
                                    </span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-date-range"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Validity') }}</h2>
                <p class="tps-card__subtitle">{{ translate('When the offer starts and stops applying to orders.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
            <div class="row g-3">
                <div class="col-lg-3 col-sm-6">
                    <div class="tps-field">
                        <label class="tps-field__label text-capitalize" for="start_date">{{ translate('Start date & time') }} <span class="tps-req">*</span></label>
                        <input type="datetime-local" name="start_date" id="start_date" class="form-control"
                               min="{{ $min_datetime }}" value="{{ $offer?->start_date?->format('Y-m-d\TH:i') }}" required>
                    </div>
                </div>
                <div class="col-lg-3 col-sm-6">
                    <div class="tps-field">
                        <label class="tps-field__label text-capitalize" for="end_date">{{ translate('End date & time') }} <span class="tps-req">*</span></label>
                        <input type="datetime-local" name="end_date" id="end_date" class="form-control"
                               min="{{ $min_datetime }}" value="{{ $offer?->end_date?->format('Y-m-d\TH:i') }}" required>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
