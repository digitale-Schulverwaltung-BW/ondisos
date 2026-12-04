<?php
declare(strict_types=1);

use App\Services\MessageService as M;

/**
 * The tabs of the survey editor: "Vorschau" and "Struktur" show the graphical builder (properties on the right, on the left
 * the live preview or the structure tree), "JSON" the code editor with the text area #survey-text (the form posts it; all
 * tabs work on that one text). Both builder tabs open the same pane; the script (survey-builder/app.js) switches its left
 * column.
 *
 * Needs: $builderConfig (inc/survey_builder.php), $editorText. Included by form_survey.php inside its form.
 * Optional: $livePreview = ['url' => …, 'embed' => …, 'window' => …, 'form' => …] adds the tab "Vorschau" (the page `embed`
 * in a frame, AP4a) and the button for the page `url` in a window of its own ("Eigenes Fenster" next to the embedded
 * preview, "Live-Vorschau" in the other tabs). Without JavaScript the tab and the button stay hidden.
 */
?>
<?php
$startTab = $builderConfig['startTab'];
$hasPreview = isset($livePreview);
if ($startTab === 'preview' && !$hasPreview) {
    $startTab = 'graphic';
}
$builderActive = $startTab !== 'json';
$isStart = static fn (string $tab): bool => $startTab === $tab;
$popoutHelp = M::get('live_preview.popout_help', 'Zeigt die Vorschau zusätzlich in einem eigenen Fenster, z. B. auf einem zweiten Bildschirm. Es folgt jeder Änderung, auch ungespeichert.');
$openHelp = M::get('live_preview.open_help', 'Zeigt das Formular in einem eigenen Fenster, wie Besucher es sehen. Es folgt jeder Änderung, auch ungespeichert.');
?>
<ul class="nav nav-tabs mb-3" id="se-tabs" role="tablist">
    <?php if ($hasPreview): ?>
        <li class="nav-item" role="presentation" hidden>
            <button class="nav-link<?= $isStart('preview') ? ' active' : '' ?>" aria-selected="<?= $isStart('preview') ? 'true' : 'false' ?>" id="se-tab-preview" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#se-pane-graphic"
                    aria-controls="se-pane-graphic"><?= ff_e(M::get('builder.tab.preview', 'Vorschau')) ?></button>
        </li>
    <?php endif; ?>
    <li class="nav-item" role="presentation">
        <button class="nav-link<?= $isStart('graphic') ? ' active' : '' ?>" aria-selected="<?= $isStart('graphic') ? 'true' : 'false' ?>" id="se-tab-graphic" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#se-pane-graphic"
                aria-controls="se-pane-graphic"><?= ff_e(M::get('builder.tab.graphic', 'Struktur')) ?></button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link<?= $isStart('json') ? ' active' : '' ?>" aria-selected="<?= $isStart('json') ? 'true' : 'false' ?>" id="se-tab-json" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#se-pane-json"
                aria-controls="se-pane-json"><?= ff_e(M::get('builder.tab.json', 'JSON')) ?></button>
    </li>
    <?php if ($hasPreview): ?>
        <li class="nav-item ms-auto d-flex align-items-center" role="presentation">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="se-live-preview" hidden
                    data-url="<?= ff_e($livePreview['url']) ?>" data-embed="<?= ff_e($livePreview['embed'] ?? '') ?>"
                    data-window="<?= ff_e($livePreview['window']) ?>" data-form="<?= ff_e($livePreview['form']) ?>"
                    <?php // the label follows the tab (app.js): next to the embedded preview "Eigenes Fenster", elsewhere "Live-Vorschau" ?>
                    data-label-popout="<?= ff_e(M::get('live_preview.popout', 'Eigenes Fenster')) ?> ↗" data-title-popout="<?= ff_e($popoutHelp) ?>"
                    data-label-open="<?= ff_e(M::get('live_preview.open', 'Live-Vorschau')) ?> ↗" data-title-open="<?= ff_e($openHelp) ?>"
                    title="<?= ff_e($isStart('preview') ? $popoutHelp : $openHelp) ?>"><?= ff_e(M::get($isStart('preview') ? 'live_preview.popout' : 'live_preview.open', $isStart('preview') ? 'Eigenes Fenster' : 'Live-Vorschau')) ?> ↗</button>
        </li>
    <?php endif; ?>
</ul>
<div class="tab-content">
    <div class="tab-pane<?= $builderActive ? ' show active' : '' ?>" id="se-pane-graphic" role="tabpanel" aria-labelledby="se-tab-graphic">
        <div id="sb-root" class="sb-root" data-view="<?= $startTab === 'preview' ? 'preview' : 'tree' ?>"><p class="text-muted"><?= ff_e(M::get('builder.loading', 'Der grafische Editor wird geladen …')) ?></p></div>
    </div>
    <div class="tab-pane<?= $builderActive ? '' : ' show active' ?>" id="se-pane-json" role="tabpanel" aria-labelledby="se-tab-json">
        <div class="mb-2 d-flex justify-content-between align-items-end">
            <label class="form-label mb-0" for="survey-text"><?= ff_e(M::get('survey_editor.editor', 'Survey (JSON)')) ?></label>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="se-search" hidden
                        title="<?= ff_e(M::get('survey_editor.search.button_help', 'Im Editor auch mit Strg + F (Mac: ⌘ + F)')) ?>"><?= ff_e(M::get('survey_editor.search.button', 'Suchen')) ?></button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="se-copy"><?= ff_e(M::get('survey_editor.copy', 'JSON kopieren')) ?></button>
            </div>
        </div>
        <textarea id="survey-text" name="survey_text" class="form-control font-monospace" rows="26" spellcheck="false" wrap="off"
                  style="font-size: .8rem; white-space: pre;"><?= ff_e($editorText) ?></textarea>
        <div class="form-text mb-3"><?= ff_e(M::get('survey_editor.editor_help', 'Der vollständige Text der Survey; hier lässt sich auch JSON aus einem anderen Werkzeug einfügen (siehe unten). Beim Prüfen und Speichern wird nichts veröffentlicht.')) ?></div>
    </div>
</div>
