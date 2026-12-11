@extends('layouts.vendor.app')

@section('title', translate('BOGO offer'))

@push('css_or_js')
    @include('partials.promotion._name_cell_styles')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.promotion._item_picker_styles')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/vendor-promotions.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/vendor-promotions.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid vpr">
        <div class="page-header">
            <h1 class="page-header-title">
                <i class="tio-gift"></i>
                <span>
                    {{ translate('BOGO offer') }}
                    <span class="badge badge-soft-dark ml-2">{{ $offers->total() }}</span>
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

            @if($offers->total() === 0)
                <div class="vpr-empty">
                    <img src="{{ asset('public/assets/admin/img/empty.png') }}" alt="">
                    <h5>
                        {{ request()->filled('search')
                            ? translate('No data found')
                            : translate('No BOGO offers yet') }}
                    </h5>
                    <p>
                        {{ request()->filled('search')
                            ? translate('messages.No offer matched your search')
                            : translate('messages.There are no BOGO offers available for your store right now') }}
                    </p>
                </div>
            @else
                <div class="table-responsive datatable-custom">
                    <table class="font-size-sm table table-borderless table-thead-bordered table-nowrap table-align-middle card-table vpr-table table--sticky-actions">
                        <thead class="thead-light">
                        <tr>
                            <th>{{ translate('Information') }}</th>
                            <th>{{ translate('Item quantity') }}</th>
                            <th>{{ translate('messages.Duration') }}</th>
                            <th>{{ translate('Ends on') }}</th>
                            <th>{{ translate('Status') }}</th>
                            <th class="text-center">{{ translate('Action') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($offers as $offer)
                            @php($enrollment = $offer->enrollments->first())
                            @php($ends = $offer->end_date)
                            @php($days_left = $ends ? (int) \Carbon\Carbon::now()->startOfDay()->diffInDays($ends->copy()->startOfDay(), false) : null)
                            @php($has_leave = $offer->actions['can_leave'] || $offer->actions['can_cancel'])
                            <tr>
                                <td class="promo-name-cell">
                                    <div class="vpr-offer promo-name">
                                        <img class="vpr-offer__thumb onerror-image"
                                             data-onerror-image="{{ asset('public/assets/admin/img/900x400/img1.jpg') }}"
                                             src="{{ $offer->image_full_url }}" alt="">
                                        <div class="vpr-offer__body">
                                            <span class="vpr-offer__title promo-name__text" title="{{ $offer->title }}">{{ $offer->title }}</span>
                                            <span class="vpr-offer__id">ID: {{ $offer->id }}</span>
                                        </div>
                                        @include('partials.promotion._visibility_warning', [
                                            'reasons' => $offer->hidden_reasons,
                                            'class' => 'promo-name-warning',
                                        ])
                                    </div>
                                </td>
                                <td>
                                    <div class="vpr-qty">
                                        <span class="vpr-qty__chip">{{ translate('Buy') }} <strong>{{ $offer->buy_qty }}</strong></span>
                                        <span class="vpr-qty__chip vpr-qty__chip--get">{{ translate('Get') }} <strong>{{ $offer->get_qty }}</strong></span>
                                    </div>
                                </td>
                                <td>
                                    @if($offer->start_date)
                                        <div class="vpr-stack">
                                            <span class="vpr-stack__main">{{ \App\CentralLogics\Helpers::date_format($offer->start_date) }} - {{ \App\CentralLogics\Helpers::date_format($offer->end_date) }}</span>
                                            <span class="vpr-stack__sub text-uppercase">{{ \App\CentralLogics\Helpers::time_format($offer->start_date) }} - {{ \App\CentralLogics\Helpers::time_format($offer->end_date) }}</span>
                                        </div>
                                    @else
                                        <span class="vpr-stack__sub">{{ translate('messages.N/A') }}</span>
                                    @endif
                                </td>
                                <td data-order="{{ $ends }}">
                                    @if($ends)
                                        <span class="table-when{{ $days_left < 0 ? ' table-when--stale' : '' }}">
                                            <span class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($ends) }}</span>
                                            <span class="table-when__ago">
                                                @if($days_left > 1)
                                                    {{ translate('Ends') }} {{ $ends->copy()->startOfDay()->diffForHumans(\Carbon\Carbon::now()->startOfDay(), \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW) }}
                                                @elseif($days_left === 1)
                                                    {{ translate('Ends tomorrow') }}
                                                @elseif($days_left === 0)
                                                    {{ translate('Ends today') }}
                                                @elseif($days_left === -1)
                                                    {{ translate('Ended yesterday') }}
                                                @else
                                                    {{ translate('Ended') }} {{ $ends->copy()->startOfDay()->diffForHumans(\Carbon\Carbon::now()->startOfDay(), \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW) }}
                                                @endif
                                            </span>
                                        </span>
                                    @else
                                        <span class="vpr-stack__sub">{{ translate('messages.N/A') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="vpr-status">
                                        @include('vendor-views.promotions.partials._state_badge', [
                                            'enrollment' => $enrollment,
                                            'label' => $offer->state_label,
                                            'note' => $offer->rejection_note,
                                            'ended' => $offer->has_ended,
                                        ])
                                        @include('vendor-views.promotions.partials._live_state', [
                                            'visibility' => $offer->visibility,
                                        ])
                                    </div>
                                </td>
                                <td>
                                    <div class="vpr-actions">
                                        <a class="btn btn-sm action-btn action-btn--view promotion-detail"
                                           href="javascript:" data-url="{{ route('vendor.bogo-offer.detail', $offer->id) }}"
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
                                                @if($offer->actions['can_respond'])
                                                    <a class="dropdown-item respond-enrollment"
                                                       href="javascript:" data-url="{{ route('vendor.bogo-offer.respond', [$offer->id, 'approved']) }}">
                                                        <i class="tio-done"></i>
                                                        {{ translate('messages.Approve') }}
                                                    </a>
                                                    <a class="dropdown-item dropdown-item--danger text--danger reject-enrollment"
                                                       href="javascript:" data-url="{{ route('vendor.bogo-offer.respond', [$offer->id, 'rejected']) }}">
                                                        <i class="tio-clear"></i>
                                                        {{ translate('messages.Deny') }}
                                                    </a>
                                                @else
                                                    @if($offer->actions['can_join'])
                                                        <a class="dropdown-item join-offer"
                                                           href="javascript:" data-id="{{ $offer->id }}"
                                                           data-buy="{{ $offer->buy_qty }}" data-get="{{ $offer->get_qty }}">
                                                            <i class="tio-add-circle-outlined"></i>
                                                            {{ translate('messages.Join') }}
                                                        </a>
                                                    @endif

                                                    @if($offer->actions['can_resubmit'])
                                                        <a class="dropdown-item edit-items"
                                                           href="javascript:" data-id="{{ $offer->id }}"
                                                           data-buy="{{ $offer->buy_qty }}" data-get="{{ $offer->get_qty }}"
                                                           data-payload="{{ json_encode($enrollment->pickerPayload()) }}">
                                                            <i class="tio-edit"></i>
                                                            {{ translate('Edit items') }}
                                                        </a>
                                                    @endif

                                                    @if($has_leave)
                                                        <a class="dropdown-item dropdown-item--danger text--danger form-alert"
                                                           href="javascript:" data-id="leave-bogo-{{ $offer->id }}"
                                                           data-message="{{ $offer->actions['can_leave']
                                                               ? translate('Want to leave this BOGO offer?')
                                                               : translate('Want to cancel this request?') }}">
                                                            <i class="tio-delete-outlined"></i>
                                                            {{ $offer->actions['can_leave']
                                                                ? translate('messages.Leave')
                                                                : translate('Cancel request') }}
                                                        </a>
                                                    @endif

                                                    @if(! array_filter($offer->actions))
                                                        <span class="dropdown-item disabled">
                                                            <i class="tio-info-outined"></i>
                                                            {{ $offer->locked_reason ?: translate('messages.No action available') }}
                                                        </span>
                                                    @endif
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    @if($has_leave)
                                        <form action="{{ route('vendor.bogo-offer.leave', $offer->id) }}" method="post"
                                              id="leave-bogo-{{ $offer->id }}" class="d-none">
                                            @csrf @method('delete')
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if(count($offers) !== 0)
                    <hr>
                @endif
                <div class="page-area">
                    {!! $offers->withQueryString()->links() !!}
                </div>
            @endif
        </div>
    </div>

    <div id="offcanvas__join_offer" class="custom-offcanvas vpr-offcanvas" style="--offcanvas-width: 620px">
        <div class="tps tps-drawer vpr-drawer">
            <div class="custom-offcanvas-header tps-drawer__head">
                <span class="tps-card__brand"><i class="tio-gift"></i></span>
                <div class="tps-card__titles">
                    <h3 class="tps-card__title">{{ translate('messages.Select items for BOGO offer') }}</h3>
                    <p class="tps-card__subtitle">
                        {{ translate('Buy') }}: <strong class="buy-required">0</strong>
                        &middot;
                        {{ translate('Get') }}: <strong class="get-required">0</strong>
                    </p>
                </div>
                <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('Close') }}"><i class="tio-clear"></i></button>
            </div>

            <div class="tps-drawer__body">
                @foreach(['buy', 'get'] as $type)
                    <div class="tps-drawer__section">
                        <div class="tps-drawer__panel vpr-side">
                            <div class="vpr-side__head">
                                <h4 class="vpr-side__title">{{ $type === 'buy' ? translate('Buy item') : translate('Get item') }}</h4>
                                <span class="vpr-side__progress {{ $type }}-total-wrap d-none">
                                    <strong class="{{ $type }}-total">0</strong>/<span class="{{ $type }}-required">0</span>
                                </span>
                            </div>
                            <div class="tps-note tps-note--warn">
                                <i class="tio-warning-outlined"></i>
                                <p>
                                    {{ translate('messages.You must add') }}
                                    <strong class="{{ $type }}-required">0</strong>
                                    {{ $type === 'buy'
                                        ? translate('messages.quantities of the item as the buy quantity for this BOGO offer')
                                        : translate('messages.quantity of the item as the Get quantity for this BOGO offer') }}
                                </p>
                            </div>

                            <label class="tps-field__label">
                                {{ translate('messages.Select Item') }} <span class="text-danger">*</span>
                            </label>
                            <select class="form-control h--45px food-picker" data-type="{{ $type }}">
                                <option value="">{{ translate('messages.Select Item') }}</option>
                            </select>

                            <div class="selected-items" data-type="{{ $type }}"></div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="tps-drawer__foot">
                <button type="button" class="btn btn--reset" id="bogo_reset">{{ translate('messages.Reset') }}</button>
                <button type="button" class="btn btn--primary" id="bogo_submit">{{ translate('messages.Join') }}</button>
            </div>
        </div>
    </div>

    <div id="offcanvas__promotion_detail" class="custom-offcanvas vpr-offcanvas" style="--offcanvas-width: 620px">
        <div id="promotion-detail-body"></div>
    </div>

    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>

    @include('partials.promotion._visibility_modal', ['promotionLabel' => translate('messages.BOGO offer')])
    @include('partials.promotion._item_options_modal')

    <div class="modal fade vpr-modal" id="editItemsModal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header modal-header--pro">
                    <span class="modal-header__icon" aria-hidden="true"><i class="tio-edit"></i></span>
                    <h4 class="modal-title">{{ translate('messages.Edit the items of this BOGO offer') }}?</h4>
                    <button type="button" class="close modal-header__close" data-dismiss="modal"
                            aria-label="{{ translate('Close') }}"><span class="tio-clear" aria-hidden="true"></span></button>
                </div>
                <div class="modal-body">
                    <ul class="vpr-modal__list">
                        <li>{{ translate("messages.Customers who already added this BOGO offer to their cart won't be able to place an order with it until they remove it and add it again") }}</li>
                        <li>{{ translate('messages.The offer goes back to pending and stops applying until the admin approves the new selection') }}</li>
                    </ul>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--reset" data-dismiss="modal">
                        {{ translate('messages.Cancel') }}
                    </button>
                    <button type="button" class="btn btn--primary" id="edit_items_confirm">
                        {{ translate('Edit items') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade vpr-modal" id="rejectModal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form id="reject-form" method="post" class="modal-content">
                @csrf
                <div class="modal-header modal-header--pro">
                    <span class="modal-header__icon" aria-hidden="true"><i class="tio-clear-circle-outlined"></i></span>
                    <div>
                        <h4 class="modal-title">{{ translate('messages.Decline this BOGO offer') }}?</h4>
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

        const requiredQty = {buy: 0, get: 0};
        const selected = {buy: [], get: []};
        let foodCatalog = [];

        $.ajaxSetup({headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')}});

        const drawer = $('#offcanvas__join_offer');

        const foodsEndpoint = '{{ route('vendor.bogo-offer.store-items') }}';

        function initSelect2($el, placeholder) {
            $el.select2({width: '100%', placeholder: placeholder, dropdownParent: drawer});
        }
    </script>

    @include('partials.bogo._item_picker_scripts')

    <script>
        "use strict";

        let joiningOfferId = null;
        let submitUrl = null;

        function loadMenuInto(callback) {
            $.get(foodsEndpoint, function (items) {
                foodCatalog = items;

                const options = items.map(i =>
                    `<option value="${i.id}" ${i.is_available ? '' : 'disabled'}>${escapeHtml(i.name)}</option>`
                ).join('');

                $('.food-picker').each(function () {
                    const $picker = $(this);
                    if ($picker.hasClass('select2-hidden-accessible')) $picker.select2('destroy');
                    $picker.prop('disabled', false)
                        .html(`<option value="">{{ translate('messages.Select Item') }}</option>` + options);
                    initFoodSelect2($picker, '{{ translate('messages.Select Item') }}');
                });

                if (callback) callback();
            });
        }

        function openJoinDrawer(offerId, buy, get, url, label, payload) {
            joiningOfferId = offerId;
            submitUrl = url;
            requiredQty.buy = Number(buy);
            requiredQty.get = Number(get);

            $('.buy-required').text(requiredQty.buy);
            $('.get-required').text(requiredQty.get);
            $('#bogo_submit').text(label).prop('disabled', false);

            resetSelections();
            loadMenuInto(payload ? () => seedSelections(payload) : null);

            $('.custom-offcanvas').not(drawer).removeClass('open');

            drawer.addClass('open');
            $('#offcanvasOverlay').addClass('show');
        }

        $(document).on('click', '.join-offer', function () {
            openJoinDrawer(
                $(this).data('id'), $(this).data('buy'), $(this).data('get'),
                '{{ url('vendor-panel/bogo-offer/join') }}/' + $(this).data('id'),
                '{{ translate('messages.Join') }}'
            );
        });

        let pendingEdit = null;

        $(document).on('click', '.edit-items', function () {
            pendingEdit = {
                id: $(this).data('id'),
                buy: $(this).data('buy'),
                get: $(this).data('get'),
                payload: $(this).data('payload')
            };

            $('#editItemsModal').modal('show');
        });

        $('#edit_items_confirm').on('click', function () {
            if (!pendingEdit) return;

            $('#editItemsModal').modal('hide');

            openJoinDrawer(
                pendingEdit.id, pendingEdit.buy, pendingEdit.get,
                '{{ url('vendor-panel/bogo-offer/resubmit') }}/' + pendingEdit.id,
                '{{ translate('messages.Submit') }}',
                pendingEdit.payload
            );
        });

        $('#bogo_reset').on('click', resetSelections);

        $('#bogo_submit').on('click', function () {
            const $button = $(this);
            if ($button.prop('disabled')) return;

            const payload = type => selected[type].map(i => ({
                item_id: i.item_id,
                quantity: i.quantity,
                variations: i.selected_variations,
                add_on_ids: i.add_on_ids,
                add_on_qtys: i.add_on_qtys
            }));

            $button.prop('disabled', true);

            $.post({
                url: submitUrl,
                data: {buy_items: payload('buy'), get_items: payload('get')},
                success: function () {
                    toastr.success('{{ translate('Your request has been sent to the admin') }}');
                    setTimeout(() => location.reload(), 1500);
                },
                error: function (xhr) {
                    $button.prop('disabled', false);
                    const errors = xhr.responseJSON?.errors || [];
                    errors.length
                        ? errors.forEach(e => toastr.error(e.message))
                        : toastr.error('{{ translate('messages.Something went wrong') }}');
                }
            });
        });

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

        $(document).on('click', '.respond-enrollment', function () {
            const url = $(this).data('url');
            Swal.fire({
                title: '{{ translate('Are you sure?') }}',
                text: '{{ translate('messages.you want to join this BOGO offer') }}',
                type: 'warning',
                showCancelButton: true,
                cancelButtonColor: 'default',
                confirmButtonColor: '#FC6A57',
                cancelButtonText: '{{ translate('No') }}',
                confirmButtonText: '{{ translate('Yes') }}',
                reverseButtons: true
            }).then((result) => {
                if (result.value) $.post(url, {}, () => location.reload());
            });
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
