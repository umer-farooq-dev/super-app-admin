"use strict";
$(document).ready(function () {
    let originalData = {};

    $(document).on('click', '#tax-list [data-target="#offcanvas__customBtn"], #tax-list [data-target="#editTaxData"]', function (e) {
        e.preventDefault();
        $($(this).attr('data-target')).addClass('open');
        $('#offcanvasOverlay').addClass('show');
    });

    $(document).on('click', '.get_data', function () {
        originalData = {
            action: $(this).attr('data-action'),
            name: $(this).attr('data-name'),
            tax_rate: $(this).attr('data-tax_rate'),
            is_active: $('#status_' + $(this).attr('data-id')).is(':checked'),
        };
        setDataOnModal(originalData)
    });

    $('.reset').on('click', function () {
        setDataOnModal(originalData)
    });

    function setDataOnModal(originalData){
        const modal = $('#editTaxData');
        modal.find('form').attr('action', originalData.action);
        modal.find('#tax_name').val(originalData.name);
        modal.find('#tax_rate').val(originalData.tax_rate);
        modal.find('#tax_status').prop('checked', originalData.is_active == 1);
    };

    $(document).on('click', '.confirmStatus', function (e) {
        e.preventDefault();

        const checkbox = this;
        const input = checkbox.querySelector(".toggle-switch-sm input");
        const isChecked = input.checked;
        const url = checkbox.dataset.url;

        const title = checkbox.dataset[isChecked ? "off_title" : "on_title"];
        const message = checkbox.dataset[isChecked ? "off_message" : "on_message"];

        $('#confirmationTitle').text(title);
        $('#confirmationMessage').text(message);
        document.getElementById('seturl').dataset.url = url;
        $('#exampleModal').modal('show');
    });
});


        document.getElementById('seturl').addEventListener('click', function() {
            const url = this.dataset.url;
            const is_active = this.dataset.is_active;

            if (!url) return console.error("No URL found for status change");

            $.get(url, {
                is_active
            }, function(response) {
                $('#exampleModal').modal('hide');
                $('#status_' + response.id).prop('checked', response.status);
                    sent_notification('successMessage' , response.message);
            }).fail(function(xhr) {
                console.error("Error updating status:", xhr.responseText);

            });
        });
