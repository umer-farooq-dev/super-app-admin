<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Basic Setup') }}</h2>
            </div>
        </div>
        <div class="tps-card__body">
            @if ($languages)
                <ul class="nav nav-tabs mb-3 border-0">
                    <li class="nav-item">
                        <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('messages.Default') }}</a>
                    </li>
                    @foreach ($languages as $language)
                        <li class="nav-item">
                            <a class="nav-link lang_link" href="#" id="{{ $language['code'] }}-link">{{ $language['label'] }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @foreach (array_merge([['code' => 'default']], $languages) as $language)
                <div class="lang_form {{ $loop->first ? '' : 'd-none' }}" id="{{ $language['code'] }}-form">
                    <input type="hidden" name="lang[]" value="{{ $language['code'] }}">
                    <div class="row g-3">
                        <div class="col-lg-5">
                            <div class="tps-drawer__panel h-100">
                                <div class="form-group">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="input-label mb-0" for="{{ $loop->first ? 'default' : $language['code'] }}_name">
                                            {{ translate('Product Name') }} ({{ $loop->first ? translate('messages.Default') : strtoupper($language['code']) }})
                                            @if ($loop->first)<span class="text-danger">*</span>@endif
                                        </label>
                                        @include('admin-views.product.pharmacy-item.partials._ai-button', [
                                            'class' => 'auto_fill_title',
                                            'route' => route('admin.product.title-auto-fill'),
                                            'lang' => $loop->first ? $defaultLanguage : $language['code'],
                                            'type' => $loop->first ? 'default' : 'other',
                                            'error' => translate('messages.Please provide a product name so the AI can generate a suitable title.'),
                                        ])
                                    </div>
                                    <input type="text" name="name[]" id="{{ $loop->first ? 'default' : $language['code'] }}_name" class="form-control"
                                        maxlength="191" placeholder="{{ translate('messages.Type product name') }}"
                                        value="{{ old('name.'.$loop->index, $loop->first ? $item?->getRawOriginal('name') : ($translated[$language['code']]['name'] ?? '')) }}"
                                        @if ($loop->first) required @endif>
                                </div>
                                <div class="form-group mb-0">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="input-label mb-0" for="short_description_{{ $language['code'] }}">
                                            {{ translate('Short Description') }} ({{ $loop->first ? translate('messages.Default') : strtoupper($language['code']) }})
                                            @if ($loop->first)<span class="text-danger">*</span>@endif
                                        </label>
                                        @include('admin-views.product.pharmacy-item.partials._ai-button', [
                                            'class' => 'auto_fill_description',
                                            'route' => route('admin.product.description-auto-fill'),
                                            'lang' => $loop->first ? $defaultLanguage : $language['code'],
                                            'type' => $loop->first ? 'default' : 'other',
                                            'target' => '#short_description_' . $language['code'],
                                            'length' => 'short',
                                            'error' => translate('messages.Please provide a product name so the AI can generate a description.'),
                                        ])
                                    </div>
                                    <textarea name="short_description[]" id="short_description_{{ $language['code'] }}" rows="6"
                                        class="form-control short-description-input" maxlength="300"
                                        placeholder="{{ translate('messages.Write product short description') }}"
                                        @if ($loop->first) required @endif>{{ old('short_description.'.$loop->index, $loop->first ? $item?->getRawOriginal('short_description') : ($translated[$language['code']]['short_description'] ?? '')) }}</textarea>
                                    <div class="text-right text-muted font-size-sm mt-1">
                                        <span class="short-description-count">0</span>/300
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-7">
                            <div class="tps-drawer__panel h-100">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="input-label mb-0" for="description-{{ $language['code'] }}">
                                        {{ translate('Long Description') }} ({{ $loop->first ? translate('messages.Default') : strtoupper($language['code']) }})
                                    </label>
                                    @include('admin-views.product.pharmacy-item.partials._ai-button', [
                                        'class' => 'auto_fill_description',
                                        'route' => route('admin.product.description-auto-fill'),
                                        'lang' => $loop->first ? $defaultLanguage : $language['code'],
                                        'type' => $loop->first ? 'default' : 'other',
                                        'error' => translate('messages.Please provide a product name so the AI can generate a description.'),
                                    ])
                                </div>
                                <textarea name="description[]" id="description-{{ $language['code'] }}" rows="10"
                                    class="form-control pharmacy-rich-editor" data-max-chars="{{ \App\Http\Requests\Pharmacy\PharmacyItemRequest::DESCRIPTION_MAX_CHARS }}">{{ old('description.'.$loop->index, $loop->first ? $item?->getRawOriginal('description') : ($translated[$language['code']]['description'] ?? '')) }}</textarea>
                                {{-- Counts the text a reader sees, not the editor's HTML -- the same count the request validates. --}}
                                <div class="text-right text-muted font-size-sm mt-1">
                                    <span class="long-description-count" data-for="description-{{ $language['code'] }}"
                                        data-limit-message="{{ translate('messages.Long description may not be longer than') }} {{ \App\Http\Requests\Pharmacy\PharmacyItemRequest::DESCRIPTION_MAX_CHARS }} {{ translate('messages.characters') }}">0</span>/{{ \App\Http\Requests\Pharmacy\PharmacyItemRequest::DESCRIPTION_MAX_CHARS }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
