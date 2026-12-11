@php use App\CentralLogics\Helpers; @endphp
@extends('layouts.admin.app')

@section('title',translate('Review list'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/dm-review-modal.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/dm-review-modal.css')) }}">
@endpush

@section('content')
    @php($review_filters = array_filter(request()->only(['deliveryman_id', 'order_by']), fn ($value) => !in_array($value, [null, '', 'all'], true)))
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title text-break">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/outline/delivery-man.svg')}}" alt="">
                </span>
                <span>
                    {{translate('messages.Deliveryman reviews')}}
                    <span class="badge badge-soft-dark ml-2" id="itemCount">
                        {{$reviews->total()}}
                    </span>
                </span>
            </h1>
        </div>

        <div class="row gx-2 gx-lg-3">
            <div class="col-sm-12 col-lg-12 mb-3 mb-lg-2">
                <div class="card">
                    <div class="card-header py-2 border-0">
                        <span class="card-header-title"></span>
                        <div class="search--button-wrapper justify-content-end">
                            <form class="search-form theme-style mr-auto">
                                @foreach($review_filters as $name => $value)
                                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                @endforeach
                                <div class="input-group input--group">
                                    <input id="datatableSearch" name="search" type="search" class="form-control"
                                           placeholder="{{ translate('Search by deliveryman, customer, order ID or review') }}"
                                           value="{{ request()->input('search') }}"
                                           aria-label="{{ translate('Search by deliveryman, customer, order ID or review') }}">
                                    <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                                </div>
                            </form>
                            @if(request()->input('search'))
                                <a class="btn btn--primary ml-2" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                            @endif

                            <div class="hs-unfold mr-2">
                                <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
                                   role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                                    <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                                    @if(count($review_filters))
                                        <span class="badge badge-success badge-pill ml-1">{{ count($review_filters) }}</span>
                                    @endif
                                </a>
                            </div>

                            <div class="hs-unfold mr-2">
                                <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                                   href="javascript:"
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
                                       href="{{route('admin.users.delivery-man.reviews.export', array_merge(request()->query(), ['type' => 'excel']))}}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                                             src="{{ asset('public/assets/admin/svg/components/excel.svg') }}"
                                             alt="Image Description">
                                        Excel
                                    </a>
                                    <a id="export-csv" class="dropdown-item"
                                       href="{{route('admin.users.delivery-man.reviews.export', array_merge(request()->query(), ['type' => 'csv']))}}">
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
                               class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions"
                               data-hs-datatables-options='{
                                 "order": [],
                                 "orderCellsTop": true,
                                 "paging": false
                               }'>
                            <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{translate('Order ID')}}</th>
                                <th class="border-0">{{translate('Deliveryman')}}</th>
                                <th class="border-0">{{translate('messages.Customer')}}</th>
                                <th class="border-0">{{translate('messages.Rating')}}</th>
                                <th class="border-0">{{translate('messages.review')}}</th>
                                <th class="border-0">{{translate('messages.Date')}}</th>
                                <th class="border-0">{{translate('messages.Visibility')}}</th>
                                <th class="border-0 text-center">{{translate('messages.Action')}}</th>
                            </tr>
                            </thead>

                            <tbody id="set-rows">
                            @foreach($reviews as $review)
                                <tr>
                                    <td>
                                        @php($order_url = $review->order?->order_type === 'parcel'
                                            ? route('admin.parcel.order.details', [$review->order_id, 'module_id' => $review->order?->module_id])
                                            : route('admin.order.details', [$review->order_id, 'module_id' => $review->order?->module_id]))
                                        <a class="text-dark" href="{{ $order_url }}">{{ $review->order_id }}</a>
                                    </td>
                                    <td>
                                        @if($review->delivery_man)
                                            <span class="d-block font-size-sm text-body">
                                                <a href="{{ route('admin.users.delivery-man.preview', [$review->delivery_man_id]) }}"
                                                   class="media gap-2 align-items-center text-dark">
                                                    @include('partials._user-avatar', [
                                                        'imageUrl' => $review->delivery_man->image_full_url,
                                                        'size' => 48,
                                                        'alt' => $review->delivery_man->full_name,
                                                    ])
                                                    <div class="meida-body">
                                                        <div title="{{ $review->delivery_man?->full_name }}">{{ $review->delivery_man?->full_name }}</div>
                                                        <div>{{ $review->delivery_man?->phone }}</div>
                                                    </div>
                                                </a>
                                            </span>
                                        @else
                                            <div class="text-muted">{{ translate('No data found') }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($review->customer)
                                            <a href="{{route('admin.users.customer.view',[$review->user_id])}}"
                                               class="text-dark">
                                                {{ $review->customer->full_name }}
                                            </a>
                                        @else
                                            <div
                                                class="text-muted">{{translate('No data found')}}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex">
                                            <label
                                                class="badge badge-soft-warning mb-0 d-flex align-items-center gap-1 justify-content-center">
                                                <span class="d-inline-block mt-3px">{{$review->rating}}</span>
                                                <i class="tio-star"></i>
                                            </label>
                                        </div>
                                    </td>
                                    <td>
                                        @if($review->comment)
                                            <div class="cursor-pointer text-wrap max-349 min-w-100px max-text-2-line"
                                                 data-toggle="tooltip" data-placement="top"
                                                 title="{{$review->comment}}">
                                                {{$review->comment}}
                                            </div>
                                        @else
                                            <span class="text-muted font-size-sm font-italic">{{translate('messages.No comment left')}}</span>
                                        @endif
                                        @if($review->attachment_count)
                                            <span class="cell-chips d-block mt-1">
                                                <span class="cell-chip" title="{{ translate('messages.Review attachment') }}"><i class="tio-image"></i> {{ $review->attachment_count }}</span>
                                            </span>
                                        @endif
                                    </td>
                                    <td data-order="{{ $review->created_at }}">
                                        <span class="table-when">
                                            <span class="table-when__day">{{ Helpers::date_format($review->created_at) }}</span>
                                            <span class="table-when__ago text-uppercase" title="{{ Helpers::time_date_format($review->created_at) }}">
                                                {{ Helpers::time_format($review->created_at) }}
                                            </span>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="status-toggle" data-status="{{ $review->status ? 1 : 0 }}">
                                            <label class="toggle-switch toggle-switch-sm" for="dmReviewCheckbox{{ $review->id }}">
                                                <input type="checkbox" id="dmReviewCheckbox{{ $review->id }}"
                                                       class="toggle-switch-input status_form_alert"
                                                       data-id="dm-review-status-{{ $review->id }}"
                                                       data-label-on="{{ translate('messages.Visible') }}"
                                                       data-label-off="{{ translate('messages.Hidden') }}"
                                                       data-message="{{ $review->status ? translate('messages.You want to hide this review for customer') : translate('messages.You want to show this review for customer') }}"
                                                       @checked($review->status)>
                                                <span class="toggle-switch-label">
                                                    <span class="toggle-switch-indicator"></span>
                                                </span>
                                            </label>
                                            <span class="status-toggle__text" aria-live="polite">
                                                {{ $review->status ? translate('messages.Visible') : translate('messages.Hidden') }}
                                            </span>
                                        </div>
                                        <form action="{{ route('admin.users.delivery-man.reviews.status', [$review->id, $review->status ? 0 : 1]) }}" method="get" id="dm-review-status-{{ $review->id }}"></form>
                                    </td>
                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="btn action-btn action-btn--view" id="view-details" href="#"
                                               title="{{ translate('messages.View') }}" data-order_id="{{$review->order_id}}"
                                               data-order_url="{{ $order_url }}"
                                               data-date="{{ Helpers::time_date_format($review->created_at) }}"
                                               data-name="{{ $review->delivery_man?->full_name ?? translate('No data found') }}"
                                               data-image="{{ $review->delivery_man?->image_full_url }}"
                                               data-phone="{{ $review->delivery_man?->phone }}"
                                               data-rating="{{$review->rating}}"
                                               data-customer="{{ $review->customer?->full_name ?? translate('No data found') }}"
                                               data-attachments='@json($review->attachment_full_url)'
                                               data-comment="{{$review->comment}}" >
                                                <i class="tio-visible-outlined"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>

                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($reviews->isNotEmpty())
                        <hr>
                    @endif
                    <div class="page-area">
                        {!! $reviews->links() !!}
                    </div>
                    @if($reviews->isEmpty())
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
    </div>

    <div class="modal fade" id="deliverymanReviewModal" tabindex="-1" role="dialog"
         aria-labelledby="deliverymanReviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header modal-header--pro">
                    <span class="modal-header__icon" aria-hidden="true"><i class="tio-chat-outlined"></i></span>
                    <div>
                        <h4 class="modal-title" id="deliverymanReviewModalLabel">{{ translate('Deliveryman review') }}</h4>
                        <p>
                            <a id="order-link" href="#" class="font-semibold">{{ translate('Order') }} #<span id="order-id"></span></a>
                            · <span id="date"></span>
                        </p>
                    </div>
                    <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="{{ translate('messages.Close') }}">
                        <span class="tio-clear" aria-hidden="true"></span>
                    </button>
                </div>
                <div class="modal-body dmrv">
                    <div class="dmrv-score">
                        <div>
                            <span class="dmrv-label">{{ translate('Rating') }}</span>
                            <span class="dmrv-score__value" id="rating"></span><span class="dmrv-score__scale">/5</span>
                        </div>
                        <span class="dmrv-stars" id="rating-stars" aria-hidden="true">
                            @for ($star = 1; $star <= 5; $star++)
                                <i class="tio-star" data-star="{{ $star }}"></i>
                            @endfor
                        </span>
                    </div>

                    <div class="dmrv-people">
                        <div class="dmrv-person">
                            <span class="dmrv-label">{{ translate('Deliveryman') }}</span>
                            <div class="dmrv-person__row">
                                <img id="review-dm-image" class="dmrv-avatar onerror-image" src=""
                                     data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="">
                                <div class="dmrv-person__text">
                                    <div id="name" class="dmrv-person__name"></div>
                                    <a id="phone" href="tel:" class="dmrv-person__meta"><i class="tio-call-talking-quiet"></i><span id="phone-text"></span></a>
                                </div>
                            </div>
                        </div>
                        <div class="dmrv-person">
                            <span class="dmrv-label">{{ translate('messages.Reviewed by') }}</span>
                            <div class="dmrv-person__row">
                                <span class="dmrv-avatar dmrv-avatar--icon" aria-hidden="true"><i class="tio-user-outlined"></i></span>
                                <div class="dmrv-person__text">
                                    <div id="customer" class="dmrv-person__name"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <span class="dmrv-label">{{ translate('review') }}</span>
                        <p id="comment" class="dmrv-quote"></p>
                    </div>

                    <div id="attachments-block" class="d-none">
                        <span class="dmrv-label">{{ translate('Attachments') }}</span>
                        <div id="attachments" class="dmrv-attachments"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            @include('partials._filter-drawer-head', [
                'fd_title' => translate('Review filter'),
            ])

            <form class="card-body sidebar-body sidebar-scrollbar" method="get" id="dm_review_filter_form">
                @if(request('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif

                <small class="text-cap mb-3">{{ translate('Deliveryman') }}</small>
                <select name="deliveryman_id" class="form-control js-select2-custom">
                    <option value="all">{{ translate('All deliveryman') }}</option>
                    @foreach($deliveryMen ?? [] as $deliveryMan)
                        <option value="{{ $deliveryMan->id }}" @selected($deliveryMan->id == request('deliveryman_id'))>{{ $deliveryMan->full_name }}</option>
                    @endforeach
                </select>

                <hr class="my-4">

                <small class="text-cap mb-3">{{ translate('Sort by') }}</small>
                <select name="order_by" class="form-control js-select2-custom">
                    <option value="">{{ translate('Latest ratings') }}</option>
                    <option value="desc" @selected(request('order_by') === 'desc')>{{ translate('Top ratings') }}</option>
                    <option value="asc" @selected(request('order_by') === 'asc')>{{ translate('Low ratings') }}</option>
                </select>

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['deliveryman_id', 'order_by', 'page']) }}">
                                <i class="tio-clear-circle-outlined"></i> {{ translate('Clear all') }}
                            </a>
                        </div>
                        <div class="col">
                            <button type="submit" class="btn btn-block btn-primary"><i class="tio-filter-list"></i> {{ translate('Apply filters') }}</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection
@push('script_2')
    <script>
        "use strict";
        $(document).on('click', '#view-details', function (e) {
            e.preventDefault();
            const data = $(this).data();
            const modal = $('#deliverymanReviewModal');
            const rating = Number(data.rating) || 0;
            const comment = $.trim(data.comment || '');

            modal.find('#order-id').text(data.order_id);
            modal.find('#order-link').attr('href', data.order_url || '#');
            modal.find('#date').text(data.date);
            modal.find('#review-dm-image').attr('src', data.image || '');
            modal.find('#name').text(data.name);
            modal.find('#phone').toggleClass('d-none', !data.phone).attr('href', 'tel:' + (data.phone || ''));
            modal.find('#phone-text').text(data.phone || '');
            modal.find('#rating').text(rating);
            modal.find('#rating-stars [data-star]').each(function () {
                $(this).toggleClass('is-on', Number($(this).data('star')) <= rating);
            });
            modal.find('#customer').text(data.customer);
            modal.find('#comment')
                .text(comment || '{{ translate('messages.No comment left') }}')
                .toggleClass('dmrv-quote--empty', !comment);

            const attachments = modal.find('#attachments').empty();
            const urls = data.attachments || [];
            $.each(urls, function (index, url) {
                $('<a>', {href: url, target: '_blank', rel: 'noopener'})
                    .append($('<img>', {src: url, alt: '{{ translate('messages.Review attachment') }}'}))
                    .appendTo(attachments);
            });
            modal.find('#attachments-block').toggleClass('d-none', urls.length === 0);

            modal.modal('show');
        });
    </script>
@endpush
