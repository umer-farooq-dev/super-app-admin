@extends('layouts.vendor.app')

@section('title',translate('messages.Store wallet'))

@push('css_or_js')
    <style>
        .wm-modal .modal-header { align-items: flex-start; }
        .wm-modal__sub { margin: .15rem 0 0; font-size: .8rem; color: #7a879b; }
        .wm-fields { margin-top: 1.25rem; }
        .wm-fields__label { display: block; margin-bottom: .55rem; font-size: .68rem; font-weight: 600; letter-spacing: .07em; text-transform: uppercase; color: #7a879b; }
        .wm-note { display: flex; gap: .6rem; align-items: flex-start; padding: .85rem 1rem; border: 1px dashed #dfe4ec; border-radius: var(--field-radius, 8px); background: #f7f9fb; color: #7a879b; font-size: .82rem; line-height: 1.5; }
        .wm-note i { flex-shrink: 0; font-size: 1rem; }
        .wm-note--error { border-style: solid; border-color: #f3d0d0; background: #fdf5f5; color: #b64b4b; }
        .wm-loading { display: flex; gap: .6rem; align-items: center; justify-content: center; padding: 1.5rem; color: #7a879b; font-size: .82rem; }
        .wm-loading__spinner { width: 18px; height: 18px; border: 2px solid #dfe4ec; border-top-color: var(--primary-clr, #107980); border-radius: 50%; animation: wm-spin .7s linear infinite; }
        @keyframes wm-spin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .wm-loading__spinner { animation-duration: 2s; } }
    </style>
@endpush

@section('content')
    <div class="content container-fluid">
        @include('partials._page-head', [
            'title' => translate('messages.Disbursement method setup'),
            'icon' => asset('public/assets/admin/img/outline/wallet.svg'),
            'count' => $vendor_withdrawal_methods->total(),
            'count_id' => 'methodCount',
        ])

        <div class="card" id="vendor-wallet-method-list" data-ajax-region data-ajax-url="{{ url()->full() }}"
             data-ajax-links=".page-link" data-ajax-forms=".search-form">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    <form class="search-form mr-auto">
                        <div class="input-group input--group">
                            <input type="search" name="search" class="form-control"
                                   placeholder="{{ translate('Search by name') }}"
                                   value="{{ request()?->search ?? null }}"
                                   aria-label="{{ translate('Search by name') }}">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    <a class="btn btn--primary" href="javascript:" data-toggle="modal" data-target="#balance-modal">
                        <i class="tio-add-circle"></i> {{ translate('messages.Add new method') }}
                    </a>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive datatable-custom">
                    <table class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                        <thead class="thead-light">
                        <tr>
                            <th class="border-0">{{ translate('Disbursement method') }}</th>
                            <th class="border-0">{{ translate('Account details') }}</th>
                            <th class="border-0">{{ translate('messages.Added') }}</th>
                            <th class="border-0 text-center">{{ translate('Default') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                        </thead>
                        <tbody id="set-rows">
                        @foreach($vendor_withdrawal_methods as $method)
                            <tr>
                                <td>
                                    <span class="d-block text--title text-break max-w-200px">{{ $method->method_name }}</span>
                                    <span class="d-block font-light">ID:{{ $method->id }}</span>
                                </td>
                                <td>
                                    @if(count($display[$method->id]['lines']) > 0)
                                        <span class="table-lines">
                                            @foreach($display[$method->id]['lines'] as $line)
                                                <span class="table-lines__line">{{ $line['label'] }}: <span class="table-lines__value">{{ $line['value'] }}</span></span>
                                            @endforeach
                                        </span>
                                    @else
                                        <span class="text-muted">&mdash;</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="table-when">
                                        <span class="table-when__day">{{ $display[$method->id]['created_date'] }}</span>
                                        <span class="table-when__ago" title="{{ $display[$method->id]['created_at_full'] }}">{{ $display[$method->id]['created_ago'] }}</span>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <label class="toggle-switch toggle-switch-sm d-inline-flex" for="defaultMethod{{ $method->id }}"
                                           title="{{ translate('messages.Make default method') }}">
                                        <input type="checkbox" id="defaultMethod{{ $method->id }}"
                                               class="toggle-switch-input" data-status-toggle
                                               data-url="{{ route('vendor.wallet-method.default', [$method->id, $method->is_default ? 0 : 1]) }}"
                                               data-confirm-on="{{ translate('Mark this method as default') }}"
                                               data-confirm-off="{{ translate('Remove this method as default') }}"
                                               data-ajax-refresh="[data-ajax-region]"
                                               aria-label="{{ translate('messages.Make default method') }}"
                                               {{ $method->is_default ? 'checked' : '' }}>
                                        <span class="toggle-switch-label">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </td>
                                <td class="text-center">
                                    <div class="btn--container justify-content-center">
                                        <a class="btn action-btn action-btn--delete form-alert" href="javascript:"
                                           data-id="method-{{ $method->id }}"
                                           data-message="{{ translate('Want to delete this method information?') }}"
                                           title="{{ translate('messages.Delete method') }}"><i class="tio-delete-outlined"></i></a>
                                    </div>
                                    <form action="{{ route('vendor.wallet-method.delete', [$method->id]) }}" method="post" id="method-{{ $method->id }}">
                                        @csrf @method('delete')
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    @if(count($vendor_withdrawal_methods) === 0)
                        <div class="empty--data">
                            <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                            <h5>{{ translate('No data found') }}</h5>
                        </div>
                    @endif
                </div>

                @if(count($vendor_withdrawal_methods) !== 0)
                    <hr>
                @endif
                <div class="page-area">
                    {!! $vendor_withdrawal_methods->withQueryString()->links() !!}
                </div>
            </div>
        </div>

        <div class="modal fade wm-modal" id="balance-modal" tabindex="-1" role="dialog"
             aria-labelledby="balanceModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header modal-header--pro">
                        <span class="modal-header__icon" aria-hidden="true"><i class="tio-wallet-outlined"></i></span>
                        <div>
                            <h5 class="modal-title" id="balanceModalLabel">{{ translate('messages.Add method') }}</h5>
                            <p class="wm-modal__sub">{{ translate('Pick how you want to be paid, then fill in the account details.') }}</p>
                        </div>
                        <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="{{ translate('messages.Close') }}">
                            <span class="tio-clear" aria-hidden="true"></span>
                        </button>
                    </div>
                    <form action="{{ route('vendor.wallet-method.store') }}" method="post"
                          id="add-method-form"
                          data-ajax-form
                          data-ajax-refresh="[data-ajax-region], #methodCount"
                          data-ajax-close="#balance-modal"
                          data-ajax-reset
                          data-ajax-busy-text="{{ translate('Saving') }}">
                        @csrf
                        <div class="modal-body">
                            <div class="form-group mb-0">
                                <label class="form-label" for="withdraw_method">
                                    {{ translate('Disbursement method') }}
                                    <span class="text-danger">*</span>
                                </label>
                                <select class="form-control" id="withdraw_method" name="withdraw_method" required>
                                    <option value="" selected disabled>{{ translate('Select disburse method') }}</option>
                                    @foreach($withdrawal_methods as $item)
                                        <option value="{{ $item['id'] }}">{{ $item['method_name'] }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="wm-fields" id="method-fields">
                                <div class="wm-note">
                                    <i class="tio-info-outined"></i>
                                    <span>{{ $wmLang['hint'] }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer pt-0 border-0">
                            <button type="button" class="btn btn--reset" data-dismiss="modal"><i class="tio-clear-circle-outlined"></i> {{ translate('messages.Cancel') }}</button>
                            <button type="submit" id="submit_button" disabled class="btn btn--primary"><i class="tio-checkmark-circle-outlined"></i> {{ translate('messages.Submit') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

@endsection
@push('script_2')
    <script>
        "use strict";

        const wmFieldsUrl = "{{ route('vendor.wallet.method-list') }}";
        const wmLang = @json($wmLang);

        const wmInputTypes = { string: 'text', phone: 'tel' };

        function wmLabel(name) {
            return name.replace(/[_-]+/g, ' ').replace(/\S+/g, function (word) {
                return word.charAt(0).toUpperCase() + word.slice(1);
            });
        }

        function wmNote(text, isError) {
            $('#method-fields').html(
                '<div class="wm-note' + (isError ? ' wm-note--error' : '') + '">'
                + '<i class="' + (isError ? 'tio-error-outlined' : 'tio-info-outined') + '"></i>'
                + '<span></span></div>'
            ).find('.wm-note span').text(text);
        }

        function wmLoading() {
            $('#method-fields').html(
                '<div class="wm-loading"><span class="wm-loading__spinner"></span><span></span></div>'
            ).find('.wm-loading span').last().text(wmLang.loading);
        }

        function wmFields(fields) {
            const $box = $('#method-fields').empty();

            $box.append($('<span class="wm-fields__label"></span>').text(wmLang.details));

            fields.forEach(function (field) {
                const required = Number(field.is_required) === 1;
                const inputId = 'wm-field-' + field.input_name;
                const $label = $('<label class="form-label"></label>')
                    .attr('for', inputId)
                    .text(wmLabel(field.input_name));

                if (required) {
                    $label.append(' ', $('<span class="text-danger">*</span>'));
                } else {
                    $label.append(' ', $('<span class="form-label-secondary"></span>').text('(' + wmLang.optional + ')'));
                }

                const $input = $('<input class="form-control">')
                    .attr({
                        type: wmInputTypes[field.input_type] || field.input_type,
                        id: inputId,
                        name: field.input_name,
                        placeholder: field.placeholder || ''
                    })
                    .prop('required', required);

                $box.append($('<div class="form-group"></div>').append($label, $input));
            });
        }

        $('#withdraw_method').on('change', function () {
            const methodId = this.value;

            $('#submit_button').prop('disabled', true);
            wmLoading();

            $.ajax({
                url: wmFieldsUrl,
                data: { method_id: methodId },
                type: 'get',
                success: function (response) {
                    const fields = (response.content && response.content.method_fields) || [];
                    wmFields(fields);
                    $('#submit_button').prop('disabled', false);
                },
                error: function () {
                    wmNote(wmLang.failed, true);
                }
            });
        });

        $('#balance-modal').on('hidden.bs.modal', function () {
            $('#add-method-form')[0].reset();
            wmNote(wmLang.hint, false);
            $('#submit_button').prop('disabled', true);
        });
    </script>
@endpush
