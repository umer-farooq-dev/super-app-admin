"use strict";

/**
 * select2 on the public registration forms (vendor, deliveryman, rider).
 *
 * The panel has had searchable dropdowns everywhere for a while; these three forms were still
 * on the browser's native select, which on a long list -- the zone list in particular -- means
 * scrolling with no way to type. They share the .reg-section shell, so one pass over that
 * covers all three and anything added later.
 *
 * The skin lives in landing.css next to the rest of .reg-section, so the dropdown matches the
 * text inputs beside it rather than arriving with select2's own look.
 */
(function ($) {
    if (!$ || !$.fn || !$.fn.select2) {
        return;
    }

    function minimumResultsForSearch($select) {
        var declared = $select.attr('data-minimum-results-for-search');

        if (declared === undefined || declared === '') {
            return 0;
        }

        return declared === 'Infinity' ? Infinity : (parseInt(declared, 10) || 0);
    }

    function init(root) {
        $(root).find('.reg-section select').each(function () {
            var $select = $(this);

            // data-no-select2 opts a field out; already-initialised fields are left alone so a
            // re-scan after an AJAX insert does not tear down a live dropdown.
            if ($select.data('no-select2') !== undefined || $select.hasClass('select2-hidden-accessible')) {
                return;
            }

            $select.select2({
                width: '100%',
                dropdownParent: $select.closest('.reg-card').length ? $select.closest('.reg-card') : $(document.body),
                // Searchable, like every dropdown in the panel: HSSelect2 leaves
                // minimumResultsForSearch at select2's default of 0, so the 278 js-select2-custom
                // selects all carry a search box whatever their length.
                //
                // This used to switch the box on only past 8 options, which read fine against a
                // seeded install and badly against a real one: the operation-zone list is five
                // entries on a fresh database and dozens on a live region, so whether you could
                // type to find your zone depended on how many zones happened to exist. A field
                // that genuinely does not want a search box opts out by name, with the same
                // attribute the store form already uses for its delivery-time picker.
                // Read as an attribute, not through .data(): jQuery coerces data-* values and
                // turns the string "Infinity" into null, so a .data() check here would silently
                // never match and the opt-out would not exist.
                minimumResultsForSearch: minimumResultsForSearch($select),
                placeholder: $select.find('option[value=""]').first().text() || null,
            });
        });
    }

    $(function () {
        init(document);

        // The forms grow their own rows (a zone change can refill the module or vehicle list),
        // so anything inserted later is picked up too.
        if (typeof MutationObserver === 'function') {
            var observer = new MutationObserver(function (records) {
                var added = records.some(function (r) { return r.addedNodes.length > 0; });
                if (added) {
                    init(document);
                }
            });

            document.querySelectorAll('.reg-section').forEach(function (section) {
                observer.observe(section, { childList: true, subtree: true });
            });
        }
    });
})(window.jQuery);
