<div class="content container-fluid invoice-page initial-38">
    <div id="printableArea">
        <div>
            <div class="text-center">
                <input type="button" class="btn btn-primary mt-3 non-printable print-Div"
                       value="{{ translate('Proceed, if the thermal printer is ready.') }}" />
                <a href="{{ url()->previous() }}"
                   class="btn btn-danger non-printable mt-3"><i class="tio-arrow-backward"></i> {{ translate('Back') }}</a>
            </div>

            <hr class="non-printable">

            <div class="print--invoice initial-38-1">
                @if ($trip?->provider)
                    <div class="text-center pt-4 mb-3">
                        <img class="invoice-logo" src="{{ asset('/public/assets/admin/img/car_icon.svg') }}"
                             alt="">
                        <div class="top-info">
                            <h2 class="store-name">
                                 {{ $trip?->provider?->name }}
                            </h2>
                            <div>
                                <img src="{{ asset('/public/assets/admin/img/location_icon.svg') }}" alt="">
                                {{ $trip?->provider?->address }}
                            </div>
                            <div class="mt-1 d-flex justify-content-center">
                                <span><img src="{{ asset('/public/assets/admin/img/phone_icon.svg') }}" alt=""></span>&nbsp;
                                <span>{{ $trip?->provider?->phone }}</span>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="img-wrap">
                    <div class="top-info">

                        <img src="{{ asset('/public/assets/admin/img/line_icon.svg') }}" alt="" class="w-100">
                    </div>
                    <div class="order-info-id text-center">
                        <div class="d-flex justify-content-center mb-2 fs-12">
                            <span class="fw-medium">{{ translate('Trip ID') }}</span>
                            <span>:</span>
                            <span class="fw-medium">{{ $trip?->id }}</span>
                        </div>
                        @if ($trip->trip_status === 'canceled')
                            <div class="mb-2 fs-12 font-weight-bold text-danger text-uppercase">{{ translate('messages.Canceled') }}</div>
                        @endif
                        <div>
                            {{ \App\CentralLogics\Helpers::time_date_format($trip?->schedule_at) }}
                        </div>
                        <div>
                            @if ($trip->provider?->gst_status)
                                <span>{{ translate('GST no') }}</span> <span>:</span> <span>{{ $trip?->provider?->gst_code }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="order-info-details">
                        <div class="row mt-3">
                            <div class="col-12">
                                <div class="mb-1">
                                    <span class="opacity-70">{{ translate('Customer name') }}</span> <span>:</span>
                                    <span>{{ $trip?->customer ? $trip?->customer?->fullName : $trip?->user_info['contact_person_name'] }}</span>
                                </div>
                                <div class="mb-1">
                                    <span class="opacity-70">{{ translate('Phone') }}</span> <span>:</span>
                                    <span>{{ $trip?->customer ? $trip?->customer?->phone : $trip?->user_info['contact_person_number'] }}</span>
                                </div>
                                <div class="text-break mb-1">
                                    <span class="opacity-70">{{ translate('Pickup location') }}</span> <span>:</span>
                                    <span>{{ $trip?->pickup_location['location_name'] }}</span>
                                </div>
                                @if (! empty($trip?->destination_location['location_name']))
                                <div class="text-break mb-1">
                                    <span class="opacity-70">{{ translate('messages.Destination location') }}</span> <span>:</span>
                                    <span>{{ $trip?->destination_location['location_name'] }}</span>
                                </div>
                                @endif
                                <div class="mb-1">
                                    <span class="opacity-70">{{ translate('messages.Rent type') }}</span> <span>:</span>
                                    <span>{{ \Modules\Rental\Support\RentalTripTypes::flowLabel($trip->driven_by) }}</span>
                                </div>
                                <div class="mb-1">
                                    <span class="opacity-70">{{ translate('messages.Payment status') }}</span> <span>:</span>
                                    <span>{{ translate('messages.'.$trip->payment_status) }}</span>
                                </div>
                                @if ($trip->payment_method)
                                <div class="mb-1">
                                    <span class="opacity-70">{{ translate('messages.Payment method') }}</span> <span>:</span>
                                    <span>{{ payment_method_label($trip->payment_method) }}</span>
                                </div>
                                @endif
                            </div>
                        </div>

                        <div><img src="{{ asset('/public/assets/admin/img/line_icon.svg') }}" alt="" class="w-100"></div>

                        <div>
                            <table class="table invoice--table text-black mb-1">
                                <thead class="border-0">
                                <tr class="border-0">
                                    <th>{{ translate('Vehicle list') }}</th>
                                    <th class="w-10p"></th>
                                    <th>{{ translate('messages.price') }}</th>
                                </tr>
                                </thead>

                                <tbody>
                                @php($sub_total = 0)
                                @foreach($trip->trip_details as $details)
                                    <tr>
                                        <td>
                                            <div class="d-flex gap-2">
                                                <div>{{ $loop->iteration }}.</div>
                                                <div class="opacity-70">
                                                    <strong class="d-block mb-1">{{ $details?->vehicle_details['name'] }}</strong>
                                                    <span class="fs-9">
                                                        {{ \App\CentralLogics\Helpers::format_currency(\Modules\Rental\Support\RentalTripPresenter::unitPrice($details)) }}/{{ \Modules\Rental\Support\RentalTripPresenter::unitLabel($details?->rental_type, $distanceUnitLabel) }},
                                                        {{ $details->quantity }} {{ translate('Vehicle') }},
                                                        {{ \Modules\Rental\Support\RentalTripPresenter::length($details) }}
                                                    </span><br>
                                                    @php($licensePlates = $details?->tripVehicleDetails->map(function($vehicleDetails) {
                                                            return $vehicleDetails?->vehicle_identity_data?->license_plate_number ?? translate('No data found');
                                                        })->filter()->implode(', ') ?? translate('Vehicle not assigned'))

                                                    <span class="fs-9">@if($licensePlates) {{translate('vehicles')}}: {{ $licensePlates }} @endif </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td></td>
                                        <td>
                                            {{-- The line's fare already covers its quantity (AP-062). --}}
                                            @php($amount = (float) ($details['calculated_price'] ?? $details['price']))
                                            {{ \App\CentralLogics\Helpers::format_currency($amount) }}
                                        </td>
                                    </tr>
                                    @php($sub_total += $amount)
                                @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div><img src="{{ asset('/public/assets/admin/img/line_icon.svg') }}" alt="" class="w-100"></div>

                        <div class="checkout--info">
                            <dl class="row text-right">
                                <dt class="col-6 opacity-70">{{ translate('messages.subtotal') }}
                                    @if ($trip->tax_status == 'included' )
                                        ({{ translate('TAX included') }})
                                    @endif
                                    :</dt>
                                <dd class="col-6"> {{ \App\CentralLogics\Helpers::format_currency($sub_total) }} </dd>

                                <dt class="col-6 opacity-70">{{ translate('Discount') }}:</dt>
                                <dd class="col-6">  - {{ \App\CentralLogics\Helpers::format_currency($trip['discount_on_trip'])}}</dd>

                                <dt class="col-6 opacity-70">{{ translate('Coupon discount') }}:</dt>
                                <dd class="col-6"> - {{ \App\CentralLogics\Helpers::format_currency($trip['coupon_discount_amount']) }}</dd>

                                @if (($trip->proDiscount?->amount_saved ?? 0) > 0)
                                <dt class="col-6 opacity-70">{{ translate('messages.Pro discount') }}:</dt>
                                <dd class="col-6"> - {{ \App\CentralLogics\Helpers::format_currency($trip->proDiscount?->amount_saved) }}</dd>
                                @endif

                                @if ($trip->ref_bonus_amount > 0)
                                <dt class="col-6 opacity-70">{{ translate('messages.Referral discount') }}:</dt>
                                <dd class="col-6"> - {{ \App\CentralLogics\Helpers::format_currency($trip->ref_bonus_amount) }}</dd>
                                @endif

                                @include('rental::shared._trip-charge-lines', ['trip' => $trip])
                                @if ($trip->additional_charge > 0)
                                <dt class="col-6 opacity-70">{{ \App\CentralLogics\Helpers::additional_charge_label() }}:</dt>
                                <dd class="col-6"> + {{ \App\CentralLogics\Helpers::format_currency($trip->additional_charge) }}</dd>
                                @endif
                                <dt class="col-6 opacity-70">{{ translate('messages.tax') }}:</dt>
                                <dd class="col-6"> +{{ \App\CentralLogics\Helpers::format_currency($trip['tax_amount']) }}</dd>

                                <dt class="col-6 total">{{ translate('messages.Total') }}:</dt>
                                <dd class="col-6 total"> {{ \App\CentralLogics\Helpers::format_currency($trip->trip_amount) }}</dd>
                                @include('rental::shared._trip-deposit-lines', ['trip' => $trip])
                            </dl>
                        </div>
                    </div>

                    <div class="top-info">
                        <img src="{{ asset('/public/assets/admin/img/line_icon.svg') }}" alt="" class="w-100">
                        <div>{{ translate('Thank you') }}</div>
                        <img src="{{ asset('/public/assets/admin/img/line_icon.svg') }}" alt="" class="w-100">

                        <div class="copyright">
                            &copy; {{ \App\CentralLogics\Helpers::get_business_settings('business_name', false) }}.
                            <span class="d-none d-sm-inline-block">{{ \App\CentralLogics\Helpers::get_business_settings('footer_text', false) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('script_2')
    <script src="{{asset('Modules/Rental/public/assets/js/admin/view-pages/invoice.js')}}"></script>
@endpush
