{{--
    The vehicle form's three steps, drawn with the delivery-rule form's stepper (rule-stepper,
    delivery-rule.css) rather than a new component. On edit every step is reachable, so the
    markers double as tabs.

    @param bool $editing
--}}
@php
    $vehicleWizardSteps = [
        translate('messages.Vehicle information'),
        translate('messages.Price & charge setup'),
        translate('messages.SEO setup'),
    ];
@endphp
<div class="col-12">
    <div id="vehicle-stepper" class="rule-stepper mb-0" data-editing="{{ ($editing ?? false) ? 1 : 0 }}">
        @foreach ($vehicleWizardSteps as $index => $stepLabel)
            @if ($index > 0)
                <span class="rule-stepper__line" data-line="{{ $index + 1 }}"></span>
            @endif
            <span class="rule-stepper__step {{ $index === 0 ? 'is-current' : '' }} {{ ($editing ?? false) ? 'cursor-pointer' : '' }}" data-step-marker="{{ $index + 1 }}">
                <span class="rule-stepper__badge">
                    <i class="tio-done"></i>
                    <span class="rule-stepper__number">{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}</span>
                </span>
                <span class="rule-stepper__label">{{ $stepLabel }}</span>
            </span>
        @endforeach
    </div>
</div>
