<script>
    window.cashbackFormConfig = {
        startsToday: @json((bool) ($startsToday ?? false)),
        currency: {
            symbol: @json(\App\CentralLogics\Helpers::currency_symbol()),
            position: @json(\App\CentralLogics\Helpers::get_business_settings('currency_symbol_position') ?? 'left'),
            decimals: {{ (int) (config('round_up_to_digit') ?? 2) }}
        },
        lang: {
            capReached: @json(translate('Order total that reaches the cap'))
        }
    };
</script>
<script src="{{ asset('public/assets/admin/js/view-pages/cashback-form.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/cashback-form.js')) }}"></script>
