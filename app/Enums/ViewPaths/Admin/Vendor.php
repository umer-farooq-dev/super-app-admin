<?php

namespace App\Enums\ViewPaths\Admin;

enum Vendor
{
    const INDEX = [
        URI => '/',
        VIEW => 'admin-views.vendor-management.list'
    ];

    const ADD = [
        URI => 'add',
        VIEW => 'admin-views.vendor-management.add'
    ];

    const UPDATE = [
        URI => 'edit',
        VIEW => 'admin-views.vendor-management.edit'
    ];

    const REQUEST = [
        URI => 'requests',
        VIEW => 'admin-views.vendor-management.requests'
    ];

    const VIEW = [
        URI => 'view',
        VIEW => 'admin-views.vendor-management.view'
    ];

    const REQUEST_DRAWER = [
        URI => 'request-drawer',
        VIEW => 'admin-views.vendor-management.partials._request_drawer'
    ];

    const STORE_DRAWER = [
        URI => 'store-drawer',
        VIEW => 'admin-views.vendor-management.partials._store_drawer'
    ];

    const ADD_STORE = [
        URI => 'add-store',
        VIEW => 'admin-views.vendor.index'
    ];
}
