/* Vertext CMS - loaded only in the preview frames of the Theme Customizer */
(function () {
    'use strict';

    // Another page would refuse to be shown in a frame, so links and forms do nothing here
    document.addEventListener('click', function (e) {
        if (e.target.closest('a')) { e.preventDefault(); }
        var section = e.target.closest('[data-tc-section]');
        if (section && window.parent !== window) {
            window.parent.postMessage({ tcSection: Number(section.dataset.tcSection) }, window.location.origin);
        }
    }, true);
    document.addEventListener('submit', function (e) { e.preventDefault(); }, true);

    // The section that is open in the editor
    window.addEventListener('message', function (e) {
        if (e.source !== window.parent || e.origin !== window.location.origin || !e.data || typeof e.data.tcShow !== 'number') { return; }
        document.querySelectorAll('[data-tc-section]').forEach(function (section) {
            var isNow = Number(section.dataset.tcSection) === e.data.tcShow;
            section.classList.toggle('tc-section-now', isNow);
            if (isNow) { section.scrollIntoView({ block: 'nearest' }); }
        });
    });
}());
