@php
    $walletTitle = $title === 'Provider'
        ? translate('messages.Provider wallet')
        : translate('messages.Store wallet');
@endphp

@extends('layouts.vendor.app')
@section('title', $walletTitle)

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/withdraw.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/withdraw.css')) }}">
@endpush

@php
    $type_labels = [
        'manual' => translate('messages.Manual'),
        'disbursement' => translate('messages.Disbursement'),
        'adjustment' => translate('messages.Adjustment'),
        'subscription' => translate('messages.Subscription'),
    ];
    $adjustment_notes = [
        'Store_wallet_adjustment_partial' => translate('Adjusted amount partially'),
        'Store_wallet_adjustment_full' => translate('Adjusted amount'),
    ];
@endphp

@section('content')
    <div class="content container-fluid wdr">
        <div class="page-header">
            <div class="row align-items-center">
                <div class="col-sm mb-2 mb-sm-0">
                    <h1 class="page-header-title">
                        <span class="page-header-icon">
                            <img src="{{ asset('public/assets/admin/img/outline/wallet.svg') }}" alt="">
                        </span>
                        <span>
                            {{ $walletTitle }}
                        </span>
                    </h1>
                </div>
            </div>
        </div>
        @include('vendor-views.wallet.partials._balance_data',['wallet'=>$wallet])
        @if($store_share)
            @include('vendor-views.wallet.partials._store_share', $store_share)
        @endif

        <div class="card-body p-0">
            <div class="table-responsive datatable-custom">
                <table class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                        <tr>
                            <th>{{ translate('messages.Request ID') }}</th>
                            <th class="col--numeric">{{ translate('Amount') }}</th>
                            <th>{{ translate('messages.Withdraw method') }}</th>
                            <th>{{ translate('messages.Request time') }}</th>
                            <th>{{ translate('messages.Status') }}</th>
                            <th>{{ translate('messages.Note') }}</th>
                            <th class="text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($withdraw_req as $wr)
                            @php($method_name = $wr->type === 'disbursement' ? $wr->disbursementMethod?->method_name : $wr->method?->method_name)
                            @php($method_fields = json_decode($wr->withdrawal_method_fields ?? '', true) ?: [])
                            @php($account_number = $method_fields['account_number'] ?? null)
                            @php($account_name = $method_fields['account_name'] ?? null)
                            @php($account = is_scalar($account_number) && trim((string) $account_number) !== ''
                                ? '•••• '.substr((string) $account_number, -4)
                                : (is_scalar($account_name) ? $account_name : null))
                            @php($note = $wr->transaction_note ? ($adjustment_notes[$wr->transaction_note] ?? $wr->transaction_note) : null)
                            <tr>
                                <td>
                                    <span class="wdr-id">
                                        <span class="wdr-id__num">#{{ $wr->id }}</span>
                                        <span class="wdr-id__type">{{ $type_labels[$wr->type] ?? $wr->type }}</span>
                                    </span>
                                </td>
                                <td class="col--numeric">
                                    <span class="wdr-amount">{{ \App\CentralLogics\Helpers::format_currency($wr->amount) }}</span>
                                </td>
                                <td>
                                    @if($method_name || $account)
                                        <span class="wdr-method">
                                            <span class="wdr-method__name">{{ $method_name ?: $account }}</span>
                                            @if($method_name && $account)
                                                <span class="wdr-method__acc">{{ $account }}</span>
                                            @endif
                                        </span>
                                    @else
                                        <span class="wdr-method">
                                            <span class="wdr-method__name">{{ translate('Default method') }}</span>
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <span class="wdr-when">
                                        {{ \App\CentralLogics\Helpers::time_date_format($wr->created_at) }}
                                        <span class="wdr-when__ago">{{ $wr->created_at?->diffForHumans() }}</span>
                                    </span>
                                </td>
                                <td>
                                    <span class="wdr-status">
                                        @include('admin-views.withdraw.partials._status-pill', ['approved' => $wr->approved])
                                        @if((int) $wr->approved !== 0 && $wr->updated_at)
                                            <span class="wdr-status__when">{{ translate('messages.Processed') }}: {{ \App\CentralLogics\Helpers::time_date_format($wr->updated_at) }}</span>
                                        @endif
                                    </span>
                                </td>
                                <td>
                                    @isset($wr->warning)
                                        {{-- One line: the note is cut with an ellipsis if it does not fit, the warning mark
                                             (solid, as on a zone row) always shows and names the problem on hover. --}}
                                        <span class="wdr-note"><span class="wdr-note__text" title="{{ $note }}">{{ $note }}</span><i class="tio-warning wdr-note__warning text-danger" tabindex="0" role="img" data-toggle="tooltip" title="{{ $wr->warning }}" aria-label="{{ $wr->warning }}"></i></span>
                                    @elseif($note)
                                        {!! Str::limit(e($note), 30, '&hellip; <a href="#" class="showMyModal" data-message="'.e($note).'">'.e(translate('messages.Read more')).'</a>') !!}
                                    @else
                                        <span class="wdr-none">&mdash;</span>
                                    @endisset
                                </td>
                                <td class="text-center">
                                    @if($wr->approved == 0)
                                        <div class="btn--container justify-content-center">
                                            <a class="btn action-btn action-btn--delete form-alert" href="javascript:" data-id="withdraw-{{ $wr->id }}" data-message="{{ translate('This withdraw request will be canceled and the amount returned to your withdrawable balance.') }}" title="{{ translate('messages.Cancel request') }}"><i class="tio-delete-outlined"></i></a>
                                        </div>
                                        <form action="{{ route('vendor.wallet.close-request', [$wr->id]) }}" method="post" id="withdraw-{{ $wr->id }}">
                                            @csrf @method('delete')
                                        </form>
                                    @else
                                        <span class="wdr-none">&mdash;</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @if(count($withdraw_req) === 0)
                    @include('admin-views.withdraw.partials._empty', [
                        'empty_title' => translate('messages.No withdraw request yet'),
                        'empty_body' => translate('messages.Requests appear here as soon as you ask to withdraw your earnings.'),
                    ])
                @endif
            </div>
        </div>
        <div class="card-footer pt-0 border-0">
            {{$withdraw_req->links()}}
        </div>
    </div>

    <div class="modal fade" id="payment_model" tabindex="-1"  role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header modal-header--pro">
                    <span class="modal-header__icon" aria-hidden="true"><i class="tio-credit-card-outlined"></i></span>
                    <h5 class="modal-title" id="exampleModalLabel">{{translate('Pay via online')}}  </h5>
                    <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="Close"><span class="tio-clear" aria-hidden="true"></span></button>

                </div>
                <form action="{{ route('vendor.wallet.wallet_make_payment') }}" method="POST" class="needs-validation">
                    <div class="modal-body">
                        @csrf
                        <input type="hidden" value="{{ $store_id }}" name="store_id"/>
                        @include('vendor-views.wallet.partials._payment_amount_input')
                        <h5 class="mb-5 ">{{ translate('Pay via online') }} &nbsp; <small>({{ translate('Faster & secure way to pay bill') }})</small></h5>
                        <div class="row g-3">
                            @forelse ($data as $item)
                                <div class="col-sm-6">
                                    <div class="d-flex gap-3 align-items-center">
                                        <input type="radio" required id="{{$item['gateway'] }}" name="payment_gateway" value="{{$item['gateway'] }}">
                                        <label for="{{$item['gateway'] }}" class="d-flex align-items-center gap-3 mb-0">
                                            <img height="24" src="{{ \App\CentralLogics\Helpers::get_full_url('payment_modules/gateway_image', $item['gateway_image'], $item['storage'] ?? 'public') }}" alt="">
                                            {{ $item['gateway_title'] }}
                                        </label>
                                    </div>
                                </div>
                            @empty
                                <h2 class="h1">{{ translate('No payment gateway found') }}</h2>
                            @endforelse
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button id="reset_btn" type="reset" data-dismiss="modal" class="btn btn-secondary" ><i class="tio-clear"></i> {{ translate('Close') }} </button>
                        <button type="submit" class="btn btn-primary"><i class="tio-arrow-forward"></i> {{ translate('Proceed') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </div>



    </div>
    </div>
@endsection
@push('script_2')
    <script src="{{asset('public/assets/admin')}}/js/view-pages/vendor/wallet-method.js"></script>
    <script>
        "use strict";
$('.payment-warning').on('click',function (event ){
            event.preventDefault();
            toastr.info(
                "{{ translate('messages.Currently, there are no payment options available. Please contact admin regarding any payment process or queries.') }}", {
                    CloseButton: true,
                    ProgressBar: true
                });
        });

    </script>
@endpush
