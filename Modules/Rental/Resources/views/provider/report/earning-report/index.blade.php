@extends('layouts.vendor.app')

@section('title', translate('Earning report'))

@section('content')
    <div class="content container-fluid">
        @php($earning_filter_count = request('filter') && request('filter') !== 'all_time' ? 1 : 0)
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/report.svg') }}" alt="">
                    </span>
                    <span>{{ translate('Earning report') }}</span>
                </h1>
            </div>
            <a class="btn btn-sm btn-white min-height-40 filter-button-show" href="javascript:;"
               role="button" aria-expanded="false" aria-controls="datatableFilterSidebar">
                <i class="tio-filter-list mr-1"></i> {{ translate('messages.Filter') }}
                @if($earning_filter_count)
                    <span class="badge badge-success badge-pill ml-1">{{ $earning_filter_count }}</span>
                @endif
            </a>
        </div>

        @include('rental::provider.report.earning-report.content', [
            'report_url' => route('vendor.report.earning-report'),
            'summary_url' => route('vendor.report.earning-summary'),
            'breakdown_url' => route('vendor.report.earning-breakdown'),
            'expense_url' => route('vendor.report.expense-breakdown'),
            'trend_url' => route('vendor.report.earning-trend'),
            'reset_url' => route('vendor.report.earning-report'),
            'transactions_export_url' => route('vendor.report.earning-export'),
            'transactions_url' => route('vendor.report.earning-transactions'),
            'show_store_select' => false,
            'store' => $store,
            'store_id' => $store_id,
            'module_id' => $module_id,
        ])
    </div>
@endsection
