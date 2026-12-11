<!DOCTYPE html>
<html dir="{{ $site_direction }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ translate('Invoice') }} #{{ $order->display_id ?? $order['id'] }}</title>
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/theme.minc619.css') }}?v=1.0">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/order-invoice-drawer.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/order-invoice-drawer.css')) }}">
</head>
<body class="ivp">
    <main class="ivp-paper">
        @include('admin-views.order.partials._invoice', ['show_actions' => false])
    </main>
</body>
</html>
