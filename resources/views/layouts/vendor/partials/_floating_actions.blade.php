<style>
    .vp-float {
        position: sticky;
        inset-block-end: 0;
        z-index: 3;
        padding-top: 4px;
        pointer-events: none;
    }

    .vp-float > * {
        pointer-events: auto;
    }

    .vp-float__group {
        display: flex;
        align-items: center;
        padding: 0;
        border: 1px solid transparent;
        border-radius: 12px;
        transition: padding .15s ease, background-color .15s ease, box-shadow .15s ease,
                    border-color .15s ease;
    }

    .vp-float--plain.is-floating > .vp-float__group {
        padding: 10px 12px;
        background: rgba(255, 255, 255, 0.94);
        -webkit-backdrop-filter: blur(10px);
        backdrop-filter: blur(10px);
        border-color: rgba(231, 234, 243, 0.5);
        box-shadow: 0 6px 20px -6px rgba(51, 66, 87, 0.35);
    }

    .vp-float--plain {
        background: transparent !important;
        border-color: transparent !important;
        box-shadow: none !important;
        -webkit-backdrop-filter: none !important;
        backdrop-filter: none !important;
    }

    .vp-float--plain.is-floating {
        pointer-events: none;
    }

    .vp-float--plain .vp-float__group {
        pointer-events: auto;
    }

    .vp-float-host {
        overflow: visible !important;
    }

    .vp-float__end {
        height: 1px;
        margin-top: -1px;
    }
</style>

<script>
    "use strict";
    (function () {
        var SKIP = '.modal, .modal-content, .dropdown-menu, .offcanvas, table, .vp-no-float';

        function stickyHost(row) {
            for (var node = row; node && node !== document.body; node = node.parentElement) {
                if (window.getComputedStyle(node).position === 'sticky') {
                    return node;
                }

                if (node.classList.contains('content')) {
                    break;
                }
            }

            return null;
        }

        function sentinelAfter(node) {
            var end = document.createElement('div');
            end.className = 'vp-float__end';
            node.parentNode.insertBefore(end, node.nextSibling);

            return end;
        }

        function watch(nodes, end) {
            new IntersectionObserver(function (entries) {
                var floating = ! entries[0].isIntersecting;

                nodes.forEach(function (node) {
                    node.classList.toggle('is-floating', floating);
                });
            }).observe(end);
        }

        function groupButtons(row) {
            var group = row.querySelector(':scope > .rp-actions__buttons');

            if (! group) {
                group = document.createElement('div');
                group.style.gap = window.getComputedStyle(row).gap;

                while (row.firstChild) {
                    group.appendChild(row.firstChild);
                }

                row.appendChild(group);
            }

            group.classList.add('vp-float__group');
        }

        function chromeBetween(row, host) {
            var nodes = [row];

            if (! host || host === row) {
                return nodes;
            }

            for (var node = row.parentElement; node && node !== host; node = node.parentElement) {
                nodes.push(node);
            }

            return nodes;
        }

        function scan() {
            document.querySelectorAll('.btn--container, .tps-card__foot, .rp-actions').forEach(function (row) {
                if (row.closest(SKIP) || row.dataset.vpFloat) {
                    return;
                }

                if (! row.querySelector('button[type="submit"], input[type="submit"]')) {
                    return;
                }

                row.dataset.vpFloat = '1';
                groupButtons(row);

                var host = stickyHost(row);
                var plain = chromeBetween(row, host);

                plain.forEach(function (node) {
                    node.classList.add('vp-float--plain');
                });

                if (host) {
                    watch(plain, sentinelAfter(host));

                    return;
                }

                if (row.classList.contains('tps-card__foot')) {
                    row.parentElement.classList.add('vp-float-host');
                }

                row.classList.add('vp-float');
                watch(plain, sentinelAfter(row));
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (! window.IntersectionObserver || ! window.MutationObserver) {
                return;
            }

            scan();

            var pending = null;
            new MutationObserver(function () {
                clearTimeout(pending);
                pending = setTimeout(scan, 60);
            }).observe(document.body, { childList: true, subtree: true });
        });
    })();
</script>
