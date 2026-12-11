"use strict";

(function () {
    var LABEL_WITH_CODE = /^(.*?)\s*\(([A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,4})?)\)$/;
    var queued = false;

    function splitLabel(link) {
        link.setAttribute('data-lang-tab', '');
        if (link.children.length) {
            return;
        }

        var match = (link.textContent || '').trim().match(LABEL_WITH_CODE);
        if (!match) {
            return;
        }

        var name = document.createElement('span');
        name.className = 'lang-tab__name';
        name.textContent = match[1];

        var code = document.createElement('span');
        code.className = 'lang-tab__code';
        code.textContent = match[2].toUpperCase();

        link.textContent = '';
        link.appendChild(name);
        link.appendChild(code);
    }

    function refresh() {
        var links = document.querySelectorAll('.lang_link:not([data-lang-tab])');
        for (var i = 0; i < links.length; i++) {
            splitLabel(links[i]);
        }
    }

    function queueRefresh() {
        if (queued) {
            return;
        }
        queued = true;
        window.requestAnimationFrame(function () {
            queued = false;
            refresh();
        });
    }

    refresh();

    new MutationObserver(function (records) {
        for (var i = 0; i < records.length; i++) {
            if (records[i].addedNodes.length) {
                queueRefresh();
                return;
            }
        }
    }).observe(document.body, { childList: true, subtree: true });

    window.LangTabs = { refresh: refresh };
})();
