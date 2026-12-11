"use strict";

(function () {
    const SELECTOR = '.mdb-actions--sticky, .tps-actions--sticky, .tps-card--sticky-foot > .tps-card__foot, .mdb-sticky-foot';
    let lastY = window.scrollY;
    let ticking = false;

    function update() {
        const y = window.scrollY;
        const viewport = window.innerHeight;
        const moved = y !== lastY;
        const goingDown = y > lastY;

        document.querySelectorAll(SELECTOR).forEach(function (bar) {
            const parent = bar.parentElement;

            if (!parent || bar.offsetParent === null) {
                return;
            }

            const stuck = parent.getBoundingClientRect().bottom > viewport + 1;

            bar.classList.toggle('is-stuck', stuck);

            if (!stuck) {
                bar.classList.remove('is-tucked');
                return;
            }

            // Starts shown: the save bar must be reachable before the first scroll, not only after one.
            if (moved) {
                bar.classList.toggle('is-tucked', goingDown);
            }
        });

        lastY = y;
        ticking = false;
    }

    window.addEventListener('scroll', function () {
        if (!ticking) {
            ticking = true;
            window.requestAnimationFrame(update);
        }
    }, { passive: true });

    window.addEventListener('resize', update);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', update);
    } else {
        update();
    }
})();
