<script>
    "use strict";

    let pendingDeleteFormId = null;

    $(document).on('click', '.dimension-delete-btn', function () {
        pendingDeleteFormId = $(this).data('id');
        $('#dimension-delete-modal').modal('show');
    });

    $(document).on('click', '#dimension-delete-confirm', function () {
        $('#dimension-delete-modal').modal('hide');
        if (pendingDeleteFormId) {
            $('#' + pendingDeleteFormId).submit();
        }
    });

    $(document).on('click', '.offcanvas-trigger[data-target="#offcanvas__dimension"]', function (e) {
        e.preventDefault();
        let action = $(this).data('action');
        let url = action === 'edit' ? $(this).data('url') : '{{ route('admin.business-settings.zone.dimension.create') }}';
        $('#offcanvas__dimension').addClass('open');
        $('#offcanvasOverlay').addClass('show');
        $('body').addClass('modal-open');
        fetch_form(url);
    });

    $(document).on('click', '.offcanvas-close, #offcanvasOverlay', function () {
        $('.custom-offcanvas').removeClass('open');
        $('#offcanvasOverlay').removeClass('show');
        $('body').removeClass('modal-open');
    });

    function fetch_form(url) {
        $.ajax({
            url: url,
            type: 'get',
            beforeSend: function () {
                $('#data-view').empty();
            },
            success: function (data) {
                $('#data-view').append(data.view);
                AppAjax.mount($('#data-view'));
            }
        });
    }

</script>
