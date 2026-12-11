{{-- Vendor sidebar at the Business level (multi-store plan, Phase 5): the vendor and all their
     stores. Same v2 rail + panel markup and script as the store sidebar. --}}
@php
    $section = match (true) {
        request()->routeIs('vendor.business.stores.*') => 'stores',
        request()->routeIs('vendor.wallet.*', 'vendor.wallet-method.*') => 'finance',
        request()->routeIs('vendor.employee.*', 'vendor.custom-role.*') => 'team',
        request()->routeIs('vendor.delivery-man.*') => 'ops',
        request()->routeIs('vendor.driver.*') => 'drivers',
        request()->routeIs('vendor.service.serviceman.*') => 'servicemen',
        request()->routeIs('vendor.report.*') => 'reports',
        request()->routeIs('vendor.business.settings.*') => 'settings',
        default => 'dashboard',
    };
    $user = \App\CentralLogics\Helpers::get_loggedin_user();
    $navCan = fn (string $permission) => \App\Navigation\VendorNav::can($permission);
    $rail = array_filter([
        'dashboard' => $navCan('business_overview') ? ['layout-dashboard', translate('Dashboard')] : null,
        'stores' => $navCan('store_management') ? ['store', translate('Store management')] : null,
        'team' => $navCan('employee') ? ['users', translate('Employees')] : null,
        // Couriers, drivers and servicemen are the vendor's (decision #33), so they sit beside
        // employees here. VendorLayoutService::staffSections() says which have work to do -- a
        // capability, ANDed with the permission the routes themselves are guarded by, so a rail is
        // never drawn onto pages that answer "Access denied" (QA Vendor-46).
        'ops' => ($staffSections['couriers'] ?? false) && $navCan('deliveryman_list') ? ['bike', translate('Delivery man')] : null,
        'drivers' => ($staffSections['drivers'] ?? false) && $navCan('driver') ? ['car', translate('messages.Driver')] : null,
        'servicemen' => ($staffSections['servicemen'] ?? false) && $navCan('serviceman') ? ['hard-hat', translate('Serviceman')] : null,
        'finance' => $navCan('wallet') ? ['wallet', translate('Wallet')] : null,
        'reports' => \App\Navigation\VendorNav::sectionVisible('reports', 'v2') ? ['bar-chart-3', translate('Reports')] : null,
        'settings' => $navCan('business_settings') ? ['settings-2', translate('Business setting')] : null,
    ]);
    $item = fn (string $route, string $label, string $pattern, array $params = []) => '<a class="v2-nav-item '.(request()->routeIs($pattern) ? 'is-active' : '').'" href="'.route($route, $params).'"><span class="v2-dot v2-dot--blue"></span><span class="v2-label">'.e($label).'</span></a>';
@endphp
<aside id="v2-shell" class="v2-shell" data-workspace="vendor::business" data-active-section="{{ $section }}">
    <div id="v2-rail" class="v2-rail v2-rail--module" role="navigation" aria-label="Sections">
        <div class="v2-rail-btns">
            @foreach($rail as $key => [$icon, $label])
                <button class="v2-rail-btn {{ $section === $key ? 'is-active' : '' }}" data-section="{{ $key }}" data-label="{{ $label }}" aria-label="{{ $label }}">
                    <i data-lucide="{{ $icon }}"></i><span class="v2-pin-dot"></span>
                </button>
            @endforeach
        </div>
        <div class="v2-rail-bottom">
            <button class="v2-rail-btn v2-rail-profile" id="v2-rail-profile" aria-haspopup="menu" aria-expanded="false" aria-label="{{ $user->f_name ?? 'Vendor' }}">
                <span class="v2-avatar">{{ strtoupper(substr($user->f_name ?? 'V', 0, 1).substr($user->l_name ?? '', 0, 1)) }}</span>
            </button>
        </div>
    </div>

    <aside id="v2-panel" class="v2-panel" aria-label="{{ translate('Section navigation') }}">
        @isset($rail['dashboard'])
        <div class="v2-panel-content" data-panel="dashboard" @if($section !== 'dashboard') hidden @endif>
            <div class="v2-panel-header">
                <div class="v2-panel-title"><span class="name">{{ translate('Business overview') }}</span></div>
                <div class="v2-panel-subtitle">{{ translate('Live overview of your business') }}</div>
            </div>
            <div class="v2-panel-body"><div class="v2-group"><button type="button" class="v2-group-header" data-group-toggle="biz-1"><span>{{ translate('Overview') }}</span><i data-lucide="chevron-down" class="v2-chev"></i></button><div class="v2-group-items">
                {!! $item('vendor.business.dashboard', translate('Dashboard'), 'vendor.business.dashboard') !!}
            </div></div></div>
        </div>
        @endisset

        @isset($rail['stores'])
        <div class="v2-panel-content" data-panel="stores" @if($section !== 'stores') hidden @endif>
            <div class="v2-panel-header">
                <div class="v2-panel-title"><span class="name">{{ translate('Store management') }}</span></div>
                <div class="v2-panel-subtitle">{{ translate('Live overview of your store') }}</div>
            </div>
            <div class="v2-panel-body"><div class="v2-group"><button type="button" class="v2-group-header" data-group-toggle="biz-2"><span>{{ translate('Overview') }}</span><i data-lucide="chevron-down" class="v2-chev"></i></button><div class="v2-group-items">
                {!! $item('vendor.business.stores.index', translate('Store list'), 'vendor.business.stores.index') !!}
                {!! $item('vendor.business.stores.create', translate('Add new'), 'vendor.business.stores.create') !!}
                {!! $item('vendor.business.stores.requests', translate('Requested list'), 'vendor.business.stores.requests') !!}
            </div></div></div>
        </div>
        @endisset

        @isset($rail['team'])
        <div class="v2-panel-content" data-panel="team" @if($section !== 'team') hidden @endif>
            <div class="v2-panel-header">
                <div class="v2-panel-title"><span class="name">{{ translate('Employee section') }}</span></div>
                <div class="v2-panel-subtitle">{{ translate('Roles and employees across your stores') }}</div>
            </div>
            <div class="v2-panel-body">
                {{-- Two groups, not one "Overview" catch-all (settled 2026-10-18, matched against the
                     base product's layout): a role and an employee are different things to manage,
                     and the old single group had no way to reach the role LIST at all -- only
                     straight to "add new", mislabelled just "Employee role". --}}
                @if($navCan('role'))
                <div class="v2-group"><button type="button" class="v2-group-header" data-group-toggle="biz-3a"><span>{{ translate('messages.Employee role') }}</span><i data-lucide="chevron-down" class="v2-chev"></i></button><div class="v2-group-items">
                    {!! $item('vendor.custom-role.index', translate('Role list'), 'vendor.custom-role.index') !!}
                    {!! $item('vendor.custom-role.create', translate('Add new role'), 'vendor.custom-role.create') !!}
                </div></div>
                @endif
                <div class="v2-group"><button type="button" class="v2-group-header" data-group-toggle="biz-3b"><span>{{ translate('Employees') }}</span><i data-lucide="chevron-down" class="v2-chev"></i></button><div class="v2-group-items">
                    {!! $item('vendor.employee.list', translate('Employee list'), 'vendor.employee.list') !!}
                    {!! $item('vendor.employee.add-new', translate('Add new employee'), 'vendor.employee.add-new') !!}
                </div></div>
            </div>
        </div>
        @endisset

        @isset($rail['ops'])
        <div class="v2-panel-content" data-panel="ops" @if($section !== 'ops') hidden @endif>
            <div class="v2-panel-header">
                <div class="v2-panel-title"><span class="name">{{ translate('Delivery man') }}</span></div>
                <div class="v2-panel-subtitle">{{ translate('Your couriers, across your stores') }}</div>
            </div>
            <div class="v2-panel-body"><div class="v2-group"><button type="button" class="v2-group-header" data-group-toggle="biz-4"><span>{{ translate('Overview') }}</span><i data-lucide="chevron-down" class="v2-chev"></i></button><div class="v2-group-items">
                {!! $item('vendor.delivery-man.list', translate('Delivery man list'), 'vendor.delivery-man.list') !!}
                {!! $item('vendor.delivery-man.add', translate('Add new delivery man'), 'vendor.delivery-man.add') !!}
                {!! $item('vendor.delivery-man.reviews.list', translate('Delivery man reviews'), 'vendor.delivery-man.reviews.*') !!}
            </div></div></div>
        </div>
        @endisset

        @isset($rail['drivers'])
        <div class="v2-panel-content" data-panel="drivers" @if($section !== 'drivers') hidden @endif>
            <div class="v2-panel-header">
                <div class="v2-panel-title"><span class="name">{{ translate('messages.Driver') }}</span></div>
                <div class="v2-panel-subtitle">{{ translate('Your drivers, across your providers') }}</div>
            </div>
            <div class="v2-panel-body"><div class="v2-group"><button type="button" class="v2-group-header" data-group-toggle="biz-4b"><span>{{ translate('Overview') }}</span><i data-lucide="chevron-down" class="v2-chev"></i></button><div class="v2-group-items">
                {!! $item('vendor.driver.list', translate('messages.Driver'), 'vendor.driver.list') !!}
                {!! $item('vendor.driver.create', translate('Add new driver'), 'vendor.driver.create') !!}
            </div></div></div>
        </div>
        @endisset

        @isset($rail['servicemen'])
        <div class="v2-panel-content" data-panel="servicemen" @if($section !== 'servicemen') hidden @endif>
            <div class="v2-panel-header">
                <div class="v2-panel-title"><span class="name">{{ translate('Serviceman') }}</span></div>
                <div class="v2-panel-subtitle">{{ translate('Your servicemen, across your providers') }}</div>
            </div>
            <div class="v2-panel-body"><div class="v2-group"><button type="button" class="v2-group-header" data-group-toggle="biz-5"><span>{{ translate('Overview') }}</span><i data-lucide="chevron-down" class="v2-chev"></i></button><div class="v2-group-items">
                {!! $item('vendor.service.serviceman.list', translate('Serviceman list'), 'vendor.service.serviceman.list') !!}
                {!! $item('vendor.service.serviceman.create', translate('Add new serviceman'), 'vendor.service.serviceman.create') !!}
            </div></div></div>
        </div>
        @endisset

        @isset($rail['reports'])
        <div class="v2-panel-content" data-panel="reports" @if($section !== 'reports') hidden @endif>
            <div class="v2-panel-header">
                <div class="v2-panel-title"><span class="name">{{ translate('Reports') }}</span></div>
                <div class="v2-panel-subtitle">{{ translate('All your stores together, or one of them') }}</div>
            </div>
            <div class="v2-panel-body"><div class="v2-group"><button type="button" class="v2-group-header" data-group-toggle="biz-4"><span>{{ translate('Overview') }}</span><i data-lucide="chevron-down" class="v2-chev"></i></button><div class="v2-group-items">
                @if($navCan('store_earning_report'))
                    {!! $item('vendor.report.store-earning-report', translate('Earning report'), 'vendor.report.store-earning-report') !!}
                @endif
                @if($navCan('expense_report'))
                    {!! $item('vendor.report.expense-report', translate('Expense report'), 'vendor.report.expense-report') !!}
                @endif
                @if($navCan('disbursement_report'))
                    {!! $item('vendor.report.disbursement-report', translate('Disbursement report'), 'vendor.report.disbursement-report') !!}
                @endif
                @if($navCan('vat_report'))
                    {!! $item('vendor.report.vendorTax', translate('VAT report'), 'vendor.report.vendorTax') !!}
                @endif
            </div></div></div>
        </div>
        @endisset

        @isset($rail['finance'])
        <div class="v2-panel-content" data-panel="finance" @if($section !== 'finance') hidden @endif>
            <div class="v2-panel-header">
                <div class="v2-panel-title"><span class="name">{{ translate('Wallet') }}</span></div>
                <div class="v2-panel-subtitle">{{ translate('One wallet for all your stores') }}</div>
            </div>
            <div class="v2-panel-body"><div class="v2-group"><button type="button" class="v2-group-header" data-group-toggle="biz-5"><span>{{ translate('Overview') }}</span><i data-lucide="chevron-down" class="v2-chev"></i></button><div class="v2-group-items">
                {!! $item('vendor.wallet.index', translate('My wallet'), 'vendor.wallet.*') !!}
                @if($navCan('wallet_method'))
                    {!! $item('vendor.wallet-method.index', translate('messages.Disbursement method'), 'vendor.wallet-method.*') !!}
                @endif
            </div></div></div>
        </div>
        @endisset

        @isset($rail['settings'])
        <div class="v2-panel-content" data-panel="settings" @if($section !== 'settings') hidden @endif>
            <div class="v2-panel-header">
                <div class="v2-panel-title"><span class="name">{{ translate('Business setting') }}</span></div>
                <div class="v2-panel-subtitle">{{ translate('Live overview of your business setting') }}</div>
            </div>
            <div class="v2-panel-body"><div class="v2-group"><button type="button" class="v2-group-header" data-group-toggle="biz-6"><span>{{ translate('Overview') }}</span><i data-lucide="chevron-down" class="v2-chev"></i></button><div class="v2-group-items">
                {!! $item('vendor.business.settings.index', translate('Business setting'), 'vendor.business.settings.index') !!}
                {!! $item('vendor.business.settings.notifications', translate('Notification setup'), 'vendor.business.settings.notifications') !!}
            </div></div></div>
        </div>
        @endisset
    </aside>
</aside>

@include('layouts.vendor.partials._v2_profile_pop')
@include('layouts.admin.partials._v2_sidebar_script')
