@php
    $summary = [
        'total_earnings_with_admin_commission' => $summary['total_earning'] ?? 0,
        'total_earnings_percentage' => $summary['total_earning_percentage'] ?? 0,
        'total_earnings_positive' => $summary['total_earning_positive'] ?? true,
        'total_expenses' => $summary['total_expense'] ?? 0,
        'total_expenses_percentage' => $summary['total_expense_percentage'] ?? 0,
        'total_expenses_positive' => $summary['total_expense_positive'] ?? true,
        'net_profit' => $summary['net_income'] ?? 0,
        'net_profit_percentage' => $summary['net_income_percentage'] ?? 0,
        'net_profit_positive' => $summary['net_income_positive'] ?? true,
    ];
@endphp

@include('admin-views.report.partials._store-earning-summary', ['summary' => $summary])
