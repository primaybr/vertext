/* Theme Customizer - the editor for pages made of sections. The forms follow from the fields of each type (App\Theme\Fields). */
(function () {
    'use strict';

    var root = document.getElementById('tc-editor');
    if (!root) { return; }

    var MAX      = 40;
    var data     = JSON.parse(document.getElementById('tc-editor-data').textContent);
    var revision = data.revision;
    var types    = {};
    var list     = document.getElementById('tc-sections');
    var frame    = document.getElementById('tc-frame');
    var status   = document.getElementById('tc-status');
    var page     = document.getElementById('tc-page');
    var isDirty  = false;
    var ids      = 0;
    data.types.forEach(function (type) { types[type.name] = type; });

    /* -- Small helpers --------------------------------------------- */
    function el(tag, props) {
        var node = document.createElement(tag);
        Object.keys(props || {}).forEach(function (key) {
            if (key === 'text') { node.textContent = props[key]; }
            else if (key === 'class') { node.className = props[key]; }
            else if (props[key] === true) { node.setAttribute(key, ''); }
            else if (props[key] !== false && props[key] !== undefined) { node.setAttribute(key, props[key]); }
        });
        Array.prototype.slice.call(arguments, 2).forEach(function (child) { if (child) { node.appendChild(child); } });
        return node;
    }

    function icon(name) { return el('i', { 'class': 'pi ' + name, 'aria-hidden': 'true' }); }

    function iconButton(name, label, action) {
        var button = el('button', { type: 'button', 'class': 'tc-icon-button', title: label, 'aria-label': label }, icon(name));
        button.addEventListener('click', action);
        return button;
    }

    function defaults(fields) {
        var values = {};
        Object.keys(fields).forEach(function (name) {
            values[name] = Array.isArray(fields[name]['default']) ? fields[name]['default'].slice() : fields[name]['default'];
        });
        return values;
    }

    /* PHP sends a list without fields as [] */
    function fieldsOf(type) { return Array.isArray(type.fields) ? {} : type.fields; }

    function post(action, values, done) {
        var body  = new FormData();
        var token = document.querySelector('meta[name="csrf-token"]') || document.querySelector('input[name="csrf_token"]');
        body.append('csrf_token', token ? (token.content || token.value) : '');
        Object.keys(values).forEach(function (key) { body.append(key, values[key]); });
        VtxAjax.postForm(data.base + '/' + action, body, function (ok, res) { done(ok && res && res.success === true, res || {}); });
    }

    /* -- Order: drag by the handle, or use the buttons -------------- */
    function sortable(container, changed) {
        var dragged = null;
        container.addEventListener('pointerdown', function (e) {
            var handle = e.target.closest('[data-tc-handle]');
            var row    = handle && handle.closest('[data-tc-row]');
            if (row && row.parentNode === container) { row.draggable = true; }
        });
        container.addEventListener('pointerup', function () {
            Array.from(container.children).forEach(function (row) { row.draggable = false; });
        });
        container.addEventListener('dragstart', function (e) {
            if (e.target.parentNode !== container) { return; }
            dragged = e.target;
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', '');
            dragged.classList.add('tc-dragged');
        });
        container.addEventListener('dragover', function (e) {
            if (!dragged) { return; }
            e.preventDefault();
            var after = Array.from(container.children).find(function (row) {
                var box = row.getBoundingClientRect();
                return row !== dragged && e.clientY < box.top + box.height / 2;
            });
            if (after !== dragged.nextElementSibling) { container.insertBefore(dragged, after || null); }
        });
        container.addEventListener('drop', function (e) { if (dragged) { e.preventDefault(); } });
        container.addEventListener('dragend', function () {
            if (!dragged) { return; }
            dragged.draggable = false;
            dragged.classList.remove('tc-dragged');
            dragged = null;
            changed();
        });
    }

    function move(row, by, changed, button) {
        var other = by < 0 ? row.previousElementSibling : row.nextElementSibling;
        if (!other) { return; }
        if (by < 0) { row.parentNode.insertBefore(row, other); } else { row.parentNode.insertBefore(other, row); }
        changed();
        button.focus();
        if (document.activeElement !== button) { row.querySelector(by < 0 ? '[title="Move down"]' : '[title="Move up"]').focus(); } // at the end the button is hidden
    }

    /* -- Fields ----------------------------------------------------- */
    function buildField(name, field, values) {
        if (field.type === 'items') { return buildItems(name, field, values); }

        var id    = 'tc-field-' + (++ids);
        var set   = function (value) { values[name] = value; changed(); };
        var help  = field.help ? el('div', { 'class': 'vtx-help', text: field.help, id: id + '-help' }) : null;
        var about = field.help ? id + '-help' : false;
        var label = el('label', { 'class': 'vtx-label', 'for': id, text: field.label });
        var input;

        if (field.type === 'check') {
            input = el('input', { type: 'checkbox', 'class': 'form-check-input', id: id, 'aria-describedby': about });
            input.checked = values[name];
            input.addEventListener('change', function () { set(input.checked); });
            label.className = '';
            return el('div', { 'class': 'vtx-field' }, el('div', { 'class': 'vtx-field-check' }, input, label), help);
        }
        if (field.type === 'html') { return buildText(name, field, values); }
        if (field.type === 'select') {
            input = el('select', { 'class': 'form-select', id: id, 'aria-describedby': about, 'data-searchable': field.options.length > 12 });
            field.options.forEach(function (option) { input.add(new Option(option[1], option[0], false, String(option[0]) === String(values[name]))); });
            input.addEventListener('change', function () { set(field.options[input.selectedIndex][0]); });
            var select = el('div', { 'class': 'vtx-field' }, label, input, help); // Vtx.Select needs a parent, and load() can call back at once
            Vtx.load(['select'], function () { new Vtx.Select({ el: input }); });
            return select;
        }

        var isLong = field.type === 'textarea';
        input = el(isLong ? 'textarea' : 'input', {
            'class': 'form-control', id: id, 'aria-describedby': about, maxlength: field.max && field.type !== 'number' ? field.max : false,
            type: isLong ? false : { number: 'number', moment: 'datetime-local' }[field.type] || 'text', rows: isLong ? 2 : false,
            min: field.type === 'number' ? field.min : false, max: field.type === 'number' ? field.max : false,
            placeholder: field.type === 'url' ? '/page or https://...' : false
        });
        input.value = values[name];
        input.addEventListener('input', function () { set(field.type === 'number' ? Number(input.value) : input.value); });
        if (field.type !== 'image') { return el('div', { 'class': 'vtx-field' }, label, input, help); }

        var picture = el('img', { alt: '' });
        var show    = function () {
            picture.hidden = !/^(\/(?!\/)|https?:\/\/)/i.test(input.value);
            if (!picture.hidden) { picture.src = input.value; } else { picture.removeAttribute('src'); }
        };
        picture.addEventListener('error', function () { picture.hidden = true; });
        input.placeholder = '/uploads/... or https://...';
        input.addEventListener('input', show);
        show();
        var choose = data.media ? el('button', { type: 'button', 'class': 'btn btn-outline-secondary', text: 'Choose' }) : null;
        if (choose) {
            choose.addEventListener('click', function () {
                Vtx.load(['media-picker'], function () {
                    VtxMediaPicker.open(function (url) { input.value = url; show(); set(url); });
                });
            });
        }
        return el('div', { 'class': 'vtx-field' }, label, el('div', { 'class': 'tc-picture' }, picture, input, choose), help);
    }

    function buildText(name, field, values) {
        var area = el('textarea', { hidden: true });
        var box  = el('div', { 'class': 'tc-text' });
        var node = el('div', { 'class': 'vtx-field' }, el('span', { 'class': 'vtx-label', text: field.label }), el('div', {}, box), area);
        area.value = values[name];
        Vtx.load(['editor', 'media-picker'], function () {
            var isReady = false;
            var editor  = new VtxEditor({ container: box, textarea: area, mediaPicker: data.media, onWordCount: function () {
                if (isReady) { values[name] = area.value; changed(); }
            } });
            if (values[name]) { editor.setHTML(values[name]); }
            var wait = setInterval(function () { // showing the saved text is not a change
                if (editor._quill) { clearInterval(wait); isReady = true; }
            }, 60);
        });
        return node;
    }

    function buildItems(name, field, values) {
        var box  = el('div', { 'class': 'tc-items' });
        var add  = el('button', { type: 'button', 'class': 'btn btn-outline-secondary btn-sm' }, icon('pi-plus'), document.createTextNode(' Add'));
        var sync = function () {
            values[name] = Array.from(box.children).map(function (row) { return row._item; });
            add.disabled = box.children.length >= field.max;
        };
        var update = function () { sync(); changed(); };
        var append = function (item) {
            var row = el('div', { 'class': 'tc-item', 'data-tc-row': true });
            var up  = iconButton('pi-arrow-up', 'Move up', function () { move(row, -1, update, up); });
            var down = iconButton('pi-arrow-down', 'Move down', function () { move(row, 1, update, down); });
            row._item = item;
            row.appendChild(el('div', { 'class': 'tc-item-head' }, el('span', { 'class': 'tc-handle', 'data-tc-handle': true, title: 'Drag to move' }, icon('pi-bars')), el('span', { 'class': 'tc-grow' }), up, down,
                iconButton('pi-trash', 'Remove', function () { row.remove(); update(); add.focus(); })));
            Object.keys(field.fields).forEach(function (key) { row.appendChild(buildField(key, field.fields[key], item)); });
            box.appendChild(row);
            return row;
        };
        values[name].forEach(append);
        sync();
        sortable(box, update);
        add.addEventListener('click', function () {
            var row = append(defaults(field.fields));
            update();
            var first = row.querySelector('input, textarea');
            if (first) { first.focus(); }
        });
        return el('div', { 'class': 'vtx-field' }, el('span', { 'class': 'vtx-label', text: field.label }), box, add);
    }

    function buildFields(section) {
        var fields = fieldsOf(types[section.type]);
        var body   = el('div', { 'class': 'tc-fields' });
        Object.keys(fields).forEach(function (name) { body.appendChild(buildField(name, fields[name], section)); });
        if (!body.children.length) { body.appendChild(el('p', { 'class': 'vtx-help m-0', text: 'This section has nothing to set.' })); }
        return body;
    }

    /* -- Sections --------------------------------------------------- */
    function cards() { return Array.from(list.children); }

    function sections() { return cards().map(function (card) { return card._section; }); }

    function summary(section) {
        var text = section.headline || (section.items && section.items[0] && (section.items[0].headline || section.items[0].title || section.items[0].label)) || '';
        if (text) { return String(text); }
        var field  = ['collection', 'source'].map(function (name) { return fieldsOf(types[section.type])[name]; }).find(Boolean); // tells rows of products apart
        var option = field && field.options.find(function (option) { return String(option[0]) === String(section.collection || section.source); });
        return option ? option[1] : '';
    }

    function open(card, isOpen) {
        cards().forEach(function (other) {
            var shown = other === card && isOpen;
            var body  = other.querySelector('.tc-card-body');
            if (shown && !body.firstChild) { body.appendChild(buildFields(other._section)); }
            body.hidden = !shown;
            other.classList.toggle('tc-open', shown);
            other.querySelector('.tc-card-title').setAttribute('aria-expanded', String(shown));
        });
        tellPreview();
    }

    function buildCard(section) {
        var type  = types[section.type];
        var card  = el('div', { 'class': 'tc-card', 'data-tc-row': true });
        var title = el('button', { type: 'button', 'class': 'tc-card-title', 'aria-expanded': 'false' }, icon(type.icon), el('strong', { text: type.label }), el('small'));
        var up    = iconButton('pi-arrow-up', 'Move up', function () { move(card, -1, changed, up); });
        var down  = iconButton('pi-arrow-down', 'Move down', function () { move(card, 1, changed, down); });
        var head  = el('div', { 'class': 'tc-card-head' }, el('span', { 'class': 'tc-handle', 'data-tc-handle': true, title: 'Drag to move' }, icon('pi-bars')), title, up, down);
        card._section = section;
        title.addEventListener('click', function () { open(card, !card.classList.contains('tc-open')); });

        if (data.required.indexOf(section.type) === -1) {
            var hide = iconButton('pi-eye', 'Hide from visitors', function () {
                if (section.hidden) { delete section.hidden; } else { section.hidden = true; }
                showHidden();
                changed();
            });
            var showHidden = function () {
                hide.firstChild.className = 'pi ' + (section.hidden ? 'pi-eye-off' : 'pi-eye');
                hide.title = section.hidden ? 'Show to visitors' : 'Hide from visitors';
                hide.setAttribute('aria-label', hide.title);
                card.classList.toggle('tc-hidden', !!section.hidden);
            };
            showHidden();
            head.appendChild(hide);
            head.appendChild(iconButton('pi-trash', 'Remove', function () {
                vtxConfirmModal({ title: 'Remove Section', message: 'Remove "' + type.label + '" and what you entered in it?', confirmLabel: 'Remove', onConfirm: function () {
                    card.remove();
                    changed();
                } });
            }));
        }
        card.appendChild(head);
        card.appendChild(el('div', { 'class': 'tc-card-body', hidden: true }));
        return card;
    }

    function refresh() {
        cards().forEach(function (card) { if (!data.single) { card.querySelector('.tc-card-title small').textContent = summary(card._section); } });
        if (data.single) { return; }
        var present = sections().map(function (section) { return section.type; });
        document.getElementById('tc-empty').hidden = present.length > 0;
        document.querySelectorAll('[data-tc-type]').forEach(function (button) {
            var type = types[button.dataset.tcType];
            button.disabled = present.length >= MAX || (type.once && present.indexOf(type.name) !== -1);
        });
    }

    if (data.single) {
        data.sections.forEach(function (section) {
            var body = buildFields(section);
            body.classList.add('vtx-panel-body');
            body._section = section;
            list.appendChild(body);
        });
    } else {
        var menu = document.getElementById('tc-types');
        var add  = document.getElementById('tc-add');
        data.types.forEach(function (type) {
            var button = el('button', { type: 'button', 'data-tc-type': type.name }, icon(type.icon), document.createTextNode(type.label));
            button.addEventListener('click', function () {
                var section = Object.assign({ type: type.name }, defaults(fieldsOf(type)));
                var card    = buildCard(section);
                var current = list.querySelector('.tc-open');
                list.insertBefore(card, current ? current.nextElementSibling : null);
                menu.hidden = true;
                add.setAttribute('aria-expanded', 'false');
                changed();
                open(card, true);
                card.querySelector('.tc-card-title').focus();
                card.scrollIntoView({ block: 'nearest' });
            });
            menu.appendChild(button);
        });
        add.addEventListener('click', function () {
            menu.hidden = !menu.hidden;
            add.setAttribute('aria-expanded', String(!menu.hidden));
        });
        data.sections.forEach(function (section) { list.appendChild(buildCard(section)); });
        sortable(list, changed);
    }
    refresh();

    /* -- Preview: unsaved sections wait in the session of this person */
    var timer   = null;
    var request = 0;

    function changed() {
        isDirty = true;
        refresh();
        status.textContent = 'Updating...';
        clearTimeout(timer);
        timer = setTimeout(function () {
            var mine = ++request;
            post('stage', { sections: JSON.stringify(sections()) }, function (ok) {
                if (mine !== request) { return; }
                if (ok) { reload(); } else { status.textContent = 'The preview could not be updated.'; }
            });
        }, 400);
    }

    function reload() {
        frame.contentWindow.location.replace(data.base + '/preview?page=' + encodeURIComponent(page ? page.value : ''));
    }

    function tellPreview() {
        if (data.single) { return; }
        frame.contentWindow.postMessage({ tcShow: cards().findIndex(function (card) { return card.classList.contains('tc-open'); }) }, window.location.origin);
    }

    frame.addEventListener('load', function () {
        status.textContent = '';
        tellPreview();
    });
    window.addEventListener('message', function (e) {
        if (e.source !== frame.contentWindow || e.origin !== window.location.origin || !e.data || typeof e.data.tcSection !== 'number') { return; }
        var card = cards()[e.data.tcSection];
        if (card && !data.single) {
            open(card, true);
            card.scrollIntoView({ block: 'nearest' });
        }
    });
    if (page) { page.addEventListener('change', reload); }

    var stage = document.getElementById('tc-stage');
    var width = 1280;
    function fit() {
        var scale = Math.min(1, stage.clientWidth / width);
        frame.style.width     = width + 'px';
        frame.style.height    = stage.clientHeight / scale + 'px';
        frame.style.transform = 'translateX(' + Math.max(0, (stage.clientWidth - width * scale) / 2) + 'px) scale(' + scale + ')';
    }
    root.querySelectorAll('[data-tc-width]').forEach(function (button, i, all) {
        button.addEventListener('click', function () {
            all.forEach(function (other) { other.setAttribute('aria-pressed', String(other === button)); });
            width = Number(button.dataset.tcWidth);
            fit();
        });
    });
    new ResizeObserver(fit).observe(stage);
    fit();

    /* -- Saving ----------------------------------------------------- */
    var draft   = document.getElementById('tc-draft');
    var publish = document.getElementById('tc-publish');
    var discard = document.getElementById('tc-discard');
    var state   = document.getElementById('tc-state');

    function save(action) {
        var sent = JSON.stringify(sections());
        draft.disabled = publish.disabled = true;
        post(action, { sections: sent, revision: revision }, function (ok, res) {
            draft.disabled = publish.disabled = false;
            Phuse.toast(res.message || 'This could not be saved. Try again.', ok ? 'success' : 'error');
            if (!ok) { return; }
            revision          = res.revision;
            isDirty           = JSON.stringify(sections()) !== sent;
            state.className   = 'vtx-tag ' + (res.state === 'draft' ? 'warning' : 'success');
            state.textContent = res.state === 'draft' ? 'Draft, not published' : 'Published';
            discard.hidden    = res.state !== 'draft';
        });
    }
    draft.addEventListener('click', function () { save('draft'); });
    publish.addEventListener('click', function () { save('publish'); });

    function leave(action, values) {
        post(action, values, function (ok, res) {
            Phuse.toast(res.message || 'This did not work. Try again.', ok ? 'success' : 'error');
            if (ok) {
                isDirty = false;
                window.location.href = res.redirect;
            }
        });
    }
    discard.addEventListener('click', function () {
        vtxConfirmModal({ title: 'Discard Draft', message: 'Go back to what visitors see? The draft is lost.', confirmLabel: 'Discard', onConfirm: function () { leave('discard', { revision: revision }); } });
    });

    var file = document.getElementById('tc-import-file');
    document.getElementById('tc-import').addEventListener('click', function () { file.click(); });
    file.addEventListener('change', function () {
        if (!file.files.length) { return; }
        file.files[0].text().then(function (text) {
            file.value = '';
            vtxConfirmModal({ title: 'Import', message: 'The pages in the file become drafts, in place of the drafts there are now. Visitors see them once you publish them.', confirmLabel: 'Import', confirmClass: 'btn-primary',
                onConfirm: function () { leave('import', { file: text }); } });
        });
    });

    document.addEventListener('vtx:crud:success', function () { isDirty = false; }); // an earlier version takes the place of what was typed
    window.addEventListener('beforeunload', function (e) { if (isDirty) { e.preventDefault(); } });
}());
