"use strict";
$(document).on('reset', 'form', function() {
    $(this).find('select').each(function() {
        var select = $(this);
        select.val('').trigger('change');
    });
});

$(document).ready(function () {
 function getApplicablePrice() {
    let prices = [];

    if ($('input[name="trip_hourly"]').is(':checked')) {
        let price = parseFloat($('input[name="hourly_price"]').val());
        if (!isNaN(price)) prices.push(price);
    }

    if ($('input[name="trip_distance"]').is(':checked')) {
        let price = parseFloat($('input[name="distance_price"]').val());
        if (!isNaN(price)) prices.push(price);
    }

    if ($('input[name="trip_day_wise"]').is(':checked')) {
        let price = parseFloat($('input[name="day_wise_price"]').val());
        if (!isNaN(price)) prices.push(price);
    }

    return prices.length ? Math.min(...prices) : 0;
}


    $('#discount_input').on('input', function () {
        let discountType = $('#discount_type').val();
        let inputValue = parseFloat($(this).val());
        let applicablePrice = getApplicablePrice();

        if (discountType === 'percent' && inputValue >= 100) {
            $(this).val(99);
        } else if (discountType === 'amount' && inputValue > applicablePrice) {
            $(this).val(applicablePrice);
        }
    });

    $('input[name="trip_hourly"], input[name="trip_day_wise"], input[name="day_wise_price"], input[name="trip_distance"], input[name="hourly_price"], input[name="distance_price"]').on('change input', function () {
        $('#discount_input').trigger('input');
    });

    $('.single_file_input').on('change', function (event) {
        var file = event.target.files[0];
        var $card = $(event.target).closest('.upload-file');
        var $textbox = $card.find('.upload-file-textbox');
        var $imgElement = $card.find('.upload-file-img');
        var $removeBtn = $card.find('.remove-btn');

        // Same formats and size as the server (vehicle-image-rules.js).
        var error = file ? window.vehicleImageError(file) : null;
        if (error) {
            toastr.error(error, {
                CloseButton: true,
                ProgressBar: true
            });
            $(this).val('');
            event.stopImmediatePropagation();
            return;
        }

        if (file) {
            var reader = new FileReader();
            reader.onload = function (e) {
                $textbox.hide();
                $imgElement.attr('src', e.target.result).removeClass('d-none');
                $removeBtn.css('opacity', 1);
            };
            reader.readAsDataURL(file);
        }
    });

    $('.remove-btn').click(function () {
        var $card = $(this).closest('.upload-file');
        $card.find('.single_file_input').val('');
        $card.find('.upload-file-textbox').show();
        $card.find('.upload-file-img').addClass('d-none').attr('src', '');
        $(this).css('opacity', 0);
    });

    // Reset clears the open wizard step only (_vehicle-wizard-script); the thumbnail is on step 1.
    $(document).on('vehicle-wizard:reset', function (event, step) {
        if (step !== 1) {
            return;
        }
        var $cards = $('.upload-file');
        $cards.each(function () {
            $(this).find('.single_file_input').val('');
            $(this).find('.upload-file-textbox').show();
            $(this).find('.upload-file-img').addClass('d-none').attr('src', '');
            $(this).find('.remove-btn').css('opacity', 0);
        });
        $('.upload-file_custom').each(function () {
            $(this).find('.single_file_input').val('');
            $(this).find('.upload-file-img').attr('src', '').hide();
            $(this).find('.upload-file-textbox').show();
        });
    });

    toggleButton();

    $('input[name="multiple_vehicles"]').change(function () {
        toggleButton();
        if (!$(this).is(':checked')) {
            $('.equal-width').not('#input-container').remove();
        }
    });

    function toggleButton() {
        if ($('input[name="multiple_vehicles"]').is(':checked')) {
            $('.add-btn').show();
        } else {
            $('.add-btn').hide();
        }
    }
});

$(document).on('click', '.vin-remove-btn', function() {
    $(this).closest('.equal-width').remove();
});

// One more VIN / plate row (_vehicle-wizard-identity-rows); both values are required per unit.
$(document).on('click', '.add-btn', function() {
    var $btn = $(this);
    var $row = $('<div class="d-flex gap-20px flex-column flex-md-row equal-width new-added">\
                    <div class="form-group mb-0">\
                        <label class="input-label"></label>\
                        <input type="text" name="vehicle[vin_number][]" class="form-control" maxlength="255" required>\
                    </div>\
                    <div class="form-group mb-0">\
                        <label class="input-label"></label>\
                        <input type="text" name="vehicle[license_plate_number][]" class="form-control" maxlength="255" required>\
                    </div>\
                    <button type="button" class="btn vin-remove-btn shadow-none text--danger p-0 fs-32 lh--1 text-left mt-md-4">\
                        <i class="tio-clear-circle-outlined"></i>\
                    </button>\
                </div>');
    $row.find('label').eq(0).text($btn.data('vin')).append('<span class="text-danger">*</span>');
    $row.find('label').eq(1).text($btn.data('license')).append('<span class="text-danger">*</span>');
    $row.find('input').eq(0).attr('placeholder', $btn.data('vin-placeholder'));
    $row.find('input').eq(1).attr('placeholder', $btn.data('license-placeholder'));

    $row.insertAfter($btn.closest('.card-body').find('.equal-width').last());
});

$(document).ready(function () {
    const $tripHourly = $('input[name="trip_hourly"]');
    const $tripDistance = $('input[name="trip_distance"]');
    const $tripDayWise = $('input[name="trip_day_wise"]');
    const $hourlyPrice = $('input[name="hourly_price"]');
    const $distancePrice = $('input[name="distance_price"]');
    const $dayWisePrice = $('input[name="day_wise_price"]');

    function updateInputs() {
    const inputs = [
        { checkbox: $tripHourly, input: $hourlyPrice },
        { checkbox: $tripDayWise, input: $dayWisePrice },
        { checkbox: $tripDistance, input: $distancePrice }
    ];
    const checkedItems = inputs.filter(i => i.checkbox.is(':checked'));

    if (checkedItems.length === 0) {
        $tripHourly.prop('checked', true);
        $hourlyPrice.prop('disabled', false);
        checkedItems.push({ checkbox: $tripHourly, input: $hourlyPrice });
    }
    let colClass = 'col-12';
    if (checkedItems.length === 2) colClass = 'col-6';
    if (checkedItems.length === 3) colClass = 'col-4';

    inputs.forEach(({ checkbox, input }) => {
        const parentDiv = input.closest('.col-hide');
        if (checkbox.is(':checked')) {
            input.prop('disabled', false);
            parentDiv.removeClass('col-12 col-6 col-4').addClass(colClass).show();
        } else {
            input.prop('disabled', true).val('');
            parentDiv.hide();
        }
    });
    }

    $tripHourly.change(updateInputs);
    $tripDistance.change(updateInputs);
    $tripDayWise.change(updateInputs);

    updateInputs();

    $('#pickup_zones12').select2({
        placeholder: "Type and press Enter",
        tags: true,
        // No space: "family car" is one tag.
        tokenSeparators: [',', ';'],
        createTag: function(params) {
            return {
                id: params.term,
                text: params.term
            };
        },
        insertTag: function (data, tag) {
            data.push(tag);
        }
    });
});
