// Signatures go as files, not as data URIs in survey_data: a WAF (OWASP CRS 941130/941170) blocks
// "data:image/png;base64," in a form field. The server puts them back (Frontend\Utils\SignatureUploads).
// Run: node --test "backend/tests/js/*.test.mjs"
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../../frontend/public/js/survey-handler-base.js', import.meta.url), 'utf8');
const context = vm.createContext({
    Survey: { Serializer: { addProperty() {} }, surveyLocalization: {} },
    console: { error() {}, log() {}, warn() {} },
    atob, Blob, Uint8Array,
});
vm.runInContext(source + '\n;globalThis.SurveyHandlerBase = SurveyHandlerBase;', context);
const handler = Object.create(context.SurveyHandlerBase.prototype);
const plain = (v) => JSON.parse(JSON.stringify(v));

const PNG = 'data:image/png;base64,' + Buffer.from('\x89PNG\r\n\x1a\nbild', 'latin1').toString('base64');
const JPEG = 'data:image/jpeg;base64,' + Buffer.from('\xFF\xD8\xFFbild', 'latin1').toString('base64');

/** FormData stand-in that records append() calls. */
function form() {
    const parts = [];
    return { parts, append: (name, value, filename) => parts.push({ name, value, filename }) };
}

test('a signature becomes a marker and goes along as file', async () => {
    const fd = form();
    const data = handler.addSignatureUploads(fd, { Name: 'Muster', Unterschrift: PNG });

    assert.deepEqual(plain(data), { Name: 'Muster', Unterschrift: 'ondisos-sig:0' });
    assert.equal(fd.parts.length, 1);
    assert.equal(fd.parts[0].name, 'ondisos_sig_0');
    assert.equal(fd.parts[0].value.type, 'image/png');
    assert.equal(Buffer.from(await fd.parts[0].value.arrayBuffer()).toString('latin1'), '\x89PNG\r\n\x1a\nbild');
});

test('no data URI is left in the JSON that is sent', () => {
    const data = handler.addSignatureUploads(form(), { A: PNG, B: JPEG });

    assert.ok(!JSON.stringify(data).includes('base64'));
});

test('signatures inside dynamic panels are numbered in order', () => {
    const fd = form();
    const data = handler.addSignatureUploads(fd, { Eltern: [{ Sig: PNG }, { Sig: JPEG }] });

    assert.deepEqual(plain(data), { Eltern: [{ Sig: 'ondisos-sig:0' }, { Sig: 'ondisos-sig:1' }] });
    assert.deepEqual(fd.parts.map(p => p.filename), ['signature-0.png', 'signature-1.jpg']);
});

test('the data passed in is not changed (nested values may belong to the survey model)', () => {
    const input = { Eltern: [{ Sig: PNG }], Unterschrift: PNG };
    handler.addSignatureUploads(form(), input);

    assert.equal(input.Unterschrift, PNG);
    assert.equal(input.Eltern[0].Sig, PNG);
});

test('other values stay as they are', () => {
    const fd = form();
    const input = { Text: 'data:text/html,<b>x</b>', Zahl: 3, Leer: null, Liste: ['a'], Datei: [{ name: 'z.pdf', type: 'application/pdf' }] };
    const data = handler.addSignatureUploads(fd, input);

    assert.deepEqual(plain(data), input);
    assert.equal(fd.parts.length, 0);
});
