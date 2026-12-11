{{-- Folds a flow card's options away while its Status is off, as the Order tab does for product bundles. --}}
<script>
    "use strict";
    $(document).on('change', '.rental-flow-card .rental-flow-status', function () {
        // Next tick: a page's own guard may have switched it straight back on.
        setTimeout(() => {
            let body = $(this).closest('.rental-flow-card').find('.rental-flow-body');
            this.checked ? body.slideDown() : body.slideUp();
        }, 0);
    });

    // Reset restores the saved switches, so put the folded sections back to match them.
    $(document).on('reset', 'form:has(.rental-flow-card)', function () {
        setTimeout(() => {
            $(this).find('.rental-flow-status').each(function () {
                $(this).closest('.rental-flow-card').find('.rental-flow-body').toggle(this.checked);
            });
        }, 0);
    });
</script>
