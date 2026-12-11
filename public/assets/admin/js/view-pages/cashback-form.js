"use strict";

(function ($) {
    var config = window.cashbackFormConfig || {};
    var currency = config.currency || { symbol: '', position: 'left', decimals: 2 };
    var lang = config.lang || {};

    var $amount = $('#cashback_amount');
    var $minimum = $('#min_purchase');
    var $maximum = $('#max_discount');
    var $uses = $('#same_user_limit');
    var $customers = $('#select_customer');
    var $from = $('#date_from');
    var $to = $('#date_to');

    function isPercentage() {
        return $('.js-cashback-type:checked').val() !== 'amount';
    }

    function money(value) {
        var amount = Number(value || 0).toLocaleString(undefined, {
            minimumFractionDigits: currency.decimals,
            maximumFractionDigits: currency.decimals
        });

        return currency.position === 'right'
            ? amount + ' ' + currency.symbol
            : currency.symbol + ' ' + amount;
    }

    function syncType() {
        var percentage = isPercentage();

        $('#cashback_unit').text(percentage ? '(%)' : '(' + currency.symbol + ')');
        $amount.attr('max', percentage ? 100 : 999999999999.99);
        $maximum.prop('disabled', !percentage).prop('required', percentage);
        $('#max_discount_req').toggleClass('d-none', !percentage);

        if (!percentage) {
            $maximum.val('');
        }
    }

    function syncPreview() {
        if (!$('#cashback_preview').length) {
            return;
        }

        var percentage = isPercentage();
        var value = Number($amount.val()) || 0;
        var minimum = Number($minimum.val()) || 0;
        var cap = Number($maximum.val()) || 0;
        var uses = Math.max(0, parseInt($uses.val(), 10) || 0);
        var cashback = percentage ? Math.min((minimum * value) / 100, cap) : value;
        var perOrderMost = percentage ? cap : value;

        $('#preview_order').text(money(minimum));
        $('#preview_cashback').text(money(cashback));
        $('#preview_uses').text(uses);
        $('#preview_most').text(money(perOrderMost * uses));

        var $cap = $('#preview_cap');

        if (percentage && cap > 0 && value > 0) {
            $cap.text((lang.capReached || '') + ': ' + money((cap * 100) / value)).removeClass('d-none');
        } else {
            $cap.addClass('d-none');
        }
    }

    function syncCustomers() {
        var selected = $customers.val() || [];
        var allSelected = selected.indexOf('all') !== -1;

        $customers.find('.select_customer_option').prop('disabled', allSelected);

        if (allSelected && selected.length > 1) {
            $customers.val(['all']);
        }

        $customers.trigger('change.select2');
    }

    function syncDates() {
        $to.attr('min', $from.val() || $to.attr('data-floor') || null);
        $from.attr('max', $to.val() || null);
    }

    function sync() {
        syncType();
        syncPreview();
    }

    if (config.startsToday) {
        var today = new Date().toISOString().split('T')[0];
        $from.attr('min', today);
        $to.attr('data-floor', today);
    }

    $('.js-cashback-type').on('change', sync);
    $amount.add($minimum).add($maximum).add($uses).on('input change', syncPreview);
    $customers.on('change', syncCustomers);
    $from.add($to).on('change', syncDates);

    $('#reset_btn').on('click', function () {
        window.setTimeout(function () {
            syncCustomers();
            syncDates();
            sync();
        }, 0);
    });

    $(function () {
        syncCustomers();
        syncDates();
        sync();
    });
}(jQuery));
