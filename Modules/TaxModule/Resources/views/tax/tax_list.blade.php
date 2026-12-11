@extends('layouts.admin.app')

@section('title', translate('messages.Tax Setup'))


    @section('taxmodule')
    active
    @endsection
    @section('taxmoduleDisplay')
    block
    @endsection
    @section('tax_setup')
    show active
    @endsection

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('Modules/TaxModule/public/assets/admin/css/tax-list.css') }}?v=1.0">
@endpush

@section('content')
    @php($hasTaxes = $taxVats->total() > 0 || request()->filled('search'))

    <div class="content container-fluid txl">
        <div id="tax-list" data-ajax-region data-ajax-url="{{ url()->full() }}">
            @include('partials._page-head', [
                'title' => translate('All taxes'),
                'icon' => asset('public/assets/admin/img/outline/report.svg'),
                'count' => $hasTaxes ? $taxVats->total() : null,
                'actions' => $hasTaxes ? 'taxmodule::tax.partials._list-actions' : null,
            ])

            @if ($hasTaxes)
                <div class="card">
                    <div class="card-header flex-wrap gap-2 py-2 border-0">
                        <div class="search--button-wrapper flex-wrap">
                            <form class="search-form min--260 mr-auto" action="{{ route('taxvat.index') }}" method="get">
                                <div class="input-group input--group">
                                    <input id="datatableSearch_" type="search" name="search" class="form-control"
                                        placeholder="{{ translate('Search by name or rate') }}"
                                        value="{{ request('search') }}"
                                        aria-label="{{ translate('Search') }}">
                                    <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                                </div>
                            </form>

                            @if (request()->filled('search'))
                                <a href="{{ route('taxvat.index') }}" class="btn btn--reset">
                                    <i class="tio-refresh"></i> {{ translate('Clear search') }}
                                </a>
                            @endif

                            <div class="hs-unfold">
                                <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                                    href="javascript:;"
                                    data-hs-unfold-options='{"target": "#usersExportDropdown", "type": "css-animation"}'>
                                    <i class="tio-download-to"></i> {{ translate('messages.Export') }}
                                </a>
                                <div id="usersExportDropdown"
                                    class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                                    <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                                    <a id="export-excel" class="dropdown-item"
                                        href="{{ route('taxvat.export', array_merge(request()->query(), ['type' => 'excel'])) }}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                                            src="{{ asset('Modules/TaxModule/public/assets/admin/img/excel.svg') }}" alt="">
                                        Excel
                                    </a>
                                    <a id="export-csv" class="dropdown-item"
                                        href="{{ route('taxvat.export', array_merge(request()->query(), ['type' => 'csv'])) }}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                                            src="{{ asset('Modules/TaxModule/public/assets/admin/img/placeholder-csv-format.svg') }}" alt="">
                                        CSV
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive datatable-custom">
                        <table id="datatable"
                            class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                            <thead class="thead-light">
                                <tr>
                                    <th>{{ translate('messages.Tax name') }}</th>
                                    <th class="col--numeric">{{ translate('messages.Tax rate') }}</th>
                                    <th>{{ translate('Last updated') }}</th>
                                    <th class="text-center">{{ translate('messages.Status') }}</th>
                                    <th class="text-center">{{ translate('messages.Action') }}</th>
                                </tr>
                            </thead>
                            <tbody id="set-rows">
                                @foreach ($taxVats as $taxVat)
                                    <tr>
                                        <td>
                                            <span class="txl-name">
                                                <span class="txl-name__icon"><i class="tio-receipt-outlined"></i></span>
                                                <span>
                                                    <span class="txl-name__text d-block">{{ $taxVat->name }}</span>
                                                    <small class="d-block text-muted">ID #{{ $taxVat->id }}</small>
                                                </span>
                                            </span>
                                        </td>
                                        <td class="col--numeric">
                                            <span class="txl-rate">{{ $taxVat->tax_rate + 0 }}%</span>
                                        </td>
                                        <td>
                                            @if ($taxVat->updated_at)
                                                <span class="table-when">
                                                    <span class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($taxVat->updated_at) }}</span>
                                                    <span class="table-when__ago" title="{{ \App\CentralLogics\Helpers::time_date_format($taxVat->updated_at) }}">{{ $taxVat->updated_at->diffForHumans() }}</span>
                                                </span>
                                            @else
                                                <span class="text-muted">{{ translate('messages.N/A') }}</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <label class="toggle-switch toggle-switch-sm confirmStatus d-inline-flex mb-0 align-middle"
                                                data-url="{{ route('taxvat.status', $taxVat->id) }}"
                                                data-id="{{ $taxVat->id }}" data-is_active="{{ $taxVat->is_active }}"
                                                data-on_title="{{ translate('Turn on the status?') }}"
                                                data-off_title="{{ translate('Turn off the status?') }}"
                                                data-on_message="{{ translate('Are you sure you want to turn ON the VAT status? It will affect tax calculation and reports.') }}"
                                                data-off_message="{{ translate('Are you sure you want to turn OFF the VAT status? It will affect tax calculation and reports.') }}"
                                                for="status_{{ $taxVat->id }}">
                                                <input type="checkbox" {{ $taxVat->is_active == 1 ? 'checked' : '' }}
                                                    class="toggle-switch-input" id="status_{{ $taxVat->id }}">
                                                <span class="toggle-switch-label">
                                                    <span class="toggle-switch-indicator"></span>
                                                </span>
                                            </label>
                                        </td>
                                        <td>
                                            <div class="btn--container justify-content-center">
                                                <a class="btn action-btn action-btn--edit offcanvas-trigger get_data"
                                                    data-target="#editTaxData" data-id="{{ $taxVat->id }}"
                                                    data-name="{{ $taxVat->name }}" data-tax_rate="{{ $taxVat->tax_rate + 0 }}"
                                                    data-is_active="{{ $taxVat->is_active }}"
                                                    data-action="{{ route('taxvat.update', $taxVat->id) }}" href="#0"
                                                    title="{{ translate('messages.Edit tax') }}">
                                                    <i class="tio-edit"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                        @if ($taxVats->isEmpty())
                            <div class="txl-empty txl-empty--inline">
                                <i class="tio-search"></i>
                                <span>{{ translate('No data found') }}</span>
                            </div>
                        @endif
                    </div>

                    @if ($taxVats->hasPages())
                        <div class="page-area px-4 pb-3">
                            {!! $taxVats->withQueryString()->links() !!}
                        </div>
                    @endif
                </div>
            @else
                <div class="card">
                    <div class="txl-empty">
                        <img src="{{ asset('Modules/TaxModule/public/assets/admin/img/tax-error.png') }}" alt="" class="txl-empty__art">
                        <h4 class="txl-empty__title">{{ translate('Currently you don\'t have any Tax') }}</h4>
                        <p class="txl-empty__text">
                            {{ translate('In this page you see all the Tax you added. Please create new tax to collect tax') }}
                        </p>
                        <button type="button" class="btn btn--primary offcanvas-trigger" data-target="#offcanvas__customBtn">
                            <i class="tio-add-circle"></i> {{ translate('messages.Create tax') }}
                        </button>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div id="offcanvas__customBtn" class="custom-offcanvas txl txl-drawer">
        <form action="{{ route('taxvat.store') }}" method="post" class="txl-drawer__form"
            data-ajax-form
            data-ajax-refresh="#tax-list"
            data-ajax-reset
            data-ajax-close="#offcanvas__customBtn">
            @csrf
            <div class="txl-drawer__head">
                <span class="txl-drawer__icon" aria-hidden="true"><i class="tio-add-circle"></i></span>
                <h3 class="txl-drawer__title">{{ translate('messages.Create tax') }}</h3>
                <button type="button" class="txl-drawer__close offcanvas-close" aria-label="{{ translate('Close') }}">
                    <i class="tio-clear"></i>
                </button>
            </div>

            <div class="txl-drawer__body">
                <section class="txl-section">
                    <label class="txl-switch" for="status">
                        <span class="txl-switch__text">
                            <span class="txl-switch__title">{{ translate('Availability') }}</span>
                            <span class="txl-switch__hint">{{ translate('If you turn off this status, your tax calculation will be affected.') }}</span>
                        </span>
                        <span class="toggle-switch toggle-switch-sm mb-0">
                            <input type="checkbox" name="status" value="1" {{ old('status') == 1 ? 'checked' : '' }}
                                class="toggle-switch-input" id="status">
                            <span class="toggle-switch-label">
                                <span class="toggle-switch-indicator"></span>
                            </span>
                        </span>
                    </label>
                </section>

                <section class="txl-section">
                    <div class="form-group">
                        <label class="input-label" for="create_tax_name">{{ translate('messages.Tax name') }} <span class="text-danger">*</span></label>
                        <input type="text" id="create_tax_name" name="name" class="form-control" required
                            placeholder="{{ translate('Ex') }}: VAT" value="{{ old('name') }}" maxlength="50">
                    </div>
                    <div class="form-group mb-0">
                        <label class="input-label" for="create_tax_rate">{{ translate('messages.Tax rate') }} <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="number" id="create_tax_rate" value="{{ old('tax_rate') }}" required name="tax_rate"
                                min="0" step="0.001" max="100" class="form-control" placeholder="{{ translate('Ex') }}: 5">
                            <div class="input-group-append">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <div class="txl-drawer__foot">
                <button type="reset" class="btn btn--reset">
                    <i class="tio-refresh"></i> {{ translate('messages.Reset') }}
                </button>
                <button type="submit" class="btn btn--primary">
                    <i class="tio-checkmark-circle-outlined"></i> {{ translate('messages.Submit') }}
                </button>
            </div>
        </form>
    </div>

    <div id="editTaxData" class="custom-offcanvas txl txl-drawer">
        <form action="" method="post" class="txl-drawer__form">
            @method('PUT')
            @csrf
            <div class="txl-drawer__head">
                <span class="txl-drawer__icon" aria-hidden="true"><i class="tio-edit"></i></span>
                <h3 class="txl-drawer__title">{{ translate('messages.Edit tax') }}</h3>
                <button type="button" class="txl-drawer__close offcanvas-close" aria-label="{{ translate('Close') }}">
                    <i class="tio-clear"></i>
                </button>
            </div>

            <div class="txl-drawer__body">
                <section class="txl-section">
                    <label class="txl-switch" for="tax_status">
                        <span class="txl-switch__text">
                            <span class="txl-switch__title">{{ translate('Availability') }}</span>
                            <span class="txl-switch__hint">{{ translate('If you turn off this status, your tax calculation will be affected.') }}</span>
                        </span>
                        <span class="toggle-switch toggle-switch-sm mb-0">
                            <input type="checkbox" class="toggle-switch-input" name="status" value="1" id="tax_status">
                            <span class="toggle-switch-label">
                                <span class="toggle-switch-indicator"></span>
                            </span>
                        </span>
                    </label>
                </section>

                <section class="txl-section">
                    <div class="form-group">
                        <label class="input-label" for="tax_name">{{ translate('messages.Tax name') }}</label>
                        <div class="txl-locked">
                            <input type="text" name="name" readonly class="form-control" id="tax_name">
                            <i class="tio-lock-outlined" aria-hidden="true"></i>
                        </div>
                        <small class="txl-field-hint">{{ translate('Tax names can\'t be changed once created.') }}</small>
                    </div>
                    <div class="form-group mb-0">
                        <label class="input-label" for="tax_rate">{{ translate('messages.Tax rate') }} <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="number" name="tax_rate" id="tax_rate" required
                                min="0" step="0.001" max="100" class="form-control" placeholder="{{ translate('Ex') }}: 5">
                            <div class="input-group-append">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                    </div>
                </section>

                <div class="txl-note">
                    <i class="tio-info" aria-hidden="true"></i>
                    <p>{{ translate('Recheck your changes before updating. A change here affects all related tax calculations.') }}</p>
                </div>
            </div>

            <div class="txl-drawer__foot">
                <button type="button" class="btn btn--reset reset">
                    <i class="tio-refresh"></i> {{ translate('Reset') }}
                </button>
                <button type="submit" class="btn btn--primary">
                    <i class="tio-save"></i> {{ translate('Update') }}
                </button>
            </div>
        </form>
    </div>

    <div class="modal fade" id="exampleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span aria-hidden="true" class="tio-clear"></span>
                    </button>
                </div>
                <div class="modal-body text-center pt-0">
                    <img src="{{ asset('Modules/TaxModule/public/assets/admin/img/status-ons.png') }}" class="mb-20" alt="">
                    <h3 class="title-clr mb-2" id="confirmationTitle"></h3>
                    <p class="fz--14px mb-0" id="confirmationMessage"></p>
                </div>
                <div class="modal-footer justify-content-center border-0 pt-0 gap-2">
                    <button type="button" class="btn min-w-120px btn--reset" data-dismiss="modal">
                        <i class="tio-clear-circle-outlined"></i> {{ translate('No') }}
                    </button>
                    <button type="button" id="seturl" data-url="" class="btn min-w-120px btn--primary">
                        <i class="tio-checkmark-circle-outlined"></i> {{ translate('Yes') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

<div id="global_guideline_offcanvas" class="custom-offcanvas d-flex flex-column justify-content-between">
    <div>
        <div>
            <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                <div class="py-1">
                    <h3 class="mb-0 line--limit-1">{{ translate('messages.Create Tax Guideline') }}</h3>
                </div>
                <button type="button" class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0" aria-label="{{ translate('Close') }}">
                    <i class="tio-clear"></i>
                </button>
            </div>
            <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
                <div class="">
                    <div class="py-3 px-3 bg-light rounded mb-3">
                        <div class="d-flex gap-3 align-items-center justify-content-between overflow-hidden">
                            <button class="btn-collapse line--limit-1 d-flex gap-3 align-items-center bg-transparent border-0 p-0 collapse show" type="button"
                                    data-toggle="collapse" data-target="#collapseGeneralSetup_01" aria-expanded="true">
                                <div class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                                    <i class="tio-down-ui top-01 color-656566"></i>
                                </div>
                                <span class="font-semibold text-left fs-14 text-title line--limit-1">{{ translate('What is Tax?') }}</span>
                            </button>
                            <a href="javascript:void(0)" class="fs-12 text-nowrap theme-clr text-underline">
                                {{translate('Let\'s setup')}}
                            </a>
                        </div>
                        <div class="collapse mt-3 show" id="collapseGeneralSetup_01">
                            <div class="card rounded border p-3 card-body">
                                <div class="mb-3">
                                    <p class="m-1 fs-12 color-656566">
                                        {{ translate('Tax is a mandatory government charge applied to each sale your business makes.') }}
                                    </p>
                                    <p class="m-0 fs-12 color-656566">
                                        {{ translate('It\'s collected from the customer and later paid to the government according to local regulations.') }}
                                    </p>
                                </div>
                                <div class="mb-3">
                                    <h6 class="mb-2 fs-12 color-656566">{{translate('Common types include')}}</h6>
                                    <ul class="mb-0 list-group pl-3 d-flex flex-column gap-1px">
                                        <li class="fs-12 color-656566">{{translate('VAT (Value Added Tax)')}}</li>
                                        <li class="fs-12 color-656566">{{translate('GST (Goods & Services Tax)')}}</li>
                                        <li class="fs-12 color-656566">{{translate('Service tax')}}</li>
                                        <li class="fs-12 color-656566">{{translate('Sales Tax')}}</li>
                                    </ul>
                                </div>
                                <p class="m-0 fs-12 color-656566">
                                    <strong>{{ translate('Tips') }}:</strong> {{ translate('The exact type and percentage depend on the laws of your country or region.') }}
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="p-12 p-sm-20 bg-light rounded mb-3">
                        <div class="d-flex gap-3 align-items-center justify-content-between overflow-hidden">
                            <button class="btn-collapse line--limit-1 d-flex gap-3 align-items-center bg-transparent border-0 p-0 collapsed" type="button"
                                    data-toggle="collapse" data-target="#collapseGeneralSetup_032" aria-expanded="true">
                                <div class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1 collapsed">
                                    <i class="tio-down-ui top-01 color-656566"></i>
                                </div>
                                <span class="font-semibold text-left fs-14 text-title line--limit-1">{{ translate('Why Set Up Taxes?') }}</span>
                            </button>
                        </div>
                        <div class="collapse mt-3" id="collapseGeneralSetup_032">
                            <div class="card rounded border p-3 card-body">
                                <div class="mb-3">
                                    <h6 class="mb-2 fs-12 color-656566">{{ translate('Enabling tax in your system helps you') }}:</h6>
                                    <ul class="mb-0 list-group pl-3 d-flex flex-column gap-1px">
                                        <li class="fs-12 color-656566">{{translate('Stay legally compliant with local tax laws')}}</li>
                                        <li class="fs-12 color-656566">{{translate('Automatically calculate and apply the correct tax during checkout')}}</li>
                                        <li class="fs-12 color-656566">{{translate('Show clear and accurate pricing to customers')}}</li>
                                        <li class="fs-12 color-656566">{{translate('Generate ready-to-use VAT/GST reports')}}</li>
                                    </ul>
                                </div>
                                <p class="m-0 fs-12 color-656566">
                                    {{ translate('Once you set up your tax correctly, the system will automatically handle calculations for every order.') }}
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="p-12 p-sm-20 bg-light rounded mb-3">
                        <div class="d-flex gap-3 align-items-center justify-content-between overflow-hidden">
                            <button class="btn-collapse line--limit-1 d-flex gap-3 align-items-center bg-transparent border-0 p-0 collapsed" type="button"
                                    data-toggle="collapse" data-target="#collapseGeneralSetup_033" aria-expanded="true">
                                <div class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1 collapsed">
                                    <i class="tio-down-ui top-01 color-656566"></i>
                                </div>
                                <span class="font-semibold text-left fs-14 text-title line--limit-1">{{ translate('Follow these steps to add a new tax rate') }}:</span>
                            </button>
                        </div>
                        <div class="collapse mt-3" id="collapseGeneralSetup_033">
                            <div class="card rounded border p-3 card-body">
                                <div class="mb-3">
                                    <h6 class="mb-2 fs-12 color-656566">{{translate('Activate the Tax Status')}}</h6>
                                    <ul class="mb-0 list-group pl-3 d-flex flex-column gap-1px">
                                        <li class="fs-12 color-656566">{{translate('Turn ON the Status toggle to make the tax active.')}}</li>
                                        <li class="fs-12 color-656566">{{translate('If it\'s OFF, the tax will be saved but not applied to any transaction.')}}</li>
                                    </ul>
                                </div>
                                <div class="mb-3">
                                    <h6 class="mb-2 fs-12 color-656566">{{translate('Enter a Tax Name')}}</h6>
                                    <ul class="mb-0 list-group pl-3 d-flex flex-column gap-1px">
                                        <li class="fs-12 color-656566">{{translate('Go to the Tax Name field and enter your preferred name.')}}</li>
                                        <li class="fs-12 color-656566">{{translate('Example') . ': ' . 'Service Tax, VAT, GST, Sales Tax, etc.'}}</li>
                                    </ul>
                                </div>
                                <div class="mb-3">
                                    <h6 class="mb-2 fs-12 color-656566">{{translate('Set the Tax Rate')}}</h6>
                                    <ul class="mb-0 list-group pl-3 d-flex flex-column gap-1px">
                                        <li class="fs-12 color-656566">{{translate('In the tax rate box, enter the percentage.')}} {{translate('Example')}}: 10%</li>
                                        <li class="fs-12 color-656566">{{translate('This is the rate that will be applied to all taxable items or services.')}}</li>
                                    </ul>
                                </div>
                                <div class="mb-3">
                                    <h6 class="mb-2 fs-12 color-656566">{{translate('Save the Tax')}}</h6>
                                    <ul class="mb-0 list-group pl-3 d-flex flex-column gap-1px">
                                        <li class="fs-12 color-656566">{{translate('Click Submit to add the new tax.')}}</li>
                                        <li class="fs-12 color-656566">{{translate('Click Reset if you need to clear the form before saving.')}}</li>
                                    </ul>
                                </div>
                                <p class="m-0 fs-12 color-656566">
                                    {{ translate('You can create multiple taxes for different purposes — for example, separate ones for product, service, and delivery.') }}
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="p-12 p-sm-20 bg-light rounded mb-3">
                        <div class="d-flex gap-3 align-items-center justify-content-between overflow-hidden">
                            <button class="btn-collapse line--limit-1 d-flex gap-3 align-items-center bg-transparent border-0 p-0 collapsed" type="button"
                                    data-toggle="collapse" data-target="#collapseGeneralSetup_044" aria-expanded="true">
                                <div class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1 collapsed">
                                    <i class="tio-down-ui top-01 color-656566"></i>
                                </div>
                                <span class="font-semibold text-left fs-14 text-title line--limit-1">{{ translate('Edit or Manage Existing Taxes') }}</span>
                            </button>
                        </div>
                        <div class="collapse mt-3" id="collapseGeneralSetup_044">
                            <div class="card rounded border p-3 card-body">
                                <div class="mb-3">
                                    <h6 class="mb-2 fs-12 color-656566">{{translate('Edit or Manage Existing Taxes')}}</h6>
                                    <ul class="mb-0 list-group pl-3 d-flex flex-column gap-1px">
                                        <li class="fs-12 color-656566">{{translate('Once a tax is created, you cannot change its name or delete it (for data integrity).')}}</li>
                                        <li class="fs-12 color-656566">{{translate('However, you can update the tax rate anytime if your government updates the tax percentage.')}}</li>
                                        <li class="fs-12 color-656566">{{translate('Manage all your created taxes easily from the Tax List page.')}}</li>
                                        <li class="fs-12 color-656566">{{translate('Use the Export button to download a copy for backup or accounting records.')}}</li>
                                        <li class="fs-12 color-656566">{{translate('Toggle the Status on or off to quickly enable or disable a tax.')}}</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<div id="offcanvasOverlay" class="offcanvas-overlay"></div>
@endsection

@push('script_2')
    <script src="{{ asset('Modules/TaxModule/public/assets/js/admin/toastr_notification.js') }}"></script>
    <script src="{{ asset('Modules/TaxModule/public/assets/js/admin/taxvat.js') }}?v={{ @filemtime(base_path('Modules/TaxModule/public/assets/js/admin/taxvat.js')) }}"></script>
@endpush
