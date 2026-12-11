@extends('layouts.admin.app')

@section('title',translate('React landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
@php($banner=null)
<div class="content container-fluid tps">
    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h1 class="page-header-title">
                <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/outline/landing.svg') }}" alt=""></span>
                <span>{{ translate('React landing page') }}</span>
            </h1>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
        </div>
    </div>
    <div class="mb-3">
        <div class="js-nav-scroller tabs-slide-wrap position-relative hs-nav-scroller-horizontal">
            @include('admin-views.business-settings.landing-page-settings.top-menu-links.react-landing-page-links')
            <div class="arrow-area">
                <div class="button-prev align-items-center">
                    <button type="button"
                        class="btn btn-click-prev mr-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                        <i class="tio-chevron-left fs-24"></i>
                    </button>
                </div>
                <div class="button-next align-items-center">
                    <button type="button"
                        class="btn btn-click-next ml-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                        <i class="tio-chevron-right fs-24"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="tps-card mb-3">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-photo-gallery-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Promotional Banners Section') }}</h2>
                <p class="tps-card__subtitle">{{ translate('See how this section will look to customers.') }}</p>
            </div>
            <div class="tps-card__aside">
                <button type="button" class="btn btn-outline-primary offcanvas-trigger" data-target="#promotional-banner_section">
                    <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                </button>
            </div>
        </div>
    </div>

    @php($promotional_banner_section_status = \App\Models\DataSetting::where('type', 'react_landing_page')->where('key', "promotional_banner_section_status")->first())
    <div class="tps-card mb-3">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-toggle-on"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Show Promotional Banner Section') }}</h2>
                <p class="tps-card__subtitle">{{ translate('If you turn off the availability status, this section will not show on the website') }}</p>
            </div>
            <div class="tps-card__aside">
                <form
                    action="{{ route('admin.business-settings.statusUpdate', ['type' => 'react_landing_page', 'key' => 'promotional_banner_section_status']) }}"
                    method="get" id="CheckboxStatus_form">
                </form>
                <label class="toggle-switch toggle-switch-sm m-0" for="CheckboxStatus">
                    <input type="checkbox" data-id="CheckboxStatus" data-type="status"
                           data-image-on="{{ asset('/public/assets/admin/img/status-ons.png') }}"
                           data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                           data-title-on="{{ translate('Do you want to turn on this section?') }}"
                           data-title-off="{{ translate('Do you want to turn off this section?') }}"
                           data-text-on="<p>{{ translate('If you turn this on, the section will be shown on the React landing page.') }}</p>"
                           data-text-off="<p>{{ translate('If you turn this off, the section will not be shown on the React landing page.') }}</p>"
                           class="toggle-switch-input  status dynamic-checkbox" id="CheckboxStatus"
                        {{ $promotional_banner_section_status?->value ? 'checked' : '' }}>
                    <span class="toggle-switch-label text">
                        <span class="toggle-switch-indicator"></span>
                    </span>
                </label>
            </div>
        </div>
    </div>

    <form class="custom-validation"
          action="{{ route('admin.business-settings.promotional-banner-store') }}"
          method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-add-photo"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Add Promotional Banner') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Upload and manage promotional images or food category banners.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="text-center">
                    <span class="tps-field__label d-block mb-3">{{ translate('Upload Promotional Image') }} <span class="tps-req">*</span></span>
                    <div class="mx-auto text-center error-wrapper">
                        <div class="upload-file_custom">
                            <input type="file" name="image"
                                   class="upload-file__input single_file_input"
                                   accept=".webp, .jpg, .jpeg, .png, .gif" required>
                            <label class="upload-file__wrapper ratio-3-1 m-0">
                                <div class="upload-file-textbox text-center">
                                    <img width="22" class="svg"
                                         src="{{asset('public/assets/admin/img/document-upload.svg')}}"
                                         alt="img">
                                    <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                        <span class="theme-clr">{{ translate('Click to upload') }}</span>
                                        <br>
                                        {{ translate('or drag and drop') }}
                                    </h6>
                                </div>
                                <img class="upload-file-img" loading="lazy" src=""
                                     data-default-src="" alt="" style="display: none;">
                            </label>
                            <div class="overlay">
                                <div
                                    class="d-flex gap-1 justify-content-center align-items-center h-100">
                                    <button type="button"
                                            class="btn btn-outline-info icon-btn view_btn">
                                        <i class="tio-invisible"></i>
                                    </button>
                                    <button type="button"
                                            class="btn btn-outline-info icon-btn edit_btn">
                                        <i class="tio-edit"></i>
                                    </button>
                                    <button type="button" class="remove_btn btn icon-btn">
                                        <i class="tio-delete text-danger"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p class="fs-10 text-center mb-0 mt-3">
                        {{ 'JPG, JPEG, PNG, GIF' . ' image, max ' . 2 . ' MB'}} <span
                            class="font-medium text-title">(3:1)</span>
                    </p>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-add-circle"></i> {{ translate('Add') }}</button>
            </div>
        </div>
    </form>

    @php($banners = \App\CentralLogics\Helpers::cached_list(\App\Models\ReactPromotionalBanner::class))
    <div class="card">
        <div class="card-header py-2">
            <div class="search--button-wrapper">
                @include('partials._table-head', [
                    'title'    => translate('Promotional Banner List'),
                    'count'    => count($banners),
                ])
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                    <tr>
                        <th class="border-0">{{translate('Banner image')}}</th>
                        <th class="border-0 text-center">{{translate('Status')}}</th>
                        <th class="text-center border-0">{{translate('Action')}}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($banners as $key=>$banner)
                        <tr>
                            <td>
                                <img
                                    src="{{ $banner->image_full_url}}"
                                    data-onerror-image="{{asset('/public/assets/admin/img/upload-3.png')}}"
                                    class="w-135px min-w-50px h-50px rounded mw-100 onerror-image"
                                    alt="">
                            </td>
                            <td>
                                <label class="toggle-switch mx-auto toggle-switch-sm">
                                    <input type="checkbox"
                                           data-id="react_promotional_banner_status_{{$banner->id}}"
                                           data-type="status"
                                           data-image-on="{{ asset('/public/assets/admin/img/modal/testimonial-on.png') }}"
                                           data-image-off="{{ asset('/public/assets/admin/img/modal/testimonial-off.png') }}"
                                           data-title-on="{{translate('Want to Enable this')}} <strong>{{translate('Promotional Banner')}}</strong>"
                                           data-title-off="{{translate('Want to Disable this')}} <strong>{{translate('Promotional Banner')}}</strong>"
                                           data-text-on="<p>{{translate('If enabled, it will be available on the React Landing page')}}</p>"
                                           data-text-off="<p>{{translate('If disabled, it will be hidden from the React Landing page')}}</p>"
                                           class="status toggle-switch-input dynamic-checkbox"
                                           id="react_promotional_banner_status_{{$banner->id}}" {{$banner->status?'checked':''}}>
                                    <span class="toggle-switch-label mx-auto">
                                        <span class="toggle-switch-indicator"></span>
                                    </span>
                                </label>
                                <form
                                    action="{{route('admin.business-settings.promotional-banner-status',[$banner->id,$banner->status?0:1])}}"
                                    method="get"
                                    id="react_promotional_banner_status_{{$banner->id}}_form">
                                </form>
                            </td>
                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn action-btn action-btn--edit editBannerBtn"
                                       data-toggle="modal"
                                       data-target="#updateBanner"
                                       data-id="{{ $banner->id }}"
                                       data-image="{{ $banner->image_full_url }}"
                                       data-action="{{ route('admin.business-settings.promotional-banner-update',[$banner->id]) }}"
                                       href="#0">
                                        <i class="tio-edit"></i>
                                    </a>
                                    <a class="btn action-btn action-btn--delete form-alert"
                                       href="javascript:"
                                       data-id="react_promotional_banner-{{$banner['id']}}"
                                       data-message="{{ translate('Want to delete this promotional banner?') }}"
                                       data-message-2="{{ translate('If yes, the banner will be removed from this list') }}"
                                       title="{{translate('messages.Delete react promotional banner')}}"><i
                                            class="tio-delete-outlined"></i>
                                    </a>
                                </div>
                                <form
                                    action="{{route('admin.business-settings.promotional-banner-delete',[$banner['id']])}}"
                                    method="post"
                                    id="react_promotional_banner-{{$banner['id']}}">
                                    @csrf @method('delete')
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if(count($banners) === 0)
            <div class="empty--data">
                <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}"
                     alt="public">
                <h5>
                    {{translate('No data found')}}
                </h5>
            </div>
        @endif
    </div>
</div>

<div id="promotional-banner_section"
     class="custom-offcanvas offcanvas-750 d-flex flex-column justify-content-between">
    <form action="{{ route('taxvat.store') }}" method="post">
        <div>
            <div
                class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                <div class="py-1">
                    <h3 class="mb-0 line--limit-1">{{ translate('messages.Promotional Banners Section Preview') }}</h3>
                </div>
                <button type="button"
                        class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                        aria-label="Close">
                    &times;
                </button>
            </div>
            <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
                <section class="common-section-view bg-white border rounded-10">
                    <div class="container p-0">
                        <div class="row g-3">
                            @foreach($banners->take(2) as $banner)
                                <div class="col-lg-6">
                                    <div class="promotional-banner-thumb broder w-100 h-100 rounded-20">
                                        <img
                                            src="{{ $banner->image_full_url }}"
                                            alt="" class="rounded-20 border initial--28">
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </form>
</div>
<div id="offcanvasOverlay" class="offcanvas-overlay"></div>
<div class="modal fade" id="updateBanner" tabindex="-1" aria-labelledby="updateBannerTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header pt-2 px-2">
                <button type="button" class="close fs-24" data-dismiss="modal" aria-label="Close">
                    <i class="tio-clear fs-24"></i>
                </button>
            </div>
            <div class="modal-body p-xl-4 p-2">
                <div class="card-body p-0">
                    <div class="mb-xxl-4 mb-xl-4 mb-3 text-center">
                        <h5 class="mb-0" id="updateBannerTitle">{{ translate('Update Banner Image') }}</h5>
                    </div>
                    <form class="custom-validation" method="post" action="" enctype="multipart/form-data">
                        @csrf
                        <div class="card-custom-static p-md-4 p-3">
                            <div
                                class="bg-light2 p-20 max-w-555px rounded mx-auto d-flex align-items-center justify-content-center">
                                <div class="error-wrapper">
                                    <div class="upload-file_custom">
                                        <input type="file" name="image"
                                               class="upload-file__input single_file_input"
                                               accept=".webp, .jpg, .jpeg, .png, .gif" {{$banner?->image ? '':'required'}}>
                                        <label class="upload-file__wrapper ratio-3-1 m-0">
                                            <div class="upload-file-textbox text-center">
                                                <img width="22" class="svg"
                                                     src="{{asset('public/assets/admin/img/document-upload.svg')}}"
                                                     alt="img">
                                                <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                                    <span class="theme-clr">{{ translate('Click to upload') }}</span>
                                                    <br>
                                                    {{ translate('or drag and drop') }}
                                                </h6>
                                            </div>
                                            <img class="upload-file-img" loading="lazy"
                                                 src="{{ $banner->image_full_url ?? '' }}"
                                                 data-default-src="{{ $banner->image_full_url ?? '' }}" alt=""
                                                 style="display: none;">
                                        </label>
                                        <div class="overlay">
                                            <div
                                                class="d-flex gap-1 justify-content-center align-items-center h-100">
                                                <button type="button"
                                                        class="btn btn-outline-info icon-btn view_btn">
                                                    <i class="tio-invisible"></i>
                                                </button>
                                                <button type="button"
                                                        class="btn btn-outline-info icon-btn edit_btn">
                                                    <i class="tio-edit"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="fs-10 text-center mb-0 mt-lg-4 mt-3">
                                        {{ 'JPG, JPEG, PNG, GIF' . ' image, max ' . 2 . ' MB'}} <span
                                            class="font-medium text-title">(3:1)</span>
                                    </p>
                                </div>
                            </div>
                            <div class="btn--container justify-content-end mt-4">
                                <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i> {{translate('Reset')}}</button>
                                <button type="submit" class="btn btn--primary"><i class="tio-save"></i> {{translate('Update')}}</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@include('admin-views.business-settings.landing-page-settings.partial.how-it-work-react')
@endsection

@push('script_2')
    <script>
        $(document).on('click', '.editBannerBtn', function () {
            let imageUrl = $(this).data('image');
            let action = $(this).data('action');

            let $modal = $('#updateBanner');
            let $img = $modal.find('.upload-file-img');

            if (imageUrl) {
                $img.attr('src', imageUrl).show();
                $modal.find('.upload-file-textbox').hide();
            } else {
                $img.hide();
                $modal.find('.upload-file-textbox').show();
            }

            $modal.find('form').attr('action', action);
        });
    </script>
@endpush
