@use('App\Support\Promotion\BundleSettings')

<div class="col-12">
    <div class="tps-card" id="product_bundle_section">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-layers-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Product bundle') }}</h2>
                <p class="tps-card__subtitle">{{ translate('Enable product bundles and choose the modules where bundled products will be available.') }}</p>
            </div>
            <div class="tps-card__aside">
                <div class="tps-field form-group mb-0">
                    <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control">
                        <span class="pr-1 d-flex align-items-center switch--label">
                            <span class="line--limit-1">{{ translate('messages.Status') }}</span>
                        </span>
                        <input type="checkbox" class="status toggle-switch-input" name="product_bundle_status" value="1" {{ $bundleStatus ? 'checked' : '' }} id="product_bundle_status">
                        <span class="toggle-switch-label text">
                            <span class="toggle-switch-indicator"></span>
                        </span>
                    </label>
                </div>
            </div>
        </div>
        <div class="tps-card__body" id="product_bundle_options">
            <div class="tps-field form-group mb-0">
                <label class="tps-field__label">
                    {{ translate('Bundle available modules') }}
                    <span class="tps-req">*</span>
                    <span data-toggle="tooltip" data-placement="right"
                        data-original-title="{{ translate('messages.Select the modules where stores may build product bundles') }}"><i class="tio-info text-muted"></i></span>
                </label>
                <div class="rounded border py-2 min-h-45px bg-white px-3">
                    <div class="row g-lg-3 g-1">
                        @foreach ($bundleModuleTypes as $key => $value)
                            <div class="col-lg-3 col-sm-6">
                                <div class="custom-control custom-checkbox pt-1">
                                    <input class="custom-control-input" type="checkbox" {{ isset($bundleSelectedModules[$value]) && $bundleSelectedModules[$value] == 1 ? 'checked' : '' }} id="productBundleModule{{ $key }}" value="1" name="product_bundle_modules[{{ $value }}]">
                                    <label class="custom-control-label" for="productBundleModule{{ $key }}">{{ BundleSettings::moduleTypeLabel($value) }}</label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
