@extends('layouts.vendor.app')

@section('title', translate('Vehicle details'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('/public/assets/admin/vendor/simplebar/dist/simplebar.min.css') }}">
    <link rel="stylesheet" href="{{ asset('/public/assets/admin/vendor/drift-zoom/dist/drift-basic.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Modules/Rental/public/assets/css/provider/vehicle.css') }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <div class="d-flex justify-content-between flex-wrap gap-3">
                <div>
                    <h1 class="page-header-title text-break">
                        <span class="page-header-icon">
                            <img src="{{ asset('public/assets/admin/img/outline/car.svg') }}" alt="">
                        </span>
                        <span>{{ $vehicle->name }}
                    </h1>
                </div>
                <div class="d-flex align-items-start flex-wrap gap-2">
                    <a class="btn btn--cancel h--45px d-flex gap-2 align-items-center form-alert" href="javascript:"
                       data-id="vehicle-{{$vehicle['id']}}" data-message="{{ translate('Want to delete this vehicle?') }}" title="{{translate('messages.Delete vehicle')}}">
                        <i class="tio-delete"></i>
                        {{ translate('messages.Delete') }}
                    </a>

                    <form action="{{route('vendor.vehicle.delete',[$vehicle['id']])}}?vehicle_list={{request()->vehicle_list}}" method="post" id="vehicle-{{$vehicle->id}}">
                        @csrf @method('delete')
                    </form>
                    <a href="javascript:" class="btn btn--reset d-flex justify-content-between align-items-center gap-4 lh--1 h--45px">
                        {{ translate('New tag') }}
                        <label class="toggle-switch toggle-switch-sm" for="stocksCheckboxNew{{$vehicle->id}}">
                            <input type="checkbox" data-url="{{route('vendor.vehicle.new-tag',[$vehicle['id'],$vehicle->new_tag?0:1])}}"
                                   class="toggle-switch-input redirect-url" id="stocksCheckboxNew{{$vehicle->id}}" {{$vehicle->new_tag?'checked':''}}>
                            <span class="toggle-switch-label">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                        </label>
                    </a>
                    <a href="javascript:" class="btn btn--reset d-flex justify-content-between align-items-center gap-4 lh--1 h--45px">
                        {{ translate('messages.Status') }}
                        <label class="toggle-switch toggle-switch-sm" for="stocksCheckbox{{$vehicle->id}}">
                            <input type="checkbox" data-url="{{route('vendor.vehicle.status',[$vehicle['id'],$vehicle->status?0:1])}}" data-ajax="true" data-confirm-on="{{ translate('Turn this vehicle on? Customers will be able to book it.') }}" data-confirm-off="{{ translate('Turn this vehicle off? Customers will not be able to book it.') }}"
                                   class="toggle-switch-input redirect-url" id="stocksCheckbox{{$vehicle->id}}" {{$vehicle->status?'checked':''}}>
                            <span class="toggle-switch-label">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                        </label>
                    </a>
                    @if ($vehicle->admin_suspended)
                        <span class="badge badge-soft-danger align-self-center">{{ translate('messages.Suspended by admin') }}</span>
                    @endif
                    <a href="{{ route('vendor.vehicle.edit', $vehicle->id)}}" class="btn btn--primary h--45px d-flex gap-2 align-items-center">
                        <i class="tio-edit"></i>
                        {{ translate('Edit vehicle') }}
                    </a>
                </div>
            </div>
        </div>
        <div class="card mb-20">
            <div class="card-body">
                <div class="row">
                    <div class="col-lg-4">
                        <div class="cz-product-gallery mb-20 mb-lg-0">
                            <div class="cz-preview position-relative">
                                @if ($vehicle->new_tag)
                                    {{-- "Newly Arrived" ribbon over the main image while New Tag is on. --}}
                                    <span class="badge badge-warning position-absolute fs-12 px-3 py-2" style="top: 12px; left: 12px; z-index: 2;">{{ translate('messages.Newly arrived') }}</span>
                                @endif
                                <div id="sync1" class="owl-carousel owl-theme product-thumbnail-slider">
                                    <div class="owl-item active">
                                        <div class="product-preview-item d-flex align-items-center justify-content-center active"
                                             id="000">
                                            <img class="cz-image-zoom img-responsive w-100"
                                                 src="{{ $vehicle['thumbnailFullUrl'] }}"
                                                 data-zoom="{{ $vehicle['thumbnailFullUrl'] }}"
                                                 alt="Product" width="">
                                            <div class="cz-image-zoom-pane"></div>
                                        </div>
                                    </div>
                                    @foreach($vehicle['imagesFullUrl'] as $key => $img)
                                        <div class="owl-item ">
                                            <div class="product-preview-item d-flex align-items-center justify-content-center active"
                                                 id="image{{$key}}">
                                                <img class="cz-image-zoom img-responsive w-100"
                                                     src="{{ $img }}"
                                                     data-zoom="{{ $img }}"
                                                     alt="Product" width="">
                                                <div class="cz-image-zoom-pane"></div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="cz">
                                <div class="table-responsive" data-simplebar>
                                    <div class="d-flex">
                                        <div id="sync2" class="owl-carousel owl-theme product-thumb-slider">

                                            <div class="">
                                                <a class="product-preview-thumb color-variants-preview-box-CD5C5C active d-flex align-items-center justify-content-center"
                                                   href="#000">
                                                    <img alt="Product"
                                                         src="{{ $vehicle['thumbnailFullUrl'] }}">
                                                </a>
                                            </div>
                                            @foreach($vehicle['imagesFullUrl'] as $key => $img)
                                                <div class="">
                                                    <a class="product-preview-thumb color-variants-preview-box-CD5C5C active d-flex align-items-center justify-content-center"
                                                       href="#image{{$key}}">
                                                        <img alt="Product"
                                                             src="{{ $img }}">
                                                    </a>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-8">
                        <div>
                            <div class="d-flex flex-column-reverse flex-lg-row gap-20px gap-lg-40px">
                                @if ($language)
                                    <ul class="nav nav-tabs border-0 mb-4 flex-grow-1 flex-nowrap">
                                        <li class="nav-item">
                                            <a class="nav-link lang_link active" href="#"
                                               id="default-link">{{ translate('Default') }}</a>
                                        </li>
                                        @foreach ($language as $lang)
                                            <li class="nav-item">
                                                <a class="nav-link lang_link" href="#"
                                                   id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                <div class="flex-shrink-0">
                                        <div class="d-inline-flex align-items-center border rounded px-3 py-1 gap-2 fs-14 text--title">
                                            <i class="tio-star text-warning"></i>
                                            <span><span class="font-bold">{{ $avgRating }}</span><span class="opacity-lg">/5</span></span>
                                            <span class="border-left pl-2">{{ $totalReviews }} {{ translate('Reviews') }}</span>
                                        </div>
                                    </div>
                            </div>
                            @if ($language)
                                <div class="lang_form text--title" id="default-form">
                                    <h3 class="text--title fs-20 ont-bold mb-10px">{{$vehicle?->getRawOriginal('name')}}</h3>
                                    <div class="d-flex align-items-center gap-2 mb-10px fs-12">
                                        <img class="rounded-circle onerror-image" width="20" height="20" data-onerror-image="{{ asset('public/assets/admin/img/100x100/1.png') }}"
                                             src="{{ $vehicle?->provider?->logoFullUrl ?? asset('public/assets/admin/img/100x100/1.png') }}" alt="">
                                        <span class="text--info">{{ $vehicle?->provider?->name }}</span>
                                        <span class="opacity-lg">({{ translate('messages.Provider') }})</span>
                                    </div>
                                    <h5 class="text--title font-semibold opacity-lg mb-10px">Description:</h5>
                                    <div class="fs-12 opacity-lg description-text">
                                        <span class="short-description">{{ Str::limit($vehicle?->getRawOriginal('description'), 2100) }}</span>
                                        <span class="full-description display-none">{{$vehicle?->getRawOriginal('description')}}</span>
                                        {{-- Only a description longer than the short version needs the toggle. --}}
                                        @if (Str::length((string) $vehicle?->getRawOriginal('description')) > 2100)
                                            <a href="#" class="text--info font-medium see-more">{{ translate('See more') }}</a>
                                        @endif
                                    </div>
                                </div>

                                @php
                                    $translate = [];
                                    foreach ($vehicle->translations as $t) {
                                        if (in_array($t->key, ['name', 'description'], true)) {
                                            $translate[$t->locale][$t->key] = $t->value;
                                        }
                                    }
                                @endphp
                                @foreach ($language as $lang)
                                    <div class="lang_form d-none text--title" id="{{ $lang }}-form">
                                        <h3 class="text--title fs-20 ont-bold mb-10px">{{$translate[$lang]['name']??''}}</h3>
                                        <h5 class="text--title font-semibold opacity-lg mb-10px">Description:</h5>
                                        <div class="fs-12 opacity-lg description-text">
                                            <span class="short-description">{{ Str::limit($translate[$lang]['description'] ?? '', 2100) }}</span>
                                            <span class="full-description display-none">{{$translate[$lang]['description'] ?? ''}}</span>
                                            @if (Str::length((string) ($translate[$lang]['description'] ?? '')) > 2100)
                                                <a href="#" class="text--info font-medium see-more">{{ translate('See more') }}</a>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @include('rental::shared._vehicle-info-card', ['vehicle' => $vehicle])

        @include('rental::shared._vehicle-price-cards', ['vehicle' => $vehicle])

        <div class="card mb-20">
            <div class="card-header">
                <div>
                    <h5 class="text-title mb-1">
                        {{ translate('Additional documents') }}
                    </h5>
                    <p class="fs-12">
                        {{ translate('messages.Here you can see all images & document for the vehicle') }}
                    </p>
                </div>
            </div>
            <div class="card-body">
                <div class="d-flex gap-3 flex-wrap">
                    @foreach($vehicle['documentsFullUrl'] as $doc)
                        <div class="pdf-single" data-pdf-url="{{ $doc }}">
                            <div class="pdf-frame">
                                <canvas class="pdf-preview display-none"></canvas>
                                <img class="pdf-thumbnail" src="{{ $doc }}" alt="{{translate('File thumbnail')}}">
                            </div>
                            <div class="overlay">
                                <a href="javascript:void(0);" class="download-btn">
                                    <i class="tio-download-to"></i>
                                </a>
                                <div class="pdf-info d-flex gap-10px align-items-center">
                                    <img src="{{ asset('public/assets/admin/img/document.svg') }}" width="34" alt="{{translate('Document logo')}}">
                                    <div class="fs-13 text--title d-flex flex-column">
                                        <span class="file-name js-filename-truncate"></span>
                                        <span class="opacity-50">{{translate('Click to view the file')}}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        @if ($showReviews)
        <div class="card">
            <div class="card-header py-2">
                <div class="search--button-wrapper">
                    <h5 class="card-title text--title">
                        {{ translate('messages.Reviews') }}
                        <span class="badge badge-soft-dark ml-2" id="itemCount">{{ $vehicleReview->total() }}</span>
                    </h5>
                    <div class="hs-unfold mr-2">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                           href="javascript:;"
                           data-hs-unfold-options='{
                            "target": "#usersExportDropdown",
                            "type": "css-animation"
                        }'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>

                        <div id="usersExportDropdown"
                             class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">

                            <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                            <a id="export-excel" class="dropdown-item"
                               href="{{ route('vendor.vehicle.review.export', ['vehicle_id' => request()->id, 'type' => 'excel'] + request()->only(['sort', 'direction'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                     src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                     alt="{{translate('Image description')}}">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item"
                               href="{{ route('vendor.vehicle.review.export', ['vehicle_id' => request()->id, 'type' => 'csv'] + request()->only(['sort', 'direction'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                     src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                     alt="{{translate('Image description')}}">
                                CSV
                            </a>

                        </div>
                    </div>
                </div>
            </div>
            @php($store_review_reply = \App\CentralLogics\Helpers::get_business_settings('store_review_reply', false) ?? 0)
            <div class="table-responsive datatable-custom">
                <table id="columnSearchDatatable"
                       class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table"
                       data-hs-datatables-options='{
                            "order": [],
                            "orderCellsTop": true,
                            "paging": false
                        }'>
                    <thead class="thead-light">
                    <tr>
                        {{-- Every data column sorts (VehicleReviewService::PANEL_SORTABLE); the export follows. --}}
                        <th class="border-0">@include('rental::shared._sort-link', ['column' => 'review_id', 'title' => translate('Review ID')])</th>
                        <th class="border-0">@include('rental::shared._sort-link', ['column' => 'vehicle', 'title' => translate('messages.Vehicle')])</th>
                        <th class="border-0">@include('rental::shared._sort-link', ['column' => 'customer', 'title' => translate('messages.Reviewer')])</th>
                        <th class="border-0">@include('rental::shared._sort-link', ['column' => 'rating', 'title' => translate('messages.review')])</th>
                        <th class="border-0">@include('rental::shared._sort-link', ['column' => 'date', 'title' => translate('messages.Date')])</th>
                        <th class="border-0">@include('rental::shared._sort-link', ['column' => 'reply', 'title' => translate('messages.Reply date')])</th>
                        @if($store_review_reply == '1')
                            <th class="text-center">{{translate('messages.Action')}}</th>
                        @endif
                    </tr>
                    </thead>

                    <tbody>
                    @foreach($vehicleReview as $review)
                        <tr>
                            <td>{{$review->review_id}}</td>
                            <td>
                                @if ($review->vehicle)
                                    <div class="position-relative media align-items-center">
                                        <a class=" text-hover-primary absolute--link" href="{{route('vendor.vehicle.details',$review->vehicle_id)}}">
                                            <img class="avatar avatar-lg mr-3  onerror-image"  data-onerror-image="{{asset('public/assets/admin/img/160x160/img1.jpg')}}"
                                                 src="{{ $review->vehicle->thumbnail_full_url }}" alt="{{$review?->vehicle?->name}} {{translate('Image')}}">
                                        </a>
                                        <div class="media-body">
                                            <h5 class="text-hover-primary important--link mb-0">{{Str::limit($review?->vehicle?->name,10)}}</h5>
                                            <a href="{{route('vendor.trip.details',$review->trip_id)}}"  class="fz--12 text-body important--link">{{ translate('Trip ID') }} #{{$review->trip_id}}</a>
                                        </div>
                                    </div>
                                @else
                                    {{translate('messages.Vehicle deleted')}}
                                @endif
                            </td>
                            <td>
                                @if($review->customer)
                                    <div>
                                        <h5 class="d-block text-hover-primary mb-1">{{Str::limit($review->customer['f_name']." ".$review->customer['l_name'])}} </h5>
                                        <span class="d-block font-size-sm text-body">{{Str::limit($review->customer->phone)}}</span>
                                    </div>
                                @else
                                    {{translate('No data found')}}
                                @endif
                            </td>
                            <td>
                                <div class="text-wrap w-18rem">
                                    <label class="rating">
                                        <i class="tio-star"></i>
                                        <span>{{$review->rating}}</span>
                                    </label>
                                    <p data-toggle="tooltip" data-placement="bottom"
                                       data-original-title="{{ $review?->comment }}" >
                                        {{Str::limit($review['comment'], 80)}}
                                    </p>
                                </div>
                            </td>
                            <td>
                                <span class="d-block">
                                    {{ \App\CentralLogics\Helpers::date_format($review->created_at)  }}
                                </span>
                                <span class="d-block"> {{ \App\CentralLogics\Helpers::time_format($review->created_at)  }}</span>
                            </td>
                            <td>
                                @if ($review->reply && $review->replied_at)
                                    <span class="d-block">{{ \App\CentralLogics\Helpers::date_format($review->replied_at) }}</span>
                                    <span class="d-block">{{ \App\CentralLogics\Helpers::time_format($review->replied_at) }}</span>
                                @else
                                    {{ translate('messages.Not replied yet') }}
                                @endif
                            </td>
                            @if($store_review_reply == '1')
                                <td>
                                    <div class="btn--container justify-content-center">
                                        <a  class="btn btn-sm btn--primary {{ $review->reply ? 'btn-outline-primary' : ''}}" data-toggle="modal" data-target="#reply-{{$review->id}}" title="{{translate('View details')}}">
                                            {{ $review->reply ? translate('View reply') : translate('Give reply')}}
                                        </a>
                                    </div>
                                </td>
                            @endif
                            <div class="modal fade" id="reply-{{$review->id}}">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-header pb-4">
                                            <button type="button" class="payment-modal-close btn-close border-0 outline-0 bg-transparent" data-dismiss="modal">
                                                <i class="tio-clear"></i>
                                            </button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="position-relative media align-items-center">
                                                <a class="absolute--link" href="{{route('vendor.vehicle.details',$review->vehicle_id)}}">
                                                </a>
                                                <img class="avatar avatar-lg mr-3  onerror-image"  data-onerror-image="{{asset('public/assets/admin/img/160x160/img1.jpg')}}"
                                                     src="{{ $review?->vehicle?->thumbnail_full_url }}" alt="{{$review?->vehicle?->name}} {{translate('Image')}}">
                                                <div>
                                                    <h5 class="text-hover-primary mb-0">{{ $review?->vehicle?->name }}</h5>
                                                    @if ($review?->vehicle?->avg_rating == 5)
                                                        <div class="rating">
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating < 5 && $review?->vehicle?->avg_rating >= 4.5)
                                                        <div class="rating">
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star-half"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating < 4.5 && $review?->vehicle?->avg_rating >= 4)
                                                        <div class="rating">
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating < 4 && $review?->vehicle?->avg_rating >= 3.5)
                                                        <div class="rating">
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star-half"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating < 3.5 && $review?->vehicle?->avg_rating >= 3)
                                                        <div class="rating">
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating < 3 && $review?->vehicle?->avg_rating >= 2.5)
                                                        <div class="rating">
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star-half"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating < 2.5 && $review?->vehicle?->avg_rating > 2)
                                                        <div class="rating">
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating < 2 && $review?->vehicle?->avg_rating >= 1.5)
                                                        <div class="rating">
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star-half"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating < 1.5 && $review?->vehicle?->avg_rating > 1)
                                                        <div class="rating">
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating < 1 && $review?->vehicle?->avg_rating > 0)
                                                        <div class="rating">
                                                            <span><i class="tio-star-half"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating == 1)
                                                        <div class="rating">
                                                            <span><i class="tio-star"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                        </div>
                                                    @elseif ($review?->vehicle?->avg_rating == 0)
                                                        <div class="rating">
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                            <span><i class="tio-star-outlined"></i></span>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="mt-2">
                                                @if($review->customer)
                                                    <div>
                                                        <h5 class="d-block text-hover-primary mb-1">{{Str::limit($review?->customer?->fullName)}} </h5>
                                                        <span class="d-block font-size-sm text-body">{{$review->comment}}</span>
                                                    </div>
                                                @else
                                                    {{translate('No data found')}}
                                                @endif
                                            </div>
                                            <div class="mt-3">
                                                <form action="{{route('vendor.rental.review.reply', $review->id)}}" method="POST">
                                                    @csrf
                                                    <textarea id="reply" name="reply" required class="form-control" cols="30" rows="3" placeholder="{{ translate('Write your reply here') }}">{{ $review->reply ?? '' }}</textarea>
                                                    <div class="mt-3 btn--container justify-content-end">
                                                        <button class="btn btn-primary">{{ $review->reply ? translate('Update reply') : translate('Send reply')}}</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </tr>
                    @endforeach
                    </tbody>
                </table>

            </div>
            @if(count($vehicleReview) !== 0)
                <hr>
            @endif
            <div class="page-area mt-3">
                {!! $vehicleReview->links() !!}
            </div>
            @if(count($vehicleReview) === 0)
                <div class="empty--data">
                    <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
                    <h5>
                        {{translate('No data found')}}
                    </h5>
                </div>
            @endif
        </div>
        @endif
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('/public/assets/admin/vendor/simplebar/dist/simplebar.min.js') }}"></script>
    <script src="{{ asset('/public/assets/admin/vendor/drift-zoom/dist/Drift.min.js') }}"></script>
    <script src="{{ asset('Modules/Rental/public/assets/js/view-pages/provider/pdf.min.js') }}"></script>
    <script src="{{ asset('Modules/Rental/public/assets/js/view-pages/provider/vehicle-details.js') }}"></script>
@endpush
