@extends('layouts.admin.app')

@section('title',translate('Customer details'))

@push('css_or_js')

@endpush

@section('content')
    <div class="content container-fluid">
        @include('admin-views.customer.partials._customer_head')
        @include('admin-views.customer.partials._tab_view')
        @if ($customer['f_name'] && (int) ($customer['sub_tenant_id'] ?? 0) <= 0)
        @include('admin-views.customer.partials._coupon_prompt', ['coupon_url' => route('admin.coupon.add-new',['customer' => $customer['id']])])
        @endif
        @include('admin-views.customer.partials._customer_view_information')

        @php
            $order_count = $orders->total();
            $order_amount = (float) ($total_order_amount[0]->total_order_amount ?? 0);
            $customer_kpis = [
                [
                    'label' => translate('Total order'),
                    'icon' => 'tio-shopping-cart-outlined',
                    'tone' => 'blue',
                    'value' => number_format($order_count),
                ],
                [
                    'label' => translate('Total order amount'),
                    'icon' => 'tio-money',
                    'tone' => 'green',
                    'value' => \App\CentralLogics\Helpers::format_currency($order_amount),
                    'foot_label' => translate('Average order value'),
                    'foot_value' => \App\CentralLogics\Helpers::format_currency($order_count > 0 ? $order_amount / $order_count : 0),
                ],
            ];
            if (isset($rental_trip_count)) {
                $customer_kpis[] = [
                    'label' => translate('Rental trips'),
                    'icon' => 'tio-car',
                    'tone' => 'teal',
                    'value' => number_format($rental_trip_count),
                    'url' => route('admin.users.customer.rental.view', ['module' => true, 'user_id' => $customer->id]),
                ];
            }
            if ((int) ($customer['sub_tenant_id'] ?? 0) <= 0) {
                $customer_kpis[] = [
                    'label' => translate('Wallet balance'),
                    'icon' => 'tio-wallet-outlined',
                    'tone' => 'violet',
                    'value' => \App\CentralLogics\Helpers::format_currency($customer->wallet_balance ?? 0),
                    'url' => route('admin.users.customer.wallet.report', ['customer_id' => $customer->id]),
                ];
                $customer_kpis[] = [
                    'label' => translate('Loyalty point'),
                    'icon' => 'tio-star-outlined',
                    'tone' => 'amber',
                    'value' => number_format((float) ($customer->loyalty_point ?? 0)),
                    'url' => route('admin.users.customer.loyalty-point.report', ['customer_id' => $customer->id]),
                ];
            }
        @endphp
        @include('admin-views.customer.partials._customer_kpis')

        <div class="row" id="printableArea">
            <div class="col-12 cvw-list">
                <div class="card">
                    <div class="card-header border-0 py-2 d-flex flex-wrap gap-2">
                        <div class="search--button-wrapper">
                            @include('partials._table-head', [
                                'title'    => translate('Order list'),
                                'count'    => $orders->total(),
                            ])

                            <div class="min--260">
                                <form class="search-form theme-style">
                                    <div class="input-group input--group">
                                        <input  type="search" name="search" class="form-control"
                                        placeholder="{{translate('Ex') . ' : ' . translate('Search by order ID')}}" aria-label="{{translate('messages.Search')}}" value="{{request()?->search}}" >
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
                            <a id="export-excel" class="dropdown-item" href="{{route('admin.users.customer.order-export', ['type'=>'excel','id'=>$customer->id,request()->getQueryString()])}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                    alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item" href="{{route('admin.users.customer.order-export', ['type'=>'csv','id'=>$customer->id,request()->getQueryString()])}}">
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
                                    <th class="border-0">{{translate('messages.Order ID')}}</th>
                                    <th class="border-0">{{translate('messages.Store')}}</th>
                                    <th class="border-0 ">{{translate('messages.Status')}}</th>
                                    <th class="border-0 text-center ">{{translate('messages.Total items')}}</th>
                                    <th class="border-0 ">{{translate('Total amount')}}</th>
                                    <th class="border-0 ">{{translate('Order date')}}</th>
                                    <th class="border-0 text-center">{{translate('messages.Action')}}</th>
                                </tr>
                            </thead>

                            <tbody>
                                @foreach($orders as $key=>$order)
                                    <tr>
                                        <td>
                                            <div class="pl-2">
                                                {{$key+$orders->firstItem()}}
                                            </div>
                                        </td>
                                        <td>
                                            <a class="text-dark" href="{{route((isset($order) && $order->order_type=='parcel')?'admin.parcel.order.details':'admin.order.details',['id'=>$order['id'],'module_id'=>$order['module_id']])}}">{{$order['id']}}</a>
                                        </td>
                                        <td>
                                            @if ($order->store)
                                            <div><a  class="text--title" href="{{route('admin.store.view', $order->store_id)}}" alt="view store">{{Str::limit($order->store?$order->store->name:translate('messages.Store deleted'),20,'...')}}</a></div>
                                            @else
                                                <div>{{Str::limit(translate('No data found'),20,'...')}}</div>
                                            @endif
                                        </td>
                                        <td class="text-capitalize ">
                                            @include('admin-views.customer.partials._order_status_badge', ['status' => $order['order_status']])

                                        </td>
                                        <td>
                                            <div class="text-center mw--85px mx-auto">
                                                {{ $order?->details_count != 0  ?  $order?->details_count: translate('messages.N/A') }}
                                            </div>
                                        </td>
                                        <td>
                                            <div>
                                                {{\App\CentralLogics\Helpers::format_currency($order['order_amount'])}}
                                            </div>
                                        </td>
                                        <td>
                                            <div>
                                                <div>
                                                    {{ \App\CentralLogics\Helpers::date_format($order->created_at) }}
                                                </div>
                                                <div class="d-block text-uppercase">
                                                    {{ \App\CentralLogics\Helpers::time_format($order->created_at) }}
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="btn--container justify-content-center">
                                                <a class="btn action-btn action-btn--view" href="{{route((isset($order) && $order->order_type=='parcel')?'admin.parcel.order.details':'admin.order.details',['id'=>$order['id']])}}" title="{{translate('messages.View')}} "><i class="tio-visible-outlined"></i></a>
                                                <a class="btn action-btn btn--primary btn-outline-primary" target="_blank" href="{{route('admin.order.generate-invoice',[$order['id']])}}" title="{{translate('messages.Download')}}">
                                                    <i class="tio-download-to"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if(count($orders) !== 0)
                    <hr>
                    @endif
                    <div class="page-area">
                        {!! $orders->links() !!}
                    </div>
                    @if(count($orders) === 0)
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
