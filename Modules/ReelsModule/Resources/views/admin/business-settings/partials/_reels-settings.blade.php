@php
    $vendor_can_upload_reels = \App\CentralLogics\Helpers::get_business_settings('vendor_can_upload_reels', false) ?? 0;
    $reels_max_upload_size_mb = \App\CentralLogics\Helpers::get_business_settings('reels_max_upload_size_mb', false) ?? '';
    $reels_max_duration = \App\CentralLogics\Helpers::get_business_settings('reels_max_duration', false) ?? '';
    $reels_max_duration_unit = \App\CentralLogics\Helpers::get_business_settings('reels_max_duration_unit', false) ?? 'min';
    $reels_upload_limit = \App\CentralLogics\Helpers::get_business_settings('reels_upload_limit', false) ?? '';
    $reels_upload_limit_type = \App\CentralLogics\Helpers::get_business_settings('reels_upload_limit_type', false) ?? 'week';
    $reels_upload_limit_unlimited = \App\CentralLogics\Helpers::get_business_settings('reels_upload_limit_unlimited', false) ?? 1;
@endphp

<div class="tps-card" id="vendor_can_upload_reels_section">
    <div class="tps-card__head align-items-center">
        <span class="tps-card__brand"><i class="tio-video-camera-outlined"></i></span>
        <div class="tps-card__titles">
            <h2 class="tps-card__title">{{ translate('Store Can Upload Reels') }}</h2>
            <p class="tps-card__subtitle">{{ translate('When this feature is enabled, stores can create and upload reels on the platform.') }}</p>
        </div>
        <div class="tps-card__aside">
            <div class="tps-field form-group mb-0">
                <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control">
                    <span class="pr-1 d-flex align-items-center switch--label">
                        <span class="line--limit-1">
                            {{ translate('Status') }}
                        </span>
                    </span>
                    <input type="checkbox" data-id="vendor_can_upload_reels"
                        data-type="toggle"
                        data-image-on="{{ asset('/public/assets/admin/img/modal/store-reg-on.png') }}"
                        data-image-off="{{ asset('/public/assets/admin/img/modal/store-reg-off.png') }}"
                        data-title-on="<strong>{{ translate('Want to enable store reels upload?') }}</strong>"
                        data-title-off="<strong>{{ translate('Want to disable store reels upload?') }}</strong>"
                        data-text-on="<p>{{ translate('If enabled, stores can create and upload reels on the platform.') }}</p>"
                        data-text-off="<p>{{ translate('If disabled, stores will no longer be able to upload reels on the platform.') }}</p>"
                        class="status toggle-switch-input dynamic-checkbox-toggle"
                        value="1"
                        name="vendor_can_upload_reels" id="vendor_can_upload_reels"
                        {{ $vendor_can_upload_reels == 1 ? 'checked' : '' }}>
                    <span class="toggle-switch-label text">
                        <span class="toggle-switch-indicator"></span>
                    </span>
                </label>
            </div>
        </div>
    </div>
    <div class="tps-card__body">
        <div class="bg-opacity-warning-10 px-3 py-2 rounded fz-11 gap-2 align-items-center d-flex">
            <img src="{{asset('public/assets/admin/img/info-idea.svg')}}" alt="">
            <span>
                {{translate('The upload size limit depends entirely on the server\'s file upload configuration settings. Based on those settings, you should configure the Max Upload Size accordingly.')}}
            </span>
        </div>
        {{-- Three fields of one height under labels of one height: the Unlimited box sits in the
             quantity label's row, and a value with its unit is one bordered control. --}}
        <div class="mt-3 reels-fields {{ $vendor_can_upload_reels == 1 ? '' : 'd-none' }}" id="reels_settings_box">
            <div class="row g-3">
                <div class="col-lg-4 col-sm-6">
                    <div class="tps-field">
                        <label class="tps-field__label" for="reels_max_upload_size_mb">
                            {{ translate('Max Upload Size (Mb)') }} <span class="tps-req">*</span>
                            <span class="form-label-secondary" data-toggle="tooltip" data-placement="right"
                                data-original-title="{{ translate('Max upload size for reels (MB)') }}"><i class="tio-info text-muted"></i></span>
                        </label>
                        <input type="number" name="reels_max_upload_size_mb" id="reels_max_upload_size_mb" class="form-control"
                            placeholder="{{ translate('Ex') . ': 50' }}" value="{{ $reels_max_upload_size_mb }}" min="1"
                            {{ $vendor_can_upload_reels == 1 ? 'required' : '' }}>
                    </div>
                </div>
                <div class="col-lg-4 col-sm-6">
                    <div class="tps-field">
                        <label class="tps-field__label" for="reels_max_duration">
                            {{ translate('Max Duration (Min)') }} <span class="tps-req">*</span>
                            <span class="form-label-secondary" data-toggle="tooltip" data-placement="right"
                                data-original-title="{{ translate('Max duration for reels (minutes)') }}"><i class="tio-info text-muted"></i></span>
                        </label>
                        <div class="reels-unit">
                            <input type="number" name="reels_max_duration" class="form-control" id="reels_max_duration"
                                value="{{ $reels_max_duration }}" min="1" placeholder="30"
                                {{ $vendor_can_upload_reels == 1 ? 'required' : '' }}>
                            <select name="reels_max_duration_unit" id="reels_max_duration_unit" class="custom-select">
                                <option value="min" {{ $reels_max_duration_unit === 'min' ? 'selected' : '' }}>{{ translate('minutes') }}</option>
                                <option value="hour" {{ $reels_max_duration_unit === 'hour' ? 'selected' : '' }}>{{ translate('Hour') }}</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 col-sm-12">
                    <div class="tps-field">
                        <div class="tps-field__label justify-content-between">
                            <label class="d-flex align-items-center gap-1 m-0" for="reels_upload_limit">
                                {{ translate('Reels Upload Quantity') }} <span class="tps-req">*</span>
                                <span class="form-label-secondary" data-toggle="tooltip" data-placement="right"
                                    data-original-title="{{ translate('Max number of reels that can be uploaded') }}"><i class="tio-info text-muted"></i></span>
                            </label>
                            <label class="reels-unlimited m-0" for="reels_upload_limit_unlimited">
                                <input type="checkbox" id="reels_upload_limit_unlimited" value="1"
                                    name="reels_upload_limit_unlimited" {{ $reels_upload_limit_unlimited == 1 ? 'checked' : '' }}>
                                <span>{{ translate('Unlimited') }}</span>
                            </label>
                        </div>
                        <div class="reels-unit quantity-div" id="reels_quantity_div">
                            <input type="number" name="reels_upload_limit" class="form-control" id="reels_upload_limit"
                                value="{{ $reels_upload_limit }}" min="1" placeholder="30"
                                {{ $vendor_can_upload_reels == 1 && $reels_upload_limit_unlimited != 1 ? 'required' : '' }}>
                            <select name="reels_upload_limit_type" id="reels_upload_limit_type" class="custom-select">
                                <option value="week" {{ $reels_upload_limit_type === 'week' ? 'selected' : '' }}>{{ translate('Weekly') }}</option>
                                <option value="month" {{ $reels_upload_limit_type === 'month' ? 'selected' : '' }}>{{ translate('monthly') }}</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .reels-fields .tps-field__label { min-height: 22px; }
    .reels-fields .tps-field > .form-control { height: 44px; }
    .reels-fields .reels-unit {
        display: flex;
        height: 44px;
        border: 1px solid var(--tps-border-strong);
        border-radius: var(--tps-radius);
        overflow: hidden;
        background: var(--tps-surface);
    }
    .reels-fields .reels-unit .form-control,
    .reels-fields .reels-unit .custom-select {
        height: 100%;
        min-height: 0;
        border: 0;
        border-radius: 0;
        box-shadow: none;
    }
    .reels-fields .reels-unit .custom-select {
        flex: 0 0 110px;
        border-inline-start: 1px solid var(--tps-border);
        background-color: var(--tps-surface-muted);
        font-size: 0.8125rem;
    }
    .reels-fields .reels-unit.disabled { opacity: 0.6; }
    .reels-fields .reels-unlimited {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-weight: 400;
        cursor: pointer;
    }
    .reels-fields .reels-unlimited input { width: 15px; height: 15px; margin: 0; accent-color: var(--tps-accent); }
</style>

@push('script_2')
    <script>
        $(function () {
            function toggleReelsSettings() {
                let isEnabled = $('#vendor_can_upload_reels').is(':checked');

                $('#reels_settings_box').toggleClass('d-none', !isEnabled);
                $('#reels_max_upload_size_mb, #reels_max_duration').prop('required', isEnabled);

                if (!isEnabled) {
                    $('#reels_max_upload_size_mb, #reels_max_duration').prop('required', false);
                    $('#reels_upload_limit').prop('required', false);
                }

                toggleReelsUnlimited();
            }

            function toggleReelsUnlimited() {
                let isEnabled = $('#vendor_can_upload_reels').is(':checked');
                let isUnlimited = $('#reels_upload_limit_unlimited').is(':checked');

                $('#reels_quantity_div').toggleClass('disabled', isUnlimited || !isEnabled);
                $('#reels_upload_limit, #reels_upload_limit_type').prop('disabled', isUnlimited || !isEnabled);
                $('#reels_upload_limit').prop('required', isEnabled && !isUnlimited);
            }

            toggleReelsSettings();
            $(document).on('change', '#vendor_can_upload_reels', function () {
                toggleReelsSettings();
            });

            $(document).on('change', '#reels_upload_limit_unlimited', function () {
                toggleReelsUnlimited();
            });
        });
    </script>
@endpush
