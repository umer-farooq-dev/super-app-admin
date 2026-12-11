@extends('layouts.vendor.app')

@section('title',translate('Review list'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/item-reviews.css') }}">
@endpush

@section('content')
    <div class="content container-fluid rvw">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/star.png')}}" alt="">
                </span>
                <span>
                    {{translate('messages.Customers reviews')}}
                    <span class="badge badge-soft-dark ml-2">{{ $reviews->total() }}</span>
                </span>
            </h1>
        </div>
        <div id="review-index" data-ajax-region data-ajax-url="{{ url()->full() }}">
            <div class="card">
                <div class="card-header flex-wrap py-2 border-0">
                    <div class="search--button-wrapper justify-content-end">
                        <form class="search-form mr-auto">
                            <div class="input-group input--group">
                                <input name="search" type="search" value="{{ request()?->search }}" class="form-control h--40px" placeholder="{{ $is_pharmacy_review ? translate('Search by order ID or customer name') : translate('Ex') . ' : ' . translate('Search by') . ' ' . strtolower($module_item_label) . ' ' . translate('Name') }}" aria-label="Search here">
                                <button type="submit" class="btn btn--secondary h--40px"><i class="tio-search"></i></button>
                            </div>
                        </form>
                        <div class="hs-unfold">
                            <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                                href="javascript:;"
                                data-hs-unfold-options="{
                                    &quot;target&quot;: &quot;#usersExportDropdown&quot;,
                                    &quot;type&quot;: &quot;css-animation&quot;
                                }"
                                data-hs-unfold-target="#usersExportDropdown" data-hs-unfold-invoker="">
                                <i class="tio-download-to mr-1"></i> {{ translate('Export') }}
                            </a>

                            <div id="usersExportDropdown"
                                class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right hs-unfold-content-initialized hs-unfold-css-animation animated hs-unfold-reverse-y hs-unfold-hidden">

                                <span class="dropdown-header">{{ translate('Download options') }}</span>
                                <a id="export-excel" class="dropdown-item"
                                    href="{{ route('vendor.reviewsExport', ['export_type' => 'excel', request()->getQueryString()]) }}">
                                    <img class="avatar avatar-xss avatar-4by3 mr-2"
                                        src="{{ asset('public/assets/admin/svg/components/excel.svg') }}"
                                        alt="Image Description">
                                    Excel
                                </a>
                                <a id="export-csv" class="dropdown-item"
                                    href="{{ route('vendor.reviewsExport', ['export_type' => 'excel', request()->getQueryString()]) }}">
                                    <img class="avatar avatar-xss avatar-4by3 mr-2"
                                        src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}"
                                        alt="Image Description">
                                    CSV
                                </a>

                            </div>
                        </div>
                    </div>
                </div>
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
                            @if($is_pharmacy_review)
                                <th class="border-0">{{ translate('messages.Order ID') }}</th>
                            @else
                                <th class="border-0">{{translate('Review ID')}}</th>
                                <th class="border-0">{{ $module_item_label }}</th>
                            @endif
                            <th class="border-0">{{translate('messages.Reviewer')}}</th>
                            <th class="border-0">{{translate('messages.review')}}</th>
                            <th class="border-0">{{translate('messages.Reply')}}</th>
                            <th class="border-0">{{translate('messages.Date')}}</th>
                            <th class="border-0">{{translate('messages.Visibility')}}</th>
                            @if($store_review_reply == '1')
                                <th class="text-center">{{translate('messages.Action')}}</th>
                            @endif
                        </tr>
                        </thead>

                        <tbody>
                        @foreach($reviews as $review)
                            <tr>
                                @if($is_pharmacy_review)
                                <td>
                                    <a class="rvw-id" href="{{ route('vendor.order.details', ['id' => $review->order_id]) }}">{{ $review->order_id }}</a>
                                </td>
                                @else
                                <td><span class="rvw-id">{{$review->review_id}}</span></td>
                                <td>
                                    @if ($review->item)
                                        <div class="media align-items-center rvw-item">
                                            <img class="avatar avatar-lg mr-3 onerror-image"
                                                 src="{{ $review->item['image_full_url'] }}"
                                                 data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                                                 alt="{{ $review->item->name }}">
                                            <div class="media-body cell--truncate">
                                                <a class="rvw-item__name" href="{{ route('vendor.item.view', [$review->item['id']]) }}">
                                                    {{ $display[$review->id]['item_name'] }}
                                                </a>
                                                @if($review->order_id)
                                                    <a class="rvw-meta" href="{{ route('vendor.order.details', ['id' => $review->order_id]) }}">
                                                        <i class="tio-receipt-outlined"></i> {{ translate('messages.Order ID') }}: {{ $review->order_id }}
                                                    </a>
                                                @endif
                                            </div>
                                        </div>
                                    @else
                                        {{ $is_service_review ? translate('messages.Service deleted!') : translate('messages.Food deleted!') }}
                                    @endif
                                </td>
                                @endif
                                <td>
                                    @if($review->customer)
                                        <div>
                                            <h5 class="d-block text-hover-primary mb-1">{{ $display[$review->id]['customer_name'] }} </h5>
                                            <span class="d-block font-size-sm text-body">{{ $display[$review->id]['customer_phone'] }}</span>
                                        </div>
                                    @else
                                        {{translate('No data found')}}
                                    @endif
                                </td>
                                <td class="rvw-cell--text">
                                    <div class="rvw-rating">
                                        <i class="tio-star"></i>
                                        <span class="rvw-rating__value">{{$review->rating}}</span>
                                    </div>
                                    @if($review->comment)
                                        <p class="rvw-comment" data-toggle="tooltip" data-placement="top"
                                           title="{{ $review->comment }}">{{ $review->comment }}</p>
                                    @else
                                        <span class="rvw-muted">{{ translate('messages.No comment left') }}</span>
                                    @endif
                                    @if($display[$review->id]['attachment_count'])
                                        <span class="rvw-chip"><i class="tio-image"></i> {{ $display[$review->id]['attachment_count'] }}</span>
                                    @endif
                                </td>
                                <td class="rvw-cell--text">
                                    @if($review->reply)
                                        <p class="rvw-comment" data-toggle="tooltip" data-placement="top"
                                           title="{{ $review->reply }}">{{ $review->reply }}</p>
                                        @if($review->replied_at)
                                            <span class="rvw-meta">{{ $display[$review->id]['replied_date'] }}</span>
                                        @endif
                                    @else
                                        <span class="rvw-pill rvw-pill--warn">{{ translate('messages.Awaiting reply') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="rvw-date">
                                        <span>{{ $display[$review->id]['created_date'] }}</span>
                                        <span class="rvw-meta">{{ $display[$review->id]['created_time'] }}</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="rvw-pill {{ $review->status ? '' : 'rvw-pill--warn' }}">
                                        {{ $review->status ? translate('messages.Visible') : translate('messages.Hidden') }}
                                    </span>
                                </td>
                                @if($store_review_reply == '1')
                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <button type="button"
                                                    class="btn btn-sm {{ $review->reply ? 'btn-outline-primary' : 'btn--primary' }} rvw-reply-open"
                                                    data-toggle="modal" data-target="#review-reply-modal"
                                                    data-action="{{ route('vendor.review-reply', [$review->id]) }}"
                                                    data-review-id="{{ $review->review_id }}"
                                                    data-date="{{ $display[$review->id]['created_date'] }}, {{ $display[$review->id]['created_time'] }}"
                                                    data-item-name="{{ $review->item?->name ?? ($is_pharmacy_review ? translate('messages.Store review') : ($is_service_review ? translate('messages.Service deleted!') : translate('messages.Food deleted!'))) }}"
                                                    data-item-image="{{ $review->item?->image_full_url }}"
                                                    data-order-id="{{ $review->order_id }}"
                                                    data-customer="{{ $review->customer ? $review->customer->f_name.' '.$review->customer->l_name : translate('No data found') }}"
                                                    data-rating="{{ $review->rating }}"
                                                    data-comment="{{ $review->comment }}"
                                                    data-attachments="{{ json_encode($review->attachment_full_url) }}"
                                                    data-reply="{{ $review->reply }}"
                                                    data-replied-at="{{ $display[$review->id]['replied_date'] }}">
                                                <i class="{{ $review->reply ? 'tio-edit' : 'tio-send' }}"></i> {{ $review->reply ? translate('Edit reply') : translate('messages.Reply') }}
                                            </button>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    @if(count($reviews) !== 0)
                    <hr>
                    @endif
                    <table>
                        <tfoot>
                        {!! $reviews->links() !!}
                        </tfoot>
                    </table>
                    @if(count($reviews) === 0)
                    <div class="empty--data">
                        <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
                        <h5>
                            {{translate('No data found')}}
                        </h5>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        @include('vendor-views.review.partials._reply-modal', ['refresh' => '#review-index'])
    </div>

@endsection

@push('script_2')
    <script>
        "use strict";

        function initReviewDatatable($root) {
            $root.find('#columnSearchDatatable').each(function () {
                $.HSCore.components.HSDatatables.init($(this));
            });
        }

        $(document).on('ready', function () {
            initReviewDatatable($(document));
        });

        $(document).on('ajax:mounted', '#review-index', function () {
            initReviewDatatable($(this));
        });
    </script>
@endpush
