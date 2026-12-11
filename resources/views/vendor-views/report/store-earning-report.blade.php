@extends('layouts.vendor.app')

@section('title', translate('Store earning report'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/report.svg') }}" alt="">
                    </span>
                    <span>{{ translate('Store earning report') }}</span>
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

        @if($tabs)
            <div class="js-nav-scroller hs-nav-scroller-horizontal mb-20">
                <ul class="nav mb-0 nav-tabs border-0 nav--tabs nav--pills">
                    @foreach($tabs as $tabKey => $tabLabel)
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === $tabKey ? 'active' : '' }}"
                                href="{{ route('vendor.report.store-earning-report', $tabKey === 'order' ? [] : ['tab' => $tabKey]) }}"
                                aria-disabled="true">{{ $tabLabel }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($tab === 'rental')
            @include('rental::provider.report.earning-report.content', [
                'report_url' => route('vendor.report.store-earning-report'),
                'summary_url' => route('vendor.report.earning-summary'),
                'breakdown_url' => route('vendor.report.earning-breakdown'),
                'expense_url' => route('vendor.report.expense-breakdown'),
                'trend_url' => route('vendor.report.earning-trend'),
                'reset_url' => route('vendor.report.store-earning-report', ['tab' => 'rental']),
                'transactions_export_url' => route('vendor.report.earning-export'),
                'transactions_url' => route('vendor.report.earning-transactions'),
                'show_store_select' => false,
                'store' => null,
                'store_id' => 'all',
                'module_id' => 'all',
                'tab' => 'rental',
                'vendor_providers' => $vendor_providers,
            ])
        @elseif ($tab === 'service')
            @include('service::vendor.report.earning-report.content', [
                'report_url' => route('vendor.report.store-earning-report'),
                'summary_url' => route('vendor.service.report.earning-summary'),
                'breakdown_url' => route('vendor.service.report.earning-breakdown'),
                'expense_url' => route('vendor.service.report.expense-breakdown'),
                'trend_url' => route('vendor.service.report.earning-trend'),
                'reset_url' => route('vendor.report.store-earning-report', ['tab' => 'service']),
                'transactions_export_url' => route('vendor.service.report.earning-export'),
                'transactions_url' => route('vendor.service.report.earning-transactions'),
                'show_store_select' => false,
                'store' => null,
                'store_id' => 'all',
                'module_id' => 'all',
                'tab' => 'service',
                'vendor_providers' => $vendor_providers,
            ])
        @else
            @include('admin-views.report.partials._store_earning_report_content', [
                'summary_url' => route('vendor.report.store-earning-summary'),
                'breakdown_url' => route('vendor.report.store-earning-breakdown'),
                'expense_url' => route('vendor.report.store-expense-breakdown'),
                'trend_url' => route('vendor.report.store-earning-trend'),
                'reset_url' => route('vendor.report.store-earning-report'),
                'export_url_excel' => route('vendor.report.store-earning-export', array_merge(request()->query(), ['export_type' => 'excel'])),
                'export_url_csv' => route('vendor.report.store-earning-export', array_merge(request()->query(), ['export_type' => 'csv'])),
                'transactions_export_url' => route('vendor.report.store-earning-export'),
                'transactions_url' => route('vendor.report.store-earning-transactions'),
                'show_store_select' => false,
                'stores' => [],
                'store_id' => $store_id,
                'vendor_stores' => $vendor_stores,
            ])
        @endif
    </div>
@endsection
