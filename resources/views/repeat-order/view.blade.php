@extends($layout)

@section('title', translate('Order details'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/order-details.css') }}">
@endpush

@section('content')
    <div class="content container-fluid odv">
        <div class="page-header">
            <h1 class="page-header-title mb-3">
                <span class="page-header-icon">
                    <img src="{{ asset('/public/assets/admin/img/shopping-basket.png') }}" alt="">
                </span>
                <span>{{ translate('Order details') }}</span>
            </h1>
            <ul class="nav nav-tabs border-0 nav--tabs nav--pills mb-2">
                <li class="nav-item">
                    <a class="nav-link text-capitalize text-title {{ $tab === 'details' ? 'active' : '' }}" href="{{ route($routes['repeat'], ['id' => $root->id]) }}">{{ translate('messages.Details') }}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-capitalize text-title {{ $tab === 'log' ? 'active' : '' }}" href="{{ route($routes['repeat'], ['id' => $root->id, 'tab' => 'log']) }}">{{ translate('Activity log') }}</a>
                </li>
            </ul>
        </div>

        <div class="row flex-xl-nowrap">
            <div class="col-lg-8">
                @if ($tab === 'log')
                    @include('repeat-order.partials._activity-log')
                @else
                    @include('repeat-order.partials._details')
                @endif
            </div>
            <div class="col-lg-4 order-print-area-right odv-side">
                @include('repeat-order.partials._side')
            </div>
        </div>
    </div>

    <div class="modal fade" id="cancel-series-modal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route($routes['cancel'], ['id' => $root->id]) }}">
                @csrf
                <div class="modal-body text-center pt-5">
                    <h4>{{ translate('Cancel repeat order') }}?</h4>
                    <p class="text-muted">{{ translate('Every order of this series that has not started will be canceled.') }}</p>
                    <textarea class="form-control" name="reason" rows="2" required placeholder="{{ translate('Cancellation reason') }}"></textarea>
                </div>
                <div class="modal-footer justify-content-center border-0 pb-4">
                    <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('No') }}</button>
                    <button type="submit" class="btn btn-danger">{{ translate('Yes, cancel') }}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="cancel-delivery-modal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="GET" action="{{ route($routes['status']) }}">
                <input type="hidden" name="id" id="cancel-delivery-id">
                <input type="hidden" name="order_status" value="canceled">
                <div class="modal-body text-center pt-5">
                    <h4>{{ translate('Cancel this order') }}? <span id="cancel-delivery-label"></span></h4>
                    <p class="text-muted">{{ translate('Only this order is canceled; the rest of the series stays.') }}</p>
                    <textarea class="form-control" name="reason" rows="2" required placeholder="{{ translate('Cancellation reason') }}"></textarea>
                </div>
                <div class="modal-footer justify-content-center border-0 pb-4">
                    <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('No') }}</button>
                    <button type="submit" class="btn btn-danger">{{ translate('Yes, cancel') }}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="reschedule-delivery-modal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="" id="reschedule-delivery-form">
                @csrf
                <div class="modal-body text-center pt-5">
                    <h4>{{ translate('Reschedule this order') }}? <span id="reschedule-delivery-label"></span></h4>
                    <p class="text-muted">{{ translate('Pick a time between the previous and next delivery') }}</p>
                    <input type="datetime-local" class="form-control" name="schedule_at" id="reschedule-delivery-at" required>
                </div>
                <div class="modal-footer justify-content-center border-0 pb-4">
                    <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('No') }}</button>
                    <button type="submit" class="btn btn--primary">{{ translate('Yes, reschedule') }}</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script_2')
    <script>
        "use strict";
        $(document).on('click', '.cancel-delivery-btn', function () {
            $('#cancel-delivery-id').val($(this).data('id'));
            $('#cancel-delivery-label').text('#' + $(this).data('label'));
            $('#cancel-delivery-modal').modal('show');
        });
        $(document).on('click', '.reschedule-delivery-btn', function () {
            $('#reschedule-delivery-form').attr('action', $(this).data('url'));
            $('#reschedule-delivery-label').text('#' + $(this).data('label'));
            $('#reschedule-delivery-at')
                .attr('min', $(this).data('min') || null)
                .attr('max', $(this).data('max') || null)
                .val($(this).data('schedule'));
            $('#reschedule-delivery-modal').modal('show');
        });
    </script>
@endpush
