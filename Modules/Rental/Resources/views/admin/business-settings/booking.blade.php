@extends('layouts.admin.app')

@section('title', translate('Business setup'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

{{--
    Business Settings → Rental Booking Setup tab (Figma: Release Content 28792:8499). Built from the
    panel's existing pieces only: tps-card, the boxed toggle-switch, custom-checkbox, the Order
    tab's cancellation-message form/list and its edit drawer.
--}}
@section('content')
@php
    use App\CentralLogics\Helpers;
    use Modules\Rental\Entities\TripCancelReason;
    use Modules\Rental\Support\RentalTripTypes;
@endphp
<div class="content container-fluid tps">
    <div class="page-header">
        <h1 class="page-header-title">
            <span class="page-header-icon">
                <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
            </span>
            <span>{{ translate('Business settings') }}</span>
        </h1>
        @include('admin-views.business-settings.partials.nav-menu')
    </div>

    <form action="{{ route('admin.business-settings.rental.booking.update') }}" method="post" id="rental_booking_settings_form" class="row g-3">
        @csrf
        @foreach (RentalTripTypes::FLOWS as $flow)
            <div class="col-12">
                @if ($flow === RentalTripTypes::SELF && ! RentalTripTypes::digitalPaymentEnabled())
                    {{-- Self-driven deposits are paid online (Figma: "When self driven open"). --}}
                    <div class="alert alert-soft-warning alert--note d-flex align-items-start gap-2 py-2" id="self_driven_digital_payment_note">
                        <i class="tio-error lh-base"></i>
                        <span>
                            {{ translate('messages.Enable Digital Payment and at least one payment gateway to activate Self-Driven rentals') }}.
                            {{ $settings[$flow]['status'] ? translate('messages.Customers can not book self driven rentals until it is enabled.') : '' }}
                            <a href="{{ route('admin.business-settings.business-setup', ['tab' => 'payment']) }}" class="font-semibold text-underline">{{ translate('messages.Go to payment setup') }}</a>
                        </span>
                    </div>
                @endif
                @include('rental::shared._flow-card', [
                    'flow' => $flow,
                    'status' => $settings[$flow]['status'],
                    'types' => $settings[$flow]['types'],
                    'extraView' => $flow === RentalTripTypes::SELF ? 'rental::admin.business-settings.partials._self-driven-documents' : null,
                    'extraData' => ['documents' => $documents, 'depositProcessingTime' => $depositProcessingTime ?? null],
                ])
            </div>
        @endforeach

        <div class="col-12">
            <div class="btn--container justify-content-end">
                <button type="reset" class="btn btn--reset min-w-120px">{{ translate('messages.Reset') }}</button>
                <button type="{{ getEnvMode() != 'demo' ? 'submit' : 'button' }}" class="btn btn--primary call-demo min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
            </div>
        </div>
    </form>

    <div class="row g-3 mt-3">
        <div class="col-12">
            <div class="tps-card" id="trip_cancellation_section">
                <div class="tps-card__head">
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('messages.Setup trip cancellation messages') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('messages.Users cannot cancel a trip if the admin does not specify a cause for cancellation even though they see the cancel trip option. So admin must provide a proper trip cancellation reason and select the related user.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <form action="{{ route('admin.business-settings.rental.trip-cancel-reasons.store') }}" method="post" class="bg--secondary rounded p-20 mb-20">
                        @csrf
                        @if ($language)
                            <div class="js-nav-scroller tabs-slide-wrap tabs-slide-space position-relative hs-nav-scroller-horizontal">
                                <ul class="nav nav-tabs tabs-inner nav--tabs mb-4 border-bottom">
                                    <li class="nav-item">
                                        <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('Default') }}</a>
                                    </li>
                                    @foreach ($language as $lang)
                                        <li class="nav-item">
                                            <a class="nav-link lang_link" href="#" id="{{ $lang }}-link">{{ Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                                <div class="arrow-area">
                                    <div class="button-prev align-items-center">
                                        <button type="button" class="btn btn-click-prev mr-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                                            <i class="tio-chevron-left fs-24"></i>
                                        </button>
                                    </div>
                                    <div class="button-next align-items-center">
                                        <button type="button" class="btn btn-click-next ml-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                                            <i class="tio-chevron-right fs-24"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        @endif
                        <div class="row g-3">
                            <div class="col-sm-6 lang_form default-form">
                                <div class="tps-field form-group mb-0">
                                    <label for="trip_cancellation" class="tps-field__label">{{ translate('messages.Trip cancellation reason') }} ({{ translate('Default') }})</label>
                                    <input type="text" class="form-control h--45px" name="reason[]" id="trip_cancellation" maxlength="255"
                                           placeholder="{{ translate('Ex') . ': ' . translate('messages.Change of plans') }}">
                                    <input type="hidden" name="lang[]" value="default">
                                </div>
                            </div>
                            @if ($language)
                                @foreach ($language as $lang)
                                    <div class="col-sm-6 d-none lang_form" id="{{ $lang }}-form">
                                        <div class="tps-field form-group mb-0">
                                            <label for="trip_cancellation{{ $lang }}" class="tps-field__label">{{ translate('messages.Trip cancellation reason') }} ({{ strtoupper($lang) }})</label>
                                            <input type="text" class="form-control h--45px" name="reason[]" id="trip_cancellation{{ $lang }}" maxlength="255"
                                                   placeholder="{{ translate('Ex') . ': ' . translate('messages.Change of plans') }}">
                                            <input type="hidden" name="lang[]" value="{{ $lang }}">
                                        </div>
                                    </div>
                                @endforeach
                            @endif
                            <div class="col-sm-6">
                                <div class="tps-field form-group mb-0">
                                    <label for="trip_cancel_user_type" class="tps-field__label">
                                        {{ translate('User type') }}
                                        <span class="tps-req">*</span>
                                        <span data-toggle="tooltip" data-placement="right"
                                              data-original-title="{{ translate('messages.The user who sees this reason when cancelling a trip.') }}">
                                            <i class="tio-info text-muted"></i>
                                        </span>
                                    </label>
                                    <select id="trip_cancel_user_type" name="user_type" class="form-control custom-select h--45px" required>
                                        <option value="">{{ translate('messages.Select user type') }}</option>
                                        @foreach (TripCancelReason::USER_TYPES as $userType)
                                            <option value="{{ $userType }}">{{ TripCancelReason::userTypeLabel($userType) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="btn--container justify-content-end">
                                    <button type="reset" class="btn btn--reset min-w-120px">{{ translate('messages.Reset') }}</button>
                                    <button type="{{ getEnvMode() != 'demo' ? 'submit' : 'button' }}" class="btn btn--primary call-demo min-w-120px">{{ translate('messages.Save information') }}</button>
                                </div>
                            </div>
                        </div>
                    </form>

                    <div class="card">
                        <div class="card-header py-2 border-0">
                            <div class="search--button-wrapper">
                                <h5 class="card-title text-title flex-grow-1">{{ translate('messages.Trip cancellation reason list') }}</h5>
                                <select name="type" class="form-control custom-select h--40px w-200px set-filter" data-url="{{ url()->full() }}" data-filter="type">
                                    <option value="all" {{ in_array(request('type'), TripCancelReason::USER_TYPES, true) ? '' : 'selected' }}>{{ translate('messages.All user') }}</option>
                                    @foreach (TripCancelReason::USER_TYPES as $userType)
                                        <option value="{{ $userType }}" {{ request('type') === $userType ? 'selected' : '' }}>{{ TripCancelReason::userTypeLabel($userType) }}</option>
                                    @endforeach
                                </select>
                                <form class="search-form">
                                    @foreach (request()->only(['type', 'sort', 'direction', 'per_page']) as $key => $value)
                                        @if (is_scalar($value) && $value !== '')
                                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                        @endif
                                    @endforeach
                                    <div class="input-group input--group">
                                        <input name="search" value="{{ request('search') }}" type="search" class="form-control h--40px"
                                               placeholder="{{ translate('messages.Search here') }}" aria-label="{{ translate('Search') }}">
                                        <button type="submit" class="btn btn--secondary h--40px"><i class="tio-search"></i></button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        <div class="table-responsive datatable-custom">
                            <table class="table table-borderless table-thead-bordered table-align-middle mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th class="border-0">{{ translate('messages.SL') }}</th>
                                        @foreach (['reason' => translate('messages.Reason'), 'user_type' => translate('User type'), 'status' => translate('messages.Status')] as $column => $title)
                                            @php($sorted = request('sort') === $column)
                                            @php($nextDirection = $sorted && request('direction') !== 'desc' ? 'desc' : 'asc')
                                            <th class="border-0">
                                                <a href="{{ request()->fullUrlWithQuery(['sort' => $column, 'direction' => $nextDirection, 'page' => null]) }}"
                                                   class="d-inline-flex align-items-center gap-1 text-title" title="{{ translate('messages.Sort') }}">
                                                    {{ $title }}
                                                    <i class="{{ $sorted ? (request('direction') === 'desc' ? 'tio-arrow-downward' : 'tio-arrow-upward') : 'tio-arrow-upward opacity-50' }} fs-12"></i>
                                                </a>
                                            </th>
                                        @endforeach
                                        <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($reasons as $key => $reason)
                                        <tr>
                                            <td>{{ $key + $reasons->firstItem() }}</td>
                                            <td>
                                                <span class="d-block text-dark fs-14 line--limit-2 min-w-176px max-w-490" title="{{ $reason->reason }}">{{ $reason->reason }}</span>
                                            </td>
                                            <td class="text-dark fs-14">{{ TripCancelReason::userTypeLabel($reason->user_type) }}</td>
                                            <td>
                                                <label class="toggle-switch toggle-switch-sm" for="trip_reason_status_{{ $reason->id }}">
                                                    <input type="checkbox" class="toggle-switch-input redirect-url" id="trip_reason_status_{{ $reason->id }}"
                                                           data-url="{{ route('admin.business-settings.rental.trip-cancel-reasons.status', [$reason->id, $reason->status ? 0 : 1]) }}"
                                                           {{ $reason->status ? 'checked' : '' }}>
                                                    <span class="toggle-switch-label">
                                                        <span class="toggle-switch-indicator"></span>
                                                    </span>
                                                </label>
                                            </td>
                                            <td>
                                                <div class="btn--container justify-content-center">
                                                    <a class="btn btn-sm action-btn action-btn--edit offcanvas-trigger data-info-show" href="javascript:"
                                                       title="{{ translate('Edit') }}" data-target="#offcanvas__customBtn" data-id="{{ $reason->id }}"
                                                       data-url="{{ route('admin.business-settings.rental.trip-cancel-reasons.edit', [$reason->id]) }}"><i class="tio-edit"></i></a>
                                                    <a class="btn btn-sm action-btn action-btn--delete form-alert" href="javascript:"
                                                       data-id="trip-cancellation-reason-{{ $reason->id }}"
                                                       data-message="{{ translate('messages.If you want to delete this reason, please confirm your decision.') }}"
                                                       title="{{ translate('messages.Delete') }}"><i class="tio-delete-outlined"></i></a>
                                                    <form action="{{ route('admin.business-settings.rental.trip-cancel-reasons.destroy', [$reason->id]) }}"
                                                          method="post" id="trip-cancellation-reason-{{ $reason->id }}">
                                                        @csrf @method('delete')
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if (count($reasons) === 0)
                                <div class="empty--data">
                                    <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                                    <h5>{{ translate('No data found') }}</h5>
                                </div>
                            @endif
                        </div>
                        @if (count($reasons) !== 0)
                            <div class="page-area">
                                {!! $reasons->withQueryString()->links() !!}
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="offcanvasOverlay" class="offcanvas-overlay"></div>
<div id="offcanvas__customBtn" class="custom-offcanvas d-flex flex-column justify-content-between">
    <div id="data-view" class="h-100"></div>
</div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/offcanvas-edit.js') }}"></script>
    @include('rental::shared._flow-card-script')
    <script>
        "use strict";
        // Same guard as Service's instant / schedule booking: the server refuses both off too.
        $(document).on('change', '#rental_booking_settings_form .rental-flow-status', function () {
            if ($('#rental_booking_settings_form .rental-flow-status:checked').length === 0) {
                $(this).prop('checked', true);
                toastr.warning('{{ translate('messages.At least one rental option must be enabled') }}');
            }
        });

        $(document).on('change', '.rental-identity-status', function () {
            this.checked ? $('.rental-identity-box').slideDown() : $('.rental-identity-box').slideUp();
        });

        $('#rental_booking_settings_form').on('reset', function () {
            setTimeout(() => $('.rental-identity-box').toggle($('.rental-identity-status').is(':checked')), 0);
        });
    </script>
@endpush
