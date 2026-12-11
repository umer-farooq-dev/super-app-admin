"use strict";

            $('#reset_btn').click(function(){
            $('#exampleFormControlSelect1').val(null).trigger('change');
            })

        $(document).on('click', '.data-info-show', function() {
            let id = $(this).data('id');
            let url = $(this).data('url');
            $($(this).data('target')).addClass('open');
            $('#offcanvasOverlay').addClass('show');
            $('body').addClass('modal-open');
            $('#content-disable').addClass('disabled');
            fetch_data(id, url)
        })

        function fetch_data(id, url) {
            $.ajax({
                url: url,
                type: "get",
                beforeSend: function() {
                    $('#data-view').html('<div class="d-flex justify-content-center py-5"><span class="spinner-border text--primary" role="status"></span></div>');
                },
                success: function(data) {
                    $('#data-view').html(data.view);
                    initSelect2Dropdowns();
                },
                error: function () {
                    $('#data-view').empty();
                    $('.custom-offcanvas').removeClass('open');
                    $('#offcanvasOverlay').removeClass('show');
                    $('body').removeClass('modal-open');
                    $('#content-disable').removeClass('disabled');
                }
            })
        }

        function initSelect2Dropdowns() {
            $('.js-select2-custom1').select2({
                placeholder: 'Select tax rate',
                allowClear: true
            });

            $('.offcanvas-close, #offcanvasOverlay').on('click', function () {
                $('.custom-offcanvas').removeClass('open');
                $('#offcanvasOverlay').removeClass('show');
                $('#content-disable').removeClass('disabled');
            });
        }
