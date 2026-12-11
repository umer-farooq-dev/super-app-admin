@extends('layouts.admin.app')

@section('title', translate('Deposit request'))

@push('css_or_js')
<link rel="stylesheet" href="{{asset('Modules/Rental/public/assets/css/admin/trip-list.css')}}">
@endpush

@section('content')
    @php($tabs = ['all' => translate('All request'), 'approved' => translate('Approved request'), 'deducted' => translate('Deduct & approve request')])
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title text-break">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/zone.svg') }}" alt="">
                </span>
                <span>{{ translate('Deposit request') }}
                    <span class="badge badge-soft-dark ml-2">{{ $requests->total() }}</span>
                </span>
            </h1>
        </div>

        <ul class="nav nav-tabs mb-3 border-0 nav--tabs">
            @foreach ($tabs as $tab => $label)
                <li class="nav-item">
                    <a class="nav-link {{ $filters['tab'] === $tab ? 'active' : '' }}"
                       href="{{ route('admin.rental.trip.deposit-requests.list', ['tab' => $tab]) }}">{{ $label }}
                        <span class="badge badge-soft-dark ml-1">{{ $counts[$tab] }}</span></a>
                </li>
            @endforeach
        </ul>

        <div class="card">
            <div class="card-header justify-content-between gap-3 py-2 flex-wrap">
                <form action="" method="get" class="search-form flex-grow-1 max-w-450px">
                    <input type="hidden" name="tab" value="{{ $filters['tab'] }}">
                    <div class="input-group input--group">
                        <input type="search" value="{{ $filters['search'] }}" name="search" class="form-control"
                               placeholder="{{ translate('Search by trip ID, customer name or vendor name') }}"
                               aria-label="{{ translate('Search by trip ID, customer name or vendor name') }}">
                        <button type="submit" class="btn btn--secondary bg--primary"><i class="tio-search"></i></button>
                    </div>
                </form>
                <div class="search--button-wrapper justify-content-end gap-20px">
                    <div class="hs-unfold m-0">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                           data-hs-unfold-options='{"target": "#depositExportDropdown", "type": "css-animation"}'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>
                        <div id="depositExportDropdown" class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                            <a class="dropdown-item" href="{{ route('admin.rental.trip.deposit-requests.export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin') }}/svg/components/excel.svg" alt="">Excel
                            </a>
                            <a class="dropdown-item" href="{{ route('admin.rental.trip.deposit-requests.export', array_merge(request()->query(), ['type' => 'csv'])) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg" alt="">CSV
                            </a>
                        </div>
                    </div>
                    <div class="hs-unfold mr-2">
                        <a class="btn btn-sm btn-white min-height-40 js-hs-unfold-invoker filter-button-show" href="javascript:;">
                            <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }} <span class="badge badge-success badge-pill ml-1" id="filter_count"></span>
                        </a>
                    </div>
                </div>
            </div>

            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                    <thead class="thead-light">
                    <tr>
                        <th class="border-0">{{ translate('SL') }}</th>
                        <th class="border-0">{{ translate('messages.Trip ID') }}</th>
                        <th class="border-0">{{ translate('Booking date') }}</th>
                        <th class="border-0">{{ translate('Customer info') }}</th>
                        <th class="border-0">{{ translate('Store') }}</th>
                        <th class="border-0 text-center">{{ translate('Vehicle quantity') }}</th>
                        <th class="border-0">{{ translate('Trip type') }}</th>
                        <th class="border-0">{{ translate('Claim date') }}</th>
                        <th class="border-0 text-right">{{ translate('Deposit amount') }}</th>
                        <th class="border-0">{{ translate('Request method') }}</th>
                        <th class="border-0 text-center">{{ translate('Request status') }}</th>
                        <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($requests as $key => $deposit)
                        @php($trip = $deposit->trip)
                        <tr>
                            <td>{{ $key + $requests->firstItem() }}</td>
                            <td class="text--title font-semibold">
                                <a href="{{ route('admin.rental.trip.details', $deposit->trip_id) }}">{{ $deposit->trip_id }}</a>
                            </td>
                            <td class="text--title">
                                {{ \App\CentralLogics\Helpers::date_format($trip?->created_at) }}<br>
                                {{ \App\CentralLogics\Helpers::time_format($trip?->created_at) }}
                            </td>
                            <td class="text--title">
                                @if ($trip?->customer)
                                    <div class="font-medium">{{ $trip->customer?->fullName }}</div>
                                    <div class="opacity-lg">{{ $trip->customer?->email }}</div>
                                @else
                                    <div class="font-medium">{{ $trip?->user_info['contact_person_name'] ?? translate('messages.Guest user') }}</div>
                                @endif
                            </td>
                            <td class="text--title">{{ $trip?->provider?->name }}</td>
                            <td class="text-center">{{ $trip?->quantity }}</td>
                            <td class="text--title">
                                {{ \Modules\Rental\Support\RentalTripTypes::label($trip?->trip_type) }}<br>
                                <span class="opacity-lg">{{ $trip?->scheduled ? translate('Scheduled') : translate('Instant') }}</span>
                            </td>
                            <td class="text--title">
                                {{ \App\CentralLogics\Helpers::date_format($deposit->claimed_at) }}<br>
                                {{ \App\CentralLogics\Helpers::time_format($deposit->claimed_at) }}
                            </td>
                            <td class="text-right font-semibold">{{ \App\CentralLogics\Helpers::format_currency($deposit->amount) }}</td>
                            <td class="text--title">
                                {{ $deposit->claim_method === 'offline' ? translate('Offline payment') : translate('Wallet') }}
                                @if ($deposit->claim_method === 'offline' && ! empty($deposit->claim_info['method_name']))
                                    <div class="opacity-lg fs-12">{{ $deposit->claim_info['method_name'] }}</div>
                                @endif
                            </td>
                            <td class="text-center">
                                @if ($deposit->status === 'claimed')
                                    <span class="badge badge-soft-info">{{ translate('Under review') }}</span>
                                @else
                                    <span class="badge badge-soft-success">{{ translate('Approved') }}</span>
                                    @if ($deposit->deduction_amount > 0)
                                        <div class="fs-12 text-danger mt-1">{{ translate('Deducted') }} {{ \App\CentralLogics\Helpers::format_currency($deposit->deduction_amount) }}</div>
                                    @endif
                                @endif
                            </td>
                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn action-btn btn--primary btn-outline-primary" href="{{ route('admin.rental.trip.details', $deposit->trip_id) }}" title="{{ translate('View') }}">
                                        <i class="tio-invisible"></i>
                                    </a>
                                    @if ($deposit->status === 'claimed')
                                        <button type="button" class="btn action-btn btn--success btn-outline-success" title="{{ translate('Approve request') }}"
                                                data-toggle="modal" data-target="#depositApproveModal"
                                                data-url="{{ route('admin.rental.trip.deposit-approve', $deposit->trip_id) }}"
                                                data-amount="{{ $deposit->amount }}"
                                                data-amount-label="{{ \App\CentralLogics\Helpers::format_currency($deposit->amount) }}">
                                            <i class="tio-done"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if (count($requests) !== 0)
                <hr>
            @endif
            <div class="page-area">
                {!! $requests->links() !!}
            </div>
            @if (count($requests) === 0)
                <div class="empty--data">
                    <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                    <h5>{{ translate('No data found') }}</h5>
                </div>
            @endif
        </div>
    </div>

    <div id="datatableFilterSidebar" class="hs-unfold-content_ sidebar sidebar-bordered sidebar-box-shadow initial-hidden">
        <div class="card card-lg sidebar-card sidebar-footer-fixed">
            <div class="card-header">
                <h4 class="card-header-title">{{ translate('Deposit request filter') }}</h4>
                <a class="js-hs-unfold-invoker_ btn btn-icon btn-sm btn-ghost-dark ml-2 filter-button-hide" href="javascript:;">
                    <i class="tio-clear tio-lg"></i>
                </a>
            </div>
            @php($filterCount = (int) ! empty($filters['provider_ids']) + (int) in_array($filters['method'], ['wallet', 'offline'], true)
                + (int) in_array($filters['status'], ['claimed', 'settled'], true) + (int) (! empty($filters['from_date']) && ! empty($filters['to_date'])))
            <form class="card-body sidebar-body sidebar-scrollbar" action="" method="get" id="order_filter_form">
                <input type="hidden" name="tab" value="{{ $filters['tab'] }}">
                <small class="text-cap mb-3">{{ translate('messages.Provider') }}</small>
                <div class="mb-2 initial--21">
                    <select name="provider_ids[]" id="provider_ids" data-get-provider-url="{{ route('admin.store.get-providers') }}" class="form-control js-select2-custom" multiple="multiple">
                        @foreach ($selectedProviders as $store)
                            <option value="{{ $store->id }}" selected>{{ $store->name }}</option>
                        @endforeach
                    </select>
                </div>

                <hr class="my-4">
                <small class="text-cap mb-3">{{ translate('Request method') }}</small>
                @foreach (['' => translate('All'), 'wallet' => translate('Wallet'), 'offline' => translate('Offline payment')] as $value => $label)
                    <div class="custom-control custom-radio mb-2">
                        <input type="radio" id="deposit-method-{{ $value ?: 'all' }}" name="method" class="custom-control-input" value="{{ $value }}" {{ (string) $filters['method'] === $value ? 'checked' : '' }}>
                        <label class="custom-control-label" for="deposit-method-{{ $value ?: 'all' }}">{{ $label }}</label>
                    </div>
                @endforeach

                @if ($filters['tab'] === 'all')
                    <hr class="my-4">
                    <small class="text-cap mb-3">{{ translate('Request status') }}</small>
                    @foreach (['' => translate('All'), 'claimed' => translate('Under review'), 'settled' => translate('Approved')] as $value => $label)
                        <div class="custom-control custom-radio mb-2">
                            <input type="radio" id="deposit-status-{{ $value ?: 'all' }}" name="status" class="custom-control-input" value="{{ $value }}" {{ (string) $filters['status'] === $value ? 'checked' : '' }}>
                            <label class="custom-control-label" for="deposit-status-{{ $value ?: 'all' }}">{{ $label }}</label>
                        </div>
                    @endforeach
                @endif

                <hr class="my-4">
                <small class="text-cap mb-3">{{ translate('Claim date between') }}</small>
                <div class="row">
                    <div class="col-12">
                        <div class="form-group m-0">
                            <input type="date" name="from_date" class="form-control" id="date_from" value="{{ $filters['from_date'] }}">
                        </div>
                    </div>
                    <div class="col-12 text-center">----{{ translate('messages.to') }}----</div>
                    <div class="col-12">
                        <div class="form-group">
                            <input type="date" name="to_date" class="form-control" id="date_to" value="{{ $filters['to_date'] }}">
                        </div>
                    </div>
                </div>

                <div class="card-footer sidebar-footer">
                    <div class="row gx-2">
                        <div class="col">
                            <button type="reset" data-url="{{ route('admin.rental.trip.deposit-requests.list', ['tab' => $filters['tab']]) }}" class="btn btn-block btn-white" id="reset"><i class="tio-clear-circle-outlined"></i> {{ translate('Clear all filters') }}</button>
                        </div>
                        <div class="col">
                            <button type="submit" class="btn btn-block btn-primary"><i class="tio-save"></i> {{ translate('messages.Save') }}</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <input type="hidden" id="get-default-filter-count" value="{{ $filterCount > 0 ? $filterCount : '' }}">
@endsection

@push('script_2')
    @include('rental::shared._trip-deposit-approve-modal')
    <script src="{{ asset('public/assets/admin') }}/js/view-pages/order-list.js"></script>
    <script src="{{ asset('Modules/Rental/public/assets/js/admin/view-pages/trip-list.js') }}"></script>
@endpush
