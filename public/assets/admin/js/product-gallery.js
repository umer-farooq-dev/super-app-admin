(function ($) {
    'use strict';

    var $lastTrigger = null;
    var drawerRequest = null;

    function loadDrawer(url) {
        var $view = $('#data-view');

        if (drawerRequest) {
            drawerRequest.abort();
        }

        $view.attr('aria-busy', 'true').html(
            '<div class="pg-drawer__loading"><span class="app-loader__spinner app-loader__spinner--sm"></span></div>'
        );

        var request = $.get(url);
        drawerRequest = request;

        request.done(function (data) {
            $view.html(data.view);
            $(document).trigger('pgal:drawer-loaded');
        }).fail(function (xhr, status) {
            if (status !== 'abort') {
                closeDrawer();
            }
        }).always(function () {
            if (drawerRequest === request) {
                drawerRequest = null;
                $view.removeAttr('aria-busy');
            }
        });
    }

    $(document).on('click', '.pgal .data-info-show', function (e) {
        e.preventDefault();
        $lastTrigger = $(this);

        $($(this).data('target')).addClass('open');
        $('#offcanvasOverlay').addClass('show');
        $('body').addClass('modal-open');

        loadDrawer($(this).data('url'));
    });

    function closeDrawer() {
        var wasOpen = $('.custom-offcanvas.open').length > 0;

        if (drawerRequest) {
            drawerRequest.abort();
        }

        $('.custom-offcanvas').removeClass('open');
        $('#offcanvasOverlay').removeClass('show');
        $('body').removeClass('modal-open');

        if (wasOpen && $lastTrigger && $lastTrigger.is(':visible')) {
            $lastTrigger.trigger('focus');
        }
        $lastTrigger = null;
    }

    $(document).on('click', '.pg-drawer__close, .offcanvas-close, #offcanvasOverlay', function (e) {
        e.preventDefault();
        closeDrawer();
    });

    $(document).on('keydown', function (e) {
        if (e.key === 'Escape' && $('.custom-offcanvas.open').length) {
            closeDrawer();
        }
    });

    $(document).on('click', '.pgal .pg-use', function (e) {
        if (!window.v2Fullscreen || !window.v2Fullscreen.isActive()) {
            return;
        }
        e.preventDefault();
        window.location.assign(this.href);
    });

    $(document).on('click', '.pg-thumb', function () {
        var src = $(this).data('src');
        if (!src) {
            return;
        }

        $(this).addClass('is-active').siblings('.pg-thumb').removeClass('is-active');
        $(this).closest('.pg-hero').find('.pg-hero__img').attr('src', src);
    });

    $(document).on('click', '.pg-desc__toggle', function () {
        var $desc = $(this).closest('.pg-desc');
        var open = $desc.toggleClass('is-open').hasClass('is-open');

        $(this).text($(this).data(open ? 'less' : 'more'));
    });

    $(document).on('pgal:drawer-loaded', function () {
        $('.custom-offcanvas.open').find('.pg-drawer__close').trigger('focus');
    });
})(jQuery);
