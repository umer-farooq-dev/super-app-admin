@extends('layouts.vendor.app')

@section('title', translate('Happy hour'))

@push('css_or_js')
    @include('partials.promotion._name_cell_styles')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/vendor-promotions.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/vendor-promotions.css')) }}">
@endpush

@php($duration_labels = [
    'daily' => translate('Daily'),
    'weekly' => translate('Weekly'),
    'custom' => translate('messages.Custom'),
])

@section('content')
    <div class="content container-fluid vpr">
        <div class="page-header">
            <h1 class="page-header-title">
                <i class="tio-time"></i>
                <span>
                    {{ translate('Happy hour') }}
                    <span class="badge badge-soft-dark ml-2">{{ $happyHours->total() }}</span>
                </span>
            </h1>
        </div>

        <div class="card">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    <form class="mr-auto" id="search-form" action="{{ url()->current() }}" method="GET">
                        <div class="input--group input-group input-group-merge input-group-flush">
                            <input id="datatableSearch_" type="search" name="search" value="{{ request('search') }}"
                                   class="form-control" placeholder="{{ translate('Search') }}"
                                   aria-label="{{ translate('Search') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                </div>
            </div>

            @if($happyHours->total() === 0)
                <div class="vpr-empty">
                    <img src="{{ asset('public/assets/admin/img/empty.png') }}" alt="">
                    <h5>
                        {{ request()->filled('search')
                            ? translate('No data found')
                            : translate('No happy hours yet') }}
                    </h5>
                    <p>
                        {{ request()->filled('search')
                            ? translate('messages.No happy hour matched your search')
                            : translate('messages.There are no happy hours available for your store right now') }}
                    </p>
                </div>
            @else
                <div class="table-responsive datatable-custom">
                    <table class="font-size-sm table table-borderless table-thead-bordered table-nowrap table-align-middle card-table vpr-table">
                        <thead class="thead-light">
                        <tr>
                            <th>{{ translate('Information') }}</th>
                            <th class="col--numeric">{{ translate('messages.Discount') }}</th>
                            <th>{{ translate('messages.Schedule') }}</th>
                            <th>{{ translate('Status') }}</th>
                            <th class="text-center">{{ translate('Action') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($happyHours as $happyHour)
                            @php($enrollment = $happyHour->enrollments->first())
                            @php($has_leave = $happyHour->actions['can_leave'] || $happyHour->actions['can_cancel'])
                            <tr>
                                <td class="promo-name-cell">
                                    <div class="vpr-offer promo-name">
                                        <img class="vpr-offer__thumb onerror-image"
                                             data-onerror-image="{{ asset('public/assets/admin/img/900x400/img1.jpg') }}"
                                             src="{{ $happyHour->cover_image_full_url }}" alt="">
                                        <div class="vpr-offer__body">
                                            <span class="vpr-offer__title promo-name__text" title="{{ $happyHour->title }}">{{ $happyHour->title }}</span>
                                            <span class="vpr-offer__id">ID: {{ $happyHour->id }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="col--numeric" data-order="{{ $happyHour->discount }}">
                                    <div class="vpr-stack">
                                        <span class="vpr-discount">{{ $happyHour->discount }}%</span>
                                        @if($happyHour->min_order_amount)
                                            <span class="vpr-stack__sub">{{ translate('Minimum order amount') }}: {{ \App\CentralLogics\Helpers::format_currency($happyHour->min_order_amount) }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="vpr-stack">
                                        <span class="vpr-stack__main text-uppercase">
                                            {{ $happyHour->start_time ? \App\CentralLogics\Helpers::time_format($happyHour->start_time) : '' }}
                                            -
                                            {{ $happyHour->end_time ? \App\CentralLogics\Helpers::time_format($happyHour->end_time) : '' }}
                                        </span>
                                        <span class="vpr-stack__sub">
                                            @if($happyHour->is_permanent)
                                                {{ translate('messages.Permanent') }}
                                            @elseif($happyHour->duration_type === \App\Models\HappyHour::DURATION_CUSTOM)
                                                {{ translate('messages.Days') }}: {{ count($happyHour->custom_days ?? []) }}
                                            @else
                                                {{ $happyHour->start_date ? $happyHour->start_date->format('d M Y') : translate('N/A') }}
                                                -
                                                {{ $happyHour->end_date ? $happyHour->end_date->format('d M Y') : translate('N/A') }}
                                            @endif
                                        </span>
                                        <span class="vpr-stack__sub">
                                            {{ $duration_labels[$happyHour->duration_type] ?? $happyHour->duration_type }}@if($happyHour->duration_type === \App\Models\HappyHour::DURATION_WEEKLY && $happyHour->weekly_days) · {{ implode(', ', array_map(fn($d) => substr($d, 0, 3), $happyHour->weekly_days)) }}@endif
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div class="vpr-status">
                                        @include('vendor-views.promotions.partials._state_badge', [
                                            'enrollment' => $enrollment,
                                            'label' => $happyHour->state_label,
                                            'note' => $happyHour->rejection_note,
                                            'ended' => $happyHour->has_ended,
                                        ])
                                        @include('vendor-views.promotions.partials._live_state', [
                                            'visibility' => $happyHour->visibility,
                                        ])
                                    </div>
                                </td>
                                <td>
                                    <div class="vpr-actions">
                                        <a class="btn btn-sm action-btn action-btn--view promotion-detail"
                                           href="javascript:" data-url="{{ route('vendor.happy-hour.detail', $happyHour->id) }}"
                                           title="{{ translate('View') }}">
                                            <i class="tio-visible-outlined"></i>
                                        </a>

                                        <div class="dropdown dropdown-2">
                                            <button type="button" class="btn btn-sm action-btn action-btn--menu"
                                                    data-toggle="dropdown" aria-expanded="false"
                                                    title="{{ translate('Action') }}">
                                                <i class="tio-more-vertical"></i>
                                            </button>
                                            <div class="dropdown-menu dropdown-menu-right">
                                                @if($happyHour->actions['can_join'])
                                                    <a class="dropdown-item happy-hour-join"
                                                       href="javascript:" data-form="join-hh-{{ $happyHour->id }}">
                                                        <i class="tio-add-circle-outlined"></i>
                                                        {{ translate('messages.Join') }}
                                                    </a>
                                                @elseif($happyHour->actions['can_respond'])
                                                    <a class="dropdown-item happy-hour-join"
                                                       href="javascript:" data-url="{{ route('vendor.happy-hour.respond', [$happyHour->id, 'approved']) }}">
                                                        <i class="tio-done"></i>
                                                        {{ translate('messages.Approve') }}
                                                    </a>
                                                    <a class="dropdown-item dropdown-item--danger text--danger reject-enrollment"
                                                       href="javascript:" data-url="{{ route('vendor.happy-hour.respond', [$happyHour->id, 'rejected']) }}">
                                                        <i class="tio-clear"></i>
                                                        {{ translate('messages.Deny') }}
                                                    </a>
                                                @elseif($has_leave)
                                                    <a class="dropdown-item dropdown-item--danger text--danger form-alert"
                                                       href="javascript:" data-id="leave-hh-{{ $happyHour->id }}"
                                                       data-message="{{ $happyHour->actions['can_leave']
                                                           ? translate('Want to leave this happy hour?')
                                                           : translate('Want to cancel this request?') }}">
                                                        <i class="tio-delete-outlined"></i>
                                                        {{ $happyHour->actions['can_leave']
                                                            ? translate('messages.Leave')
                                                            : translate('Cancel request') }}
                                                    </a>
                                                @else
                                                    <span class="dropdown-item disabled">
                                                        <i class="tio-info-outined"></i>
                                                        {{ translate('messages.No action available') }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    @if($happyHour->actions['can_join'])
                                        <form action="{{ route('vendor.happy-hour.join', $happyHour->id) }}" method="post"
                                              id="join-hh-{{ $happyHour->id }}" class="d-none">
                                            @csrf
                                        </form>
                                    @elseif($has_leave)
                                        <form action="{{ route('vendor.happy-hour.leave', $happyHour->id) }}" method="post"
                                              id="leave-hh-{{ $happyHour->id }}" class="d-none">
                                            @csrf @method('delete')
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if(count($happyHours) !== 0)
                    <hr>
                @endif
                <div class="page-area">
                    {!! $happyHours->withQueryString()->links() !!}
                </div>
            @endif
        </div>
    </div>

    <div id="offcanvas__promotion_detail" class="custom-offcanvas vpr-offcanvas" style="--offcanvas-width: 560px">
        <div id="promotion-detail-body"></div>
    </div>

    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>

    @include('vendor-views.promotions.happy-hour.partials._join_confirm_modal')

    <div class="modal fade vpr-modal" id="rejectModal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form id="reject-form" method="post" class="modal-content">
                @csrf
                <div class="modal-header modal-header--pro">
                    <span class="modal-header__icon" aria-hidden="true"><i class="tio-clear-circle-outlined"></i></span>
                    <div>
                        <h4 class="modal-title">{{ translate('messages.Decline this happy hour') }}?</h4>
                        <p>{{ translate('messages.The admin will be told you are not taking part') }}</p>
                    </div>
                    <button type="button" class="close modal-header__close" data-dismiss="modal"
                            aria-label="{{ translate('Close') }}"><span class="tio-clear" aria-hidden="true"></span></button>
                </div>
                <div class="modal-body">
                    <label class="input-label" for="rejection_reason">{{ translate('Rejection reason') }}</label>
                    <textarea id="rejection_reason" name="rejection_reason" class="form-control" rows="3" maxlength="255"
                              data-counter="count_rejection_reason"
                              placeholder="{{ translate('messages.Type the reason') }}"></textarea>
                    <small class="vpr-modal__counter"><span id="count_rejection_reason">0</span>/255</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('Close') }}</button>
                    <button type="submit" class="btn btn--primary">{{ translate('Submit') }}</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/offcanvas.js') }}"></script>
    <script>
        "use strict";

        $.ajaxSetup({headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')}});

        $(document).on('click', '.offcanvas-close, #offcanvasOverlay', function () {
            $('.custom-offcanvas').removeClass('open');
            $('#offcanvasOverlay').removeClass('show');
        });

        $(document).on('click', '.promotion-detail', function () {
            const target = $('#offcanvas__promotion_detail');

            $('#promotion-detail-body').html(
                '<div class="d-flex align-items-center justify-content-center h-100">' +
                '<div class="spinner-border text--primary" role="status"></div></div>'
            );
            target.addClass('open');
            $('#offcanvasOverlay').addClass('show');

            $.get($(this).data('url'), function (html) {
                $('#promotion-detail-body').html(html);
                $('#promotion-detail-body [data-toggle="tooltip"]').tooltip();
            }).fail(function () {
                toastr.error('{{ translate('messages.Something went wrong') }}');
                target.removeClass('open');
                $('#offcanvasOverlay').removeClass('show');
            });
        });

        let joinTarget = null;

        $(document).on('click', '.happy-hour-join', function () {
            joinTarget = {form: $(this).data('form'), url: $(this).data('url')};
            $('#happyHourJoinModal').modal('show');
        });

        $('#happy_hour_join_confirm').on('click', function () {
            if (!joinTarget) return;

            $('#happyHourJoinModal').modal('hide');

            joinTarget.form
                ? $('#' + joinTarget.form).submit()
                : $.post(joinTarget.url, {}, () => location.reload());
        });

        $(document).on('click', '.reject-enrollment', function () {
            $('#reject-form').attr('action', $(this).data('url'));
            $('#reject-form')[0].reset();
            $('#count_rejection_reason').text('0');
            $('#rejectModal').modal('show');
        });

        $(document).on('input', '[data-counter]', function () {
            $('#' + $(this).data('counter')).text($(this).val().length);
        });

        $(document).on('click', '.toggle-description', function () {
            const wrapper = $(this).closest('p');
            wrapper.find('.description-short, .description-full').toggleClass('d-none');
            $(this).text($(this).text().trim() === '{{ translate('See more') }}'
                ? '{{ translate('See less') }}'
                : '{{ translate('See more') }}');
        });
    </script>
@endpush
