"use strict";

(function ($) {
    if (!$) {
        return;
    }

    $(function () {
        var $drawer = $('#invoice-drawer');
        var $frame = $drawer.find('.ivd-frame');
        var frame = $frame.get(0);

        if (!$drawer.length || !frame) {
            return;
        }

        var $trigger = $('[data-fd-target="#invoice-drawer"]');

        function load() {
            if (!frame.getAttribute('src')) {
                frame.setAttribute('src', $drawer.data('invoice-src'));
            }
        }

        function isOpen() {
            return $drawer.hasClass('is-open');
        }

        function print() {
            if (!$drawer.hasClass('is-loaded') || !frame.contentWindow) {
                return;
            }

            frame.contentWindow.focus();
            frame.contentWindow.print();
        }

        $frame.on('load', function () {
            if (!frame.getAttribute('src')) {
                return;
            }

            $drawer.addClass('is-loaded');

            $(frame.contentDocument).on('keydown', function (event) {
                if (event.key === 'Escape' && window.FilterDrawer) {
                    window.FilterDrawer.close();
                }
            });
        });

        $trigger.on('mouseenter focus touchstart', load);

        $trigger.on('click', function (event) {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) {
                event.stopPropagation();
                return;
            }

            load();
        });

        $drawer.on('click', '.ivd-print', function (event) {
            event.preventDefault();
            print();
        });

        $(document).on('keydown', function (event) {
            if (isOpen() && (event.ctrlKey || event.metaKey) && (event.key === 'p' || event.key === 'P')) {
                event.preventDefault();
                print();
            }
        });
    });
})(window.jQuery);
