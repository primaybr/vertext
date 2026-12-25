/* Vertext CMS - VtxLines Component v1.0.0
 *
 * A table of input rows that can grow and shrink, with totals:
 *
 *   <div data-vtx-lines data-decimal="," data-thousands="." data-decimals="0">
 *     <table>
 *       <tbody data-lines-body><tr data-line>...<button type="button" data-line-remove></tr></tbody>
 *       <tfoot><tr><td data-line-total="debit"></td><td data-line-difference="debit,credit"></td></tr></tfoot>
 *     </table>
 *     <button type="button" data-line-add>Add line</button>
 *     <template data-line-template><tr data-line>...</tr></template>
 *   </div>
 *
 * <td data-line-amount="net" data-amount-of="quantity,unit_price,discount"> shows quantity * price
 * less a percentage, taken from the fields of its row, and counts towards the total "net".
 *
 * Inputs that count towards a total carry data-line-field="debit". Name inputs "debit[]", so
 * that the server receives one list per column. Totals are for the eye only; the server adds up itself.
 */
(function () {
    'use strict';

    var SCALE = 4; // digits kept while adding, as in the database

    function VtxLines(opts) {
        var root = opts && opts.el;
        if (!root || root._vtxLines) return root ? root._vtxLines : undefined;

        var body      = root.querySelector('[data-lines-body]');
        var template  = root.querySelector('[data-line-template]');
        var decimal   = root.dataset.decimal || '.';
        var thousands = root.dataset.thousands || '';
        var decimals  = parseInt(root.dataset.decimals || '2', 10);
        var minimum   = parseInt(root.dataset.min || '1', 10);

        /* "1.234,5" => 12345000n, or null when it is not a number */
        function parse(text) {
            text = text.trim();
            if (thousands) text = text.split(thousands).join('');
            text = text.replace(decimal, '.');
            var match = /^(-?)(\d+)(?:\.(\d{1,4}))?$/.exec(text);
            if (!match) return text === '' ? 0n : null;
            var value = BigInt(match[2] + (match[3] || '').padEnd(SCALE, '0'));
            return match[1] ? -value : value;
        }

        function format(value) {
            var sign    = value < 0n ? '-' : '';
            var digits  = String(value < 0n ? -value : value).padStart(SCALE + 1, '0');
            var integer = digits.slice(0, -SCALE).replace(/\B(?=(\d{3})+$)/g, thousands);
            return sign + integer + (decimals ? decimal + digits.slice(-SCALE).slice(0, decimals) : '');
        }

        /* quantity * price * (100 - discount) / 100, rounded to the currency */
        function amount(cell) {
            var values = cell.dataset.amountOf.split(',').map(function (field) {
                var input = cell.closest('[data-line]').querySelector('[data-line-field="' + field + '"]');
                return input ? parse(input.value) || 0n : 0n;
            });
            var unit   = 10n ** BigInt(SCALE - decimals);
            var exact  = values[0] * values[1] * (1000000n - (values[2] || 0n));  // 4 + 4 + 6 digits after the point
            var scale  = 10n ** 10n * unit;
            return exact < 0n ? 0n : (exact + scale / 2n) / scale * unit;
        }

        function sum(field) {
            var total = 0n;
            body.querySelectorAll('[data-line-amount="' + field + '"]').forEach(function (cell) {
                var value = amount(cell);
                cell.textContent = value === 0n ? '' : format(value);
                total += value;
            });
            body.querySelectorAll('[data-line-field="' + field + '"]').forEach(function (input) {
                var value = parse(input.value);
                input.classList.toggle('is-invalid', value === null);
                if (value !== null) total += value;
            });
            return total;
        }

        function update() {
            root.querySelectorAll('[data-line-total]').forEach(function (el) {
                el.textContent = format(sum(el.dataset.lineTotal));
            });
            root.querySelectorAll('[data-line-difference]').forEach(function (el) {
                var fields = el.dataset.lineDifference.split(',');
                var value  = sum(fields[0]) - sum(fields[1]);
                el.textContent = value === 0n ? '' : 'Difference ' + format(value < 0n ? -value : value);
            });
        }

        function enhance(row) {
            var selects = row.querySelectorAll('[data-vtx-select]');
            if (!selects.length) return;
            Vtx.load(['select'], function () {
                selects.forEach(function (el) { if (!el._vtxSelect) new Vtx.Select({ el: el }); });
            });
        }

        function add() {
            var row = template.content.firstElementChild.cloneNode(true);
            body.appendChild(row);
            enhance(row);
            update();
            return row;
        }

        function remove(row) {
            row.querySelectorAll('select').forEach(function (el) { if (el._vtxSelect) el._vtxSelect.destroy(); });
            row.remove();
            while (body.querySelectorAll('[data-line]').length < minimum) add();
            update();
        }

        root.addEventListener('click', function (e) {
            var button = e.target.closest('[data-line-add], [data-line-remove]');
            if (!button) return;
            if (button.hasAttribute('data-line-add')) {
                var first = add().querySelector('button, input, select');
                if (first) first.focus();
            } else {
                remove(button.closest('[data-line]'));
            }
        });
        root.addEventListener('input', update);

        while (body.querySelectorAll('[data-line]').length < minimum) add();
        update();

        var self = { el: root, add: add, remove: remove, update: update };
        root._vtxLines = self;
        Vtx._register('lines', self);
        return self;
    }

    VtxLines.version = '1.0.0';
    window.Vtx.Lines = VtxLines;

    document.querySelectorAll('[data-vtx-lines]').forEach(function (el) { new VtxLines({ el: el }); });
}());
