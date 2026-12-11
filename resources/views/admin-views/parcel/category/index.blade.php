@extends('layouts.admin.app')

@section('title', translate('Parcel category'))

@push('css_or_js')
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/package.svg') }}" alt="">
                </span>
                <span>
                    {{ translate('Parcel category') }}
                    <span class="badge badge-soft-dark ml-2" id="itemCount">{{ $parcel_categories->total() }}</span>
                </span>
            </h1>
        </div>

        <div class="row g-3">
            <div class="col-12 tps">
                <div class="tps-card">
                    <form action="{{ route('admin.parcel.category.store') }}" method="post"
                        enctype="multipart/form-data" class="custom-validation" id="parcel-category-add-form">
                        @csrf
                        <input type="hidden" name="position" value="0">

                        <div class="tps-card__body">
                            <div class="row g-3">
                                <div class="col-lg-8">
                                    <div class="tps-group">
                                        <p class="tps-group__label">{{ translate('Category name') }}</p>

                                        @if ($language)
                                            <ul class="nav nav-tabs mb-3 border-0">
                                                <li class="nav-item">
                                                    <a class="nav-link lang_link active" href="#"
                                                        id="default-link">{{ translate('Default') }}</a>
                                                </li>
                                                @foreach ($language as $lang)
                                                    <li class="nav-item">
                                                        <a class="nav-link lang_link" href="#"
                                                            id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                                    </li>
                                                @endforeach
                                            </ul>

                                            <div class="lang_form" id="default-form">
                                                <div class="tps-field">
                                                    <div class="error-wrapper">
                                                        <label class="tps-field__label" for="default_name">
                                                            {{ translate('Name') }} ({{ translate('Default') }})
                                                            <span class="tps-req" data-toggle="tooltip"
                                                                data-placement="right"
                                                                data-original-title="{{ translate('Required.') }}">*</span>
                                                        </label>
                                                        <input type="text" name="name[]" id="default_name"
                                                            value="{{ old('name.0') }}" class="form-control"
                                                            placeholder="{{ translate('Ex') }}: Documents" maxlength="191"
                                                            required>
                                                    </div>
                                                </div>
                                                <div class="tps-field">
                                                    <label class="tps-field__label" for="default_description">
                                                        {{ translate('Short description') }}
                                                        ({{ translate('Default') }})
                                                    </label>
                                                    <textarea name="description[]" id="default_description" class="form-control ckeditor">{{ old('description.0') }}</textarea>
                                                </div>
                                            </div>
                                            <input type="hidden" name="lang[]" value="default">

                                            @foreach ($language as $key => $lang)
                                                <div class="d-none lang_form" id="{{ $lang }}-form">
                                                    <div class="tps-field">
                                                        <label class="tps-field__label" for="{{ $lang }}_name">
                                                            {{ translate('Name') }} ({{ strtoupper($lang) }})
                                                            <span class="tps-opt">{{ translate('Optional') }}</span>
                                                        </label>
                                                        <input type="text" name="name[]" id="{{ $lang }}_name"
                                                            value="{{ old('name.' . ($key + 1)) }}" class="form-control"
                                                            placeholder="{{ translate('Ex') }}: Documents" maxlength="191">
                                                    </div>
                                                    <div class="tps-field">
                                                        <label class="tps-field__label"
                                                            for="{{ $lang }}_description">
                                                            {{ translate('Short description') }}
                                                            ({{ strtoupper($lang) }})
                                                        </label>
                                                        <textarea name="description[]" id="{{ $lang }}_description" class="form-control ckeditor">{{ old('description.' . ($key + 1)) }}</textarea>
                                                    </div>
                                                </div>
                                                <input type="hidden" name="lang[]" value="{{ $lang }}">
                                            @endforeach
                                        @else
                                            <div id="default-form">
                                                <div class="tps-field">
                                                    <div class="error-wrapper">
                                                        <label class="tps-field__label" for="default_name">
                                                            {{ translate('Name') }}
                                                            <span class="tps-req">*</span>
                                                        </label>
                                                        <input type="text" name="name[]" id="default_name"
                                                            value="{{ old('name.0') }}" class="form-control"
                                                            placeholder="{{ translate('Ex') }}: Documents" maxlength="191"
                                                            required>
                                                    </div>
                                                </div>
                                                <div class="tps-field">
                                                    <label class="tps-field__label" for="default_description">
                                                        {{ translate('Short description') }}
                                                    </label>
                                                    <textarea name="description[]" id="default_description" class="form-control ckeditor">{{ old('description.0') }}</textarea>
                                                </div>
                                            </div>
                                            <input type="hidden" name="lang[]" value="default">
                                        @endif
                                    </div>

                                    <div class="tps-group">
                                        <p class="tps-group__label">{{ translate('Pricing') }}</p>
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="tps-field">
                                                    <label class="tps-field__label" for="charge">
                                                        {{ translate('Additional charge') }}
                                                        ({{ \App\CentralLogics\Helpers::currency_symbol() }})
                                                    </label>
                                                    <input type="number" step=".01" min="0" id="charge"
                                                        class="form-control" name="charge"
                                                        placeholder="{{ translate('Ex') }}: 50"
                                                        value="{{ old('charge', 0) }}">
                                                </div>
                                            </div>
                                            @if ($categoryWiseTax)
                                                <div class="col-md-6">
                                                    <div class="tps-field">
                                                        <div class="error-wrapper">
                                                            <label class="tps-field__label" for="tax__rate">
                                                                {{ translate('Select tax rate') }}
                                                                <span class="tps-req">*</span>
                                                            </label>
                                                            <select name="tax_ids[]" id="tax__rate"
                                                                class="form-control js-select2-custom js-select2-counting"
                                                                multiple="multiple" required
                                                                data-placeholder="{{ translate('Type & select tax rate') }}">
                                                                @foreach ($taxVats as $taxVat)
                                                                    <option value="{{ $taxVat->id }}">
                                                                        {{ $taxVat->name }} ({{ $taxVat->tax_rate }}%)
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-4">
                                    <div class="tps-group h-100">
                                        <p class="tps-group__label">{{ translate('Artwork') }}</p>
                                        <div class="error-wrapper bg-light rounded p-20 text-center">
                                            <div class="mb-3">
                                                <h6 class="mb-1">
                                                    {{ translate('Parcel category image') }}
                                                    <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Required.') }}">*</span>
                                                </h6>
                                            </div>
                                            @include('admin-views.partials._image-uploader', [
                                                'id' => 'parcel-category-image-input',
                                                'name' => 'image',
                                                'ratio' => '1:1',
                                                'isRequired' => true,
                                                'existingImage' => '',
                                                'imageExtension' => IMAGE_EXTENSION,
                                                'imageFormat' => IMAGE_FORMAT,
                                                'maxSize' => MAX_FILE_SIZE,
                                                'textPosition' => 'bottom',
                                            ])
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="tps-card__foot">
                            <button type="reset" id="reset_btn" class="btn btn--reset"><i class="tio-refresh"></i>
                                {{ translate('Reset') }}</button>
                            <button type="submit" class="btn btn--primary"><i class="tio-add-circle"></i>
                                {{ translate('Add') }}</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-12">
                <div class="card">
                    @php($tab_query = request()->only('module_id'))
                    <ul class="nav nav-tabs flex-wrap tabs-inner border-0 nav--tabs px-3 pt-3">
                        <li class="nav-item">
                            <a class="nav-link {{ $status === 'all' ? 'active' : '' }}"
                                href="{{ route('admin.parcel.category.index', $tab_query + ['status' => 'all']) }}">{{ translate('All') }}</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $status === 'active' ? 'active' : '' }}"
                                href="{{ route('admin.parcel.category.index', $tab_query + ['status' => 'active']) }}">{{ translate('Active') }}</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $status === 'inactive' ? 'active' : '' }}"
                                href="{{ route('admin.parcel.category.index', $tab_query + ['status' => 'inactive']) }}">{{ translate('Inactive') }}</a>
                        </li>
                    </ul>
                    <div class="card-header py-2 border-0">
                        <div class="search--button-wrapper">
                            <form class="search-form w-340-lg mr-auto">
                                <div class="input-group input--group">
                                    <input type="search" name="search" value="{{ request('search') }}"
                                        class="form-control h--40px"
                                        placeholder="{{ translate('Search parcel categories') }}"
                                        aria-label="{{ translate('Search parcel categories') }}">
                                    <input type="hidden" name="status" value="{{ $status }}">
                                    @if (request('module_id'))
                                        <input type="hidden" name="module_id" value="{{ request('module_id') }}">
                                    @endif
                                    <button type="submit" class="btn btn--primary h--40px"><i class="tio-search"></i></button>
                                </div>
                            </form>
                            @if (request('search'))
                                <a class="btn btn--primary ml-2"
                                    href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i
                                        class="tio-refresh"></i>
                                    {{ translate('Reset') }}</a>
                            @endif
                        </div>
                    </div>
                    <div class="table-responsive datatable-custom">
                        <table
                            class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--wrap-head table--sticky-actions">
                            <thead class="thead-light">
                                <tr>
                                    <th class="border-0">{{ translate('Category') }}</th>
                                    <th class="border-0">{{ translate('Translations') }}</th>
                                    @if (!$module_id)
                                        <th class="border-0">{{ translate('Module') }}</th>
                                    @endif
                                    <th class="border-0 col--numeric">{{ translate('Orders') }}</th>
                                    <th class="border-0 col--numeric">{{ translate('Additional charge') }}</th>
                                    @if ($categoryWiseTax)
                                        <th class="border-0">{{ translate('VAT/tax') }}</th>
                                    @endif
                                    <th class="border-0">{{ translate('Created') }}</th>
                                    <th class="border-0 text-center">{{ translate('Status') }}</th>
                                    <th class="border-0 text-center">{{ translate('Action') }}</th>
                                </tr>
                            </thead>

                            <tbody id="table-div">
                                @foreach ($parcel_categories as $category)
                                    @php($locales = $translatedLocales[$category->id] ?? [])
                                    @php($summary = Str::limit(trim(html_entity_decode(strip_tags($category->description ?? ''))), 60, '...'))
                                    <tr>
                                        <td>
                                            <div class="media-area d-flex gap-2 align-items-center">
                                                <div class="w-40px min-w-40px h-40px rounded overflow-hidden border">
                                                    <img src="{{ $category->image_full_url }}" alt=""
                                                        class="w-100 h-100 object-cover onerror-image"
                                                        data-onerror-image="{{ asset('public/assets/admin/img/400x400/img2.jpg') }}">
                                                </div>
                                                <div>
                                                    <a class="fs-14 line--limit-2 text-title max-w-250 min-w-160 font-weight-medium"
                                                        href="{{ route('admin.parcel.category.edit', [$category->id]) }}"
                                                        title="{{ $category->name }}">
                                                        {{ Str::limit($category->name, 25, '...') }}
                                                    </a>
                                                    <p class="m-0 text-muted font-size-sm">
                                                        #{{ $category->id }}
                                                        @if ($summary)
                                                            <span class="mx-1">&middot;</span>{{ $summary }}
                                                        @endif
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            @if (count($locales))
                                                <span class="cell-chips">
                                                    @foreach ($locales as $locale)
                                                        <span class="cell-chip"
                                                            title="{{ \App\CentralLogics\Helpers::get_language_name($locale) }}">{{ strtoupper($locale) }}</span>
                                                    @endforeach
                                                </span>
                                            @else
                                                <span class="text-muted font-size-sm">{{ translate('Default only') }}</span>
                                            @endif
                                        </td>
                                        @if (!$module_id)
                                            <td>
                                                <span class="cell-chip">{{ $category->module?->module_name }}</span>
                                            </td>
                                        @endif
                                        <td class="col--numeric">
                                            <span
                                                class="badge badge-soft-{{ $category->orders_count ? 'success' : 'secondary' }}">
                                                {{ $category->orders_count }}
                                            </span>
                                        </td>
                                        <td class="col--numeric">
                                            {{ \App\CentralLogics\Helpers::format_currency($category->charge) }}
                                        </td>
                                        @if ($categoryWiseTax)
                                            <td>
                                                @forelse ($category?->taxVats?->pluck('tax.name', 'tax.tax_rate')->toArray() as $rate => $tax)
                                                    <span class="cell-chip">{{ $tax }} ({{ $rate }}%)</span>
                                                @empty
                                                    <span class="text-muted font-size-sm">{{ translate('N/A') }}</span>
                                                @endforelse
                                            </td>
                                        @endif
                                        <td>
                                            <span class="table-when">
                                                <span
                                                    class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($category->created_at) }}</span>
                                                <span class="table-when__ago"
                                                    title="{{ \App\CentralLogics\Helpers::time_date_format($category->created_at) }}">
                                                    {{ $category->created_at?->diffForHumans() }}
                                                </span>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <label class="toggle-switch toggle-switch-sm"
                                                for="stocksCheckbox{{ $category->id }}">
                                                <input type="checkbox"
                                                    data-url="{{ route('admin.parcel.category.status', [$category->id, $category->status ? 0 : 1]) }}"
                                                    class="toggle-switch-input redirect-url"
                                                    id="stocksCheckbox{{ $category->id }}"
                                                    {{ $category->status ? 'checked' : '' }}>
                                                <span class="toggle-switch-label mx-auto">
                                                    <span class="toggle-switch-indicator"></span>
                                                </span>
                                            </label>
                                        </td>
                                        <td>
                                            <div class="btn--container justify-content-center">
                                                <a class="btn action-btn action-btn--edit"
                                                    href="{{ route('admin.parcel.category.edit', [$category->id]) }}"
                                                    title="{{ translate('Edit category') }}"><i class="tio-edit"></i>
                                                </a>
                                                <a class="btn action-btn action-btn--delete form-alert"
                                                    href="javascript:" data-id="category-{{ $category->id }}"
                                                    data-message="{{ translate('Want to delete this category?') }}"
                                                    title="{{ translate('Delete category') }}"><i
                                                        class="tio-delete-outlined"></i>
                                                </a>
                                                <form
                                                    action="{{ route('admin.parcel.category.destroy', [$category->id]) }}"
                                                    method="post" id="category-{{ $category->id }}">
                                                    @csrf @method('delete')
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($parcel_categories) !== 0)
                        <hr>
                    @endif
                    <div class="page-area">
                        {!! $parcel_categories->links() !!}
                    </div>
                    @if (count($parcel_categories) === 0)
                        <div class="empty--data">
                            <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                            <h5>{{ translate('No data found') }}</h5>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script_2')
    <script>
        "use strict";

        $('#reset_btn').on('click', function() {
            $('#tax__rate').val(null).trigger('change');
        });
    </script>
@endpush
