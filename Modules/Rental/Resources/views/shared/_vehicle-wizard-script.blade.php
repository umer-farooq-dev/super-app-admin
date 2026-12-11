{{--
    Step switching for the vehicle wizard, after the delivery-rule form's showStep(). Steps are
    client-side: the form still posts once to the existing store/update route, so there are no
    half-saved draft vehicles. A server validation error reopens the step that holds it.
--}}
@php
    $vehicleStepOfError = 1;
    $firstErrorKey = $errors->keys()[0] ?? null;
    if ($firstErrorKey !== null) {
        $vehicleStepOfError = match (true) {
            (bool) preg_match('/^(prices|driver_|self_|round_way_stay_charge|discount_|hourly_price|day_wise_price|distance_price|trip_|customer_bears_|security_deposit|extra_time_charge)/', $firstErrorKey) => 2,
            (bool) preg_match('/^meta_/', $firstErrorKey) => 3,
            default => 1,
        };
    }
@endphp
<script>
    "use strict";
    (function () {
        const LAST_STEP = 3;
        const editing = Number($('#vehicle-stepper').data('editing')) === 1;
        let currentStep = 1;
        let moveTimer = null;

        function showStep(step, animate = true) {
            const $stepper = $('#vehicle-stepper');
            const from = currentStep;

            $stepper.removeClass('is-advancing is-reversing');
            clearTimeout(moveTimer);
            if (animate && step !== from) {
                $stepper.addClass(step > from ? 'is-advancing' : 'is-reversing');
                moveTimer = setTimeout(function () {
                    $stepper.removeClass('is-advancing is-reversing');
                }, 800);
            }

            currentStep = step;
            $('.vehicle-wizard-step').addClass('d-none');
            $('.vehicle-wizard-step[data-step="' + step + '"]').removeClass('d-none');

            $('#vehicle-stepper [data-step-marker]').each(function () {
                const marker = Number($(this).data('step-marker'));
                $(this).toggleClass('is-done', marker < step).toggleClass('is-current', marker === step);
            });
            $('#vehicle-stepper [data-line]').each(function () {
                $(this).toggleClass('is-done', Number($(this).data('line')) <= step);
            });

            $('#vehicle-step-prev').toggleClass('d-none', step === 1);
            $('#vehicle-step-next').toggleClass('d-none', step === LAST_STEP);
            // On edit every step can be saved from; on create only the last.
            $('#vehicle-submit').toggleClass('d-none', step !== LAST_STEP && !editing);
            window.scrollTo({top: 0, behavior: animate ? 'smooth' : 'auto'});
        }

        // Step 2's own rules, checked before moving on; the server checks them again.
        function pricingProblems() {
            let problems = [];
            let anyFlowOn = false;
            $('.rental-flow-block').each(function () {
                const $block = $(this);
                if (!flowOn($block)) {
                    return;
                }
                anyFlowOn = true;
                let priced = 0;
                $block.find('.rental-type-toggle:checked').each(function () {
                    const value = parseFloat($($(this).data('target')).find('input').val());
                    if (isNaN(value) || value <= 0) {
                        problems.push('{{ translate('messages.Enter a price for every trip type you turn on') }}');
                    } else {
                        priced++;
                    }
                });
                if (priced === 0) {
                    problems.push('{{ translate('messages.Turn on at least one trip type with a price for each rental option you offer') }}');
                }
            });
            if (!anyFlowOn) {
                problems.push('{{ translate('messages.Turn on at least one rental option') }}');
            }
            const selfOn = flowOn($('.rental-flow-block[data-flow="{{ \Modules\Rental\Support\RentalTripTypes::SELF }}"]'));
            if (selfOn && $('#security_deposit_status').is(':checked') && !(parseFloat($('#security_deposit').val()) > 0)) {
                problems.push('{{ translate('messages.Enter the security deposit amount') }}');
            }
            if ($('#extra_time_charge_status').is(':checked')) {
                $('.rental-flow-block').each(function () {
                    const flow = $(this).data('flow');
                    if (flowOn($(this)) && !(parseFloat($('#' + flow + '_extra_time_charge').val()) > 0)) {
                        problems.push('{{ translate('messages.Enter the extra time charge for each rental option you offer') }}');
                    }
                });
            }
            return [...new Set(problems)];
        }

        // A flow is on while any of its trip types is ticked; the hidden status follows.
        function flowOn($block) {
            return $block.find('.rental-type-toggle:checked').length > 0;
        }

        function syncPricingFields() {
            $('.rental-flow-block').each(function () {
                const flow = $(this).data('flow');
                const on = flowOn($(this));
                $(this).find('.rental-flow-toggle').val(on ? 1 : 0);
                $(this).find('.rental-flow-body').toggleClass('d-none', !on);
                $('.rental-discount-field[data-flow="' + flow + '"], .rental-extra-charge-field[data-flow="' + flow + '"], .rental-flow-dependent[data-flow="' + flow + '"]').toggleClass('d-none', !on);
            });
            $('.rental-type-toggle').each(function () {
                $($(this).data('target')).toggleClass('d-none', !$(this).is(':checked'));
            });
            $('[data-follows]').each(function () {
                const $followed = $($(this).data('follows'));
                $(this).toggleClass('d-none', !$followed.length || $followed.hasClass('d-none'));
            });
        }

        // Only the trip types the platform and the provider allow can be ticked (see
        // _vehicle-pricing-step); the admin form re-applies this when another provider is picked.
        function applyTripTypes(allowed) {
            // No provider picked on this form (the vendor's own): the set the page was drawn with.
            allowed = allowed || $('.vehicle-pricing-step').data('allowed-types') || $('.vehicle-pricing-step').data('platform-types') || {};
            $('.rental-type-option').each(function () {
                const offered = (allowed[$(this).data('flow')] || []).indexOf($(this).data('type')) !== -1;
                $(this).toggleClass('d-none', !offered);
                if (!offered) {
                    $(this).find('.rental-type-toggle').prop('checked', false);
                }
            });
            $('.rental-flow-block').each(function () {
                const offersAny = $(this).find('.rental-type-option:not(.d-none)').length > 0;
                $(this).find('.rental-flow-unavailable').toggleClass('d-none', offersAny);
                // Not offered at all: the section is left out, unless it lists read-only saved fares.
                $(this).toggleClass('d-none', !offersAny && !Number($(this).data('locked')));
            });
            syncPricingFields();
        }

        function selectedProviderTypes() {
            const $option = $('#choice_provider').find('option:selected');
            return $option.length && $option.val() ? $option.data('trip-types') : null;
        }

        $(document).on('change', '#choice_provider', function () {
            applyTripTypes(selectedProviderTypes());
        });

        // Reset puts back only the open step's fields, as the page drew them (blank on create, the
        // saved values on edit); the other steps keep what was typed.
        function rememberInitialSelects() {
            $('.vehicle-wizard-form select').each(function () {
                $(this).data('initial-state', {
                    options: $(this).find('option').map(function () { return this.value; }).get(),
                    value: $(this).val(),
                });
            });
        }

        function resetStep(step) {
            const $step = $('.vehicle-wizard-step[data-step="' + step + '"]');
            $step.find('input, textarea').each(function () {
                if (['hidden', 'button', 'submit', 'reset'].indexOf(this.type) !== -1) {
                    return;
                }
                if (this.type === 'checkbox' || this.type === 'radio') {
                    this.checked = this.defaultChecked;
                } else if (this.type === 'file') {
                    this.value = '';
                } else {
                    this.value = this.defaultValue;
                }
            });
            $step.find('select').each(function () {
                const initial = $(this).data('initial-state');
                if (!initial) {
                    return;
                }
                // Tags typed in since the page loaded are not part of the saved form.
                $(this).find('option').filter(function () {
                    return initial.options.indexOf(this.value) === -1;
                }).remove();
                $(this).val(initial.value);
            });
            $step.find('select').trigger('change');
            $step.find('input[type="checkbox"], input[type="radio"]').trigger('change');
            $step.find('.char-counter').trigger('input');
            if (step === 2) {
                applyTripTypes(selectedProviderTypes());
            }
            $(document).trigger('vehicle-wizard:reset', [step]);
        }

        $(document).on('click', '.vehicle-wizard-form #reset_btn', function (e) {
            e.preventDefault();
            resetStep(currentStep);
        });

        // Character counters: <input class="char-counter" data-target="#counter" maxlength="n">.
        $(document).on('input', '.vehicle-wizard-form .char-counter', function () {
            $($(this).data('target')).text((this.value || '').length + '/' + $(this).attr('maxlength'));
        });

        // Leaving the page with unsaved changes asks first, until the form is submitted.
        let dirty = false;
        $(document).on('input', '.vehicle-wizard-form', function (e) {
            if (e.originalEvent) {
                dirty = true;
            }
        });
        $(document).on('change select2:select select2:unselect', '.vehicle-wizard-form', function (e) {
            if (e.originalEvent || e.type !== 'change') {
                dirty = true;
            }
        });
        window.addEventListener('beforeunload', function (e) {
            if (dirty) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        // The browser's own required / min checks, run per step so a missing field is reported
        // where it is rather than blocking the final submit from a step where it can't be seen.
        function firstInvalidField(step) {
            let invalid = null;
            $('.vehicle-wizard-step[data-step="' + step + '"]').find('input, select, textarea').each(function () {
                if (this.willValidate && !this.checkValidity()) {
                    invalid = this;
                    return false;
                }
            });
            return invalid;
        }

        function reportField(field) {
            if ($(field).is(':visible')) {
                field.reportValidity();
                return;
            }
            const label = $(field).closest('.form-group, .card').find('.input-label, .text-title').first().text().trim();
            toastr.error(label ? label + ': ' + field.validationMessage : field.validationMessage);
        }

        $(document).on('change', '.rental-type-toggle', syncPricingFields);

        // Other charges: a switch either unlocks its amount or folds its fields open.
        $(document).on('change', '.rental-charge-toggle', function () {
            const $target = $($(this).data('target'));
            if ($target.is('input, select')) {
                $target.prop('disabled', !this.checked);
                $('label[for="' + $target.attr('id') + '"] .rental-required-mark').toggleClass('d-none', !this.checked);
            } else {
                this.checked ? $target.slideDown() : $target.slideUp();
            }
        });

        // VIN / plate pre-check (same rules as save) so a duplicate is caught before the page reloads
        // and drops the chosen images. Only 422 blocks; any other failure falls through to the
        // server's own check on submit.
        const IDENTITY_FIELDS = '[name^="vehicle[vin_number]"], [name^="vehicle[license_plate_number]"]';
        let identitiesChecked = false;

        $(document).on('input change', IDENTITY_FIELDS, function () {
            identitiesChecked = false;
            $(this).removeClass('is-invalid');
        });

        function showIdentityErrors(response) {
            const messages = [];
            $.each((response && response.errors) || {}, function (key, list) {
                const match = key.match(/^vehicle\.(vin_number|license_plate_number)\.(\d+)$/);
                if (match) {
                    $('.vehicle-wizard-form [name^="vehicle[' + match[1] + ']"]').eq(Number(match[2])).addClass('is-invalid');
                }
                $.each(list, function (_, message) { messages.push(message); });
            });
            [...new Set(messages)].forEach(function (message) { toastr.error(message); });
        }

        // done(true) = go on, done(false) = a duplicate was reported and the user is back on step 1.
        function checkIdentities(done) {
            const $form = $('.vehicle-wizard-form');
            const url = $form.data('identity-check-url');
            if (!url || identitiesChecked) {
                done(true);
                return;
            }
            $.ajax({
                url: url,
                method: 'POST',
                dataType: 'json',
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                data: $form.find(IDENTITY_FIELDS).serialize() + '&_token=' + encodeURIComponent($form.find('input[name="_token"]').val()),
            }).done(function () {
                identitiesChecked = true;
                done(true);
            }).fail(function (xhr) {
                if (xhr.status === 422) {
                    showStep(1);
                    showIdentityErrors(xhr.responseJSON);
                    done(false);
                } else {
                    done(true);
                }
            });
        }

        $(document).on('click', '#vehicle-step-next', function () {
            const invalid = firstInvalidField(currentStep);
            if (invalid) {
                reportField(invalid);
                return;
            }
            if (currentStep === 2) {
                const problems = pricingProblems();
                if (problems.length) {
                    problems.forEach(function (message) { toastr.error(message); });
                    return;
                }
            }
            if (currentStep !== 1) {
                showStep(Math.min(LAST_STEP, currentStep + 1));
                return;
            }
            const $next = $('#vehicle-step-next').prop('disabled', true);
            checkIdentities(function (ok) {
                $next.prop('disabled', false);
                if (ok) {
                    showStep(Math.min(LAST_STEP, currentStep + 1));
                }
            });
        });

        $(document).on('click', '#vehicle-step-prev', function () {
            showStep(Math.max(1, currentStep - 1));
        });

        $(document).on('click', '#vehicle-stepper [data-step-marker]', function () {
            if (editing) {
                showStep(Number($(this).data('step-marker')));
            }
        });

        $(document).on('submit', '.vehicle-wizard-form', function (e) {
            const problems = pricingProblems();
            if (problems.length) {
                e.preventDefault();
                showStep(2);
                problems.forEach(function (message) { toastr.error(message); });
                return;
            }
            // Edit can Save from any step, so the check runs here too; a native submit skips this handler.
            if ($(this).data('identity-check-url') && !identitiesChecked) {
                e.preventDefault();
                const form = this;
                const $submit = $('#vehicle-submit').prop('disabled', true);
                checkIdentities(function (ok) {
                    $submit.prop('disabled', false);
                    if (ok) {
                        identitiesChecked = true;
                        dirty = false;
                        form.submit();
                    }
                });
                return;
            }
            dirty = false;
        });

        // A required field on another step: open that step so the browser can point at it.
        $('.vehicle-wizard-form').each(function () {
            this.addEventListener('invalid', function (e) {
                const step = Number($(e.target).closest('.vehicle-wizard-step').data('step'));
                if (step && step !== currentStep) {
                    showStep(step, false);
                }
            }, true);
        });

        $(function () {
            if ($('#choice_provider').length) {
                applyTripTypes(selectedProviderTypes());
            } else {
                syncPricingFields();
            }
            rememberInitialSelects();
            $('.vehicle-wizard-form .char-counter').trigger('input');
            showStep({{ $vehicleStepOfError }}, false);
        });
    })();
</script>
@include('rental::shared._vehicle-wizard-meta-script', ['scope' => '#vehicle-meta-section', 'required' => false])
