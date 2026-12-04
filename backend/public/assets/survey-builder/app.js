// Entry point of the graphical survey builder on form_survey.php. Everything it needs is on the page: the text area with
// the survey, the configuration (rules of the server, texts, findings) as JSON, and the tabs "Vorschau", "Struktur" and
// "JSON".
//
// A page without this script (or with a script that fails) still works: the "JSON" tab and the text area are untouched.

import { createBuilder } from './ui.js';
import { createTextBridge } from './text-bridge.js';
import { createLiveLink } from './live-link.js';
import { targetOf, pathOf } from './live-targets.js';

const root = document.getElementById('sb-root');
const area = document.getElementById('survey-text');
const configElement = document.getElementById('builder-config');

if (root && area && configElement) {
    try {
        const config = JSON.parse(configElement.textContent || '{}');
        const bridge = createTextBridge(area, () => window.OndisosSurveyEditor && window.OndisosSurveyEditor.last);
        const liveButton = document.getElementById('se-live-preview');
        const previewTab = document.getElementById('se-tab-preview');
        const graphic = document.getElementById('se-tab-graphic');
        const json = document.getElementById('se-tab-json');

        // The embedded live preview (tab "Vorschau", 3.2.3): its page loads when the tab is first shown.
        const embedUrl = liveButton?.getAttribute('data-embed') || '';
        let frame = null;
        if (previewTab && embedUrl) {
            frame = document.createElement('iframe');
            frame.className = 'sb-preview-frame';
            frame.title = previewTab.textContent.trim();
        }
        const loadFrame = () => { if (frame && !frame.getAttribute('src')) { frame.src = embedUrl; } };

        let live = null;
        const builder = createBuilder({
            root, bridge, config, page: document.getElementById('se-page'), preview: frame,
            onSelect: (path, doc) => live?.show(targetOf(doc, path)),
            // An empty survey opens in "Struktur" (the templates are offered there); with a template there is something to
            // see, so go on as with any other survey: in the tab "Vorschau"
            onTemplate: () => { if (frame && !previewTab.classList.contains('active')) { previewTab.click(); } },
        });

        // "Vorschau" and "Struktur" open the same pane and only switch its left column; "JSON" leaves the builder.
        // The window button: next to the embedded preview it adds "Eigenes Fenster", elsewhere it is the "Live-Vorschau".
        const labelButton = (popout) => {
            if (!liveButton || !liveButton.hasAttribute('data-label-open')) { return; }
            const kind = popout && frame ? 'popout' : 'open';
            liveButton.textContent = liveButton.getAttribute(`data-label-${kind}`);
            liveButton.title = liveButton.getAttribute(`data-title-${kind}`);
        };
        let builderOn = false;
        const showBuilder = (view) => {
            if (!builderOn) { builderOn = true; builder.activate(); }
            builder.setView(view);
            labelButton(view === 'preview');
            if (view === 'preview') { loadFrame(); }
        };
        previewTab?.addEventListener('shown.bs.tab', () => showBuilder('preview'));
        graphic?.addEventListener('shown.bs.tab', () => showBuilder('tree'));
        json?.addEventListener('shown.bs.tab', () => { builderOn = false; builder.deactivate(); labelButton(false); });
        if (frame) { previewTab.closest('li').hidden = false; }
        else if (previewTab?.classList.contains('active')) { graphic?.click(); } // no preview to embed: "Struktur"
        if (previewTab?.classList.contains('active')) { showBuilder('preview'); }
        else if (graphic?.classList.contains('active')) { showBuilder('tree'); }

        // Live preview (AP4a): a click in the preview selects the element; the builder shows its properties.
        if (liveButton) {
            live = createLiveLink({
                button: liveButton,
                area,
                embedded: () => frame?.contentWindow ?? null,
                embeddedShown: () => builderOn && builder.getView() === 'preview',
                onPick(target) {
                    const reveal = () => {
                        const { doc } = builder.getState();
                        const path = pathOf(doc, target);
                        if (path) { builder.reveal(path); }
                    };
                    if (!builderOn && graphic) { // a pick from the window of its own while the JSON tab is open
                        graphic.addEventListener('shown.bs.tab', reveal, { once: true });
                        graphic.click();
                    } else {
                        reveal();
                    }
                },
                onState(state) { liveButton.classList.toggle('active', state === 'connected'); },
            });
        }

        window.OndisosBuilder = builder; // for debugging in the browser console
    } catch (error) {
        root.textContent = String(error && error.message ? error.message : error);
        console.error(error);
    }
}
