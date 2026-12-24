/* vtx-media-picker.js - Media library picker for Vertext CMS */
(function (root) {
    'use strict';

    /**
     * VtxMediaPicker
     *
     * Opens the media library in the CRUD modal.
     * The picker partial calls window.__vtxMediaPickerCallback(url, id) on selection.
     *
     * Mount on a <button> with:
     *   data-vtx-media-picker
     *   data-target-id-input="inputId"        hidden input id for the image id
     *   data-target-url-input="inputId"       hidden input id for the image url
     *   data-target-preview="imgId"           optional <img> id for preview
     *   data-target-preview-wrap="wrapId"     optional wrapper to show/hide
     *
     * @param {object} opts  { btn: Element }
     *
     * Static API:
     *   VtxMediaPicker.open(function(url, id) { ... })
     *   - opens the picker without a button; calls cb on selection.
     */

    // -- Shared overlay builder ------------------------------------------------
    function openPickerOverlay(url) {
        var existing = document.getElementById('vtx-media-picker-overlay');
        if (existing) existing.remove();

        var overlay = document.createElement('div');
        overlay.id  = 'vtx-media-picker-overlay';

        var panel = document.createElement('div');
        panel.className = 'vtx-media-picker-panel';

        var header = document.createElement('div');
        header.className = 'vtx-media-picker-header';
        header.innerHTML = '<span class="vtx-media-picker-title">Media Library</span>';

        var closeBtn = document.createElement('button');
        closeBtn.type      = 'button';
        closeBtn.className = 'vtx-media-picker-close';
        closeBtn.innerHTML = '<i class="pi pi-x"></i>';
        closeBtn.addEventListener('click', function () { overlay.remove(); });

        var body = document.createElement('div');
        body.id        = 'vtx-picker-panel-body';
        body.innerHTML = '<div class="vtx-picker-loading">Loading…</div>';

        header.appendChild(closeBtn);
        panel.appendChild(header);
        panel.appendChild(body);
        overlay.appendChild(panel);
        document.body.appendChild(overlay);

        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) overlay.remove();
        });

        loadPanel(body, url);
    }

    // -- Panel content ---------------------------------------------------------
    // Fetches picker.php into `body` and wires its upload dropzone. Everything
    // else inside the panel is handled by the delegated listeners below, so it
    // keeps working after search, paging and upload reloads.
    function loadPanel(body, url) {
        VtxAjax.get(url, function (ok, html) {
            if (!ok) {
                body.innerHTML = '<p class="vtx-picker-error">Failed to load media library.</p>';
                return;
            }
            body.innerHTML = html;
            Vtx.load(['upload'], function () {
                body.querySelectorAll('[data-vtx-upload]').forEach(function (el) {
                    if (!el._vtxUpload) el._vtxUpload = new VtxUpload({ el: el });
                });
            });
        });
    }

    function panelFor(el) {
        var wrap = el && el.closest ? el.closest('.vtx-media-picker-wrap') : null;
        return wrap ? { wrap: wrap, body: wrap.parentNode } : null;
    }

    function reloadFiltered(panel) {
        var search = panel.wrap.querySelector('#vtx-picker-search');
        var folder = panel.wrap.querySelector('#vtx-picker-folder');
        var qs = new URLSearchParams({
            search:   search ? search.value : '',
            folder:   folder ? folder.value : '',
            selected: panel.wrap.dataset.selected || ''
        });
        loadPanel(panel.body, panel.wrap.dataset.pickerUrl + '?' + qs.toString());
    }

    function bindPanelEvents() {
        var timer;

        document.addEventListener('click', function (e) {
            var panel = panelFor(e.target);
            if (!panel) return;

            var link = e.target.closest('.vtx-picker-page-link');
            if (link) {
                e.preventDefault();
                loadPanel(panel.body, link.href);
                return;
            }

            var item = e.target.closest('.vtx-picker-item');
            if (item && typeof root.__vtxMediaPickerCallback === 'function') {
                root.__vtxMediaPickerCallback(item.dataset.url, item.dataset.id, item.dataset.thumbnailUrl || item.dataset.url);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            var item = e.target.closest ? e.target.closest('.vtx-picker-item') : null;
            if (item) { e.preventDefault(); item.click(); }
        });

        document.addEventListener('input', function (e) {
            if (e.target.id !== 'vtx-picker-search') return;
            var panel = panelFor(e.target);
            clearTimeout(timer);
            timer = setTimeout(function () { if (panel) reloadFiltered(panel); }, 320);
        });

        document.addEventListener('change', function (e) {
            if (e.target.id !== 'vtx-picker-folder') return;
            var panel = panelFor(e.target);
            if (panel) reloadFiltered(panel);
        });

        document.addEventListener('vtx:upload:done', function (e) {
            var panel = panelFor(e.target);
            if (panel) reloadFiltered(panel);
        });
    }

    // -- Instance (button-driven) ----------------------------------------------
    function VtxMediaPicker(opts) {
        // admin.js and module scripts may both initialise the same modal button
        if (opts.btn._vtxMediaPicker) return opts.btn._vtxMediaPicker;
        opts.btn._vtxMediaPicker = this;
        this.btn = opts.btn;
        this._bind();
        if (window.Vtx) Vtx._register('media-picker', this);
    }

    VtxMediaPicker.prototype._bind = function () {
        var self = this;
        var btn  = this.btn;

        btn.addEventListener('click', function (e) {
            e.preventDefault();

            var pickerUrl = (window.VTX_BASE_URL || '') + '/admin/media/picker';

            window.__vtxMediaPickerCallback = function (url, id, thumbnailUrl) {
                self._onSelect(url, id, thumbnailUrl);
                var pickerOverlay = document.getElementById('vtx-media-picker-overlay');
                if (pickerOverlay) pickerOverlay.remove();
                window.__vtxMediaPickerCallback = null;
            };

            openPickerOverlay(pickerUrl);
        });
    };

    VtxMediaPicker.prototype._onSelect = function (url, id, thumbnailUrl) {
        var btn  = this.btn;

        var idInput     = document.getElementById(btn.dataset.targetIdInput     || '');
        var urlInput    = document.getElementById(btn.dataset.targetUrlInput    || '');
        var previewImg  = document.getElementById(btn.dataset.targetPreview     || '');
        var previewWrap = document.getElementById(btn.dataset.targetPreviewWrap || '');

        if (idInput)  idInput.value  = id  || '';
        if (urlInput) urlInput.value = url || '';

        if (previewImg && url) {
            previewImg.src = thumbnailUrl || url;
            if (previewWrap) previewWrap.style.display = '';
        }

        btn.innerHTML = '<i class="pi pi-image"></i> Change Image';
    };

    // -- Static: programmatic open (used by VtxEditor image handler) ----------
    VtxMediaPicker.open = function (onSelectFn) {
        var pickerUrl = (window.VTX_BASE_URL || '') + '/admin/media/picker';

        window.__vtxMediaPickerCallback = function (url, id, thumbnailUrl) {
            onSelectFn(url, id, thumbnailUrl);
            var overlay = document.getElementById('vtx-media-picker-overlay');
            if (overlay) overlay.remove();
            window.__vtxMediaPickerCallback = null;
        };

        openPickerOverlay(pickerUrl);
    };

    // -- Static: load the picker into a caller-owned panel (used by Gallery) ---
    VtxMediaPicker.loadInto = loadPanel;

    if (!root.VtxMediaPicker) bindPanelEvents();
    root.VtxMediaPicker = VtxMediaPicker;

    // Auto-init buttons already in the DOM
    document.querySelectorAll('[data-vtx-media-picker]').forEach(function (btn) {
        if (!btn._vtxMediaPicker) btn._vtxMediaPicker = new VtxMediaPicker({ btn: btn });
    });

}(window));
