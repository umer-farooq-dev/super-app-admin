"use strict";

/**
 * The panel's form validation: inline messages beside each field, the first invalid one focused and
 * scrolled to, and a message cleared as its field becomes valid. Attaches to every `.validate-form`
 * and sets `novalidate` on it, so the browser's own bubble gets out of the way and the submit event
 * actually fires.
 *
 * Extracted from `view-pages/common.js` so the public landing pages can have it too: that bundle is
 * 2,700 lines of panel behaviour and has no business on a public page, which is why the vendor
 * sign-up form carried `.validate-form` for a long time with nothing driving it (finding F-05).
 *
 * Load it BEFORE `common.js`. The guard below is the original's: whichever file defines the class
 * first wins, so a page that somehow loads only the bundle still works.
 *
 * A message goes into the field's `.error-wrapper`, or its `.form-group` if there is no wrapper, as
 * `<div class="form-validation-error text-danger small" data-for="FIELD">`. A server-rendered error
 * can use that same element and this will take it over.
 */

if (typeof FormValidation === 'undefined') {

    // Form Validation
    class FormValidation {
        constructor(formSelector = '.validate-form') {
            this.formSelector = formSelector;
            this.init();
        }

        init() {
            document.addEventListener('DOMContentLoaded', () => {
                this.attachValidators();
                this.initPasswordValidation();
                this.addRequiredAsterisks();
            });
        }

        attachValidators() {
            const forms = document.querySelectorAll(this.formSelector);
            forms.forEach(form => {
                if (form.dataset.validationInitialized === "true") return;

                form.setAttribute('novalidate', true);

                form.addEventListener('submit', (e) => {
                    if (!FormValidation.validateForm(form)) {
                        e.preventDefault();
                        e.stopPropagation();
                        FormValidation.notifyFirstInvalid(form);
                    }
                });

                // Use event delegation for dynamic inputs
                form.addEventListener('input', (e) => {
                    if (e.target.matches('input, textarea, select, checkbox, radio, text')) {
                        FormValidation.validateInput(e.target);
                    }
                });
                form.addEventListener('change', (e) => {
                    if (e.target.matches('input, textarea, select, checkbox, radio, text')) {
                        FormValidation.validateInput(e.target);
                    }
                });

                // Listen for select2 events using jQuery
                $(form).on('select2:select select2:unselect', function (e) {
                    FormValidation.validateInput(e.target);
                });

                form.dataset.validationInitialized = "true";
            });
        }

        initPasswordValidation() {
            let passwordInput = document.getElementById("signupSrPassword");
            let confirmPasswordInput = document.querySelector("input[name='confirmPassword'], input[name='confirm-password']");
            if (!passwordInput) {
                passwordInput = document.getElementById("passwordWithRules");
            }

            if (!passwordInput) return;

            let rulesContainer = document.getElementById("password-rules");

            if (!rulesContainer) {
                rulesContainer = document.createElement('div');
                rulesContainer.id = 'password-rules';
                rulesContainer.className = 'gap-4 mt-2 small list-unstyled text-muted';
                rulesContainer.style.display = 'none';
                const list = document.createElement('ul');
                list.className = 'fs-12 d-flex flex-wrap gap-1 list-unstyled';
                [
                    ['rule-length', 'ruleLength', '8+ characters'],
                    ['rule-lower', 'ruleLower', 'Lowercase letter'],
                    ['rule-upper', 'ruleUpper', 'Uppercase letter'],
                    ['rule-number', 'ruleNumber', 'Number'],
                    ['rule-symbol', 'ruleSymbol', 'Symbol'],
                ].forEach(([id, key, fallback]) => {
                    const item = document.createElement('li');
                    item.id = id;
                    item.innerHTML = '<i class="text-danger">&#10060;</i> ';
                    item.append(FormValidation.text(key, fallback));
                    list.appendChild(item);
                });
                rulesContainer.appendChild(list);
                const container = passwordInput.closest('.form-group') || passwordInput.parentNode;
                container.appendChild(rulesContainer);
            }

            const rules = {
                length: rulesContainer.querySelector("#rule-length"),
                lower: rulesContainer.querySelector("#rule-lower"),
                upper: rulesContainer.querySelector("#rule-upper"),
                number: rulesContainer.querySelector("#rule-number"),
                symbol: rulesContainer.querySelector("#rule-symbol"),
            };

            passwordInput.addEventListener("input", function () {
                const val = passwordInput.value;

                if (val.length > 0) {
                    rulesContainer.style.display = "block";
                } else {
                    rulesContainer.style.display = "none";
                }

                FormValidation.updateRule(rules.length, val.length >= 8);
                FormValidation.updateRule(rules.lower, /[a-z]/.test(val));
                FormValidation.updateRule(rules.upper, /[A-Z]/.test(val));
                FormValidation.updateRule(rules.number, /\d/.test(val));
                FormValidation.updateRule(rules.symbol, /[!@#$%^&*(),.?":{}|<>]/.test(val));
            });

            passwordInput.addEventListener("blur", function () {
                if (passwordInput.value.length === 0) {
                    rulesContainer.style.display = "none";
                }
            });

            if (confirmPasswordInput) {
                const validateMatch = () => {
                    // A form with its own jQuery Validate (`.js-validate`, `.custom-validation`) already
                    // shows the mismatch; adding ours printed the same message twice. Checked here,
                    // not at init, because that validator is set up after this runs.
                    if ($(confirmPasswordInput.form).data('validator')) {
                        FormValidation.clearError(confirmPasswordInput);
                        return;
                    }

                    if (confirmPasswordInput.value && passwordInput.value !== confirmPasswordInput.value) {
                        FormValidation.showError(confirmPasswordInput, confirmPasswordInput.getAttribute('data-msg') || FormValidation.text('mismatch', 'Password does not match.'));
                    } else {
                        FormValidation.clearError(confirmPasswordInput);
                    }
                };

                confirmPasswordInput.addEventListener('input', validateMatch);
                passwordInput.addEventListener('input', () => {
                    if (confirmPasswordInput.value) validateMatch();
                });
            }
        }

        addRequiredAsterisks() {
            const forms = document.querySelectorAll(this.formSelector);
            forms.forEach(form => {
                const inputs = form.querySelectorAll('input[required], textarea[required], select[required]');
                inputs.forEach(input => {
                    // A file input's label is the drop zone it sits behind, not a caption: an
                    // asterisk appended to it lands inside the dashed box, beside "Add image".
                    // These uploaders carry their own marker on the caption next to the box, so
                    // the one added here was a duplicate in the wrong place.
                    if (input.type === 'file') {
                        return;
                    }

                    const id = input.getAttribute('id');
                    let label;
                    if (id) {
                        label = form.querySelector(`label[for="${id}"]`);
                    }
                    if (!label) {
                        const formGroup = input.closest('.form-group');
                        if (formGroup) {
                            label = formGroup.querySelector('label');
                        }
                    }

                    if (label) {
                        if (label.innerHTML.indexOf('*') === -1) {
                            label.insertAdjacentHTML('beforeend', ' <span class="text-danger">*</span>');
                        }
                    }
                });
            });
        }

        static updateRule(element, isValid) {
            if (!element) return;
            const icon = element.querySelector("i");
            if (icon) {
                icon.className = isValid ? "text-success" : "text-danger";
                icon.innerHTML = isValid ? "&#10004;" : "&#10060;"; // ✓ or ✗
            }
        }

        static validateForm(form) {
            let isValid = true;
            const inputs = form.querySelectorAll('input, textarea, select');

            inputs.forEach(input => {
                if (!FormValidation.validateInput(input)) {
                    isValid = false;
                }
            });

            return isValid;
        }

        static notifyFirstInvalid(form) {
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(btn => {
                btn.disabled = false;
            });

            if (typeof window.showFieldErrorToast !== 'function') return;

            const invalid = form.querySelector('.is-invalid:not([type="hidden"]), input.error, textarea.error, select.error');
            if (!invalid) return;

            let message = '';
            const name = invalid.getAttribute('name');
            if (name) {
                const errorByName = form.querySelector('.form-validation-error[data-for="' + name.replace(/"/g, '\\"') + '"]');
                if (errorByName) message = errorByName.textContent.trim();
            }
            if (!message) {
                const container = invalid.closest('.error-wrapper, .form-group, .input-group, .upload-file_custom');
                const errorEl = container ? container.querySelector('.form-validation-error, label.error') : null;
                message = errorEl ? errorEl.textContent.trim() : '';
            }
            if (!message) {
                message = FormValidation.requiredMessage(invalid);
            }

            window.showFieldErrorToast(invalid, message);
        }

        /**
         * A message in the page's language: the layout sets window.FORM_VALIDATION_I18N from
         * translate(), and the English here is only the fallback for a page without it.
         */
        static text(key, fallback) {
            return (window.FORM_VALIDATION_I18N || {})[key] || fallback;
        }

        static requiredMessage(input) {
            const label = (typeof window.getFieldLabel === 'function') ? window.getFieldLabel(input) : '';
            return label
                ? FormValidation.text('required', ':field is required.').replace(':field', label.charAt(0).toUpperCase() + label.slice(1))
                : FormValidation.text('requiredGeneric', 'This field is required.');
        }

        /**
         * What the person actually entered, for the `required` check.
         *
         * intl-tel-input pre-fills the dial code, so an untouched phone box holds "+880" and a
         * bare `required` test reads it as filled -- it was the one field on a form that never
         * showed its message when submitted empty, while every field beside it did. Blanking the
         * box first does not help: initTelInputs() binds its own submit handler that puts the
         * dial code straight back, and it runs before this one. So the box is judged on what was
         * typed after the code instead.
         *
         * Anything that is not an enhanced tel input is returned unchanged.
         */
        static enteredValue(input) {
            const value = input.value.trim();

            if (input.type !== 'tel' || typeof window.intlTelInputGlobals === 'undefined') {
                return value;
            }

            const iti = window.intlTelInputGlobals.getInstance(input);

            if (!iti) {
                return value;
            }

            return value === '+' + iti.getSelectedCountryData().dialCode ? '' : value;
        }

        static validateInput(input) {
            if (input.type === 'hidden' || input.disabled) return true;

            let isValid = true;
            let errorMessage = '';

            FormValidation.clearError(input);

            if (input.type === 'file') {
                if (input.hasAttribute('required') && (!input.files || input.files.length === 0)) {
                    isValid = false;
                    errorMessage = FormValidation.requiredMessage(input);
                }
            }

            else if (input.hasAttribute('required') && !FormValidation.enteredValue(input)) {
                isValid = false;
                errorMessage = FormValidation.requiredMessage(input);
            }

            else if (input.type === 'email' && input.value.trim()) {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(input.value.trim())) {
                    isValid = false;
                    errorMessage = FormValidation.text('email', 'Please enter a valid email address.');
                }
            }

            else if ((input.name === 'confirmPassword' || input.name === 'confirm-password') && input.value.trim()) {
                const passwordInput = document.querySelector("input[name='password']");
                if (passwordInput && input.value !== passwordInput.value) {
                    isValid = false;
                    errorMessage = input.getAttribute('data-msg') || FormValidation.text('mismatch', 'Password does not match.');
                }
            }

            if (!isValid) {
                FormValidation.showError(input, errorMessage);
                input.classList.add('is-invalid');
            } else {
                input.classList.remove('is-invalid');
                if (input.type !== 'checkbox' && input.type !== 'radio') {
                    input.classList.add('is-valid');
                }
            }

            return isValid;
        }

        static showError(input, message) {
            const inputGroup = input.closest('.input-group');
            let targetElement = inputGroup ? inputGroup : input;

            if (input.tagName === 'SELECT' && $(input).hasClass('select2-hidden-accessible')) {
                const select2Container = $(input).next('.select2-container');
                if (select2Container.length) {
                    targetElement = select2Container[0];
                }
            }

            const errorWrapper = input.closest('.error-wrapper');
            const formGroup = input.closest('.form-group');
            let container = errorWrapper ? errorWrapper : (formGroup ? formGroup : targetElement.closest('div'));

            if (!container || container === targetElement) {
                container = targetElement.parentNode;
            }

            // Handle floating--date-inner groups
            if (container.closest('.floating--date-inner')) {
                container = container.closest('.floating--date-inner').parentNode;
                let errorWrapper = container.querySelector('.group-error-wrapper');
                if (!errorWrapper) {
                    errorWrapper = document.createElement('div');
                    errorWrapper.className = 'group-error-wrapper d-flex gap-3 flex-wrap';
                    container.appendChild(errorWrapper);
                }
                container = errorWrapper;

                const inputName = input.getAttribute('name');
                let existingErrorForThisInput = container.querySelector(`.form-validation-error[data-for="${inputName}"]`);

                if (!existingErrorForThisInput && container.children.length > 0) {
                    return;
                }
            }

            const inputName = input.getAttribute('name');
            let errorDiv = container.querySelector(`.form-validation-error[data-for="${inputName}"]`);

            if (!errorDiv) {
                errorDiv = document.createElement('div');
                errorDiv.className = 'form-validation-error text-danger small';
                errorDiv.setAttribute('data-for', inputName);
                container.appendChild(errorDiv);
            }

            errorDiv.textContent = message;
            $(errorDiv).hide().fadeIn(200);
        }

        static clearError(input) {
            const errorWrapper = input.closest('.error-wrapper');
            const formGroup = input.closest('.form-group');
            const container = errorWrapper ? errorWrapper : (formGroup ? formGroup : input.parentNode);

            const inputName = input.getAttribute('name');
            const scopes = [container];

            // showError() does not leave a `.floating--date-inner` group's message in the field's
            // own wrapper: those rows -- the min/max/unit trios, such as the store forms' delivery
            // time -- share one `.group-error-wrapper` beside the group, so the three messages do
            // not stack under the three boxes. Looking in `container` alone never found it there,
            // so a "required" message on one of those boxes stayed on screen however much was
            // typed into it. Both places are swept now.
            const group = input.closest('.floating--date-inner');

            if (group && group.parentNode) {
                const groupWrapper = group.parentNode.querySelector('.group-error-wrapper');
                if (groupWrapper) {
                    scopes.push(groupWrapper);
                }
            }

            scopes.forEach(function (scope) {
                const errorDiv = scope.querySelector(`.form-validation-error[data-for="${inputName}"]`);
                if (errorDiv) {
                    errorDiv.remove();
                }
            });
        }
    }
    window.FormValidation = FormValidation;
    window.formValidation = new FormValidation();
}
