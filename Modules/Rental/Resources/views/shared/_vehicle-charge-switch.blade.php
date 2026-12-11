{{--
    A boxed "Status" switch for one other-charge flag on the vehicle pricing step (the panel's
    toggle-switch form-control). Posts 0 when off.

    @param string      $name
    @param bool        $on
    @param string|null $target  selector shown / hidden with the switch
--}}
<label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control bg-white mb-0" for="{{ $name }}">
    <span class="pr-1 d-flex align-items-center switch--label">
        <span class="line--limit-1">{{ translate('messages.Status') }}</span>
    </span>
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" class="toggle-switch-input {{ ! empty($target) ? 'rental-charge-toggle' : '' }}" value="1" name="{{ $name }}" id="{{ $name }}"
           @if (! empty($target)) data-target="{{ $target }}" @endif {{ $on ? 'checked' : '' }}>
    <span class="toggle-switch-label text">
        <span class="toggle-switch-indicator"></span>
    </span>
</label>
