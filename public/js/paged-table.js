/*
 * A long table printed on several pages, with its whole heading on every page. Chrome repeats a
 * table heading on each page only while it is short (about a quarter of the page): the paysheet
 * with details has a much taller one, so it came only on page 1. Here the rows are put into one
 * table per page, each with its own copy of the heading. Used by the paysheet's Print
 * (js/payroll-ajax.js) and its PDF (payroll/paysheet-pdf.blade.php, which includes this file).
 *
 * pageHeight: printable height of a page in CSS pixels, before the page zoom (see zoom).
 */
window.splitTableIntoPages = function (doc, table, pageHeight, zoom) {
    'use strict';
    if (!table || !table.tHead || !table.tBodies.length) {
        return 0;
    }
    // Room on a page for the rows, in the table's own (un-zoomed) pixels, with a little to spare.
    var room = (pageHeight / (zoom || 1)) * 0.99;
    var head = table.tHead.getBoundingClientRect().height;
    var rows = Array.prototype.slice.call(table.tBodies[0].rows);
    if (!rows.length || head > room * 0.7) {
        return 0;
    }
    var pages = [];
    var spare = [];
    var heights = rows.map(function (row) {
        return row.getBoundingClientRect().height;
    });
    var current = [];
    var used = head;
    rows.forEach(function (row, rowIndex) {
        var height = heights[rowIndex];
        if (current.length && used + height > room) {
            pages.push(current);
            spare.push(room - used);
            current = [];
            used = head;
        }
        current.push(row);
        used += height;
    });
    if (current.length) {
        pages.push(current);
    }
    if (pages.length < 2) {
        return pages.length;
    }
    // Every page the same column widths as the whole table had.
    var widths = Array.prototype.map.call(rows[0].cells, function (cell) {
        return cell.getBoundingClientRect().width;
    });
    pages.forEach(function (pageRows, index) {
        var part = table.cloneNode(false);
        part.appendChild(table.tHead.cloneNode(true));
        var body = doc.createElement('tbody');
        // A full page: the room left is shared by its rows, so the sheet ends at the bottom margin (not the last page).
        var extra = index < pages.length - 1 ? spare[index] / pageRows.length : 0;
        pageRows.forEach(function (row) {
            if (extra > 0) {
                row.style.height = (heights[rows.indexOf(row)] + extra) + 'px';
            }
            body.appendChild(row);
        });
        part.appendChild(body);
        if (index === pages.length - 1 && table.tFoot) {
            part.appendChild(table.tFoot.cloneNode(true));
        }
        part.style.tableLayout = 'fixed';
        part.style.width = table.getBoundingClientRect().width + 'px';
        var cols = doc.createElement('colgroup');
        widths.forEach(function (width) {
            var col = doc.createElement('col');
            col.style.width = width + 'px';
            cols.appendChild(col);
        });
        part.insertBefore(cols, part.firstChild);
        if (index < pages.length - 1) {
            part.style.breakAfter = 'page';
            part.style.pageBreakAfter = 'always';
        }
        table.parentNode.insertBefore(part, table);
    });
    table.parentNode.removeChild(table);
    return pages.length;
};

/*
 * The paysheet laid out for the page picked: as wide as that page (not the print window), smaller
 * only if it would not fit, and "Page 1 of 4" written in the heading of every page, which also
 * works in an older Chrome that cannot print a page number by itself.
 *
 * pageWidth, pageHeight: printable size of a page in CSS pixels.
 */
window.fitPaysheetToPage = function (doc, table, pageWidth, pageHeight) {
    'use strict';
    if (!table) {
        return;
    }
    // Rows are measured at the width they print at (in a narrower window the text wraps and they look taller).
    // A few pixels to spare, so the right border of the last column is not cut.
    var room = pageWidth - 4;
    table.style.width = room + 'px';
    var needed = table.getBoundingClientRect().width;
    var zoom = needed > room ? Math.floor((room / needed) * 1000) / 1000 : 1;
    var pages = window.splitTableIntoPages(doc, table, pageHeight, zoom);
    if (pages === 0) {
        // Not split (the heading takes most of the page): the page count is known only to the browser.
        var style = doc.createElement('style');
        style.textContent = '@page{@top-right{content:"Page " counter(page) " of " counter(pages);font-family:Arial,Helvetica,sans-serif;font-size:9px;color:#555}}';
        doc.head.appendChild(style);
    }
    Array.prototype.forEach.call(doc.querySelectorAll('[data-page-number]'), function (node, index) {
        node.textContent = pages === 0 ? '' : 'Page ' + (index + 1) + ' of ' + pages;
    });
    if (zoom < 1) {
        doc.body.style.zoom = zoom;
    }
};
