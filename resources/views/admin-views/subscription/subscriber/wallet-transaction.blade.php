@extends('layouts.admin.app')

@section('title',translate('Wallet transactions'))

@section('subscriberList')
active
@endsection

@section('content')

    <div class="content container-fluid">
        @include('admin-views.subscription.subscriber.partials._subscriber-nav', [
            'sn_active' => 'refunds',
            'sn_subtitle' => translate('Money refunded to this store when a subscription ended early, and what each entry covered.'),
        ])

        <ul class="transaction--information text-uppercase">
            <li class="text--info">
                <i class="tio-document-text-outlined"></i>
                <div>
                    <span>{{ translate('Total refunds') }}</span> <strong>{{ $transactions->total() }}</strong>
                </div>
            </li>
            <li class="seperator"></li>
            <li class="text--success">
                <i class="tio-checkmark-circle-outlined success--icon"></i>
                <div>
                    <span>{{ translate('Total refunded') }}</span> <strong>{{ \App\CentralLogics\Helpers::format_currency($summary['refunded_total'] ?? 0) }}</strong>
                </div>
            </li>
            <li class="seperator"></li>
            <li class="text--warning">
                <i class="tio-atm"></i>
                <div>
                    <span>{{ translate('Last refund') }}</span>
                    <strong>{{ $summary['last_refunded_at'] ? \App\CentralLogics\Helpers::date_format($summary['last_refunded_at']) : translate('N/A') }}</strong>
                </div>
            </li>
        </ul>

        <div class="card">
            <div class="card-header flex-wrap py-2 border-0">
                <div class="search--button-wrapper">
                    <form class="search-form mr-auto">
                        <div class="input-group input--group">
                            <input name="search" type="search" value="{{ request('search') }}" class="form-control h--40px" placeholder="{{ translate('Search by refund ID') }}" aria-label="{{ translate('Search') }}">
                            <button type="submit" class="btn btn--secondary h--40px"><i class="tio-search"></i></button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive datatable-custom">
                    <table class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                        <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{ translate('Refund ID') }}</th>
                                <th class="border-0">{{ translate('Refund date') }}</th>
                                <th class="border-0">{{ translate('Package') }}</th>
                                <th class="border-0 col--numeric">{{ translate('Refunded for') }}</th>
                                <th class="border-0 col--numeric">{{ translate('Refund amount') }}</th>
                                <th class="border-0">{{ translate('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($transactions as $transaction)
                                @php($refunded_at = \Carbon\Carbon::parse($transaction->created_at))
                                @php($days = (int) str_replace('validity_left_', '', (string) $transaction->reference))
                                <tr>
                                    <td>
                                        <span class="d-block text-title font-semibold">#{{ $transaction->id }}</span>
                                        <span class="d-block fs-12 text-muted">{{ translate('Credited to') }}: {{ translate('Store wallet') }}</span>
                                    </td>
                                    <td>
                                        <span class="table-when">
                                            <span class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($refunded_at) }}</span>
                                            <span class="table-when__ago" title="{{ \App\CentralLogics\Helpers::time_date_format($refunded_at) }}">{{ $refunded_at->diffForHumans() }}</span>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="d-block text-title font-semibold line--limit-2 max-w-220px" @if($transaction->package) title="{{ $transaction->package->package_name }}" @endif>
                                            {{ $transaction->package?->package_name ?? translate('N/A') }}
                                        </span>
                                    </td>
                                    <td class="col--numeric">
                                        @if($days > 0)
                                            <span class="text-title">{{ \Carbon\CarbonInterval::days($days)->forHumans() }}</span>
                                        @else
                                            <span class="text-muted">{{ translate('N/A') }}</span>
                                        @endif
                                    </td>
                                    <td class="col--numeric" data-order="{{ $transaction->amount }}">
                                        <span class="d-block text-title font-semibold">{{ \App\CentralLogics\Helpers::format_currency($transaction->amount) }}</span>
                                        @if($days > 0)
                                            <span class="d-block fs-12 text-muted">{{ translate('Per day') }}: {{ \App\CentralLogics\Helpers::format_currency($transaction->amount / $days) }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge badge-soft-{{ $transaction->is_success ? 'success' : 'danger' }}">
                                            {{ $transaction->is_success ? translate('success') : translate('failed') }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if(count($transactions) !== 0)
                <hr>
                @endif
                <div class="page-area">
                    {!! $transactions->withQueryString()->links() !!}
                </div>
                @if(count($transactions) === 0)
                <div class="empty--data">
                    <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
                    <h5>{{ translate('No data found') }}</h5>
                </div>
                @endif
            </div>
        </div>
    </div>

@endsection
