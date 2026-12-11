{{-- The messages form-validation.js shows, in the page's language. Include before that script. --}}
<script>
    window.FORM_VALIDATION_I18N = {
        required: @json(translate(':field is required.')),
        requiredGeneric: @json(translate('This field is required.')),
        email: @json(translate('Please enter a valid email address.')),
        mismatch: @json(translate('Password does not match.')),
        ruleLength: @json(translate('8+ characters')),
        ruleLower: @json(translate('Lowercase letter')),
        ruleUpper: @json(translate('Uppercase letter')),
        ruleNumber: @json(translate('Number')),
        ruleSymbol: @json(translate('Symbol'))
    };
</script>
