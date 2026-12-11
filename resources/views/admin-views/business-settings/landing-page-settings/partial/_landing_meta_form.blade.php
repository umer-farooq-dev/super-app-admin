@php
    $meta_store = $meta_store ?? null;
    if ($meta_store) {
        $meta_title = (string) $meta_store->meta_title;
        $meta_description = (string) $meta_store->meta_description;
        $meta_image = $meta_store->meta_image ? $meta_store->meta_image_full_url : '';
        $meta_data = is_string($meta_store->meta_data) ? (json_decode($meta_store->meta_data, true) ?: []) : ($meta_store->meta_data ?? []);
    } else {
        $meta_title = isset($landingData['meta_title']) ? (string) $landingData['meta_title']->getRawOriginal('value') : '';
        $meta_description = isset($landingData['meta_description']) ? (string) $landingData['meta_description']->getRawOriginal('value') : '';
        $meta_image_value = isset($landingData['meta_image']) ? $landingData['meta_image']->getRawOriginal('value') : null;
        $meta_image = $meta_image_value ? \App\CentralLogics\Helpers::get_full_url('landing/meta_image', $meta_image_value, $landingData['meta_image']->storage[0]->value ?? 'public', 'aspect_1') : '';
        $meta_data = isset($landingData['meta_data']) ? (json_decode($landingData['meta_data']->getRawOriginal('value'), true) ?: []) : [];
    }
    $is_indexed = (string) ($meta_data['meta_index'] ?? '1') !== '0';
    $business_name = $meta_store?->name ?? (\App\CentralLogics\Helpers::get_business_settings('business_name') ?? '');
    $site_url = $site_url ?? null;
    $site_host = $site_url ? (parse_url($site_url, PHP_URL_HOST) ?: $site_url) : null;
    $fallback_title = $business_name ?: ($site_host ?? '');
    $directives = [
        'meta_no_follow' => ['value' => 'nofollow', 'title' => translate('No follow'), 'desc' => translate('Prevents search engines from following links on this page')],
        'meta_no_image_index' => ['value' => 'noimageindex', 'title' => translate('No image index'), 'desc' => translate('Prevent images from being listed or indexed by search engines')],
        'meta_no_archive' => ['value' => 'noarchive', 'title' => translate('No archive'), 'desc' => translate("Instruct search engines not to display this webpage's cached or saved version")],
        'meta_no_snippet' => ['value' => 'nosnippet', 'title' => translate('No snippet'), 'desc' => translate("Instruct search engines not to show a summary or snippet of this webpage's content in search results.")],
    ];
    $image_preview_sizes = ['large' => translate('large'), 'medium' => translate('medium'), 'small' => translate('small')];
@endphp
<form id="landing-meta-form" class="row g-3" action="{{ $action }}" method="POST" enctype="multipart/form-data"
      data-fallback-title="{{ $fallback_title }}"
      data-fallback-description="{{ translate('Your meta description will appear here.') }}"
      data-label-short="{{ translate('Too short') }}"
      data-label-good="{{ translate('Good length') }}"
      data-label-long="{{ translate('Too long') }}">
    @csrf
    <div class="col-xl-8">
        <div class="tps-card">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-search"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Meta data setup') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Include meta information to improve search engine visibility and social media sharing') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="tps-field mb-4">
                    <label for="meta_title" class="tps-field__label">{{ translate('Meta title') }}</label>
                    <input type="text" id="meta_title" name="meta_title" class="form-control" maxlength="100"
                           data-recommended-min="30" data-recommended-max="60"
                           value="{{ $meta_title }}" placeholder="{{ translate('Type meta title') }}">
                    <div class="lmd-count">
                        <span class="tps-field__hint">{{ translate('Recommended length') }}: 30–60</span>
                        <span class="lmd-count__meter">
                            <span class="tps-pill d-none" data-length-for="meta_title"></span>
                            <span class="text-counting">{{ mb_strlen($meta_title) }}/100</span>
                        </span>
                    </div>
                    @unless ($meta_store)
                        <span class="tps-field__hint">{{ translate('Leave empty to use the business name.') }}</span>
                    @endunless
                </div>

                <div class="tps-field mb-4">
                    <label for="meta_description" class="tps-field__label">{{ translate('Meta description') }}</label>
                    <textarea id="meta_description" name="meta_description" class="form-control" rows="4" maxlength="200"
                              data-recommended-min="120" data-recommended-max="160"
                              placeholder="{{ translate('Type a short meta description') }}">{{ $meta_description }}</textarea>
                    <div class="lmd-count">
                        <span class="tps-field__hint">{{ translate('Recommended character range') }}: 120–160</span>
                        <span class="lmd-count__meter">
                            <span class="tps-pill d-none" data-length-for="meta_description"></span>
                            <span class="text-counting">{{ mb_strlen($meta_description) }}/200</span>
                        </span>
                    </div>
                </div>

                <div class="lmd-image">
                    @include('admin-views.partials._image-uploader', [
                        'name' => 'meta_image',
                        'id' => 'meta_data_image',
                        'existingImage' => $meta_image,
                        'ratio' => '2:1',
                        'textPosition' => 'bottom',
                    ])
                    <div class="lmd-image__text">
                        <h3>{{ translate('Meta image') }}</h3>
                        <ul>
                            <li>{{ translate('Upload a rectangular image') }}</li>
                            <li>{{ translate('Recommended size') }}: 1200 × 600 px</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="tps-card lmd-preview">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-visible"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Live preview') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('How the page looks in search results and when it is shared.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <p class="lmd-preview__label"><i class="tio-search"></i> {{ translate('Search result') }}</p>
                <div class="lmd-serp">
                    <div class="lmd-serp__site">
                        <span class="lmd-serp__favicon">{{ mb_substr($fallback_title, 0, 1) }}</span>
                        <span class="lmd-serp__site-text">
                            <span class="lmd-serp__name">{{ $fallback_title }}</span>
                            @if($site_url)
                                <span class="lmd-serp__url">{{ $site_url }}</span>
                            @endif
                        </span>
                    </div>
                    <h3 class="lmd-serp__title" data-preview="title">{{ $meta_title ?: $fallback_title }}</h3>
                    <p class="lmd-serp__desc {{ $meta_description ? '' : 'is-placeholder' }}" data-preview="description">{{ $meta_description ?: translate('Your meta description will appear here.') }}</p>
                </div>

                <p class="lmd-preview__label"><i class="tio-share"></i> {{ translate('Social share') }}</p>
                <div class="lmd-social">
                    <div class="lmd-social__media">
                        <img id="lmd_preview_image" src="{{ $meta_image }}" alt="" @if(!$meta_image) hidden @endif>
                        <span id="lmd_preview_image_empty" class="lmd-social__empty" @if($meta_image) hidden @endif>
                            <i class="tio-image"></i>
                            {{ translate('Meta image') }}
                        </span>
                    </div>
                    <div class="lmd-social__body">
                        @if($site_host)
                            <span class="lmd-social__domain">{{ $site_host }}</span>
                        @endif
                        <h3 class="lmd-social__title" data-preview="title">{{ $meta_title ?: $fallback_title }}</h3>
                        <p class="lmd-social__desc {{ $meta_description ? '' : 'is-placeholder' }}" data-preview="description">{{ $meta_description ?: translate('Your meta description will appear here.') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="tps-card">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-robot"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Search engine indexing') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Control whether search engines list this page and what they may show.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="tps-group">
                    <p class="tps-group__label">{{ translate('Visibility') }}</p>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="tps-choice">
                                <input type="radio" name="meta_index" value="1" {{ $is_indexed ? 'checked' : '' }}>
                                <span class="tps-choice__box">
                                    <span class="tps-choice__mark"></span>
                                    <span>
                                        <span class="tps-choice__title">{{ translate('Index') }}</span>
                                        <span class="tps-choice__desc">{{ translate('Allow search engines to show this page') }}</span>
                                    </span>
                                </span>
                            </label>
                        </div>
                        <div class="col-sm-6">
                            <label class="tps-choice">
                                <input type="radio" name="meta_index" value="0" {{ $is_indexed ? '' : 'checked' }}>
                                <span class="tps-choice__box">
                                    <span class="tps-choice__mark"></span>
                                    <span>
                                        <span class="tps-choice__title">{{ translate('No index') }}</span>
                                        <span class="tps-choice__desc">{{ translate('Keeps this page out of search engine indexes and results.') }}</span>
                                    </span>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="tps-group">
                    <p class="tps-group__label">{{ translate('Crawler directives') }}</p>
                    <div class="tps-note tps-note--muted mb-3">
                        <i class="tio-info-outined"></i>
                        <p>{{ translate('Choosing No index turns on every directive below, and choosing Index turns them off.') }}</p>
                    </div>
                    <div class="row g-3">
                        @foreach ($directives as $field => $directive)
                            <div class="col-sm-6 col-xl-3">
                                <label class="tps-choice tps-choice--check">
                                    <input type="checkbox" name="{{ $field }}" value="{{ $directive['value'] }}" {{ ($meta_data[$field] ?? '') == $directive['value'] ? 'checked' : '' }}>
                                    <span class="tps-choice__box">
                                        <span class="tps-choice__mark"></span>
                                        <span>
                                            <span class="tps-choice__title">{{ $directive['title'] }}</span>
                                            <span class="tps-choice__desc">{{ $directive['desc'] }}</span>
                                        </span>
                                    </span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="tps-group">
                    <p class="tps-group__label">{{ translate('Preview limits') }}</p>
                    <div class="row g-3">
                        <div class="col-lg-4">
                            <div class="tps-toggle-row h-100">
                                <div class="custom-control custom-checkbox tps-toggle-row__head">
                                    <input type="checkbox" class="custom-control-input" id="meta_max_snippet" name="meta_max_snippet" value="1" data-limit-body="#meta_max_snippet_body" {{ ($meta_data['meta_max_snippet'] ?? '') == 1 ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="meta_max_snippet">
                                        <span class="tps-toggle-row__title d-block mb-1">{{ translate('Max snippet') }}</span>
                                        <span class="d-block fs-12 text-muted">{{ translate('Determine the maximum length of a snippet or preview text of the webpage.') }}</span>
                                    </label>
                                </div>
                                <div class="tps-toggle-row__body lmd-limit__body" id="meta_max_snippet_body">
                                    <div class="input-group">
                                        <input type="number" class="form-control" name="meta_max_snippet_value" min="-1" step="1" placeholder="160"
                                               aria-label="{{ translate('Max snippet') }}" value="{{ $meta_data['meta_max_snippet_value'] ?? '' }}">
                                        <div class="input-group-append"><span class="input-group-text">{{ translate('characters') }}</span></div>
                                    </div>
                                    <span class="tps-field__hint">{{ translate('No limit') }}: -1</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-4">
                            <div class="tps-toggle-row h-100">
                                <div class="custom-control custom-checkbox tps-toggle-row__head">
                                    <input type="checkbox" class="custom-control-input" id="meta_max_video_preview" name="meta_max_video_preview" value="1" data-limit-body="#meta_max_video_preview_body" {{ ($meta_data['meta_max_video_preview'] ?? '') == 1 ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="meta_max_video_preview">
                                        <span class="tps-toggle-row__title d-block mb-1">{{ translate('Max video preview') }}</span>
                                        <span class="d-block fs-12 text-muted">{{ translate('Determine the maximum duration of a video preview that search engines will display') }}</span>
                                    </label>
                                </div>
                                <div class="tps-toggle-row__body lmd-limit__body" id="meta_max_video_preview_body">
                                    <div class="input-group">
                                        <input type="number" class="form-control" name="meta_max_video_preview_value" min="-1" step="1" placeholder="10"
                                               aria-label="{{ translate('Max video preview') }}" value="{{ $meta_data['meta_max_video_preview_value'] ?? '' }}">
                                        <div class="input-group-append"><span class="input-group-text">{{ translate('seconds') }}</span></div>
                                    </div>
                                    <span class="tps-field__hint">{{ translate('No limit') }}: -1</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-4">
                            <div class="tps-toggle-row h-100">
                                <div class="custom-control custom-checkbox tps-toggle-row__head">
                                    <input type="checkbox" class="custom-control-input" id="meta_max_image_preview" name="meta_max_image_preview" value="1" data-limit-body="#meta_max_image_preview_body" {{ ($meta_data['meta_max_image_preview'] ?? '') == 1 ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="meta_max_image_preview">
                                        <span class="tps-toggle-row__title d-block mb-1">{{ translate('Max image preview') }}</span>
                                        <span class="d-block fs-12 text-muted">{{ translate('Determine the maximum size or dimensions of an image preview that search engines will display') }}</span>
                                    </label>
                                </div>
                                <div class="tps-toggle-row__body lmd-limit__body" id="meta_max_image_preview_body">
                                    <select name="meta_max_image_preview_value" class="custom-select" aria-label="{{ translate('Max image preview') }}">
                                        @foreach ($image_preview_sizes as $size => $size_label)
                                            <option value="{{ $size }}" {{ ($meta_data['meta_max_image_preview_value'] ?? '') == $size ? 'selected' : '' }}>{{ $size_label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tps-group lmd-robots">
                    <p class="tps-group__label">{{ translate('Robots directive') }}</p>
                    <div class="tps-readonly">
                        <code class="tps-readonly__value" id="lmd_robots_directive"></code>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 tps-actions--sticky">
        <div class="tps-card">
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
            </div>
        </div>
    </div>
</form>
