@extends('layouts.admin.app')

@section('title', translate('messages.Priority settings'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
@php use App\CentralLogics\Helpers;@endphp
@php($priorityValues = app(\App\Services\System\PriorityListService::class)->keyedValues())
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
                </span>
                <span>{{ translate('Business setup') }}</span>
            </h1>
            @include('admin-views.business-settings.partials.nav-menu')
        </div>

        <form method="post" action="{{ route('admin.business-settings.update-priority') }}" id="priority_setup_form" class="row g-3">
            @csrf

            <div class="col-12">
                <div class="tps-card" id="category_list_section">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-category"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Category list') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Category List is the list of categories which are most ordered by the customers') }}</p>
                        </div>
                    </div>
                    @php($category_list_default_status = Helpers::get_business_settings('category_list_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('Currently sorting this section by priority') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="category_list_default_status" value="1"
                                            class="toggle-switch-input collapse-div-toggler"
                                            {{ $category_list_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="category_list_default_status" value="0"
                                            class="toggle-switch-input collapse-div-toggler"
                                            {{ $category_list_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($category_list_sort_by_general = $priorityValues['category_list_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_list_sort_by_general" value="latest"
                                                    {{ $category_list_sort_by_general == 'latest' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by newest') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_list_sort_by_general" value="oldest"
                                                    {{ $category_list_sort_by_general == 'oldest' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by First created') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_list_sort_by_general" value="order_count"
                                                    {{ $category_list_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_list_sort_by_general" value="a_to_z"
                                                    {{ $category_list_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_list_sort_by_general" value="z_to_a"
                                                    {{ $category_list_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @php($showBestStoresNearby = false)
            @if ($showBestStoresNearby)
            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-award"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Best Stores Nearby') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Nearby stores customers order from most, with high ratings and good reviews.') }}</p>
                        </div>
                    </div>
                    @php($popular_store_default_status = Helpers::get_business_settings('popular_store_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('This section is currently sorted by distance which is the most nearby user and total orders.') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="popular_store_default_status" value="1"
                                            class="toggle-switch-input collapse-div-toggler"
                                            {{ $popular_store_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="popular_store_default_status" value="0"
                                            class="toggle-switch-input collapse-div-toggler"
                                            {{ $popular_store_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($popular_store_sort_by_rating = $priorityValues['popular_store_sort_by_rating|rating'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_rating" value="four_plus"
                                                    {{ $popular_store_sort_by_rating == 'four_plus' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show sellers with rating') }}: 4+
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_rating" value="three_half_plus"
                                                    {{ $popular_store_sort_by_rating == 'three_half_plus' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show sellers with rating') }}: 3.5+
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_rating" value="three_plus"
                                                    {{ $popular_store_sort_by_rating == 'three_plus' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show sellers with rating') }}: 3+
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_rating" value="two_plus"
                                                    {{ $popular_store_sort_by_rating == 'two_plus' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show sellers with rating') }}: 2+
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_rating" value="none"
                                                    {{ $popular_store_sort_by_rating == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($popular_store_sort_by_general = $priorityValues['popular_store_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="popular_store_sort_by_general" value="nearest_first"
                                                    {{ $popular_store_sort_by_general == 'nearest_first' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Distance from customer location') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_general" value="order_count"
                                                    {{ $popular_store_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_general" value="review_count"
                                                    {{ $popular_store_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by reviews count') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_general" value="rating"
                                                    {{ $popular_store_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by ratings') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($popular_store_sort_by_unavailable = $priorityValues['popular_store_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_unavailable" value="last"
                                                    {{ $popular_store_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show currently closed stores in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_unavailable" value="remove"
                                                    {{ $popular_store_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove currently closed stores from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_unavailable" value="none"
                                                    {{ $popular_store_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($popular_store_sort_by_temp_closed = $priorityValues['popular_store_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_temp_closed" value="last"
                                                    {{ $popular_store_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show temporarily off stores in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_temp_closed" value="remove"
                                                    {{ $popular_store_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove temporarily off stores from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_store_sort_by_temp_closed" value="none"
                                                    {{ $popular_store_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-thumbs-up"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Recommended store') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Recommended Stores is the list of Admin choices which is highly recommended by admin') }}</p>
                        </div>
                    </div>
                    @php($recommended_store_default_status = Helpers::get_business_settings('recommended_store_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('This section is currently sorted by oldest recommended stores.') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="recommended_store_default_status"
                                            value="1" class="toggle-switch-input collapse-div-toggler"
                                            {{ $recommended_store_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="recommended_store_default_status"
                                            value="0" class="toggle-switch-input collapse-div-toggler"
                                            {{ $recommended_store_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($recommended_store_sort_by_general = $priorityValues['recommended_store_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="recommended_store_sort_by_general" value="order_count"
                                                    {{ $recommended_store_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="recommended_store_sort_by_general" value="review_count"
                                                    {{ $recommended_store_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by reviews count') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="recommended_store_sort_by_general" value="rating"
                                                    {{ $recommended_store_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by ratings') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($recommended_store_sort_by_rating = $priorityValues['recommended_store_sort_by_rating|rating'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_rating" value="four_plus"
                                                    {{ $recommended_store_sort_by_rating == 'four_plus' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show sellers with rating') }}: 4+
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_rating" value="three_half_plus"
                                                    {{ $recommended_store_sort_by_rating == 'three_half_plus' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show sellers with rating') }}: 3.5+
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_rating" value="three_plus"
                                                    {{ $recommended_store_sort_by_rating == 'three_plus' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show sellers with rating') }}: 3+
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_rating" value="two_plus"
                                                    {{ $recommended_store_sort_by_rating == 'two_plus' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show sellers with rating') }}: 2+
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_rating" value="none"
                                                    {{ $recommended_store_sort_by_rating == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($recommended_store_sort_by_unavailable = $priorityValues['recommended_store_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_unavailable" value="last"
                                                    {{ $recommended_store_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show currently closed stores in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_unavailable" value="remove"
                                                    {{ $recommended_store_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove currently closed stores from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_unavailable" value="none"
                                                    {{ $recommended_store_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($recommended_store_sort_by_temp_closed = $priorityValues['recommended_store_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_temp_closed" value="last"
                                                    {{ $recommended_store_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show temporarily off stores in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_temp_closed" value="remove"
                                                    {{ $recommended_store_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove temporarily off stores from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="recommended_store_sort_by_temp_closed" value="none"
                                                    {{ $recommended_store_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-gift"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Special Offers') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The special offers includes the list of discounted items offered for the customers') }}</p>
                        </div>
                    </div>
                    @php($special_offer_default_status = Helpers::get_business_settings('special_offer_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('Currently sorting this section by highest discount amount.') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="special_offer_default_status" value="1"
                                            class="toggle-switch-input collapse-div-toggler"
                                            {{ $special_offer_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="special_offer_default_status" value="0"
                                            class="toggle-switch-input collapse-div-toggler"
                                            {{ $special_offer_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($special_offer_sort_by_general = $priorityValues['special_offer_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="special_offer_sort_by_general" value="order_count"
                                                    {{ $special_offer_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="special_offer_sort_by_general" value="review_count"
                                                    {{ $special_offer_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by reviews count') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="special_offer_sort_by_general" value="rating"
                                                    {{ $special_offer_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by ratings') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="special_offer_sort_by_general" value="a_to_z"
                                                    {{ $special_offer_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="special_offer_sort_by_general" value="z_to_a"
                                                    {{ $special_offer_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($special_offer_sort_by_unavailable = $priorityValues['special_offer_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="special_offer_sort_by_unavailable" value="last"
                                                    {{ $special_offer_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show stockout products in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="special_offer_sort_by_unavailable" value="remove"
                                                    {{ $special_offer_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove stockout products from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="special_offer_sort_by_unavailable" value="none"
                                                    {{ $special_offer_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-trending-up"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Most Popular Item') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Popular Items Nearby is the list of items most ordered by customers and rated well') }}</p>
                        </div>
                    </div>
                    @php($popular_item_default_status = Helpers::get_business_settings('popular_item_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('This section is currently sorted by higher ordered items.') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="popular_item_default_status"
                                            value="1" class="toggle-switch-input collapse-div-toggler"
                                            {{ $popular_item_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="popular_item_default_status"
                                            value="0" class="toggle-switch-input collapse-div-toggler"
                                            {{ $popular_item_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($popular_item_sort_by_general = $priorityValues['popular_item_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="popular_item_sort_by_general" value="latest_created"
                                                    {{ $popular_item_sort_by_general == 'latest_created' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by newest') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="popular_item_sort_by_general" value="first_created"
                                                    {{ $popular_item_sort_by_general == 'first_created' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by First created') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_general" value="order_count"
                                                    {{ $popular_item_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_general" value="review_count"
                                                    {{ $popular_item_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by reviews count') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_general" value="rating"
                                                    {{ $popular_item_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by ratings') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_general" value="a_to_z"
                                                    {{ $popular_item_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_general" value="z_to_a"
                                                    {{ $popular_item_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($popular_item_sort_by_unavailable = $priorityValues['popular_item_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_unavailable" value="last"
                                                    {{ $popular_item_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show stockout products in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_unavailable" value="remove"
                                                    {{ $popular_item_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove stockout products from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_unavailable" value="none"
                                                    {{ $popular_item_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($popular_item_sort_by_temp_closed = $priorityValues['popular_item_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_temp_closed" value="last"
                                                    {{ $popular_item_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show product in the last if store is temporarily off') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_temp_closed" value="remove"
                                                    {{ $popular_item_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove product from the list if store is temporarily off') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="popular_item_sort_by_temp_closed" value="none"
                                                    {{ $popular_item_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-star"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Best Reviewed Item') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Best Reviewed items are the top most ordered item list of customer choice which are highly rated & reviewed') }}</p>
                        </div>
                    </div>
                    @php($best_reviewed_item_default_status = Helpers::get_business_settings('best_reviewed_item_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('Currently sorting this section by top ratings') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="best_reviewed_item_default_status"
                                               value="1" class="toggle-switch-input collapse-div-toggler"
                                            {{ $best_reviewed_item_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="best_reviewed_item_default_status"
                                               value="0" class="toggle-switch-input collapse-div-toggler"
                                            {{ $best_reviewed_item_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($best_reviewed_item_sort_by_general = $priorityValues['best_reviewed_item_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="best_reviewed_item_sort_by_general" value="order_count"
                                                    {{ $best_reviewed_item_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Sort by Orders') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="best_reviewed_item_sort_by_general" value="review_count"
                                                    {{ $best_reviewed_item_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Sort by reviews count') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="best_reviewed_item_sort_by_general" value="rating"
                                                    {{ $best_reviewed_item_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Sort by ratings') }}
                                                    </span>
                                            </label>
                                        </div>
                                        @php($best_reviewed_item_sort_by_unavailable = $priorityValues['best_reviewed_item_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="best_reviewed_item_sort_by_unavailable" value="last"
                                                    {{ $best_reviewed_item_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Show stockout products in the last') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="best_reviewed_item_sort_by_unavailable" value="remove"
                                                    {{ $best_reviewed_item_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Remove stockout products from the list') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="best_reviewed_item_sort_by_unavailable" value="none"
                                                    {{ $best_reviewed_item_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('None') }}
                                                    </span>
                                            </label>
                                        </div>
                                        @php($best_reviewed_item_sort_by_temp_closed = $priorityValues['best_reviewed_item_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="best_reviewed_item_sort_by_temp_closed" value="last"
                                                    {{ $best_reviewed_item_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Show product in the last if store is temporarily off') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="best_reviewed_item_sort_by_temp_closed" value="remove"
                                                    {{ $best_reviewed_item_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Remove product from the list if store is temporarily off') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="best_reviewed_item_sort_by_temp_closed" value="none"
                                                    {{ $best_reviewed_item_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('None') }}
                                                    </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-heart"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Just for You') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Just for You is the Item campaign includes the list of discounted items offered for the customers.') }}</p>
                        </div>
                    </div>
                    @php($item_campaign_default_status = Helpers::get_business_settings('item_campaign_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('Currently sorting this section by latest') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="item_campaign_default_status" value="1"
                                            class="toggle-switch-input collapse-div-toggler"
                                            {{ $item_campaign_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="item_campaign_default_status" value="0"
                                            class="toggle-switch-input collapse-div-toggler"
                                            {{ $item_campaign_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($item_campaign_sort_by_general = $priorityValues['item_campaign_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="item_campaign_sort_by_general" value="order_count"
                                                    {{ $item_campaign_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="item_campaign_sort_by_general" value="end_first"
                                                    {{ $item_campaign_sort_by_general == 'end_first' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by End Date of campaign') }}
                                                </span>
                                            </label>

                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="item_campaign_sort_by_general" value="a_to_z"
                                                    {{ $item_campaign_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="item_campaign_sort_by_general" value="z_to_a"
                                                    {{ $item_campaign_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-add-circle-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('New stores') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The New store list arranges stores based on the latest join that are closest to the customers location.') }}</p>
                        </div>
                    </div>
                    @php($latest_stores_default_status = Helpers::get_business_settings('latest_stores_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('Currently sorting this section by latest') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="latest_stores_default_status"
                                                value="1" class="toggle-switch-input collapse-div-toggler"
                                            {{ $latest_stores_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="latest_stores_default_status"
                                                value="0" class="toggle-switch-input collapse-div-toggler"
                                            {{ $latest_stores_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($latest_stores_sort_by_general = $priorityValues['latest_stores_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="latest_stores_sort_by_general" value="latest_created"
                                                    {{ $latest_stores_sort_by_general == 'latest_created' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Sort by newest') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="latest_stores_sort_by_general" value="review_count"
                                                    {{ $latest_stores_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Sort by reviews count') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="latest_stores_sort_by_general" value="rating"
                                                    {{ $latest_stores_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Sort by ratings') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="latest_stores_sort_by_general" value="a_to_z"
                                                    {{ $latest_stores_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="latest_stores_sort_by_general" value="z_to_a"
                                                    {{ $latest_stores_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($latest_stores_sort_by_unavailable = $priorityValues['latest_stores_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="latest_stores_sort_by_unavailable" value="last"
                                                    {{ $latest_stores_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Show currently closed stores in the last') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="latest_stores_sort_by_unavailable" value="remove"
                                                    {{ $latest_stores_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Remove currently closed stores from the list') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="latest_stores_sort_by_unavailable" value="none"
                                                    {{ $latest_stores_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('None') }}
                                                    </span>
                                            </label>
                                        </div>
                                        @php($latest_stores_sort_by_temp_closed = $priorityValues['latest_stores_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="latest_stores_sort_by_temp_closed" value="last"
                                                    {{ $latest_stores_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Show temporarily off stores in the last') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="latest_stores_sort_by_temp_closed" value="remove"
                                                    {{ $latest_stores_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Remove temporarily off stores from the list') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="latest_stores_sort_by_temp_closed" value="none"
                                                    {{ $latest_stores_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('None') }}
                                                    </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-shop"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('All stores') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The all store list arranges all stores based on the latest join that are closest to the customers location.') }}</p>
                        </div>
                    </div>
                    @php($all_stores_default_status = Helpers::get_business_settings('all_stores_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('This section is currently sorted by active stores.') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="all_stores_default_status"
                                            value="1" class="toggle-switch-input collapse-div-toggler"
                                            {{ $all_stores_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="all_stores_default_status"
                                            value="0" class="toggle-switch-input collapse-div-toggler"
                                            {{ $all_stores_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">

                                        @php($all_stores_sort_by_general = $priorityValues['all_stores_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_general" value="latest_created"
                                                    {{ $all_stores_sort_by_general == 'latest_created' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by newest') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_general" value="first_created"
                                                    {{ $all_stores_sort_by_general == 'first_created' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by First created') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_general" value="order_count"
                                                    {{ $all_stores_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_general" value="review_count"
                                                    {{ $all_stores_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by reviews count') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_general" value="rating"
                                                    {{ $all_stores_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by ratings') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_general" value="a_to_z"
                                                    {{ $all_stores_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_general" value="z_to_a"
                                                    {{ $all_stores_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($all_stores_sort_by_unavailable = $priorityValues['all_stores_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_unavailable" value="last"
                                                    {{ $all_stores_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show currently closed stores in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_unavailable" value="remove"
                                                    {{ $all_stores_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove currently closed stores from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_unavailable" value="none"
                                                    {{ $all_stores_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($all_stores_sort_by_temp_closed = $priorityValues['all_stores_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_temp_closed" value="last"
                                                    {{ $all_stores_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show temporarily off stores in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_temp_closed" value="remove"
                                                    {{ $all_stores_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove temporarily off stores from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="all_stores_sort_by_temp_closed" value="none"
                                                    {{ $all_stores_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-category-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Category / Subcategory wise product list') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Category / Subcategory Wise Items means the latest items list under a specific category') }}</p>
                        </div>
                    </div>
                    @php($category_sub_category_item_default_status = Helpers::get_business_settings('category_sub_category_item_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('This section is currently sorted by latest created items.') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="category_sub_category_item_default_status"
                                            value="1" class="toggle-switch-input collapse-div-toggler"
                                            {{ $category_sub_category_item_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="category_sub_category_item_default_status"
                                            value="0" class="toggle-switch-input collapse-div-toggler"
                                            {{ $category_sub_category_item_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">

                                        @php($category_sub_category_item_sort_by_general = $priorityValues['category_sub_category_item_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">

                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_general" value="order_count"
                                                    {{ $category_sub_category_item_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_general" value="review_count"
                                                    {{ $category_sub_category_item_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by reviews count') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_general" value="rating"
                                                    {{ $category_sub_category_item_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by ratings') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_general" value="a_to_z"
                                                    {{ $category_sub_category_item_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_general" value="z_to_a"
                                                    {{ $category_sub_category_item_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($category_sub_category_item_sort_by_unavailable = $priorityValues['category_sub_category_item_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_unavailable" value="last"
                                                    {{ $category_sub_category_item_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show stockout products in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_unavailable" value="remove"
                                                    {{ $category_sub_category_item_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove stockout products from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_unavailable" value="none"
                                                    {{ $category_sub_category_item_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($category_sub_category_item_sort_by_temp_closed = $priorityValues['category_sub_category_item_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_temp_closed" value="last"
                                                    {{ $category_sub_category_item_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show product in the last if store is temporarily off') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_temp_closed" value="remove"
                                                    {{ $category_sub_category_item_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove product from the list if store is temporarily off') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="category_sub_category_item_sort_by_temp_closed" value="none"
                                                    {{ $category_sub_category_item_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-search"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('product search list') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('product search list (Search Bar) means the item list from top search bar') }}</p>
                        </div>
                    </div>
                    @php($product_search_default_status = Helpers::get_business_settings('product_search_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('This section is currently sorted by active items.') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="product_search_default_status"
                                            value="1" class="toggle-switch-input collapse-div-toggler"
                                            {{ $product_search_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="product_search_default_status"
                                            value="0" class="toggle-switch-input collapse-div-toggler"
                                            {{ $product_search_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">

                                        @php($product_search_sort_by_general = $priorityValues['product_search_sort_by_general|general'] ?? '')
                                        <input hidden class="form-check-input" type="radio"
                                        name="product_search_sort_by_general" value="order_count" checked>

                                        @php($product_search_sort_by_unavailable = $priorityValues['product_search_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="product_search_sort_by_unavailable" value="last"
                                                    {{ $product_search_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show stockout products in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="product_search_sort_by_unavailable" value="remove"
                                                    {{ $product_search_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove stockout products from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="product_search_sort_by_unavailable" value="none"
                                                    {{ $product_search_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($product_search_sort_by_temp_closed = $priorityValues['product_search_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="product_search_sort_by_temp_closed" value="last"
                                                    {{ $product_search_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show product in the last if store is temporarily off') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="product_search_sort_by_temp_closed" value="remove"
                                                    {{ $product_search_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove product from the list if store is temporarily off') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="product_search_sort_by_temp_closed" value="none"
                                                    {{ $product_search_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-pill"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Basic Medicine Nearby') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Basic Medicine Nearby lists items from the most recently joined stores closest to the customer\'s location.') }}</p>
                        </div>
                    </div>
                    @php($basic_medicine_default_status = Helpers::get_business_settings('basic_medicine_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('This section is currently sorted by total orders.') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="basic_medicine_default_status"
                                               value="1" class="toggle-switch-input collapse-div-toggler"
                                            {{ $basic_medicine_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="basic_medicine_default_status"
                                               value="0" class="toggle-switch-input collapse-div-toggler"
                                            {{ $basic_medicine_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">

                                        @php($basic_medicine_sort_by_general = $priorityValues['basic_medicine_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">

                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_general" value="order_count"
                                                    {{ $basic_medicine_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_general" value="review_count"
                                                    {{ $basic_medicine_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by reviews count') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_general" value="rating"
                                                    {{ $basic_medicine_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by ratings') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_general" value="a_to_z"
                                                    {{ $basic_medicine_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_general" value="z_to_a"
                                                    {{ $basic_medicine_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($basic_medicine_sort_by_unavailable = $priorityValues['basic_medicine_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_unavailable" value="last"
                                                    {{ $basic_medicine_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show stockout products in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_unavailable" value="remove"
                                                    {{ $basic_medicine_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove stockout products from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_unavailable" value="none"
                                                    {{ $basic_medicine_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($basic_medicine_sort_by_temp_closed = $priorityValues['basic_medicine_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_temp_closed" value="last"
                                                    {{ $basic_medicine_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show product in the last if store is temporarily off') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_temp_closed" value="remove"
                                                    {{ $basic_medicine_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove product from the list if store is temporarily off') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="basic_medicine_sort_by_temp_closed" value="none"
                                                    {{ $basic_medicine_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-hospital"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Common Condition') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Common Conditions are the items most commonly used by users.') }}</p>
                        </div>
                    </div>
                    @php($common_condition_default_status = Helpers::get_business_settings('common_condition_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('Currently sorting this section by active conditions') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="common_condition_default_status" value="1"
                                               class="toggle-switch-input collapse-div-toggler"
                                            {{ $common_condition_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="common_condition_default_status" value="0"
                                               class="toggle-switch-input collapse-div-toggler"
                                            {{ $common_condition_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($common_condition_sort_by_general = $priorityValues['common_condition_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="common_condition_sort_by_general" value="latest"
                                                    {{ $common_condition_sort_by_general == 'latest' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by newest') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="common_condition_sort_by_general" value="oldest"
                                                    {{ $common_condition_sort_by_general == 'oldest' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by First created') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="common_condition_sort_by_general" value="order_count"
                                                    {{ $common_condition_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="common_condition_sort_by_general" value="a_to_z"
                                                    {{ $common_condition_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="common_condition_sort_by_general" value="z_to_a"
                                                    {{ $common_condition_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-label"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Brand') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The list of well known brands.') }}</p>
                        </div>
                    </div>
                    @php($brand_default_status = Helpers::get_business_settings('brand_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('Currently sorting this section by active brands') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="brand_default_status" value="1"
                                               class="toggle-switch-input collapse-div-toggler"
                                            {{ $brand_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="brand_default_status" value="0"
                                               class="toggle-switch-input collapse-div-toggler"
                                            {{ $brand_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($brand_sort_by_general = $priorityValues['brand_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_sort_by_general" value="latest"
                                                    {{ $brand_sort_by_general == 'latest' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by newest') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_sort_by_general" value="oldest"
                                                    {{ $brand_sort_by_general == 'oldest' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by First created') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_sort_by_general" value="order_count"
                                                    {{ $brand_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_sort_by_general" value="a_to_z"
                                                    {{ $brand_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_sort_by_general" value="z_to_a"
                                                    {{ $brand_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-labels"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Brand wise product list') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The Brand wise product list groups similar items together arranged with the latest brand first.') }}</p>
                        </div>
                    </div>
                    @php($brand_item_default_status = Helpers::get_business_settings('brand_item_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('This section is currently sorted by latest created items.') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="brand_item_default_status"
                                               value="1" class="toggle-switch-input collapse-div-toggler"
                                            {{ $brand_item_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="brand_item_default_status"
                                               value="0" class="toggle-switch-input collapse-div-toggler"
                                            {{ $brand_item_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">

                                        @php($brand_item_sort_by_general = $priorityValues['brand_item_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">

                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_general" value="order_count"
                                                    {{ $brand_item_sort_by_general == 'order_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Orders') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_general" value="review_count"
                                                    {{ $brand_item_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by reviews count') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_general" value="rating"
                                                    {{ $brand_item_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by ratings') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_general" value="a_to_z"
                                                    {{ $brand_item_sort_by_general == 'a_to_z' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (A to Z)') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_general" value="z_to_a"
                                                    {{ $brand_item_sort_by_general == 'z_to_a' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Sort by Alphabetical (Z to A)') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($brand_item_sort_by_unavailable = $priorityValues['brand_item_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_unavailable" value="last"
                                                    {{ $brand_item_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show stockout products in the last') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_unavailable" value="remove"
                                                    {{ $brand_item_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove stockout products from the list') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_unavailable" value="none"
                                                    {{ $brand_item_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($brand_item_sort_by_temp_closed = $priorityValues['brand_item_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_temp_closed" value="last"
                                                    {{ $brand_item_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Show product in the last if store is temporarily off') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_temp_closed" value="remove"
                                                    {{ $brand_item_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Remove product from the list if store is temporarily off') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                       name="brand_item_sort_by_temp_closed" value="none"
                                                    {{ $brand_item_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('None') }}
                                                </span>
                                            </label>
                                        </div>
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
                        <span class="tps-card__brand"><i class="tio-poi"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Top offer near me') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The store list arranges stores based on the discount and closest to the customers location.') }}</p>
                        </div>
                    </div>
                    @php($top_offer_near_me_stores_default_status = Helpers::get_business_settings('top_offer_near_me_stores_default_status') ?? 1)
                    <div class="tps-card__body">
                        <div class="d-flex flex-column">
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use default sorting list') }}</h5>
                                        <p class="fs-12 text-muted mb-0">{{ translate('This section sorted based on the discount and closest to the customers location') }}</p>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="top_offer_near_me_stores_default_status"
                                                value="1" class="toggle-switch-input collapse-div-toggler"
                                            {{ $top_offer_near_me_stores_default_status == '1' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                    </label>
                                </div>
                            </div>
                            <div class="sorting-card tps-repeat-row">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="w-0 flex-grow">
                                        <h5 class="tps-toggle-row__title mb-1">{{ translate('Use custom sorting list') }}</h5>
                                    </div>
                                    <label class="switch--custom-label toggle-switch toggle-switch-sm d-inline-flex">
                                        <input type="radio" name="top_offer_near_me_stores_default_status"
                                                value="0" class="toggle-switch-input collapse-div-toggler"
                                            {{ $top_offer_near_me_stores_default_status == '0' ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                    </label>
                                </div>
                                <div class="inner-collapse-div">
                                    <div class="pt-3 d-flex flex-column gap-3">
                                        @php($top_offer_near_me_stores_sort_by_general = $priorityValues['top_offer_near_me_stores_sort_by_general|general'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="top_offer_near_me_stores_sort_by_general" value="review_count"
                                                    {{ $top_offer_near_me_stores_sort_by_general == 'review_count' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Sort by reviews count') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="top_offer_near_me_stores_sort_by_general" value="rating"
                                                    {{ $top_offer_near_me_stores_sort_by_general == 'rating' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Sort by ratings') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="top_offer_near_me_stores_sort_by_general" value="asc_discount"
                                                    {{ $top_offer_near_me_stores_sort_by_general == 'asc_discount' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Based on the Discount amount - Ascending') }}
                                                </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                    name="top_offer_near_me_stores_sort_by_general" value="desc_discount"
                                                    {{ $top_offer_near_me_stores_sort_by_general == 'desc_discount' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                    {{ translate('Based on the Discount amount - Descending') }}
                                                </span>
                                            </label>
                                        </div>
                                        @php($top_offer_near_me_stores_sort_by_unavailable = $priorityValues['top_offer_near_me_stores_sort_by_unavailable|unavailable'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="top_offer_near_me_stores_sort_by_unavailable" value="last"
                                                    {{ $top_offer_near_me_stores_sort_by_unavailable == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Show currently closed stores in the last') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="top_offer_near_me_stores_sort_by_unavailable" value="remove"
                                                    {{ $top_offer_near_me_stores_sort_by_unavailable == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Remove currently closed stores from the list') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="top_offer_near_me_stores_sort_by_unavailable" value="none"
                                                    {{ $top_offer_near_me_stores_sort_by_unavailable == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('None') }}
                                                    </span>
                                            </label>
                                        </div>
                                        @php($top_offer_near_me_stores_sort_by_temp_closed = $priorityValues['top_offer_near_me_stores_sort_by_temp_closed|temp_closed'] ?? '')
                                        <div class="rounded border bg-white p-3 d-flex flex-column gap-3 fs-14">
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="top_offer_near_me_stores_sort_by_temp_closed" value="last"
                                                    {{ $top_offer_near_me_stores_sort_by_temp_closed == 'last' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Show temporarily off stores in the last') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="top_offer_near_me_stores_sort_by_temp_closed" value="remove"
                                                    {{ $top_offer_near_me_stores_sort_by_temp_closed == 'remove' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('Remove temporarily off stores from the list') }}
                                                    </span>
                                            </label>
                                            <label class="form-check form--check">
                                                <input class="form-check-input" type="radio"
                                                        name="top_offer_near_me_stores_sort_by_temp_closed" value="none"
                                                    {{ $top_offer_near_me_stores_sort_by_temp_closed == 'none' ? 'checked' : '' }}>
                                                <span class="form-check-label">
                                                        {{ translate('None') }}
                                                    </span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 tps-actions--sticky">
                <div class="tps-card">
                    <div class="tps-card__foot">
                        <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        <button type="submit" class="btn btn--primary call-demo min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
    <div id="global_guideline_offcanvas" style="overflow-y: auto;"
    class="custom-offcanvas d-flex flex-column justify-content-between global_guideline_offcanvas">
    <div>
        <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
            <h3 class="mb-0">{{ translate('Priority Settings Guideline') }}</h3>
            <button type="button"
                class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary offcanvas-close fz-15px p-0"
                aria-label="Close">&times;</button>
        </div>

        <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
            <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0 collapsed"
                    type="button" data-toggle="collapse" data-target="#priority_setup_guide" aria-expanded="true">
                    <div
                        class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                        <i class="tio-down-ui"></i>
                    </div>
                    <span class="font-semibold text-left fs-14 text-title">{{ translate('Priority setup') }}</span>
                </button>
                <a href="#priority_setup_form"
                    class="text-info text-underline fs-12 text-nowrap offcanvas-close offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
            </div>
            <div class="collapse mt-3 show" id="priority_setup_guide">
                <div class="card card-body">
                    <div class="">
                        <h5 class="mb-3">{{ translate('Priority setup') }}</h5>
                        <p class="fs-12 mb-0">
                            {{ translate('Controls the display order of items, categories and subcategories across the system.') }}
                        </p>
                        <br>
                        <h5 class="mb-2">{{ translate('Priority Setup Benefit') }}:</h5>
                        <ul class="fs-12">
                            <li>{{ translate('Promotes popular or high-performing items') }}</li>
                            <li>{{ translate('Improves menu navigation and discoverability') }}</li>
                            <li>{{ translate('Creates a consistent and organised listing order') }}</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
            <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0 collapsed"
                    type="button" data-toggle="collapse" data-target="#sorting_options_guide" aria-expanded="true">
                    <div
                        class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                        <i class="tio-down-ui"></i>
                    </div>
                    <span class="font-semibold text-left fs-14 text-title">{{ translate('Sorting Options') }}</span>
                </button>
                <a href="#category_list_section"
                    class="text-info text-underline fs-12 text-nowrap offcanvas-close offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
            </div>
            <div class="collapse mt-3" id="sorting_options_guide">
                <div class="card card-body">
                    <div class="">
                        <h5 class="mb-3">{{ translate('Sorting Options') }}</h5>
                        <ul class="fs-12">
                            <li class="mb-2">
                                <strong>{{ translate('Use Default Sorting') }}:</strong>
                                {{ translate('Items/Categories are displayed based on the system\'s predefined order.') }}
                            </li>
                            <li class="mb-2">
                                <strong>{{ translate('Use Custom Sorting') }}:</strong>
                                {{ translate('Items are arranged based on selected criteria, including') }}:
                                <ul class="mt-2">
                                    <li><strong>{{ translate('Sort by newest') }}:</strong>
                                        {{ translate('Shows the most recently added items or vendors first') }}</li>
                                    <li><strong>{{ translate('Sort by First created') }}:</strong>
                                        {{ translate('Displays the oldest items or vendor first') }}</li>
                                    <li><strong>{{ translate('Sort by Orders') }}:</strong>
                                        {{ translate('Displays items or vendors based on the total number of orders, highest first') }}
                                    </li>
                                    <li><strong>{{ translate('Sort by total vendors') }}:</strong>
                                        {{ translate('Sorts categories or locations based on the number of vendors associated') }}
                                    </li>
                                    <li><strong>{{ translate('Show the nearest item first') }}:</strong>
                                        {{ translate('Displays items from vendors closest to the customer first') }}
                                    </li>
                                    <li><strong>{{ translate('Show unavailable items in the last') }}:</strong>
                                        {{ translate('Place items and vendors that are currently unavailable at the end of the list.') }}
                                    </li>
                                    <li><strong>{{ translate('Remove unavailable items from the list') }}:</strong>
                                        {{ translate('Completely hides items or vendors that are unavailable') }}</li>
                                    <li><strong>{{ translate('Show currently closed vendors in the last') }}:</strong>
                                        {{ translate('Keeps closed vendors at the end of the list while still showing them.') }}
                                    </li>
                                    <li><strong>{{ translate('Remove currently closed vendors from the list') }}:</strong>
                                        {{ translate('Hides all closed vendors entirely.') }}</li>
                                    <li><strong>{{ translate('Show temporarily off vendors in the last') }}:</strong>
                                        {{ translate('Temporarily inactive vendors appear at the end of the list') }}
                                    </li>
                                    <li><strong>{{ translate('Remove temporarily off vendors from the list') }}:</strong>
                                        {{ translate('Temporarily inactive vendors are hidden completely.') }}</li>
                                    <li><strong>{{ translate('Sort new vendors by distance') }}:</strong>
                                        {{ translate('Shows newly added vendors closest to the customer first') }}</li>
                                    <li><strong>{{ translate('Sort new vendors by delivery time') }}:</strong>
                                        {{ translate('Order new vendors based on estimated delivery time, fastest first.') }}
                                    </li>
                                    <li><strong>{{ translate('Show end date near Items First') }}:</strong>
                                        {{ translate('Displays items that are about to expire or whose availability end date is near at the top.') }}
                                    </li>
                                    <li><strong>{{ translate('Alphabetical order (A–Z)') }}:</strong>
                                        {{ translate('Sorts items or vendors in ascending alphabetical order.') }}</li>
                                    <li><strong>{{ translate('Alphabetical order (Z–A)') }}:</strong>
                                        {{ translate('Sorts items or vendors in descending alphabetical order.') }}</li>
                                    <li><strong>{{ translate('Nearest item first') }}:</strong>
                                        {{ translate('Displays items based on proximity to the customer.') }}</li>
                                    <li><strong>{{ translate('Sort by reviews count') }}:</strong>
                                        {{ translate('Order items/vendors by the number of reviews received, highest first.') }}
                                    </li>
                                    <li><strong>{{ translate('Sort by ratings') }}:</strong>
                                        {{ translate('Displays items/vendors with the highest average rating first.') }}
                                    </li>
                                    <li><strong>{{ translate('Show items with rating') }} (4+):</strong>
                                        {{ translate('Displays only items with this rating or higher.') }}</li>
                                    <li><strong>{{ translate('Show items with rating') }} (3.5+):</strong>
                                        {{ translate('Displays items with this rating or higher.') }}</li>
                                    <li><strong>{{ translate('Show items with rating') }} (3+):</strong>
                                        {{ translate('Displays items with this rating or higher.') }}</li>
                                </ul>
                            </li>
                        </ul>
                        <p class="fs-12 mb-0">
                            {{ translate('When Custom Sorting is selected, the system applies the chosen sorting rule dynamically to display items, categories, and subcategories accordingly.') }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<div id="offcanvasOverlay" class="offcanvas-overlay"></div>
@endsection

@push('script_2')
    <script>
        $(".collapse-div-toggler").on('change', function() {
            $(this).closest('.sorting-card').find('.inner-collapse-div').slideDown();
            $(this).closest('.sorting-card').siblings().find('.inner-collapse-div').slideUp();
            $(this).closest('.sorting-card').siblings().find('.toggle-switch-input').prop('checked', false);
        });

        function syncPriorityCollapse() {
            $('.collapse-div-toggler').each(function() {
                $(this).closest('.sorting-card').find('.inner-collapse-div').toggle($(this).prop('checked'));
            });
        }

        $(function() {
            syncPriorityCollapse();
        });

        $('#priority_setup_form').on('reset', function() {
            setTimeout(syncPriorityCollapse);
        });
    </script>
@endpush
