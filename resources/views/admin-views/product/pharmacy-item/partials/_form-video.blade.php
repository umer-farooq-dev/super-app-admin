<div class="col-md-6">
    <div class="tps-card h-100 item-form__media product-video-section" data-video-max-size="{{ $videoData['limit_mb'] }}"
        data-initial-video-url="{{ $videoData['url'] }}" data-initial-video-name="{{ $videoData['name'] }}"
        data-initial-video-size="{{ $videoData['size'] }}">
        <div class="tps-card__head">
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Product Video') }}</h2>
            </div>
        </div>
        <div class="tps-card__body">
            <input type="hidden" name="remove_video" class="js-remove-video-input" value="0">

            <div class="d-flex align-items-center gap-3 border rounded py-2 px-3">
                <label class="form-check form--check w-100 mb-0">
                    <input class="form-check-input js-video-type-switch" type="radio" value="file"
                        name="video_upload_type" {{ $videoData['mode'] === 'file' ? 'checked' : '' }}>
                    <span class="form-check-label">{{ translate('Upload Video') }}</span>
                </label>
                <label class="form-check form--check w-100 mb-0">
                    <input class="form-check-input js-video-type-switch" type="radio" value="link"
                        name="video_upload_type" {{ $videoData['mode'] === 'link' ? 'checked' : '' }}>
                    <span class="form-check-label">{{ translate('Video Link') }}</span>
                </label>
            </div>

            <div class="bg-light rounded p-3 mt-3 upload-video-file-container">
                <div class="video-upload-initial video-upload__box-wrap max-w-130px mx-auto position-relative overflow-hidden {{ $videoData['url'] && $videoData['mode'] === 'file' ? 'd-none' : '' }}">
                    <div class="video-upload__box ratio--1 mx-auto h-100px aspect-1 d-center">
                        <input type="file" name="video"
                            class="video-input position-absolute w-100 h-100 opacity-0 cursor-pointer"
                            accept="{{ VIDEO_EXTENSION }}" data-max-size="{{ $videoData['limit_mb'] }}">
                        <div class="text-center">
                            <img width="34" height="34" src="{{ asset('public/assets/admin/img/video-placeholder.svg') }}" alt="">
                            <h6 class="mt-2 mb-0 fs-10 text-primary font-semibold">{{ translate('Add Video') }}</h6>
                        </div>
                    </div>
                    <p class="fs-10 mb-0 text-center mt-2">
                        {{ strtoupper(VIDEO_FORMAT) }} {{ translate('Size') }} : {{ translate('Max') }} <span class="text-dark">{{ $videoData['limit_mb'] }} MB</span>
                    </p>
                </div>
                <div class="video-upload-filled max-w-320 mx-auto {{ $videoData['url'] && $videoData['mode'] === 'file' ? 'd-flex' : 'd-none' }} border bg-white rounded p-2 align-items-center position-relative justify-content-between">
                    <div class="d-flex align-items-center gap-2 cursor-pointer open-preview-btn" role="button">
                        <div class="position-relative video-thumbnail-wrap_area" data-video-preview-surface>
                            <video class="video-thumbnail-element rounded" muted preload="metadata">
                                <source src="{{ $videoData['url'] }}" type="video/mp4">
                            </video>
                            <div class="disabled-play position-absolute">
                                <i class="tio-play fs-32 text-white"></i>
                            </div>
                            <div class="d-none position-absolute inset-0 d-center bg-light rounded" data-video-fallback>
                                <i class="tio-video-off text-muted fs-24"></i>
                            </div>
                        </div>
                        <div class="text-break pe-30">
                            <h6 class="mb-1 fs-14 text-dark line--limit-1 file-name-display">{{ $videoData['name'] }}</h6>
                            <small class="text-muted fs-14 file-size-display">{{ $videoData['size_label'] }}</small>
                        </div>
                    </div>
                    <button type="button"
                        class="btn-close bg-danger position-absolute p-1 w-20px h-20 mt-10px d-center top01 end-10 rounded-circle p-2 fs-10 text-white remove-video-btn">
                        <i class="tio-clear"></i>
                    </button>
                </div>
            </div>

            <div class="bg-light rounded p-3 mt-3 upload-video-link-container">
                <label class="input-label">{{ translate('Provide Video Link') }}</label>
                <input type="text" name="video_link" class="form-control js-product-video-link"
                    value="{{ $videoData['link'] }}" placeholder="https://example.com/video" data-link-validation
                    data-link-validation-message="{{ translate('Please enter a valid video link.') }}">
            </div>
        </div>
    </div>
</div>
