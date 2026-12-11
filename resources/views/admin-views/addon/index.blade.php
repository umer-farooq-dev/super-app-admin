@extends('layouts.admin.app')

@section('title', translate('messages.Add new addon'))

@push('css_or_js')
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/addon.png') }}" alt="">
                </span>
                <span>
                    {{ translate('messages.Add new addon') }}
                </span>
            </h1>
        </div>
        <div class="card">
            <div class="card-body">
                <form action="{{ isset($addon) ? route('admin.addon.update', [$addon['id']]) : route('admin.addon.store') }}"
                    method="post">
                    @csrf
                    @if ($language)
                        <ul class="nav nav-tabs mb-4">
                            <li class="nav-item">
                                <a class="nav-link lang_link active offcanvas-close" href="#"
                                    id="default-link">{{ translate('Default') }}</a>
                            </li>
                            @foreach ($language as $lang)
                                <li class="nav-item">
                                    <a class="nav-link lang_link offcanvas-close" href="#"
                                        id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="row">
                        <div class="col-sm-6 col-lg-4">
                            @if ($language)
                                <div class="form-group lang_form" id="default-form">
                                    <label class="input-label text-capitalize"
                                        for="exampleFormControlInput1">{{ translate('Name') }}
                                        ({{ translate('Default') }}) <span class="text-danger">*</span></label>
                                    <input type="text" name="name[]" class="form-control"
                                        placeholder="{{ translate('messages.New addon') }}" maxlength="191">
                                </div>
                                <input type="hidden" name="lang[]" value="default">
                                @foreach ($language as $lang)
                                    <div class="form-group d-none lang_form" id="{{ $lang }}-form">
                                        <label class="input-label text-capitalize"
                                            for="exampleFormControlInput1">{{ translate('Name') }}
                                            ({{ strtoupper($lang) }})
                                        </label>
                                        <input type="text" name="name[]" class="form-control"
                                            placeholder="{{ translate('messages.New addon') }}" maxlength="191">
                                    </div>
                                    <input type="hidden" name="lang[]" value="{{ $lang }}">
                                @endforeach
                            @else
                                <div class="form-group">
                                    <label class="input-label text-capitalize"
                                        for="exampleFormControlInput1">{{ translate('Name') }} <span class="text-danger">*</span></label>
                                    <input type="text" name="name" class="form-control"
                                        placeholder="{{ translate('messages.New addon') }}" value="{{ old('name') }}"
                                        maxlength="191">
                                </div>
                                <input type="hidden" name="lang[]" value="default">
                            @endif
                        </div>
                        <div class="col-sm-6 col-lg-4">
                            <div class="form-group">
                                <label class="input-label text-capitalize"
                                    for="exampleFormControlSelect1">{{ translate('messages.Store') }} <span class="text-danger">*</span><span
                                        class="input-label-secondary"></span></label>
                                <select name="store_id" id="store_id" class="js-data-example-ajax form-control"
                                    data-placeholder="{{ translate('Select store') }}">

                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-4">
                            <div class="form-group">
                                <label class="input-label text-capitalize"
                                    for="exampleFormControlInput1">{{ translate('messages.price') }} <span class="text-danger">*</span></label>
                                <input type="number" min="0" max="999999999999.99" name="price" step="0.01"
                                    value="{{ old('price') }}" class="form-control" placeholder="100" required>
                            </div>
                        </div>


                        <div class="col-sm-6 col-lg-4">
                            <div class="form-group">
                                <span class="mb-2 d-block title-clr fw-normal text-capitalize">{{ translate('Category') }} <span class="text-danger">*</span></span>
                                <select name="category_id" required class="form-control js-select2-custom"
                                    placeholder="Select Category">
                                    <option selected disabled value=""> {{ translate('Select category') }}</option>
                                    @foreach ($addonCategories as $addonCategory)
                                        <option value="{{ $addonCategory->id }}"> {{ $addonCategory->name }}
                                        </option>
                                    @endforeach
                                </select>

                            </div>
                        </div>


                        @if ($productWiseTax)
                            <div class="col-sm-6 col-lg-4">
                                <div class="form-group">
                                    <span
                                        class="mb-2 d-block title-clr fw-normal text-capitalize">{{ translate('Select tax rate') }} <span class="text-danger">*</span></span>
                                    <select name="tax_ids[]" required id="tax__rate" class="form-control js-select2-custom"
                                        multiple="multiple" placeholder="{{ translate('Type & select tax rate') }}">
                                        @foreach ($taxVats as $taxVat)
                                            <option value="{{ $taxVat->id }}"> {{ $taxVat->name }}
                                                ({{ $taxVat->tax_rate }}%)
                                            </option>
                                        @endforeach
                                    </select>

                                </div>
                            </div>

                        @endif
                    </div>


                    <div class="btn--container justify-content-end">
                        <button type="reset" id="reset_btn"
                            class="btn btn--reset"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        <button type="submit"
                            class="btn btn--primary"><i class="{{ isset($addon) ? 'tio-save' : 'tio-add-circle' }}"></i> {{ isset($addon) ? translate('Update') : translate('Add') }}</button>
                    </div>

                </form>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper justify-content-end">

                    @include('partials._table-head', [
                        'title'    => translate('Addon list'),
                        'count'    => $addons->total(),
                        'count_id' => 'itemCount',
                    ])
                    <div class="min--220">
                        <select name="store_id" id="store" data-url="{{ route('admin.addon.add-new') }}"
                            data-placeholder="{{ translate('Select store') }}"
                            class="js-data-example-ajax form-control store-filter" title="Select Restaurant">
                            @if (isset($store))
                                <option value="{{ $store->id }}" data-verified="{{ (int) $store->verified_seller }}" selected>{{ $store->name }}</option>
                            @else
                                <option value="all" selected>{{ translate('All stores') }}</option>
                            @endif
                        </select>
                    </div>
                    <form class="search-form">
                        @if (isset($store))
                            <input type="hidden" name="store_id" value="{{ $store->id }}">
                        @endif
                        <div class="input-group input--group">
                            <input type="search" name="search" value="{{ request()->search ?? null }}"
                                class="form-control min-height-45"
                                placeholder="{{ translate('messages.Ex') . ' : ' . translate('messages.addons name') }}" aria-label="Search addons">
                            <button type="submit" class="btn btn--secondary min-height-45"><i class="tio-search"></i>
                            </button>
                        </div>
                    </form>
                    <div class="hs-unfold">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                            href="javascript:;"
                            data-hs-unfold-options='{
                                    "target": "#usersExportDropdown",
                                    "type": "css-animation"
                                }'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>
                    </div>
                    <div id="usersExportDropdown"
                        class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                        <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                        <a id="export-excel" class="dropdown-item"
                            href="
                            {{ route('admin.addon.export', array_merge(request()->query(), ['type' => 'excel'])) }}
                            ">
                            <img class="avatar avatar-xss avatar-4by3 mr-2"
                                src="{{ asset('public/assets/admin') }}/svg/components/excel.svg"
                                alt="Image Description">
                            Excel
                        </a>
                        <a id="export-csv" class="dropdown-item"
                            href="
                        {{ route('admin.addon.export', array_merge(request()->query(), ['type' => 'csv'])) }}">
                            <img class="avatar avatar-xss avatar-4by3 mr-2"
                                src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg"
                                alt="Image Description">
                            CSV
                        </a>
                    </div>


                </div>
            </div>
        <div class="card-body p-0">
            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                        <tr>
                            <th class="border-0">{{ translate('Addon name') }}</th>
                            <th class="border-0">{{ translate('Category') }}</th>
                            <th class="border-0">{{ translate('messages.Store') }}</th>
                            <th class="border-0">{{ translate('Translations') }}</th>
                            <th class="border-0 col--numeric">{{ translate('messages.price') }}</th>
                            @if ($productWiseTax)
                                <th class="border-0">{{ translate('VAT/tax') }}</th>
                            @endif
                            <th class="border-0">{{ translate('Created at') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Status') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>

                    <tbody id="set-rows">
                        @foreach ($addons as $addon)
                            @php($locales = $translatedLocales[$addon['id']] ?? [])
                            <tr>
                                <td>
                                    <div class="max-w-250 cell--truncate">
                                        <span class="d-block text-title font-semibold" title="{{ $addon['name'] }}">{{ $addon['name'] }}</span>
                                        <span class="d-block text-muted font-size-sm">#{{ $addon['id'] }}</span>
                                    </div>
                                </td>
                                <td>
                                    @if ($addon->addonCategory)
                                        <span class="d-block max-w-250 cell--truncate" title="{{ $addon->addonCategory->name }}">{{ $addon->addonCategory->name }}</span>
                                    @else
                                        <span class="text-muted font-size-sm">{{ translate('N/A') }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($addon->store)
                                        <a href="{{ route('admin.store.view', $addon->store_id) }}" class="d-block max-w-250 cell--truncate text-title text-hover-primary" title="{{ $addon->store->name }}">{{ $addon->store->name }}</a>
                                    @else
                                        <span class="text-muted font-size-sm">{{ translate('messages.Store deleted') }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if (count($locales))
                                        <span class="cell-chips">
                                            @foreach ($locales as $locale)
                                                <span class="cell-chip" title="{{ \App\CentralLogics\Helpers::get_language_name($locale) }}">{{ strtoupper($locale) }}</span>
                                            @endforeach
                                        </span>
                                    @else
                                        <span class="text-muted font-size-sm">{{ translate('Default only') }}</span>
                                    @endif
                                </td>
                                <td class="col--numeric">{{ \App\CentralLogics\Helpers::format_currency($addon['price']) }}</td>
                                @if ($productWiseTax)
                                    <td>
                                        <span class="d-block font-size-sm text-body">
                                            @forelse ($addon?->taxVats?->pluck('tax.name', 'tax.tax_rate')->toArray() as $rate => $item)
                                                <span> {{ $item }} : <span class="font-bold">
                                                        ({{ $rate }}%)
                                                    </span> </span>
                                                <br>
                                            @empty
                                                <span class="text-muted"> {{ translate('N/A') }} </span>
                                            @endforelse
                                        </span>
                                    </td>
                                @endif
                                <td>
                                    <span title="{{ \App\CentralLogics\Helpers::time_date_format($addon['created_at']) }}">
                                        {{ \App\CentralLogics\Helpers::date_format($addon['created_at']) }}
                                    </span>
                                </td>
                                <td>
                                    <label class="toggle-switch toggle-switch-sm" for="stausCheckbox{{ $addon->id }}">
                                        <input type="checkbox"
                                            data-url="{{ route('admin.addon.status', [$addon['id'], $addon->status ? 0 : 1]) }}"
                                            class="toggle-switch-input redirect-url"
                                            id="stausCheckbox{{ $addon->id }}" {{ $addon->status ? 'checked' : '' }}>
                                        <span class="toggle-switch-label mx-auto">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </td>
                                <td>
                                    <div class="btn--container justify-content-center">
                                        <a class="btn btn-sm text-end action-btn action-btn--edit offcanvas-trigger get_data data-info-show" data-target="#offcanvas__customBtn3" data-id="{{ $addon['id'] }}"  data-url="{{route('admin.addon.edit',[$addon['id']])}}" href="javascript:"
                                            title="{{ translate('Edit addon') }}"><i class="tio-edit"></i></a>
                                        <a class="btn action-btn action-btn--delete form-alert"
                                            data-id="addon-{{ $addon['id'] }}"
                                            data-message="{{ translate('Want to delete this addon?') }}"
                                            href="javascript:" title="{{ translate('messages.Delete addon') }}"><i
                                                class="tio-delete-outlined"></i></a>
                                        <form action="{{ route('admin.addon.delete', [$addon['id']]) }}" method="post"
                                            id="addon-{{ $addon['id'] }}">
                                            @csrf @method('delete')
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if (count($addons) !== 0)
            <hr>
        @endif
        <div class="page-area">
            {!! $addons->links() !!}
        </div>
        @if (count($addons) === 0)
            <div class="empty--data">
                <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                <h5>
                    {{ translate('No data found') }}
                </h5>
            </div>
        @endif
    </div>
    </div>





    <div id="offcanvas__customBtn3" class="custom-offcanvas d-flex flex-column justify-content-between">
        <div id="data-view" class="h-100">
        </div>
    </div>
    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>

@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin') }}/js/view-pages/addon-index.js"></script>
    <script>
        "use strict";
function getStoreSelect2Config(showAll) {
    return {
        ajax: {
            url: '{{ route('admin.store.get-stores') }}',
            dataType: 'json',
            delay: 250,
            data: function (params) {
                const data = {
                    q: params.term,
                    module_type: 'food',
                    module_id: {{ Config::get('module.current_module_id') }},
                    page: params.page || 1
                };

                if (showAll) {
                    data.all = true;
                }

                return data;
            },
            processResults: function (data) {
                return {
                    results: data
                };
            },
            cache: true
        },
        placeholder: 'Select a store',
        allowClear: true
    };
}

        $('#store').select2(getStoreSelect2Config(true));
        $('#store_id').select2(getStoreSelect2Config(false));

            $(document).on('click', '.data-info-show', function() {
            let id = $(this).data('id');
            let url = $(this).data('url');
            fetch_data(id, url)
        })

        function fetch_data(id, url) {
            $.ajax({
                url: url,
                type: "get",
                beforeSend: function() {
                    $('#data-view').html('<div class="d-flex justify-content-center py-5"><span class="spinner-border text--primary" role="status"></span></div>');
                },
                success: function(data) {
                    $('#data-view').html(data.view);
                    initSelect2Dropdowns();
                    $('#store_id1').select2(getStoreSelect2Config(false));
                },
                error: function () {
                    $('#data-view').empty();
                    $('.custom-offcanvas').removeClass('open');
                    $('#offcanvasOverlay').removeClass('show');
                    $('body').removeClass('modal-open');
                    $('#content-disable').removeClass('disabled');
                }
            })
        }


        function initSelect2Dropdowns() {
            $('.js-select2-custom1').select2({
                placeholder: 'Select tax rate',
                allowClear: true
            });
             $('.offcanvas-close, #offcanvasOverlay').on('click', function () {
        $('.custom-offcanvas').removeClass('open');
        $('#offcanvasOverlay').removeClass('show');
            });
        }
    </script>
@endpush
