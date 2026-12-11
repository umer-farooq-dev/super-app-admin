@extends('layouts.admin.app')

@section('title', translate('Parcel settings'))

@section('parcel_settings')
    active
@endsection

@push('css_or_js')
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/package.svg') }}" alt="">
                </span>
                <span>
                    {{ translate('Parcel settings') }}
                </span>
            </h1>
        </div>

        <div class="row g-3">
            <div class="col-12">
                <div class="tps-card">
                    <form action="{{ route('admin.parcel.update.settings') }}" method="post"
                        class="custom-validation">
                        @csrf
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-money"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Commission') }}</h2>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            <div class="row g-3">
                                <div class="col-md-6 col-lg-4">
                                    <div class="tps-field">
                                        <div class="error-wrapper">
                                            <label class="tps-field__label" for="parcel_commission_dm">
                                                {{ translate('Deliveryman commission') }} (%)
                                                <span class="tps-req">*</span>
                                            </label>
                                            <input type="number" min="0" max="100" step=".01"
                                                id="parcel_commission_dm" class="form-control"
                                                name="parcel_commission_dm" placeholder="{{ translate('Ex') }}: 10"
                                                value="{{ old('parcel_commission_dm', $parcelCommissionDm) }}" required>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="tps-card__foot">
                            <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i>
                                {{ translate('Reset') }}</button>
                            <button type="{{ getEnvMode() != 'demo' ? 'submit' : 'button' }}"
                                class="btn btn--primary call-demo"><i class="tio-save"></i>
                                {{ translate('Save') }}</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card">
                    <form action="{{ route('admin.parcel.instruction') }}" method="post"
                        class="custom-validation">
                        @csrf
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-info-outined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Add a delivery instruction') }}</h2>
                            </div>
                        </div>
                        <div class="tps-card__body">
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
                            @endif

                            <div class="row g-3">
                                <div class="col-lg-8 lang_form default-form" id="default-form">
                                    <div class="tps-field">
                                        <div class="error-wrapper">
                                            <label class="tps-field__label" for="default_instruction">
                                                {{ translate('Instruction') }} ({{ translate('Default') }})
                                                <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                                    data-original-title="{{ translate('Required.') }}">*</span>
                                            </label>
                                            <input type="text" id="default_instruction" class="form-control"
                                                maxlength="191" name="instruction[]"
                                                value="{{ old('instruction.0') }}"
                                                placeholder="{{ translate('Ex') }}: Parcel contains documents" required>
                                        </div>
                                    </div>
                                    <input type="hidden" name="lang[]" value="default">
                                </div>

                                @if ($language)
                                    @foreach ($language as $key => $lang)
                                        <div class="col-lg-8 d-none lang_form" id="{{ $lang }}-form">
                                            <div class="tps-field">
                                                <label class="tps-field__label" for="{{ $lang }}_instruction">
                                                    {{ translate('Instruction') }} ({{ strtoupper($lang) }})
                                                    <span class="tps-opt">{{ translate('Optional') }}</span>
                                                </label>
                                                <input type="text" id="{{ $lang }}_instruction" class="form-control"
                                                    maxlength="191" name="instruction[]"
                                                    value="{{ old('instruction.' . ($key + 1)) }}"
                                                    placeholder="{{ translate('Ex') }}: Parcel contains documents">
                                            </div>
                                            <input type="hidden" name="lang[]" value="{{ $lang }}">
                                        </div>
                                    @endforeach
                                @endif
                            </div>
                        </div>
                        <div class="tps-card__foot">
                            <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i>
                                {{ translate('Reset') }}</button>
                            <button type="submit" class="btn btn--primary"><i class="tio-add-circle"></i>
                                {{ translate('Add now') }}</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-12">
                <div class="card">
                    <div class="card-header py-2 border-0">
                        <div class="search--button-wrapper">
                            @include('partials._table-head', [
                                'title' => translate('Delivery instruction list'),
                                'count' => $instructions->total(),
                                'count_id' => 'itemCount',
                            ])
                            <form class="search-form w-340-lg">
                                <div class="input-group input--group">
                                    <input type="search" name="search" value="{{ request('search') }}"
                                        class="form-control h--40px" placeholder="{{ translate('Search instructions') }}"
                                        aria-label="{{ translate('Search instructions') }}">
                                    @if (request('module_id'))
                                        <input type="hidden" name="module_id" value="{{ request('module_id') }}">
                                    @endif
                                    <button type="submit" class="btn btn--primary h--40px"><i class="tio-search"></i></button>
                                </div>
                            </form>
                            @if (request('search'))
                                <a class="btn btn--primary ml-2"
                                    href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i
                                        class="tio-refresh"></i> {{ translate('Reset') }}</a>
                            @endif
                        </div>
                    </div>
                    <div class="table-responsive datatable-custom">
                        <table
                            class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                            <thead class="thead-light">
                                <tr>
                                    <th class="border-0">{{ translate('Instruction') }}</th>
                                    <th class="border-0">{{ translate('Translations') }}</th>
                                    <th class="border-0">{{ translate('Created') }}</th>
                                    <th class="border-0 text-center">{{ translate('Status') }}</th>
                                    <th class="border-0 text-center">{{ translate('Action') }}</th>
                                </tr>
                            </thead>

                            <tbody id="table-div">
                                @foreach ($instructions as $instruction)
                                    @php($locales = array_keys(array_diff_key($instructionValues[$instruction->id] ?? [], ['default' => ''])))
                                    <tr>
                                        <td>
                                            <span class="d-block fs-14 text-title max-w-250 line--limit-2"
                                                title="{{ $instruction->instruction }}">
                                                {{ Str::limit($instruction->instruction, 60, '...') }}
                                            </span>
                                            <span class="text-muted font-size-sm">#{{ $instruction->id }}</span>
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
                                        <td>
                                            <span class="table-when">
                                                <span
                                                    class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($instruction->created_at) }}</span>
                                                <span class="table-when__ago"
                                                    title="{{ \App\CentralLogics\Helpers::time_date_format($instruction->created_at) }}">
                                                    {{ $instruction->created_at?->diffForHumans() }}
                                                </span>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <label class="toggle-switch toggle-switch-sm"
                                                for="stocksCheckbox{{ $instruction->id }}">
                                                <input type="checkbox"
                                                    data-url="{{ route('admin.parcel.instruction_status', [$instruction->id, $instruction->status ? 0 : 1]) }}"
                                                    class="toggle-switch-input redirect-url"
                                                    id="stocksCheckbox{{ $instruction->id }}"
                                                    {{ $instruction->status ? 'checked' : '' }}>
                                                <span class="toggle-switch-label mx-auto">
                                                    <span class="toggle-switch-indicator"></span>
                                                </span>
                                            </label>
                                        </td>
                                        <td>
                                            <div class="btn--container justify-content-center">
                                                <a class="btn action-btn action-btn--edit" href="javascript:"
                                                    title="{{ translate('Edit instruction') }}" data-toggle="modal"
                                                    data-target="#add_update_instruction_{{ $instruction->id }}">
                                                    <i class="tio-edit"></i>
                                                </a>
                                                <a class="btn action-btn action-btn--delete form-alert"
                                                    href="javascript:" data-id="instruction-{{ $instruction->id }}"
                                                    data-message="{{ translate('Want to delete this instruction?') }}"
                                                    title="{{ translate('Delete instruction') }}">
                                                    <i class="tio-delete-outlined"></i>
                                                </a>
                                                <form
                                                    action="{{ route('admin.parcel.instruction_delete', [$instruction->id]) }}"
                                                    method="post" id="instruction-{{ $instruction->id }}">
                                                    @csrf @method('delete')
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($instructions) !== 0)
                        <hr>
                    @endif
                    <div class="page-area">
                        {!! $instructions->links() !!}
                    </div>
                    @if (count($instructions) === 0)
                        <div class="empty--data">
                            <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="public">
                            <h5>{{ translate('No data found') }}</h5>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @foreach ($instructions as $instruction)
            @php($values = $instructionValues[$instruction->id] ?? [])
            <div class="modal fade" id="add_update_instruction_{{ $instruction->id }}" tabindex="-1" role="dialog"
                aria-labelledby="instruction_modal_label_{{ $instruction->id }}" aria-hidden="true">
                <div class="modal-dialog" role="document">
                    <div class="modal-content">
                        <form action="{{ route('admin.parcel.instruction_edit') }}" method="post"
                            class="custom-validation">
                            @csrf
                            @method('put')
                            <input type="hidden" name="instruction_id" value="{{ $instruction->id }}">

                            <div class="modal-header modal-header--pro">
                                <span class="modal-header__icon" aria-hidden="true"><i
                                        class="tio-info-outined"></i></span>
                                <h5 class="modal-title" id="instruction_modal_label_{{ $instruction->id }}">
                                    {{ translate('Update instruction') }}
                                </h5>
                                <button type="button" class="close modal-header__close" data-dismiss="modal"
                                    aria-label="{{ translate('Close') }}"><span class="tio-clear"
                                        aria-hidden="true"></span></button>
                            </div>

                            <div class="modal-body">
                                <ul class="nav nav-tabs mb-3 border-0">
                                    <li class="nav-item">
                                        <a class="nav-link lang_link active" href="#"
                                            id="default-link_{{ $instruction->id }}">{{ translate('Default') }}</a>
                                    </li>
                                    @if ($language)
                                        @foreach ($language as $lang)
                                            <li class="nav-item">
                                                <a class="nav-link lang_link" href="#"
                                                    id="{{ $lang }}-link_{{ $instruction->id }}">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                            </li>
                                        @endforeach
                                    @endif
                                </ul>

                                <div class="tps-field lang_form default-form"
                                    id="default-form_{{ $instruction->id }}">
                                    <div class="error-wrapper">
                                        <label class="tps-field__label"
                                            for="instruction_default_{{ $instruction->id }}">
                                            {{ translate('Instruction') }} ({{ translate('Default') }})
                                            <span class="tps-req">*</span>
                                        </label>
                                        <input class="form-control" id="instruction_default_{{ $instruction->id }}"
                                            name="instruction[]" maxlength="191" type="text"
                                            value="{{ $values['default'] ?? '' }}" required>
                                    </div>
                                    <input type="hidden" name="lang1[]" value="default">
                                </div>

                                @if ($language)
                                    @foreach ($language as $lang)
                                        <div class="tps-field d-none lang_form"
                                            id="{{ $lang }}-form_{{ $instruction->id }}">
                                            <label class="tps-field__label"
                                                for="instruction_{{ $lang }}_{{ $instruction->id }}">
                                                {{ translate('Instruction') }} ({{ strtoupper($lang) }})
                                                <span class="tps-opt">{{ translate('Optional') }}</span>
                                            </label>
                                            <input class="form-control"
                                                id="instruction_{{ $lang }}_{{ $instruction->id }}"
                                                name="instruction[]" maxlength="191" type="text"
                                                value="{{ $values[$lang] ?? '' }}">
                                            <input type="hidden" name="lang1[]" value="{{ $lang }}">
                                        </div>
                                    @endforeach
                                @endif
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn--reset" data-dismiss="modal"><i
                                        class="tio-clear"></i> {{ translate('Close') }}</button>
                                <button type="submit" class="btn btn--primary"><i class="tio-save"></i>
                                    {{ translate('Save changes') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
