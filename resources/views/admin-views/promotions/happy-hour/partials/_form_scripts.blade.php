<script>
    "use strict";

    const pristineCustomDays = (initialState.custom_days || []).map(day => ({...day}));

    $('#happy-hour-form').on('reset', function () {
        const $form = $(this);

        setTimeout(function () {
            const storedDaily = initialState.duration_type === 'daily';

            state.weeklyDays = (initialState.weekly_days || []).slice();
            state.isPermanent = !!initialState.is_permanent;
            state.rangeStart = initialState.start_date || '';
            state.rangeEnd = initialState.end_date || '';
            state.customDays = pristineCustomDays.map(day => ({...day}));

            setRange($('#daily_range_display'), storedDaily ? state.rangeStart : '', storedDaily ? state.rangeEnd : '');
            $('#daily_start_time').val(storedDaily ? (initialState.start_time || '') : '');
            $('.hh-time').each(function () { paintTimeField($(this)); });

            applyType($('.duration-type:checked').val());
            renderWeekly();
            renderCustomSummary();
            $('#min_order_toggle').trigger('change');

            $form.find('[data-counter]').each(function () {
                $('#' + $(this).data('counter')).text($(this).val().length);
            });
        }, 0);
    });

    $('#happy-hour-form').on('submit', function (e) {
        e.preventDefault();
        syncDateRange();

        const $button = $(this).find('button[type="submit"]');
        $button.prop('disabled', true);
        const release = () => $button.prop('disabled', false);

        let formData = new FormData(this);
        $.ajaxSetup({headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')}});
        $.post({
            url: formUrl,
            data: formData,
            cache: false,
            contentType: false,
            processData: false,
            success: function (data) {
                if (data.errors) {
                    release();
                    if (handleScheduleConflict(data.errors)) return;
                    data.errors.forEach(err => toastr.error(err.message, {CloseButton: true, ProgressBar: true}));
                } else {
                    toastr.success(successMessage, {CloseButton: true, ProgressBar: true});
                    setTimeout(() => location.href = redirectUrl, 2000);
                }
            },
            error: function (xhr) {
                release();
                const errors = xhr.responseJSON?.errors || [];
                if (handleScheduleConflict(errors)) return;

                errors.length
                    ? errors.forEach(err => toastr.error(err.message))
                    : toastr.error('{{ translate('messages.Something went wrong') }}');
            }
        });
    });
</script>
