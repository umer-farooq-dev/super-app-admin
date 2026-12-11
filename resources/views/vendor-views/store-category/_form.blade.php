<?php
    $isEdit = isset($category) && $category;
    $defaultName = $isEdit ? $category?->getRawOriginal('name') : '';
    $imageRequired = !$isEdit || empty($category['image_full_url'] ?? null);
?>
<form action="{{ $isEdit ? route('vendor.store-category.update', [$category['id']]) : route('vendor.store-category.store') }}"
      method="post"
      enctype="multipart/form-data"
      class="tps tps-drawer">
    @csrf
    <div class="custom-offcanvas-header tps-drawer__head">
        <span class="tps-card__brand"><i class="tio-category-outlined"></i></span>
        <div class="tps-card__titles">
            <h3 class="tps-card__title">{{ $isEdit ? translate('Edit my category') : translate('Add my category') }}</h3>
        </div>
        <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
    </div>

    <div class="tps-drawer__body">
        <div class="tps-drawer__section">
            <p class="tps-group__label">{{ translate('Category details') }}</p>
            <div class="tps-drawer__panel">
                <div class="row g-3">
                    <div class="col-12">
                        @if ($language)
                            <div class="js-nav-scroller hs-nav-scroller-horizontal">
                                <ul class="nav nav-tabs mb-3 border-0">
                                    <li class="nav-item">
                                        <a class="nav-link text-nowrap lang_link active" href="#" id="default-link">{{ translate('Default') }}</a>
                                    </li>
                                    @foreach ($language as $lang)
                                        <li class="nav-item">
                                            <a class="nav-link text-nowrap lang_link" href="#" id="{{ $lang }}-link">{{ $language_labels[$lang] }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>

                            <div class="tps-field form-group lang_form" id="default-form">
                                <label class="tps-field__label" for="store_category_name_default">
                                    {{ translate('Category name') }} ({{ translate('Default') }})
                                    <span class="tps-req">*</span>
                                </label>
                                <input type="text" name="name[]" id="store_category_name_default" value="{{ old('name.0', $defaultName) }}" class="form-control"
                                    placeholder="{{ translate('Type category name') }}" maxlength="255" required>
                            </div>
                            <input type="hidden" name="lang[]" value="default">
                            @foreach ($language as $key => $lang)
                                <?php
                                    $translateValue = '';
                                    if ($isEdit && count($category['translations'] ?? [])) {
                                        foreach ($category['translations'] as $t) {
                                            if ($t->locale == $lang && $t->key == 'name') {
                                                $translateValue = $t->value;
                                            }
                                        }
                                    }
                                ?>
                                <div class="tps-field form-group d-none lang_form" id="{{ $lang }}-form">
                                    <label class="tps-field__label" for="store_category_name_{{ $lang }}">
                                        {{ translate('Category name') }} ({{ strtoupper($lang) }})
                                        <span class="tps-opt">{{ translate('Optional') }}</span>
                                    </label>
                                    <input type="text" name="name[]" id="store_category_name_{{ $lang }}" value="{{ $translateValue }}" class="form-control"
                                        placeholder="{{ translate('Type category name') }}" maxlength="191">
                                </div>
                                <input type="hidden" name="lang[]" value="{{ $lang }}">
                            @endforeach
                        @else
                            <div class="tps-field form-group">
                                <label class="tps-field__label" for="store_category_name_default">
                                    {{ translate('Category name') }}
                                    <span class="tps-req">*</span>
                                </label>
                                <input type="text" name="name[]" id="store_category_name_default" class="form-control" value="{{ old('name.0', $defaultName) }}"
                                    placeholder="{{ translate('Type category name') }}" maxlength="191" required>
                            </div>
                            <input type="hidden" name="lang[]" value="default">
                        @endif
                    </div>
                    <div class="col-12">
                        <div class="tps-field form-group mb-0">
                            <label class="tps-field__label" for="store_category_priority">{{ translate('messages.Priority') }}</label>
                            <select required name="priority" id="store_category_priority" class="custom-select">
                                <option {{ $isEdit && $category->priority == 0 ? 'selected' : '' }} value="0">{{ translate('messages.Normal') }}</option>
                                <option {{ $isEdit && $category->priority == 1 ? 'selected' : '' }} value="1">{{ translate('messages.medium') }}</option>
                                <option {{ $isEdit && $category->priority == 2 ? 'selected' : '' }} value="2">{{ translate('messages.High') }}</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="tps-drawer__section">
            <p class="tps-group__label">
                {{ translate('Category image') }}
                @if ($imageRequired)
                    <span class="tps-req text-danger">*</span>
                @endif
            </p>
            <div class="tps-drawer__panel text-center">
                @include('admin-views.partials._image-uploader', [
                    'id' => 'store-category-image-input-' . ($isEdit ? $category['id'] : 'new'),
                    'name' => 'image',
                    'ratio' => '1:1',
                    'isRequired' => $imageRequired,
                    'existingImage' => $isEdit ? ($category['image_full_url'] ?? '') : '',
                    'imageExtension' => IMAGE_EXTENSION,
                    'imageFormat' => IMAGE_FORMAT,
                    'maxSize' => MAX_FILE_SIZE,
                    'textPosition' => 'bottom',
                    'show_clear_button' => false,
                ])
            </div>
        </div>
    </div>

    <div class="tps-drawer__foot">
        <button type="button" class="btn btn--reset offcanvas-close"><i class="tio-clear-circle-outlined"></i> {{ translate('Cancel') }}</button>
        <button type="submit" class="btn btn--primary">
            <i class="{{ $isEdit ? 'tio-save' : 'tio-add-circle' }}"></i> {{ $isEdit ? translate('Update') : translate('Add') }}
        </button>
    </div>
</form>
