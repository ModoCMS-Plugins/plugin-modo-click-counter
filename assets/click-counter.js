(function () {
    'use strict';

    var config = window.ModoClickTracker || {};
    if (!config.endpoint) {
        return;
    }

    function track(element) {
        var key = element.getAttribute('data-modo-click') || '';
        if (!key) {
            return;
        }
        var data = new FormData();
        data.append('modo_click_track', '1');
        data.append('key', key);
        data.append('url', element.getAttribute('href') || '');
        data.append('label', element.getAttribute('data-modo-click-label') || element.textContent || '');
        data.append('page', window.location.pathname + window.location.search);

        if (navigator.sendBeacon) {
            if (navigator.sendBeacon(config.endpoint, data)) {
                return;
            }
        }

        if (window.fetch) {
            fetch(config.endpoint, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                keepalive: true
            }).catch(function () {});
        }
    }

    document.addEventListener('click', function (event) {
        var element = event.target.closest('[data-modo-click]');
        if (element) {
            track(element);
        }
    }, true);
})();
