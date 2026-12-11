<div class="col-md-6">
    <div class="tps-card h-100 item-form__media">
        <div class="tps-card__head">
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Item Thumbnail') }} <span class="text-danger">*</span></h2>
            </div>
        </div>
        <div class="tps-card__body">
            <div class="item-form__artwork error-wrapper">
                @include('admin-views.partials._image-uploader', [
                    'id' => 'image-input',
                    'name' => 'image',
                    'ratio' => '1:1',
                    'isRequired' => ! $item,
                    'existingImage' => $item?->image_full_url,
                    'imageExtension' => IMAGE_EXTENSION,
                    'imageFormat' => IMAGE_FORMAT,
                    'maxSize' => MAX_FILE_SIZE,
                    'textPosition' => 'bottom',
                ])
            </div>
        </div>
    </div>
</div>

@include('admin-views.product.pharmacy-item.partials._form-video')

@if ($existingImages)
    <div class="col-12">
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Current Additional Images') }}</h2>
                </div>
            </div>
            <div class="tps-card__body d-flex flex-wrap gap-3">
                @foreach ($existingImages as $existingImage)
                    <div class="position-relative existing-item-image">
                        <img class="avatar avatar-xl rounded border" src="{{ $existingImage['url'] }}" alt="">
                        <button type="button" class="btn btn-sm text-danger p-0 position-absolute existing-item-image__remove"
                            data-img="{{ $existingImage['img'] }}"
                            title="{{ translate('messages.Remove') }}">
                            <i class="tio-clear-circle"></i>
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endif

@include('admin-views.partials._multiple-image-uploader', [
    'rootId' => 'pharmacy-item-images',
    'containerId' => 'pharmacy-item-additional-images',
    'title' => translate('Product Additional Images'),
    'description' => IMAGE_FORMAT . ' image, max ' . MAX_FILE_SIZE . ' MB (ratio 1:1)',
    'fieldName' => 'item_images[]',
    'maxCount' => 5,
    'resetButtonSelector' => '#pharmacy-item-reset',
])
