// Data tables (.table-scroll > .table), wired once for every page.
//
// - Cards: when a scroller has less room than its table's --table-min (640px
//   if none is set), it is marked data-cards and app.scss lays each row out
//   as a card instead of scrolling sideways.
// - Labels: each body cell gets data-label (its column's header) and
//   data-cell (and data-empty when it has nothing to show), which the card
//   layout uses: "lead" cells (tick, photo) sit beside the "main" cell, "field"
//   cells follow as label and value, "end" cells (buttons) close the card.
//   The main column is the header marked data-main, or else the first one
//   with a visible label and no column-* width.
// - Resizing: on a .table-fixed table, drag the right edge of a header to
//   resize its column; double-click the edge to reset it. Widths are kept in
//   this browser per table (see keyOf).
// - Hover: text cut short with "…" shows in full as a tooltip.
//
// Tables marked .table-matrix (grids such as the permissions table) keep
// their own layout and are left alone.
//
// Livewire replaces attributes the server did not send, so all of this is
// applied again whenever a table changes.

const TABLES = '.table-scroll > .table:not(.table-matrix)';
const MAIN_MIN = 160;
const COLUMN_MIN = 48;
const EDGE = 8;

const headerCells = (table) => [...(table.tHead?.rows[table.tHead.rows.length - 1]?.cells ?? [])];

const labelOf = (th) => {
    const copy = th.cloneNode(true);
    copy.querySelectorAll('.visually-hidden').forEach((hidden) => hidden.remove());
    return copy.textContent.trim().replace(/\s+/g, ' ');
};

const nameOf = (th) => th.textContent.trim().replace(/\s+/g, ' ');

const mainIndex = (headers) => {
    const marked = headers.findIndex((th) => th.hasAttribute('data-main'));
    if (marked >= 0) return marked;
    const plain = headers.findIndex((th) => labelOf(th) && ![...th.classList].some((name) => name.startsWith('column-')));
    return plain >= 0 ? plain : headers.findIndex((th) => labelOf(th));
};

const set = (element, name, value) => {
    if (element.getAttribute(name) !== value) element.setAttribute(name, value);
};

function label(table) {
    const headers = headerCells(table);
    if (!headers.length) return;
    const labels = headers.map(labelOf);
    const main = mainIndex(headers);

    for (const body of table.tBodies) {
        for (const row of body.rows) {
            let column = 0;
            for (const cell of row.cells) {
                const span = cell.colSpan || 1;
                let role = 'span';
                if (span === 1 && cell.tagName === 'TD') {
                    if (column === main) role = 'main';
                    else if (labels[column]) role = 'field';
                    else role = column < main ? 'lead' : 'end';
                }
                set(cell, 'data-cell', role);
                if (role === 'field') set(cell, 'data-label', labels[column]);
                const empty = !cell.textContent.trim() && !cell.querySelector('input, select, button, img, svg');
                if (empty !== cell.hasAttribute('data-empty')) cell.toggleAttribute('data-empty', empty);
                column += span;
            }
        }
    }
}

// Resizing ------------------------------------------------------------------

// Widths are kept per table under a name taken from its classes: the
// scroller's *-table class, else another class of the scroller, else the
// table's own *-table class. If storage refuses, or a table has no such
// name, they are kept in memory until the page is left, so a column never
// snaps back when it is let go.
const keyOf = (table) => {
    const scroller = [...table.parentElement.classList].filter((name) => name !== 'table-scroll');
    const own = scroller.find((name) => name.endsWith('-table'))
        ?? scroller[0]
        ?? [...table.classList].find((name) => name.endsWith('-table'));
    return own ? `stockr.columns.${own}` : null;
};

const memory = new WeakMap();

const saved = (table) => {
    if (memory.has(table)) return { ...memory.get(table) };
    const key = keyOf(table);
    try {
        return key ? JSON.parse(localStorage.getItem(key)) ?? {} : {};
    } catch {
        return {};
    }
};

const save = (table, widths) => {
    memory.set(table, widths);
    const key = keyOf(table);
    if (!key) return;
    try {
        if (Object.keys(widths).length) localStorage.setItem(key, JSON.stringify(widths));
        else localStorage.removeItem(key);
    } catch {
        // Private windows may refuse storage; memory keeps the widths.
    }
};

const resizable = (table) => table.classList.contains('table-fixed');
let dragging = null;

const setWidth = (th, width) => {
    const value = width ? `${width}px` : '';
    if (th.style.width !== value) th.style.width = value;
};

// Wider columns widen the table, which then scrolls, rather than squeezing
// the main column to nothing.
const setMinimum = (table, custom) => {
    const headers = headerCells(table);
    const main = mainIndex(headers);
    const fixed = headers.reduce((sum, th, index) => sum + (index === main ? 0 : th.offsetWidth), 0);
    const value = custom ? `${fixed + MAIN_MIN}px` : '';
    if (table.style.minWidth !== value) table.style.minWidth = value;
};

function size(table) {
    if (!resizable(table) || table === dragging) return;
    const headers = headerCells(table);
    const main = mainIndex(headers);
    const widths = saved(table);

    headers.forEach((th, index) => {
        if (index !== main && labelOf(th)) set(th, 'data-resize', '');
        setWidth(th, widths[nameOf(th)]);
    });
    setMinimum(table, Object.keys(widths).length > 0);
}

const onEdge = (event) => {
    const th = event.target.closest?.('th[data-resize]');
    if (!th || !th.closest(TABLES)) return null;
    const box = th.getBoundingClientRect();
    return box.right - event.clientX <= EDGE ? th : null;
};

document.addEventListener('pointerdown', (event) => {
    if (event.button !== 0) return;
    const th = onEdge(event);
    if (!th) return;

    event.preventDefault();
    const table = th.closest('table');
    const name = nameOf(th);
    const start = event.clientX;
    const from = th.offsetWidth;
    let width = from;
    dragging = table;
    th.setPointerCapture(event.pointerId);
    document.documentElement.classList.add('resizing-column');

    const move = (moved) => {
        width = Math.max(COLUMN_MIN, Math.round(from + moved.clientX - start));
        setWidth(th, width);
        setMinimum(table, true);
    };

    const stop = () => {
        th.removeEventListener('pointermove', move);
        document.documentElement.classList.remove('resizing-column');
        dragging = null;
        if (width !== from) save(table, { ...saved(table), [name]: width });
        size(table);
    };

    th.addEventListener('pointermove', move);
    th.addEventListener('pointerup', stop, { once: true });
    th.addEventListener('pointercancel', stop, { once: true });
});

document.addEventListener('dblclick', (event) => {
    const th = onEdge(event);
    if (!th) return;
    const table = th.closest('table');
    const widths = saved(table);
    delete widths[nameOf(th)];
    save(table, widths);
    size(table);
});

// Full text on hover --------------------------------------------------------

document.addEventListener('pointerover', (event) => {
    const cell = event.target.closest?.('td, th');
    if (!cell || !cell.closest('.table-scroll')) return;

    for (let element = event.target; element && element !== cell.parentElement; element = element.parentElement) {
        if (element.hasAttribute('title')) return;
        if (element.scrollWidth > element.clientWidth + 1) {
            const text = element.innerText.trim();
            if (text) element.setAttribute('title', text);
            return;
        }
    }
});

// Cards ---------------------------------------------------------------------

const CARDS_BELOW = 640;

function layout(scroller, table) {
    const minimum = parseFloat(getComputedStyle(table).getPropertyValue('--table-min')) || CARDS_BELOW;
    const cards = scroller.clientWidth > 0 && scroller.clientWidth < minimum;
    if (cards !== scroller.hasAttribute('data-cards')) scroller.toggleAttribute('data-cards', cards);
}

const resized = new ResizeObserver((entries) => entries.forEach((entry) => {
    const table = entry.target.querySelector(':scope > .table');
    if (table) layout(entry.target, table);
}));

// Keep every table up to date -----------------------------------------------

const refresh = (table) => {
    const scroller = table.parentElement;
    resized.observe(scroller);
    layout(scroller, table);
    label(table);
    size(table);
};

const pending = new Set();
let queued = false;

const observer = new MutationObserver((records) => {
    for (const record of records) {
        const target = record.target.nodeType === 1 ? record.target : record.target.parentElement;
        const table = target?.matches('.table-scroll') ? target.querySelector(':scope > .table') : target?.closest('table');
        if (table?.matches(TABLES)) pending.add(table);
        for (const node of record.addedNodes) {
            if (node.nodeType === 1) node.querySelectorAll?.(TABLES).forEach((found) => pending.add(found));
        }
    }
    if (!queued && pending.size) {
        queued = true;
        queueMicrotask(() => {
            queued = false;
            const tables = [...pending];
            pending.clear();
            tables.forEach(refresh);
        });
    }
});

const start = () => {
    document.querySelectorAll(TABLES).forEach(refresh);
    observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['data-cards', 'data-cell', 'data-empty', 'data-label', 'data-resize', 'style'], characterData: true });
};

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
else start();

// wire:navigate swaps in a new body.
document.addEventListener('livewire:navigated', () => {
    observer.disconnect();
    start();
});
