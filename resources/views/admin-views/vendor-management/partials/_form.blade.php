{{--
    The vendor account form (Add New Vendor / Edit Vendor). A vendor is the person who owns
    stores; no store is created here. $vendor is set when editing.
--}}
@php($editing = isset($vendor))
<div class="card mb-20">
    <div class="card-header">
        <div>
            <h3 class="mb-1">{{ translate('Basic information') }}</h3>
            <p class="mb-0 fs-12">{{ translate('Here you setup your basic information.') }}</p>
        </div>
    </div>
    <div class="card-body p-xxl-20 p-3">
        <div class="row g-3">
            <div class="col-lg-7">
                <div class="form-group error-wrapper">
                    <label class="input-label" for="name">{{ translate('Owner full name') }} <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="name" class="form-control" maxlength="191" required
                           placeholder="{{ translate('Type owner full name') }}"
                           value="{{ old('name', $editing ? trim($vendor->f_name.' '.$vendor->l_name) : '') }}">
                </div>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <div class="form-group error-wrapper mb-0">
                            <label class="input-label" for="phone">{{ translate('Business phone') }} <span class="text-danger">*</span></label>
                            <input type="tel" id="phone" name="phone" class="form-control" required
                                   placeholder="{{ translate('Enter your number') }}"
                                   value="{{ old('phone', $vendor->phone ?? '') }}">
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group error-wrapper mb-0">
                            <label class="input-label" for="choice_zones">{{ translate('Operation zone') }} <span class="text-danger">*</span></label>
                            <select name="zone_id" id="choice_zones" required class="form-control js-select2-custom"
                                    data-placeholder="{{ translate('Select from dropdown') }}">
                                <option value="" disabled {{ old('zone_id', $vendor->zone_id ?? null) ? '' : 'selected' }}>{{ translate('Select from dropdown') }}</option>
                                @foreach($zones as $zone)
                                    <option value="{{ $zone->id }}" {{ (string) old('zone_id', $vendor->zone_id ?? '') === (string) $zone->id ? 'selected' : '' }}>{{ $zone->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-group error-wrapper mt-3 mb-0">
                    <label class="input-label" for="address">{{ translate('Operation address') }} <span class="text-danger">*</span></label>
                    <textarea id="address" name="address" class="form-control" rows="2" maxlength="1000" required
                              placeholder="{{ translate('messages.Ex') }} : House#38, Road#04, Demo City">{{ old('address', $vendor->address ?? '') }}</textarea>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="map-for-vndor map_custom-controls position-relative">
                    <input id="pac-input" class="controls rounded initial-8" title="{{ translate('Search your location') }}"
                           type="text" placeholder="{{ translate('Search here') }}"/>
                    <div id="map"></div>
                    <div class="d-flex bg-white align-items-center gap-1 laglng-controller">
                        <div id="latlng" class="d-flex align-items-center">
                            <span class="text-gray1">{{ translate('Lat') }}:</span>
                            <input type="text" id="latitude" name="latitude" class="border-0 p-0 m-0 text-center outline-0" readonly
                                   placeholder="{{ translate('messages.Ex') }}: -94.22213" value="{{ old('latitude', $vendor->latitude ?? '') }}">
                            <span class="text-gray1">|</span>
                            <span class="text-gray1">{{ translate('Log') }}:</span>
                            <input type="text" id="longitude" name="longitude" class="border-0 p-0 m-0 text-center outline-0" readonly
                                   placeholder="{{ translate('messages.Ex') }}: 103.344322" value="{{ old('longitude', $vendor->longitude ?? '') }}">
                        </div>
                    </div>
                    <div id="outOfZone" class="map-alert bg-dark d-flex align-items-center rounded-8 py-2 px-2 fs-12 text-white mb-2">
                        <img src="{{ asset('public/assets/admin/img/icons/warning-cus.png') }}" alt="">
                        {{ translate('Please place the marker inside the available zones.') }}
                    </div>
                </div>
            </div>
            <div class="col-12">
                <div class="admin-alert admin-alert--tip">
                    <img class="admin-alert__bulb" src="{{ asset('public/assets/admin/img/svg/bulb.svg') }}" alt="" aria-hidden="true">
                    <span>{{ translate('For the address setup you can simply drag the map to pick for the perfect') }}
                        <strong>{{ translate('Lat(Latitude)') }}</strong> &amp;
                        <strong>{{ translate('Log(Longitude)') }}</strong>
                        {{ translate('value') }}.</span>
                </div>
            </div>
        </div>
    </div>
</div>

@unless($editing)
    {{-- Same hierarchy and alignment as the product additional-images section. --}}
    <div class="card mb-20 vendor-profile-image-card">
        <div class="card-body p-xxl-20 p-3">
            <div class="mb-20">
                <h3 class="text-dark mb-1">
                    {{ translate('Profile image') }} <span class="text-danger">*</span>
                </h3>
                <p class="fs-12 mb-0">
                    {{ IMAGE_FORMAT }} image, max {{ MAX_FILE_SIZE }} MB ({{ translate('Ratio') }} 1:1)
                </p>
            </div>
            <div class="__bg-F8F9FC-card p-3">
                <div class="form-group error-wrapper m-0">
                    <div class="upload-file_custom ratio-1 h-100px m-0">
                        <input type="file" name="image" id="vendor_image"
                               class="upload-file__input single_file_input"
                               accept="{{ IMAGE_EXTENSION }}" required data-max-size="{{ MAX_FILE_SIZE }}">
                        <label for="vendor_image" class="upload-file__wrapper w-100 h-100 m-0 ratio-1">
                            <div class="upload-file-textbox text-center">
                                <img width="27" class="svg"
                                     src="{{ asset('public/assets/admin/img/document-upload.svg') }}" alt="">
                                <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                    <span class="theme-clr">{{ translate('Add image') }}</span>
                                </h6>
                            </div>
                            <img class="upload-file-img" loading="lazy" src="" data-default-src=""
                                 alt="{{ translate('Profile image') }}" style="display: none;">
                        </label>
                        <div class="overlay">
                            <div class="d-flex gap-1 justify-content-center align-items-center h-100">
                                <button type="button" class="btn btn-outline-info icon-btn view_btn"
                                        aria-label="{{ translate('View') }}">
                                    <i class="tio-invisible"></i>
                                </button>
                                <button type="button" class="btn btn-outline-info icon-btn edit_btn"
                                        aria-label="{{ translate('Edit') }}">
                                    <i class="tio-camera-enhance"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    @error('image')
                        <div class="form-validation-error text-danger small mt-2" data-for="image">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>
    </div>
@endunless

<div class="card mb-20">
    <div class="card-header">
        <div>
            <h3 class="mb-1">{{ translate('Login credential') }}</h3>
            <p class="mb-0 fs-12">{{ translate('By this vendor will get vendor panel & app log in credentials') }}</p>
        </div>
    </div>
    <div class="card-body p-xxl-20 p-3">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="form-group error-wrapper mb-0">
                    <label class="input-label" for="email">{{ translate('messages.email') }} <span class="text-danger">*</span></label>
                    <input type="email" name="email" id="email" class="form-control" required
                           placeholder="{{ translate('messages.Ex') }}: ex@example.com" value="{{ old('email', $vendor->email ?? '') }}">
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group error-wrapper mb-0">
                    <label class="input-label" for="passwordWithRules">{{ translate('messages.password') }} @unless($editing)<span class="text-danger">*</span>@endunless</label>
                    {{-- `passwordWithRules` is the id form-validation.js looks for: it then shows the
                         live rule list (8+, lowercase, uppercase, number, symbol) as the admin types,
                         which is what StrongPassword actually enforces. The eye toggle is the panel's
                         HSTogglePassword pattern, initialised for every .js-toggle-password in
                         view-pages/common.js. The field name is unchanged. --}}
                    <div class="input-group input-group-merge">
                        <input type="password" name="password" id="passwordWithRules" class="js-toggle-password form-control" autocomplete="new-password"
                               placeholder="{{ $editing ? translate('Leave blank to keep the current password') : translate('Type your Password') }}"
                               data-hs-toggle-password-options='{
                                   "target": [".js-toggle-password-target-1"],
                                   "defaultClass": "tio-hidden-outlined",
                                   "showClass": "tio-visible-outlined",
                                   "classChangeTarget": ".js-toggle-passowrd-show-icon-1"
                               }'
                               @unless($editing) required @endunless>
                        <div class="js-toggle-password-target-1 input-group-append">
                            <a class="input-group-text" href="javascript:;" aria-label="{{ translate('Show value') }}">
                                <i class="js-toggle-passowrd-show-icon-1 tio-visible-outlined"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group error-wrapper mb-0">
                    <label class="input-label" for="confirm_password">{{ translate('Confirm password') }} @unless($editing)<span class="text-danger">*</span>@endunless</label>
                    <div class="input-group input-group-merge">
                        <input type="password" name="confirm_password" id="confirm_password" class="js-toggle-password form-control" autocomplete="new-password"
                               placeholder="{{ translate('Confirm password') }}"
                               data-hs-toggle-password-options='{
                                   "target": [".js-toggle-password-target-2"],
                                   "defaultClass": "tio-hidden-outlined",
                                   "showClass": "tio-visible-outlined",
                                   "classChangeTarget": ".js-toggle-passowrd-show-icon-2"
                               }'
                               @unless($editing) required @endunless>
                        <div class="js-toggle-password-target-2 input-group-append">
                            <a class="input-group-text" href="javascript:;" aria-label="{{ translate('Show value') }}">
                                <i class="js-toggle-passowrd-show-icon-2 tio-visible-outlined"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@if ($errors->any())
    @push('script_2')
        <script>
            @foreach ($errors->all() as $error)
                toastr.error(@json($error));
            @endforeach
        </script>
    @endpush
@endif
