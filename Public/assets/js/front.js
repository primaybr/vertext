/* Vertext CMS - shared front-end behaviour, loaded by every theme layout */
(function () {
    'use strict';

    // The front-end CSP blocks inline style="" attributes, so per-item background
    // images are passed as data and applied through the CSSOM instead.
    document.querySelectorAll('[data-background-image]').forEach(function (el) {
        el.style.backgroundImage = 'url(' + JSON.stringify(el.dataset.backgroundImage) + ')';
    });
}());
