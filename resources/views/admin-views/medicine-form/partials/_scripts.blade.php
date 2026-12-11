<script>
    "use strict";

    $(document).on('ready', function () {
        $.HSCore.components.HSDatatables.init($('#medicineFormDatatable'));
    });

    if (window.AppAjax) {
        window.AppAjax.onMount(function ($root) {
            $root.find('#medicineFormDatatable').each(function () {
                $.HSCore.components.HSDatatables.init($(this));
            });
        });
    }

    $(document).on('click', '.medicine-form-suggestion', function () {
        let $scope = $(this).closest('.medicine-form-fields');
        let $input = $scope.find('.lang_form:not(.d-none) .medicine-form-input').first();

        if (!$input.length) {
            $input = $scope.find('.medicine-form-input').first();
        }

        $input.val($(this).data('value')).trigger('input').trigger('focus');
    });

    $(document).on('click', '.medicine-form-edit-btn', function () {
        $.get($(this).data('url'))
            .done(function (data) {
                let $drawer = $('#medicine-form-drawer');

                $drawer.html(data.view);

                if (window.AppAjax) {
                    window.AppAjax.mount($drawer);
                }

                $('#offcanvas__medicine_form').addClass('open');
                $('#offcanvasOverlay').addClass('show');
                $('body').addClass('modal-open');
            })
            .fail(function () {
                toastr.error('{{ translate('messages.No data found') }}', {
                    CloseButton: true,
                    ProgressBar: true
                });
            });
    });

    $(document).on('click', '#offcanvas__medicine_form .offcanvas-close, #offcanvasOverlay', function () {
        $('#offcanvas__medicine_form').removeClass('open');
        $('#offcanvasOverlay').removeClass('show');
        $('body').removeClass('modal-open');
    });

    $(document).on('click', '.medicine-form-delete-btn', function () {
        $('#medicine-form-delete-confirm').attr('data-ajax-target', '#' + $(this).data('id'));
        $('#medicine-form-delete-modal').modal('show');
    });
</script>
