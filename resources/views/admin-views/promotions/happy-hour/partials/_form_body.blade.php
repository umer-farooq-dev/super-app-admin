@php($hh = $happyHour ?? null)
@php($language = $language ?? getWebConfig('language'))
@php($languages = $language ?: [])
@php($lang_values = $hh ? $hh->translations->groupBy('locale')->map(fn ($rows) => $rows->pluck('value', 'key')) : collect())
@php($images = [
    ['key' => 'cover_image', 'input' => 'cover-input', 'title' => translate('Cover image'), 'ratio' => '3:1', 'col' => 'hh-upload-col--cover', 'existing' => $hh && $hh->cover_image ? $hh->cover_image_full_url : null],
    ['key' => 'icon', 'input' => 'icon-input', 'title' => translate('Icon'), 'ratio' => '1:1', 'col' => 'hh-upload-col--icon', 'existing' => $hh && $hh->icon ? $hh->icon_full_url : null],
])
@php($schedule_types = [
    'daily' => ['label' => translate('messages.Daily_Schedule'), 'icon' => 'tio-calendar'],
    'weekly' => ['label' => translate('messages.Weekly_Schedule'), 'icon' => 'tio-repeat'],
    'custom' => ['label' => translate('messages.Custom_Schedule'), 'icon' => 'tio-date-range'],
])

<div class="col-xl-7">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-time"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('General information') }}</h2>
                <p class="tps-card__subtitle">{{ translate('Enter the happy hour name add a short description and upload the cover image and icon to help customers recognize the offer') }}</p>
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
                        {{ translate('Happy hour title') }}@if(count($languages)) ({{ translate('Default') }})@endif <span class="tps-req">*</span>
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                              data-original-title="{{ translate('The name customers will see for this happy hour') }}">
                            <i class="tio-info-outined"></i>
                        </span>
                    </label>
                    <input type="text" name="title[]" id="default_title" class="form-control" maxlength="100"
                           data-counter="count_title_default" placeholder="{{ translate('Type title') }}"
                           value="{{ $hh?->getRawOriginal('title') }}">
                    <small class="tps-field__hint text-right">
                        <span id="count_title_default">{{ strlen($hh?->getRawOriginal('title') ?? '') }}</span>/100
                    </small>
                </div>
                <div class="tps-field">
                    <label class="tps-field__label text-capitalize" for="default_short_description">
                        {{ translate('Short description') }}@if(count($languages)) ({{ translate('Default') }})@endif
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                              data-original-title="{{ translate('A short line explaining what this happy hour offers') }}">
                            <i class="tio-info-outined"></i>
                        </span>
                    </label>
                    <textarea name="short_description[]" id="default_short_description" class="form-control" maxlength="150" rows="3"
                              data-counter="count_desc_default"
                              placeholder="{{ translate('messages.Type about the description') }}">{{ $hh?->getRawOriginal('short_description') }}</textarea>
                    <small class="tps-field__hint text-right">
                        <span id="count_desc_default">{{ strlen($hh?->getRawOriginal('short_description') ?? '') }}</span>/150
                    </small>
                </div>
            </div>

            @foreach($languages as $lang)
                <div class="d-none lang_form" id="{{ $lang }}-form">
                    <input type="hidden" name="lang[]" value="{{ $lang }}">
                    <div class="tps-field mb-3">
                        <label class="tps-field__label text-capitalize" for="{{ $lang }}_title">
                            {{ translate('Happy hour title') }} ({{ strtoupper($lang) }})
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('The name customers will see for this happy hour') }}">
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
                        <label class="tps-field__label text-capitalize" for="{{ $lang }}_short_description">
                            {{ translate('Short description') }} ({{ strtoupper($lang) }})
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('A short line explaining what this happy hour offers') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <textarea name="short_description[]" id="{{ $lang }}_short_description" class="form-control" maxlength="150" rows="3"
                                  data-counter="count_desc_{{ $lang }}"
                                  placeholder="{{ translate('messages.Type about the description') }}">{{ $lang_values[$lang]['short_description'] ?? '' }}</textarea>
                        <small class="tps-field__hint text-right">
                            <span id="count_desc_{{ $lang }}">{{ strlen($lang_values[$lang]['short_description'] ?? '') }}</span>/150
                        </small>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>

<div class="col-xl-5">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-image"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Images') }} <span class="tps-req">*</span></h2>
                <p class="tps-card__subtitle">{{ translate('The cover and icon customers see on this offer.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
            <div class="row hh-upload-row">
                @foreach($images as $img)
                    <div class="hh-upload-col {{ $img['col'] }}">
                        <div class="hh-upload">
                            <h3 class="hh-upload__title">{{ $img['title'] }}</h3>
                            <div class="hh-upload__box">
                                @include('admin-views.partials._image-uploader', [
                                    'id' => $img['input'],
                                    'name' => $img['key'],
                                    'isRequired' => true,
                                    'existingImage' => $img['existing'],
                                    'defaultImage' => $img['existing'],
                                    'ratio' => $img['ratio'],
                                    'textPosition' => 'bottom',
                                    'maxSize' => MAX_FILE_SIZE,
                                    'imageExtension' => IMAGE_EXTENSION,
                                    'imageFormat' => IMAGE_FORMAT,
                                ])
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-money"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('messages.Discount Setup') }}</h2>
                <p class="tps-card__subtitle">{{ translate('messages.Set the discount percentage and if needed define a minimum order amount required to apply the offer') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="tps-field">
                        <label class="tps-field__label text-capitalize" for="discount">
                            {{ translate('messages.Discount') }} <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('Percentage taken off the order while the happy hour runs') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <div class="input-group">
                            <input type="number" step="0.01" min="0" max="100" name="discount" id="discount" class="form-control"
                                   placeholder="{{ translate('Ex') }}: 5" value="{{ $hh?->discount }}" required>
                            <div class="input-group-append"><span class="input-group-text">%</span></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="tps-field">
                        <div class="hh-label-row">
                            <label class="tps-field__label mb-0 text-capitalize" for="min_order_amount">
                                {{ translate('Min order amount') }}
                                <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                      data-original-title="{{ translate('messages.Orders below this amount will not get the discount') }}">
                                    <i class="tio-info-outined"></i>
                                </span>
                            </label>
                            <label class="toggle-switch toggle-switch-sm mb-0" for="min_order_toggle">
                                <input type="checkbox" class="toggle-switch-input" id="min_order_toggle" {{ $hh && $hh->min_order_amount ? 'checked' : '' }}>
                                <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                            </label>
                        </div>
                        <input type="hidden" name="min_order_enabled" id="min_order_enabled"
                               value="{{ $hh && $hh->min_order_amount ? 1 : 0 }}">
                        <div class="input-group">
                            <input type="number" step="0.01" min="0" name="min_order_amount" id="min_order_amount"
                                   class="form-control" placeholder="{{ translate('Ex') }}: 50" value="{{ $hh?->min_order_amount }}">
                            <div class="input-group-append"><span class="input-group-text">{{ \App\CentralLogics\Helpers::currency_symbol() }}</span></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-calendar-month"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Schedule & duration setup') }}</h2>
                <p class="tps-card__subtitle">{{ translate('Choose when the happy hour offer will run by selecting a schedule type date range and time range') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
            <div class="tps-field mb-3">
                <span class="tps-field__label text-capitalize">
                    {{ translate('Offer schedule type') }} <span class="tps-req">*</span>
                    <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                          data-original-title="{{ translate('Daily repeats every day weekly repeats on chosen weekdays custom picks individual dates') }}">
                        <i class="tio-info-outined"></i>
                    </span>
                </span>
                <div class="row g-3">
                    @foreach($schedule_types as $value => $type)
                        <div class="col-md-4">
                            <label class="hh-choice" for="duration_{{ $value }}">
                                <input class="hh-choice__input duration-type" type="radio" name="duration_type" value="{{ $value }}"
                                       id="duration_{{ $value }}" {{ ($hh?->duration_type ?? 'daily') === $value ? 'checked' : '' }}>
                                <span class="hh-choice__icon"><i class="{{ $type['icon'] }}"></i></span>
                                <span>
                                    <span class="hh-choice__name">{{ $type['label'] }}</span>
                                </span>
                            </label>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="tps-note tps-note--warn mb-3">
                <i class="tio-error"></i>
                <p>{{ translate('When creating a happy hour the selected time must not overlap with an existing happy hour in the same module') }}</p>
            </div>

            <div class="hh-panel daily-block d-none">
                <div class="mb-3">
                    <h3 class="hh-panel__title">{{ translate('Select date & time') }}</h3>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="tps-field__label text-capitalize" for="daily_range_display">
                            {{ translate('Date range') }} <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('The first and last day this happy hour runs') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <div class="hh-field hh-field--range cursor-pointer">
                            <input type="text" id="daily_range_display" class="cursor-pointer"
                                   placeholder="{{ translate('Select date range') }}" readonly>
                            <i class="tio-calendar"></i>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <span class="tps-field__label text-capitalize">
                            {{ translate('messages.Time Range') }} <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('messages.Pick the start time the window always ends one hour later') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </span>
                        <div class="hh-field hh-time cursor-pointer">
                            <span class="hh-time__placeholder">{{ translate('messages.Select Time Range') }}</span>
                            <span class="hh-time__value d-none">
                                <input type="time" max="22:59" id="daily_start_time" class="start-time">
                                <span>-</span>
                                <span class="hh-time__end derived-end"></span>
                            </span>
                            <i class="tio-time"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="hh-panel weekly-block d-none">
                <div class="mb-3">
                    <h3 class="hh-panel__title">{{ translate('Select date & time') }}</h3>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="tps-field__label text-capitalize" for="weekly_range_display">
                            {{ translate('Date range') }} <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('messages.Opens the day picker where the weekdays and range are chosen') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <div class="hh-field hh-field--range cursor-pointer" id="open_weekly_modal">
                            <input type="text" id="weekly_range_display" class="cursor-pointer"
                                   placeholder="{{ translate('Select date range') }}" readonly>
                            <i class="tio-calendar"></i>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <span class="tps-field__label text-capitalize">
                            {{ translate('messages.Time Range') }} <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('messages.Pick the start time the window always ends one hour later') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </span>
                        <div class="hh-field hh-time cursor-pointer">
                            <span class="hh-time__placeholder">{{ translate('messages.Select Time Range') }}</span>
                            <span class="hh-time__value d-none">
                                <input type="time" max="22:59" id="weekly_start_time" class="start-time"
                                       value="{{ $hh && $hh->start_time ? substr($hh->start_time, 0, 5) : '' }}">
                                <span>-</span>
                                <span class="hh-time__end derived-end"></span>
                            </span>
                            <i class="tio-time"></i>
                        </div>
                    </div>
                </div>

                <p class="mb-0 mt-3 fs-13" id="weekly_summary"></p>
            </div>

            <div class="hh-panel custom-block d-none">
                <div class="row g-3">
                    <div class="col-lg-5">
                        <h3 class="hh-panel__title">{{ translate('Select date & time') }}</h3>
                    </div>

                    <div class="col-lg-7">
                        <label class="tps-field__label text-capitalize" for="custom_range_display">
                            {{ translate('Select date & time') }} <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="top"
                                  data-original-title="{{ translate('messages.Opens the calendar where each date gets its own start time') }}">
                                <i class="tio-info-outined"></i>
                            </span>
                        </label>
                        <div class="hh-field hh-field--range cursor-pointer" id="open_custom_modal">
                            <input type="text" id="custom_range_display" class="cursor-pointer"
                                   placeholder="{{ translate('Select date & time range') }}" readonly>
                            <i class="tio-calendar"></i>
                        </div>

                        <div id="custom_summary_wrap" class="d-none mt-2">
                            <p class="mb-2 fs-13">
                                <strong id="custom_count">0</strong>
                                <span class="opacity-75">{{ translate('messages.days_selected') }}</span>
                            </p>
                            <p class="hh-summary__title">
                                {{ translate('Selected days & time') }} (<span id="custom_count_title">0</span>)
                            </p>
                            <div class="hh-panel hh-panel--plain p-0 py-2" id="custom_summary_list"></div>
                        </div>
                    </div>
                </div>
            </div>

            <input type="hidden" name="date_range" id="date_range_input">
            <input type="hidden" name="start_time" id="start_time_input">
            <input type="hidden" name="weekly_days" id="weekly_days_input">
            <input type="hidden" name="is_permanent" id="is_permanent_input" value="0">
            <input type="hidden" name="custom_days" id="custom_days_input">
            <input type="hidden" name="custom_times" id="custom_times_input">
        </div>
    </div>
</div>
