{{-- The vendor picker on the admin store / provider forms: approved vendors only, searched as the
     admin types, since there can be many. Include once per page that has a .js-vendor-select. --}}
<script>
    "use strict";
    $(function () {
        $('.js-vendor-select').each(function () {
            const $select = $(this);
            $select.select2({
                placeholder: $select.data('placeholder'),
                allowClear: true,
                width: '100%',
                ajax: {
                    url: $select.data('url'),
                    dataType: 'json',
                    delay: 250,
                    data: params => ({ q: params.term }),
                    processResults: data => ({ results: data }),
                },
            });
        });
    });
</script>
