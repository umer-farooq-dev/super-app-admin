@extends('layouts.admin.app')
@section('title', translate('messages.Social Media'))
@push('css_or_js')
    <link href="{{ asset('public/assets/admin/css/croppie.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush
@section('content')
    @php($platforms = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'twitter' => 'Twitter', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest'])
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/social.svg') }}" alt="">
                </span>
                <span>{{ translate('Social Media') }}</span>
            </h1>
        </div>

        <form class="tps-card mb-3" action="javascript:" id="social-media-form">
            @csrf
            <input type="hidden" id="id">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-share"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Add social media') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Pick a network and paste the link to your profile.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="tps-field form-group mb-0">
                            <label for="name" class="tps-field__label">{{ translate('Platform') }} <span class="tps-req">*</span></label>
                            <select class="custom-select" name="name" id="name">
                                <option value="">{{ translate('Select') }}</option>
                                @foreach ($platforms as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="tps-field form-group mb-0">
                            <label for="link" class="tps-field__label">{{ translate('messages.Social Media Link') }} <span class="tps-req">*</span></label>
                            <input type="url" name="link" class="form-control" id="link"
                                placeholder="{{ translate('messages.Ex') }}: https://facebook.com/yourpage" required>
                        </div>
                    </div>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="button" id="add" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('messages.Save') }}</button>
                <button type="button" id="update" class="initial-hidden btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Update') }}</button>
            </div>
        </form>

        <div class="card">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    @include('partials._table-head', [
                        'title'    => translate('Social media list'),
                        'count'    => null,
                    ])
                </div>
            </div>
            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table">
                    <thead class="thead-light">
                        <tr>
                            <th class="border-0">{{ translate('Platform') }}</th>
                            <th class="border-0">{{ translate('messages.Social Media Link') }}</th>
                            <th class="border-0">{{ translate('messages.Status') }}</th>
                            <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>
                    <tbody id="social-media-rows"></tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
@push('script_2')
    <script>
        "use strict";
        const socialPlatforms = @json($platforms);
        const socialText = {
            required: @json(translate('messages.Social media required')),
            exists: @json(translate('messages.Social media exist')),
            inserted: @json(translate('messages.Social media inserted')),
            updated: @json(translate('messages.Social media updated')),
            statusUpdated: @json(translate('messages.Status updated')),
            empty: @json(translate('No data found')),
            edit: @json(translate('Edit')),
        };

        function escapeHtml(value) {
            return $('<div>').text(value == null ? '' : String(value)).html();
        }

        function setEditMode(editing) {
            $('#update').toggle(editing);
            $('#add').toggle(!editing);
            if (!editing) {
                $('#id').val('');
            }
        }

        function fetch_social_media() {
            $.ajax({
                url: "{{ route('admin.business-settings.social-media.fetch') }}",
                method: 'GET',
                success: function (data) {
                    if (!data.length) {
                        $('#social-media-rows').html('<tr><td colspan="4" class="text-center text-muted py-4">' + escapeHtml(socialText.empty) + '</td></tr>');
                        return;
                    }
                    let html = '';
                    data.forEach(function (row) {
                        const label = socialPlatforms[row.name] || row.name;
                        html += '<tr>'
                            + '<td class="text-title">' + escapeHtml(label) + '</td>'
                            + '<td><a href="' + escapeHtml(row.link) + '" target="_blank" rel="noopener noreferrer" class="text-body text-break">' + escapeHtml(row.link) + '</a></td>'
                            + '<td><label class="toggle-switch toggle-switch-sm mb-0">'
                            + '<input type="checkbox" class="toggle-switch-input status" data-id="' + row.id + '" ' + (row.status === 1 ? 'checked' : '') + '>'
                            + '<span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>'
                            + '</label></td>'
                            + '<td><div class="btn--container justify-content-center"><a href="javascript:" class="btn action-btn action-btn--edit edit" data-id="' + row.id + '" title="' + escapeHtml(socialText.edit) + '"><i class="tio-edit"></i></a></div></td>'
                            + '</tr>';
                    });
                    $('#social-media-rows').html(html);
                }
            });
        }

        $.ajaxSetup({
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
        });

        fetch_social_media();

        $('#add').on('click', function () {
            const name = $('#name').val();
            const link = $('#link').val();
            if (!name || !link) {
                toastr.error(socialText.required);
                return false;
            }
            $.ajax({
                url: "{{ route('admin.business-settings.social-media.store') }}",
                method: 'POST',
                data: { name: name, link: link },
                success: function (response) {
                    if (response.error === 1) {
                        toastr.error(socialText.exists);
                    } else {
                        toastr.success(socialText.inserted);
                        $('#social-media-form')[0].reset();
                    }
                    fetch_social_media();
                }
            });
        });

        $(document).on('click', '.edit', function () {
            const id = $(this).data('id');
            $.ajax({
                url: "{{ url('admin/business-settings/pages/social-media') }}/" + id,
                method: 'GET',
                success: function (data) {
                    $(window).scrollTop(0);
                    $('#id').val(data.id);
                    $('#name').val(data.name);
                    $('#link').val(data.link);
                    setEditMode(true);
                }
            });
        });

        $('#update').on('click', function () {
            const id = $('#id').val();
            const name = $('#name').val();
            const link = $('#link').val();
            if (!name || !link) {
                toastr.error(socialText.required);
                return false;
            }
            const $button = $(this).prop('disabled', true);
            $.ajax({
                url: "{{ url('admin/business-settings/pages/social-media') }}/" + id,
                method: 'PUT',
                data: { id: id, name: name, link: link },
                success: function () {
                    toastr.success(socialText.updated);
                    $('#social-media-form')[0].reset();
                    fetch_social_media();
                },
                complete: function () {
                    $button.prop('disabled', false);
                }
            });
        });

        $('#social-media-form').on('reset', function () {
            setEditMode(false);
        });

        $(document).on('change', '.status', function () {
            $.ajax({
                url: "{{ route('admin.business-settings.social-media.status-update') }}",
                method: 'get',
                data: { id: $(this).data('id'), status: $(this).prop('checked') ? 1 : 0 },
                success: function () {
                    toastr.success(socialText.statusUpdated);
                }
            });
        });
    </script>
@endpush
