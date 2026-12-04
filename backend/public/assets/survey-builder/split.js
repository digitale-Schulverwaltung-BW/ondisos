// The handle between the left column of the builder (live preview or structure tree) and the properties (3.2.2).
//
// Dragging it (mouse, pen, touch) or the arrow keys on it set the width of the left column in percent of the builder;
// a double click goes back to the default. Each view keeps its own width (the preview likes it wider than the tree), in
// localStorage of this browser. Below the breakpoint of builder.css the columns stack and the handle is hidden.

export const SPLIT = { defaults: { tree: 42, preview: 55 }, min: 25, max: 70, step: 2 };
const KEY = 'ondisos.builder.split.';

/** A width in percent within the limits, rounded to a tenth; anything that is not a number gives null. */
export function clampSplit(value) {
    const n = Number(value);
    if (value === null || value === '' || !Number.isFinite(n)) { return null; }
    return Math.round(Math.min(SPLIT.max, Math.max(SPLIT.min, n)) * 10) / 10;
}

/** The width for a view: the stored one if it is usable, otherwise the view's default. */
export function splitFor(view, stored) {
    return clampSplit(stored) ?? SPLIT.defaults[view] ?? SPLIT.defaults.tree;
}

/** The width that a key press asks for, or null for a key the handle does not use. */
export function splitAfterKey(current, key) {
    if (key === 'ArrowLeft') { return clampSplit(current - SPLIT.step); }
    if (key === 'ArrowRight') { return clampSplit(current + SPLIT.step); }
    if (key === 'Home') { return SPLIT.min; }
    if (key === 'End') { return SPLIT.max; }
    return null;
}

function storage() {
    try { return window.localStorage; } catch (e) { return null; } // blocked storage: widths last for the page only
}

/**
 * @param {object} o
 * @param {HTMLElement} o.main    the grid (.sb-main): gets --sb-split
 * @param {HTMLElement} o.handle  the separator between the columns
 * @param {() => string} o.view   the current view: 'tree' | 'preview'
 */
export function createSplitter({ main, handle, view }) {
    const store = storage();
    const memory = {};
    let current = SPLIT.defaults.tree;

    const read = (v) => { try { return store?.getItem(KEY + v) ?? memory[v] ?? null; } catch (e) { return memory[v] ?? null; } };
    const write = (v, value) => {
        memory[v] = String(value);
        try { store?.setItem(KEY + v, String(value)); } catch (e) { /* full or blocked */ }
    };

    function set(value, save = false) {
        current = value;
        main.style.setProperty('--sb-split', `${value}%`);
        handle.setAttribute('aria-valuenow', String(Math.round(value)));
        if (save) { write(view(), value); }
    }

    handle.setAttribute('aria-valuemin', String(SPLIT.min));
    handle.setAttribute('aria-valuemax', String(SPLIT.max));

    handle.addEventListener('pointerdown', (event) => {
        if (event.button !== 0) { return; }
        event.preventDefault();
        handle.setPointerCapture(event.pointerId);
        main.classList.add('sb-resizing'); // the preview frame must not swallow the pointer while it passes over it
        const box = main.getBoundingClientRect();
        const move = (e) => {
            const value = clampSplit(((e.clientX - box.left) / box.width) * 100);
            if (value !== null) { set(value); }
        };
        const end = () => {
            main.classList.remove('sb-resizing');
            handle.removeEventListener('pointermove', move);
            handle.removeEventListener('pointerup', end);
            handle.removeEventListener('pointercancel', end);
            write(view(), current);
        };
        handle.addEventListener('pointermove', move);
        handle.addEventListener('pointerup', end);
        handle.addEventListener('pointercancel', end);
    });
    handle.addEventListener('keydown', (event) => {
        const value = splitAfterKey(current, event.key);
        if (value === null) { return; }
        event.preventDefault();
        set(value, true);
    });
    handle.addEventListener('dblclick', () => set(SPLIT.defaults[view()] ?? SPLIT.defaults.tree, true));

    return {
        /** Shows the width of the current view (after switching views). */
        apply() { set(splitFor(view(), read(view()))); },
        get: () => current,
    };
}
