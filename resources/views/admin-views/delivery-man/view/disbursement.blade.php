@extends('layouts.admin.app')

@section('title', translate('Deliveryman preview'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/disbursement.css') }}">
@endpush

@section('content')
    <div class="content container-fluid">
        @include('admin-views.delivery-man.partials._page_header')

        <div class="card mb-3 mb-lg-5">
            <div class="card-header border-0 py-2">
                <div class="search--button-wrapper">
                    <h5 class="card-title">
                        {{ translate('Total disbursements') }} <span class="badge badge-soft-secondary ml-2"
                            id="countItems">{{ $disbursements->total() }}</span>
                    </h5>
                    <form class="search-form">
                        <div class="input--group input-group input-group-merge input-group-flush">
                            <input class="form-control" value="{{ request()?->search ?? null }}"
                                placeholder="{{ translate('Search by disbursement id') }}" name="search">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    <div class="hs-unfold ml-3">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                            href="javascript:;" data-hs-unfold-options='{
                                "target": "#usersExportDropdown",
                                "type": "css-animation"
                            }'>
                            <i class="tio-download-to mr-1"></i> {{translate('messages.Export')}}
                        </a>
                        <div id="usersExportDropdown"
                            class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <span class="dropdown-header">{{translate('messages.Download options')}}</span>
                            <a id="export-excel" class="dropdown-item"
                                href="{{route('admin.users.delivery-man.disbursement-export', ['id' => $deliveryMan->id, 'type' => 'excel', request()->getQueryString()])}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{asset('public/assets/admin')}}/svg/components/excel.svg" alt="Image Description">
                                Excel
                            </a>
                            <a id="export-csv" class="dropdown-item"
                                href="{{route('admin.users.delivery-man.disbursement-export', ['id' => $deliveryMan->id, 'type' => 'csv', request()->getQueryString()])}}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{asset('public/assets/admin')}}/svg/components/placeholder-csv-format.svg"
                                    alt="Image Description">
                                CSV
                            </a>
                        </div>
                    </div>

                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                        <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{ translate('Disbursement ID') }}</th>
                                <th class="border-0">{{ translate('Date') }}</th>
                                <th class="border-0 col--numeric">{{ translate('Disburse amount') }}</th>
                                <th class="border-0">{{ translate('Payment method') }}</th>
                                <th class="border-0">{{ translate('Status') }}</th>
                                <th class="border-0 text-center">{{ translate('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($disbursements as $disbursement)
                                <tr>
                                    <td>
                                        <span class="d-block text-title font-semibold">#{{ $disbursement->disbursement_id }}</span>
                                        <span class="d-block fs-12 text-muted">ID #{{ $disbursement->id }}</span>
                                    </td>
                                    <td data-order="{{ $disbursement->created_at }}">
                                        <span class="table-when">
                                            <span class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($disbursement->created_at) }}</span>
                                            <span class="table-when__ago">{{ \App\CentralLogics\Helpers::time_format($disbursement->created_at) }}</span>
                                        </span>
                                    </td>
                                    <td class="col--numeric">
                                        <span class="font-semibold text-title">{{ \App\CentralLogics\Helpers::format_currency($disbursement['disbursement_amount']) }}</span>
                                    </td>
                                    <td>
                                        <span class="text-title">{{ $disbursement?->withdraw_method?->method_name ?? translate('messages.N/A') }}</span>
                                    </td>
                                    <td>
                                        @include('admin-views.disbursement.partials._status-pill', ['status' => $disbursement->status])
                                        @if($disbursement->status !== 'pending' && $disbursement->updated_at)
                                            <span class="d-block fs-12 text-muted mt-1">{{ translate('Processed') }}: {{ \App\CentralLogics\Helpers::date_format($disbursement->updated_at) }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="btn action-btn action-btn--view" href="javascript:" data-toggle="modal" data-target="#payment-info-{{ $disbursement->id }}" title="{{ translate('messages.View') }}">
                                                <i class="tio-visible-outlined"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if (count($disbursements) === 0)
                        <div class="empty--data">
                            <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                            <h5>
                                {{translate('No data found')}}
                            </h5>
                        </div>
                    @endif
                </div>
            </div>
            <div class="page-area px-4 pb-3">
                <div class="d-flex align-items-center justify-content-end">
                    <div>
                        {!! $disbursements->withQueryString()->links() !!}
                    </div>
                </div>
            </div>
        </div>
    </div>
    @foreach($disbursements as $disbursement)
        <div class="modal fade" id="payment-info-{{$disbursement->id}}">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div class="modal-header pb-4">
                        <button type="button"
                            class="payment-modal-close btn-close border-0 outline-0 bg-transparent"
                            data-dismiss="modal">
                            <i class="tio-clear"></i>
                        </button>
                        <div class="w-100 text-center">
                            <h2 class="mb-2">{{ translate('Payment information') }}</h2>
                            <div>
                                <span class="mr-2">{{ translate('Disbursement ID') }}</span>
                                <strong>#{{$disbursement->disbursement_id}}</strong>
                            </div>
                            <div class="mt-2">
                                <span class="mr-2">{{ translate('Status') }}</span>
                                @include('admin-views.disbursement.partials._status-pill', ['status' => $disbursement->status])
                            </div>
                        </div>
                    </div>
                    <div class="modal-body">
                        <div class="card shadow--card-2">
                            <div class="card-body">
                                <div class="d-flex flex-wrap payment-info-modal-info p-xl-4">
                                    <div class="item">
                                        <h5>{{ translate('Deliveryman information') }}</h5>
                                        <ul class="item-list">
                                            <li class="d-flex flex-wrap">
                                                <span class="name">{{ translate('Name') }}</span>
                                                <span>:</span>
                                                <strong>{{ $disbursement?->delivery_man?->f_name . ' ' . $disbursement?->delivery_man?->l_name }}</strong>
                                            </li>
                                            <li class="d-flex flex-wrap">
                                                <span class="name">{{ translate('Contact') }}</span>
                                                <span>:</span>
                                                <strong>{{$disbursement?->delivery_man?->phone}}</strong>
                                            </li>
                                        </ul>
                                    </div>
                                    <div class="item">

                                    </div>
                                    <div class="item w-100">
                                        <h5>{{ translate('Account information') }}</h5>
                                        <ul class="item-list">
                                            <li class="d-flex flex-wrap">
                                                <span
                                                    class="name">{{ translate('Payment method') }}</span>
                                                <strong>{{$disbursement?->withdraw_method?->method_name ?? translate('messages.N/A')}}</strong>
                                            </li>
                                            <li class="d-flex flex-wrap">
                                                <span class="name">{{ translate('Amount') }}</span>
                                                <strong>{{\App\CentralLogics\Helpers::format_currency($disbursement['disbursement_amount'])}}</strong>
                                            </li>
                                            @if ($disbursement?->withdraw_method?->method_fields)
                                                @forelse(json_decode($disbursement->withdraw_method?->method_fields, true) ?: [] as $field => $item)
                                                    <li class="d-flex flex-wrap">
                                                        <span class="name">{{ ucfirst(str_replace('_', ' ', $field)) }}</span>
                                                        <strong>{{$item}}</strong>
                                                    </li>
                                                @empty

                                                @endforelse

                                            @endif

                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
@endsection

@push('script_2')

@endpush