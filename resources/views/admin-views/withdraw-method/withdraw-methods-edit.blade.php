@extends('layouts.admin.app')

@section('title',  translate('Update withdraw method'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    @php($method_fields = $withdrawal_method['method_fields'] ?: [])
    @php($field_types = ['string' => translate('messages.Text'), 'number' => translate('messages.Number'), 'date' => translate('messages.Date'), 'email' => translate('messages.email'), 'phone' => translate('Phone')])
    <div class="content container-fluid tps">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/wallet.svg') }}" alt="">
                    </span>
                    <span>{{ translate('Update withdraw method') }}</span>
                </h1>
            </div>
            <a href="{{ route('admin.transactions.withdraw-method.list') }}" class="btn btn--reset">
                <i class="tio-arrow-backward"></i> {{ translate('messages.Back') }}
            </a>
        </div>

        <form action="{{ route('admin.transactions.withdraw-method.update') }}" method="POST" class="row g-3" id="withdraw-method-form">
            @csrf
            @method('PUT')
            <input type="hidden" value="{{ $withdrawal_method['id'] }}" name="id">

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-wallet-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Method info') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The name payees pick this method by.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-6">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="method_name">{{ translate('Method name') }} <span class="tps-req">*</span></label>
                                    <input type="text" class="form-control" name="method_name" id="method_name"
                                           placeholder="{{ translate('messages.Ex') }}: Bank transfer"
                                           value="{{ $withdrawal_method['method_name'] }}" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="custom-control custom-checkbox mb-md-2">
                                    <input type="checkbox" class="custom-control-input" value="1" name="is_default" id="flexCheckDefaultMethod" {{ $withdrawal_method['is_default'] == 1 ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="flexCheckDefaultMethod">{{ translate('Mark this method as default') }}</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-format-points"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Input fields') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('What a payee fills in when they choose this method. Up to fifteen fields.') }}</p>
                        </div>
                        <div class="tps-card__aside">
                            <button type="button" class="btn btn--primary" id="add-more-field">
                                <i class="tio-add-circle"></i> {{ translate('Add new field') }}
                            </button>
                        </div>
                    </div>
                    <div class="tps-card__body" id="field-rows">
                        @forelse ($method_fields as $index => $field)
                            @include('admin-views.withdraw-method.partials._field_row', ['index' => $index, 'field' => $field, 'field_types' => $field_types])
                        @empty
                            @include('admin-views.withdraw-method.partials._field_row', ['index' => 0, 'field' => null, 'field_types' => $field_types])
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="col-12 tps-actions--sticky">
                <div class="tps-card">
                    <div class="tps-card__foot">
                        <button type="reset" id="reset_btn" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        <button type="submit" class="btn btn--primary min-w-120px demo_check"><i class="tio-save"></i> {{ translate('Update') }}</button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <template id="field-row-template">
        @include('admin-views.withdraw-method.partials._field_row', ['index' => '__INDEX__', 'field' => null, 'field_types' => $field_types])
    </template>
@endsection

@push('script_2')
    <script>
        "use strict";
        $(function () {
            const MAX_FIELDS = 15;
            const $rows = $('#field-rows');
            const savedRows = $rows.html();
            const firstFreeIndex = {{ max(count($method_fields), 1) }};
            let nextIndex = firstFreeIndex;

            $('#add-more-field').on('click', function () {
                if ($rows.children('.wm-field-row').length >= MAX_FIELDS) {
                    Swal.fire({
                        title: '{{ translate('messages.Reached maximum') }}',
                        confirmButtonText: '{{ translate('OK') }}',
                    });
                    return;
                }

                const html = $('#field-row-template').html().replace(/__INDEX__/g, nextIndex++);
                const $row = $(html).appendTo($rows);
                $('html, body').stop().animate({scrollTop: $row.offset().top - 120}, 300);
                $row.find('select').trigger('focus');
            });

            $rows.on('click', '.remove-field', function () {
                if ($rows.children('.wm-field-row').length <= 1) {
                    toastr.warning('{{ translate('Keep at least one field.') }}');
                    return;
                }
                $(this).closest('.wm-field-row').stop().slideUp(200, function () {
                    $(this).remove();
                });
            });

            $('#reset_btn').on('click', function () {
                setTimeout(function () {
                    $rows.html(savedRows);
                    nextIndex = firstFreeIndex;
                });
            });
        });
    </script>
@endpush
