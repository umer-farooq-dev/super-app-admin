<script src="{{ asset('public/assets/admin/js/report-bar-chart.js') }}"
        data-symbol="{{ \App\CentralLogics\Helpers::currency_symbol() }}"
        data-position="{{ app(\App\Services\System\BusinessSettingService::class)->value('currency_symbol_position') }}"></script>
