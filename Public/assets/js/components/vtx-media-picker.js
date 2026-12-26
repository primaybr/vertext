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
     * A list of images, with buttons to order and remove them, is a <div> with:
     *   data-vtx-media-list
     *   data-name="images[]"                  name of the hidden input with the id of each image
     *   data-max="12"                         how many there can be; with 1, a new image takes the place of the old one
     * It holds one [data-media-item] per image, with an <img> and that input, and a [data-media-add] button.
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

    // -- Static: a list of images ----------------------------------------------
    VtxMediaPicker.list = function (el) {
        if (el._vtxMediaList) return;
        el._vtxMediaList = true;

        var addButton = el.querySelector('[data-media-add]');
        var max       = parseInt(el.dataset.max || '1', 10);

        function items() { return Array.prototype.slice.call(el.querySelectorAll('[data-media-item]')); }

        function button(icon, label, action) {
            var btn = document.createElement('button');
            btn.type       = 'button';
            btn.title      = label;
            btn.setAttribute('aria-label', label);
            btn.dataset.mediaAction = action;
            var ico = document.createElement('i');
            ico.className = 'pi pi-' + icon;
            btn.appendChild(ico);
            return btn;
        }

        function equip(item) {
            var bar = document.createElement('div');
            bar.className = 'vtx-media-list-bar';
            if (max > 1) {
                bar.appendChild(button('chevron-left', 'Move left', 'left'));
                bar.appendChild(button('chevron-right', 'Move right', 'right'));
            }
            bar.appendChild(button('x', 'Remove', 'remove'));
            item.appendChild(bar);
        }

        function update() {
            var all = items();
            all.forEach(function (item, i) {
                var left  = item.querySelector('[data-media-action=left]');
                var right = item.querySelector('[data-media-action=right]');
                if (left)  left.disabled  = i === 0;
                if (right) right.disabled = i === all.length - 1;
            });
            addButton.hidden = max > 1 && all.length >= max;
        }

        function add(url, id, thumbnailUrl) {
            var known = items().some(function (item) { return item.querySelector('input').value === id; });
            if (known) return;
            if (max === 1) items().forEach(function (item) { item.remove(); });

            var item  = document.createElement('div');
            item.className = 'vtx-media-list-item';
            item.setAttribute('data-media-item', '');
            var img   = document.createElement('img');
            img.src   = thumbnailUrl || url;
            img.alt   = '';
            var input = document.createElement('input');
            input.type  = 'hidden';
            input.name  = el.dataset.name;
            input.value = id;
            item.appendChild(img);
            item.appendChild(input);
            equip(item);
            el.insertBefore(item, addButton);
            update();
        }

        addButton.addEventListener('click', function () { VtxMediaPicker.open(add); });
        el.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-media-action]');
            if (!btn) return;
            var item = btn.closest('[data-media-item]');
            if (btn.dataset.mediaAction === 'remove') item.remove();
            if (btn.dataset.mediaAction === 'left')   item.parentNode.insertBefore(item, item.previousElementSibling);
            if (btn.dataset.mediaAction === 'right')  item.parentNode.insertBefore(item.nextElementSibling, item);
            update();
            if (item.isConnected && !btn.disabled) btn.focus();
        });

        items().forEach(equip);
        update();
    };

    // -- Static: load the picker into a caller-owned panel (used by Gallery) ---
    VtxMediaPicker.loadInto = loadPanel;

    if (!root.VtxMediaPicker) bindPanelEvents();
    root.VtxMediaPicker = VtxMediaPicker;

    // Auto-init buttons already in the DOM
    document.querySelectorAll('[data-vtx-media-picker]').forEach(function (btn) {
        if (!btn._vtxMediaPicker) btn._vtxMediaPicker = new VtxMediaPicker({ btn: btn });
    });
    document.querySelectorAll('[data-vtx-media-list]').forEach(VtxMediaPicker.list);

}(window));
