// Live preview (AP4a), the editor's side: sends the preview the text after every change and the element selected in the
// tree, and hands back what was clicked in the preview. A preview is either embedded in the editor (the tab "Vorschau",
// a frame of form_preview_live.php?embed=1, 3.2.3) or a window of its own (the button "Eigenes Fenster"); both at once
// is fine, each gets every text.
//
// The preview page checks every text with the server before its sandboxed frame renders it; the editor sends whatever is
// in the text area. Change detection: the text area always holds the current text (the builder writes it, the code
// editor keeps it up to date without an event), so while a preview is connected the link compares it a few times per
// second and sends it once it has been quiet for SEND_DELAY ms. Undo, the JSON tab and the builder all arrive the same way.
//
// Who may talk to whom: messages are only accepted from the editor's own origin, for this form, and from a window this
// page opened (its `opener` is this window, which also holds after the editor was reloaded) or from the embedded frame.

import { message, isMessage } from './live-targets.js';

const SEND_DELAY = 300;
const POLL = 150;
const SHOW_DELAY = 120;

/**
 * @param {object} o
 * @param {HTMLElement} o.button     the button for the window of its own (data-url, data-window, data-form)
 * @param {HTMLTextAreaElement} o.area the survey text
 * @param {(target: object) => void} o.onPick  an element was clicked in the preview
 * @param {(state: string) => void} [o.onState] 'connected' | 'closed': the window of its own (for the button's look)
 * @param {() => (Window|null)} [o.embedded] the window of the embedded preview frame, if there is one
 * @param {() => boolean} [o.embeddedShown] whether the embedded preview is on screen: hidden, it gets nothing (every text
 *   it got would be checked by the server for nobody) and catches up when it is shown again
 */
export function createLiveLink({ button, area, onPick, onState = () => {}, embedded = () => null, embeddedShown = () => true }) {
    const url = button.getAttribute('data-url');
    const name = button.getAttribute('data-window');
    const form = button.getAttribute('data-form');
    /** @type {Map<Window, {session: string, lastSent: string|null, target: object|null, popup: boolean}>} the previews that said hello */
    const peers = new Map();
    let lastSeen = area.value;
    let changedAt = 0;
    let showTimer = null;
    let lastTarget = null;

    const alive = (w) => { try { return Boolean(w) && !w.closed; } catch (e) { return false; } };
    const post = (w, type, payload) => { if (alive(w)) { w.postMessage(message(type, payload), location.origin); } };
    const popupConnected = () => [...peers].some(([w, p]) => p.popup && alive(w));

    function open() {
        const popup = [...peers].find(([w, p]) => p.popup && alive(w));
        if (popup) { popup[0].focus(); return; }
        // An existing window of this name comes back as it is (no reload); a new one starts blank and is sent to the page.
        const w = window.open('', name, `popup=yes,width=${Math.min(720, screen.availWidth)},height=${screen.availHeight}`);
        if (!w) { return; } // blocked: the button stays, a second click is a user gesture again
        let blank = true;
        try { blank = w.location.href === 'about:blank'; } catch (e) { blank = true; }
        if (blank) { w.location.href = url; }
        w.focus();
    }

    function kindOf(source) {
        if (!source) { return null; }
        try { if (source.opener === window) { return 'popup'; } } catch (e) { /* not ours */ }
        return source === embedded() ? 'embedded' : null;
    }

    window.addEventListener('message', (event) => {
        if (event.origin !== location.origin || !isMessage(event.data)) { return; }
        const data = event.data;
        if (data.type === 'hello') {
            const kind = kindOf(event.source);
            if (data.form !== form || kind === null) { return; }
            const known = peers.get(event.source);
            post(event.source, 'ack', {});
            if (!known || known.session !== data.session) {
                // a new preview, or a new page load in it: send everything again
                peers.set(event.source, { session: data.session, lastSent: null, target: null, popup: kind === 'popup' });
            }
            if (kind === 'popup') { onState('connected'); }
            return;
        }
        if (!peers.has(event.source)) { return; }
        if (data.type === 'pick' && data.target && typeof data.target === 'object') { onPick(data.target); }
    });

    /** Brings every preview on screen up to date: the text first (so it knows a just-added element), then the target. */
    function flush(text) {
        for (const [w, p] of peers) {
            if (!p.popup && !embeddedShown()) { continue; }
            if (p.lastSent !== text) { p.lastSent = text; post(w, 'text', { text }); }
            if (lastTarget && p.target !== lastTarget) { p.target = lastTarget; post(w, 'show', { target: lastTarget }); }
        }
    }

    setInterval(() => {
        let lostPopup = false;
        for (const [w, p] of peers) {
            if (!alive(w) || (!p.popup && w !== embedded())) { peers.delete(w); lostPopup ||= p.popup; }
        }
        if (lostPopup && !popupConnected()) { onState('closed'); }
        if (!peers.size) { return; }
        const now = Date.now();
        const text = area.value;
        if (text !== lastSeen) { lastSeen = text; changedAt = now; }
        if (now - changedAt >= SEND_DELAY) { flush(text); }
    }, POLL);

    button.addEventListener('click', open);
    button.hidden = false;

    return {
        open,
        /** The element selected in the tree; the previews go there (shortly after, so arrow keys do not flood them). */
        show(target) {
            lastTarget = target;
            clearTimeout(showTimer);
            if (!target) { return; }
            showTimer = setTimeout(() => flush(area.value), SHOW_DELAY);
        },
        isConnected: () => peers.size > 0,
    };
}
