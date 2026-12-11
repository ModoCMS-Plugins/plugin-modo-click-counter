(function () {
    'use strict';

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('form[data-mcl-confirm]');
        if (!form) {
            return;
        }
        var text = form.getAttribute('data-mcl-confirm') || 'Are you sure?';
        if (!window.confirm(text)) {
            event.preventDefault();
        }
    });
})();
