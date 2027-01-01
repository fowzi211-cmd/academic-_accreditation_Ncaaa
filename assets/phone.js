// Prepares the tables of older pages for phones: every cell learns the name of its column.
// How a table looks is decided in phone.css, so nothing changes on a wide screen.
(function () {
    'use strict';
    if (document.body.classList.contains('documents')) return;
    document.querySelectorAll('table').forEach(function (table) {
        var rows = Array.from(table.rows), head = rows[0];
        // Name, value, name, value: on a phone each name keeps only its own value beside it.
        if (rows.length && rows.every(function (row) { return Array.from(row.cells).every(function (c, i) { return c.tagName === (i % 2 ? 'TD' : 'TH') && c.rowSpan === 1; }) && row.cells.length % 2 === 0; })) return table.classList.add('phone-pairs');
        if (!head || rows.length < 2 || head.cells.length < 4) return;
        var names = Array.from(head.cells);
        if (names.some(function (c) { return c.tagName !== 'TH' || c.colSpan > 1 || c.rowSpan > 1; })) return;
        // Merged cells would end up under the wrong name. One cell across the whole table is a message.
        var plain = rows.slice(1).every(function (row) {
            return row.cells.length === 1 || (row.cells.length === names.length && Array.from(row.cells).every(function (c) { return c.colSpan === 1 && c.rowSpan === 1; }));
        });
        if (!plain) return;
        head.classList.add('phone-head');
        rows.slice(1).forEach(function (row) {
            if (row.cells.length === 1) return row.cells[0].classList.add('phone-wide');
            Array.from(row.cells).forEach(function (cell, i) {
                var text = cell.textContent.trim(), control = cell.querySelector('a.btn,button,input:not([type=hidden]),select,textarea,img,form');
                cell.dataset.label = names[i].textContent.trim();
                if (text === '' && !control) cell.classList.add('phone-empty');
                else if (control || text.length > 45 || cell.querySelectorAll('a').length > 1) cell.classList.add('phone-wide');
            });
        });
        table.classList.add('phone-cards');
    });
})();
