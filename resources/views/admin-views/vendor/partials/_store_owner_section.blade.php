{{--
    Who owns the store and how customers reach it. A store belongs to an existing vendor
    (multi-store plan, decision #9): the vendor's own sign-in lives on the vendor's page, so this
    form no longer creates an owner account. Email and phone here are the store's business contact.

    $fixedVendor — set when opened from a vendor's page: the vendor is shown, not chosen, and the
                   module is picked here (store_module_id; a field named module_id would switch
                   the whole panel's module). Otherwise the store goes into the panel's module.
    $storeModules — the modules a store can be added to from a vendor's page.
--}}
<div class="shadow-sm p-xxl-20 p-sm-3 p-0 mb-20">
    <div class="mb-20">
        <h4 class="mb-1">{{ translate('Vendor & business contact') }}</h4>
    </div>
    <div class="bg-light2 rounded p-xxl-20 p-3">
        <div class="row g-3">
            <div class="col-md-4 col-sm-6">
                <div class="form-group mb-0 error-wrapper">
                    <label class="input-label" for="vendor_id">{{ translate('Vendor name') }}
                        <span class="form-label-secondary text-danger" data-toggle="tooltip" data-placement="right"
                              data-original-title="{{ translate('messages.Required.') }}"> *</span>
                    </label>
                    @if(isset($fixedVendor))
                        <input type="text" class="form-control" value="{{ $fixedVendor->f_name }} {{ $fixedVendor->l_name }}" readonly>
                        <input type="hidden" name="vendor_id" value="{{ $fixedVendor->id }}">
                    @else
                        <select name="vendor_id" id="vendor_id" class="form-control js-vendor-select" required
                                data-placeholder="{{ translate('Select vendor') }}"
                                data-url="{{ route('admin.users.vendor.dropdown') }}">
                        </select>
                        <span class="d-block fs-12 text-muted mt-1">
                            {{ translate('Not listed?') }}
                            <a href="{{ route('admin.users.vendor.add-new') }}" target="_blank">{{ translate('Add a new vendor') }}</a>
                        </span>
                    @endif
                </div>
            </div>
            @if(isset($fixedVendor))
                <div class="col-md-4 col-sm-6">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="store_module_id">{{ translate('Business type') }}
                            <span class="form-label-secondary text-danger" data-toggle="tooltip" data-placement="right"
                                  data-original-title="{{ translate('messages.Required.') }}"> *</span>
                        </label>
                        <select name="store_module_id" id="store_module_id" class="form-control js-select2-custom" required>
                            <option value="" selected disabled>{{ translate('Select from dropdown') }}</option>
                            @foreach($storeModules as $storeModule)
                                <option value="{{ $storeModule->id }}">{{ $storeModule->module_name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif
            <div class="col-md-4 col-sm-6">
                <div class="form-group mb-0 error-wrapper">
                    <label class="input-label" for="email">{{ translate('Business email') }}
                        <span class="form-label-secondary text-danger" data-toggle="tooltip" data-placement="right"
                              data-original-title="{{ translate('messages.Required.') }}"> *</span>
                    </label>
                    <input type="email" name="email" id="email" class="form-control"
                           placeholder="{{ translate('messages.Ex') }}: ex@example.com" value="{{ old('email') }}" required>
                </div>
            </div>
            <div class="col-md-4 col-sm-6">
                <div class="form-group mb-0 error-wrapper">
                    <label class="input-label" for="phone">{{ translate('Business phone') }}
                        <span class="form-label-secondary text-danger" data-toggle="tooltip" data-placement="right"
                              data-original-title="{{ translate('messages.Required.') }}"> *</span>
                    </label>
                    <input type="tel" id="phone" name="phone" class="form-control"
                           placeholder="{{ translate('messages.Ex') }}: 017********" required>
                </div>
            </div>
        </div>
    </div>
</div>
