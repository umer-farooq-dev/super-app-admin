@extends('layouts.admin.app')

@section('title',translate('Rental customer details'))

@push('css_or_js')

@endpush
@section('customer')
active
@endsection

@section('content')
    <div class="content container-fluid">
        @include('admin-views.customer.partials._customer_head')
        @include('admin-views.customer.partials._tab_view')
        @if ($customer['f_name'])
        @include('admin-views.customer.partials._coupon_prompt', ['coupon_url' => route('admin.coupon.add-new',['customer' => $customer['id']])])
        @endif
        @include('admin-views.customer.partials._customer_view_information')

        @php
            $trip_count = $trips->total();
            $trip_amount = (float) ($total_trips_amount[0]->total_trip_amount ?? 0);
            $completed_trip_count = (int) ($total_trips_amount[0]->completed_trip_count ?? 0);
            $customer_kpis = [
                [
                    'label' => translate('Total trip'),
                    'icon' => 'tio-car',
                    'tone' => 'blue',
                    'value' => number_format($trip_count),
                ],
                [
                    'label' => translate('Total trip amount'),
                    'icon' => 'tio-money',
                    'tone' => 'green',
                    'value' => \App\CentralLogics\Helpers::format_currency($trip_amount),
                    'foot_label' => translate('Average trip value'),
                    'foot_value' => \App\CentralLogics\Helpers::format_currency($completed_trip_count > 0 ? $trip_amount / $completed_trip_count : 0),
                ],
                [
                    'label' => translate('Wallet balance'),
                    'icon' => 'tio-wallet-outlined',
                    'tone' => 'violet',
                    'value' => \App\CentralLogics\Helpers::format_currency($customer->wallet_balance ?? 0),
                    'url' => route('admin.users.customer.wallet.report', ['customer_id' => $customer->id]),
                ],
                [
                    'label' => translate('Loyalty point'),
                    'icon' => 'tio-star-outlined',
                    'tone' => 'amber',
                    'value' => number_format((float) ($customer->loyalty_point ?? 0)),
                    'url' => route('admin.users.customer.loyalty-point.report', ['customer_id' => $customer->id]),
                ],
            ];
        @endphp
        @include('admin-views.customer.partials._customer_kpis')
        @if (addon_published_status('Rental'))
            @include('rental::admin.customer._documents', ['customer' => $customer])
        @endif

        <div class="row" id="printableArea">
            <div class="col-12 cvw-list">
                <div class="card">
                    <div class="card-header border-0 py-2 d-flex flex-wrap gap-2">
                        <div class="search--button-wrapper">
                            @include('partials._table-head', [
                                'title'    => translate('Trip list'),
                                'count'    => $trips->total(),
                            ])

                            <div class="min--260">
                                <form class="search-form theme-style">
                                    <div class="input-group input--group">
                                        <input  type="search" name="search" class="form-control"
                                        placeholder="{{translate('Ex') . ' : ' . translate('Search by trip ID')}}" aria-label="{{translate('messages.Search')}}" value="{{request()?->search}}" >
                                        <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                                    </div>
                                </form>

                            </div>
                            @if(request()->input('search'))
                                 <button type="reset" class="btn btn--primary ml-2 location-reload-to-base" data-url="{{url()->full()}}"><i class="tio-refresh"></i> {{translate('messages.Reset')}}</button>
                                 @endif
                        </div>
                    <div class="hs-unfold mr-2">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                            data-hs-unfold-options='{
                                    "target": "#usersExportDropdown",
                                    "type": "css-animation"
                                }'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>

                        <div id="usersExportDropdown"
                            class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                            <a id="export-excel" class="dropdown-item" href="{{route('admin.users.customer.trip-export', ['type'=>'excel','id'=>$customer->id,request()->getQueryString()])}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                    alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item" href="{{route('admin.users.customer.trip-export', ['type'=>'csv','id'=>$customer->id,request()->getQueryString()])}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                    alt="Image Description">
                                CSV
                            </a>
                        </div>
                    </div>
                    </div>

                    <div class="table-responsive datatable-custom">
                        <table id="columnSearchDatatable"
                               class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table"
                               data-hs-datatables-options='{
                                 "order": [],
                                 "orderCellsTop": true,
                                 "paging":false
                               }'>
                            <thead class="thead-light">
                                <tr>
                                    <th class="border-0 pl-4">{{translate('SL')}}</th>
                                    <th class="border-0">{{translate('messages.Trip ID')}}</th>
                                    <th class="border-0">{{translate('messages.Provider')}}</th>
                                    <th class="border-0 ">{{translate('messages.Status')}}</th>
                                    <th class="border-0 text-center ">{{translate('Total vehicle')}}</th>
                                    <th class="border-0 ">{{translate('Total amount')}}</th>
                                    <th class="border-0 ">{{translate('Trip date')}}</th>
                                    <th class="border-0 text-center">{{translate('messages.Action')}}</th>
                                </tr>
                            </thead>

                            <tbody>
                                @foreach($trips as $key=>$trip)
                                    <tr>
                                        <td>
                                            <div class="pl-2">
                                                {{$key+$trips->firstItem()}}
                                            </div>
                                        </td>
                                        <td>
                                            <a class="text-dark" href="{{route('admin.rental.trip.details', $trip->id)}}">{{$trip['id']}}</a>
                                        </td>
                                        <td>
                                            @if ($trip->provider)
                                            <div><a  class="text--title" href="{{route('admin.rental.provider.details', $trip->provider_id)}}">{{Str::limit($trip->provider?$trip->provider->name:translate('messages.Store deleted'),20,'...')}}</a></div>
                                            @else
                                                <div>{{Str::limit(translate('No data found'),20,'...')}}</div>
                                            @endif
                                        </td>
                                        <td class="text-capitalize ">
                                            @if($trip['trip_status']=='pending')
                                                <span class="badge badge-soft-info">
                                                  {{translate('Pending')}}
                                                </span>
                                                        @elseif($trip['trip_status']=='confirmed')
                                                            <span class="badge badge-soft-info">
                                                  {{translate('messages.confirmed')}}
                                                </span>
                                                        @elseif($trip['trip_status']=='ongoing')
                                                            <span class="badge badge-soft-warning">
                                                  {{translate('Ongoing')}}
                                                </span>
                                                        @elseif($trip['trip_status']=='completed')
                                                            <span class="badge badge-soft-success">
                                                  {{translate('messages.Completed')}}
                                                </span>
                                                        @elseif($trip['trip_status']=='payment_failed')
                                                            <span class="badge badge-soft-danger">
                                                  {{translate('Payment failed')}}
                                                </span>
                                                        @elseif($trip['trip_status']=='canceled')
                                                            <span class="badge badge-soft-danger">
                                                  {{translate('Canceled')}}
                                                </span>
                                                        @else
                                                            <span class="badge badge-soft-danger">
                                                  {{str_replace('_',' ',$trip['trip_status'])}}
                                                </span>
                                            @endif

                                        </td>
                                        <td>
                                            <div class="text-center mw--85px mx-auto">
                                                {{ $trip?->trip_details_count != 0  ?  $trip?->trip_details_count: translate('messages.N/A') }}
                                            </div>
                                        </td>
                                        <td>
                                            <div>
                                                {{\App\CentralLogics\Helpers::format_currency($trip['trip_amount'])}}
                                            </div>
                                        </td>
                                        <td>
                                            <div>
                                                <div>
                                                    {{ \App\CentralLogics\Helpers::date_format($trip->created_at) }}
                                                </div>
                                                <div class="d-block text-uppercase">
                                                    {{ \App\CentralLogics\Helpers::time_format($trip->created_at) }}
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="btn--container justify-content-center">
                                                <a class="btn action-btn action-btn--view" href="{{route('admin.rental.trip.details', $trip->id)}}" title="{{translate('messages.View')}} "><i class="tio-visible-outlined"></i></a>
                                                <a class="btn action-btn btn--primary btn-outline-primary" target="_blank" href="{{route('admin.rental.trip.generate-invoice',["id" => $trip->id])}}" title="{{translate('messages.Download')}}">
                                                    <i class="tio-download-to"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if(count($trips) !== 0)
                    <hr>
                    @endif
                    <div class="page-area">
                        {!! $trips->links() !!}
                    </div>
                    @if(count($trips) === 0)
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
@endsection

@push('script_2')

    <script>
        $(document).on('ready', function () {
            let datatable = $.HSCore.components.HSDatatables.init($('#columnSearchDatatable'));

            $('#column1_search').on('keyup', function () {
                datatable
                    .columns(1)
                    .search(this.value)
                    .draw();
            });


            $('#column3_search').on('change', function () {
                datatable
                    .columns(2)
                    .search(this.value)
                    .draw();
            });


            $('.js-select2-custom').each(function () {
                let select2 = $.HSCore.components.HSSelect2.init($(this));
            });
        });
    </script>
@endpush
