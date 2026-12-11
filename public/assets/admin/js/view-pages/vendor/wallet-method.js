"use strict";


$('.showMyModal').on('click', function (){
    let data = $(this).data('message');
    showMyModal(data);
})

function showMyModal(data) {
    $(".modal-body #hiddenValue").html(data);
    $('#exampleModal').modal('show');
}

$('.withdrawal-methods-disable').on('click', function (){
    toastr.info( $(this).data('message') , {
        CloseButton: true,
        ProgressBar: true
    });
})

$('#withdraw_method').on('change', function () {
    let $select = $(this);
    let $fields = $('#method-filed__div');
    let $submit = $('#submit_button');

    $submit.prop('disabled', true);
    $fields.addClass('vwm-fields--loading').empty();

    $.ajax({
        url: $select.data('url'),
        data: {method_id: this.value},
        type: 'get',
        success: function (response) {
            let methodFields = response?.content?.method_fields || [];
            methodFields.forEach(function (element, index) {
                let inputId = 'withdraw_field_' + index;
                let label = element.input_name.replaceAll('_', ' ');
                let $group = $('<div class="form-group"></div>');
                let $label = $('<label class="form-label"></label>')
                    .attr('for', inputId)
                    .text(label.charAt(0).toUpperCase() + label.slice(1));
                if (element.is_required === 1) {
                    $label.append(' <span class="text-danger">*</span>');
                }
                let $input = $('<input class="form-control">').attr({
                    id: inputId,
                    type: element.input_type === 'phone' ? 'tel' : element.input_type,
                    name: element.input_name,
                    placeholder: element.placeholder || '',
                }).prop('required', element.is_required === 1);
                $fields.append($group.append($label, $input));
            });
            $submit.prop('disabled', false);
        },
        complete: function () {
            $fields.removeClass('vwm-fields--loading');
        }
    });
});

$('.vwm-max').on('click', function () {
    $('#withdraw_amount').val($(this).data('amount')).trigger('input').focus();
});

$('#withdraw_form, .vwm-adjust-form').on('submit', function () {
    $(this).find('.vwm-submit').prop('disabled', true);
});

$('#balance-modal').on('hidden.bs.modal', function () {
    let $form = $('#withdraw_form');
    $form[0].reset();
    $('#method-filed__div').empty();
    $form.find('.vwm-submit').prop('disabled', false);
});
