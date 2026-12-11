{{--
    A provider's driver-driven / self-driven switches, shown on the admin provider settings tab and
    the vendor provider setup. A provider can only narrow what the platform allows, and unlike the
    platform it may turn both off — it is then simply not bookable.

    @param string $action        form action
    @param array  $rentalOptions RentalProviderSettingsService::forStore()
--}}
<div class="card mt-3" id="rental_options_section">
    <div class="card-header">
        <h5 class="card-title">
            <span class="card-header-icon"><i class="tio-car"></i></span>
            <span class="p-md-1">{{ translate('messages.Rental options') }}</span>
        </h5>
    </div>
    <div class="card-body">
        <form action="{{ $action }}" method="post">
            @csrf
            @foreach(['driver', 'self'] as $flow)
                @php($option = $rentalOptions[$flow])
                <div class="{{ $loop->first ? '' : 'mt-4 pt-4 border-top' }}">
                    @include('rental::shared._flow-settings-fields', [
                        'flow' => $flow,
                        'namePrefix' => $flow,
                        'status' => $option['status'],
                        'types' => $option['types'],
                        'allTypes' => $option['all_types'],
                        'allowedTypes' => $option['platform_types'],
                        'flowAllowed' => (bool) $option['platform_status'],
                    ])
                    @if($flow === 'self' && ! $option['bookable'])
                        <p class="fz--12px text-muted mt-3 mb-0">
                            <i class="tio-info"></i>
                            {{ translate('messages.Customers can not book self driven right now: it is switched off in the rental settings, or no digital payment method is active.') }}
                        </p>
                    @endif
                </div>
            @endforeach
            <div class="btn--container justify-content-end mt-4">
                <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary"><i class="tio-save"></i> {{ translate('Save changes') }}</button>
            </div>
        </form>
    </div>
</div>
