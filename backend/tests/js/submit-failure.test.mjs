// A submission stopped on the way (WAF, Wordfence, proxy, offline) gets a failure box with "Erneut senden"
// instead of the "thank you" page; ondisos' own answers (JSON with success) are shown as before.
// Run: node --test "backend/tests/js/*.test.mjs"
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../../frontend/public/js/survey-handler-base.js', import.meta.url), 'utf8');
const context = vm.createContext({
    Survey: { Serializer: { addProperty() {} }, surveyLocalization: {} },
    console: { error() {}, log() {}, warn() {} },
});
vm.runInContext(source + '\n;globalThis.SurveyHandlerBase = SurveyHandlerBase;', context);
const Base = context.SurveyHandlerBase;

/** Handler whose msg() knows only the given texts (like the standalone handler: "[missing: …]" otherwise). */
function handler(messages = {}) {
    const h = Object.create(Base.prototype);
    h.msg = (key, defaultValue = '') => (messages[key] ? messages[key] : (defaultValue || `[missing: ${key}]`));
    return h;
}

/** Response stand-in: body is parsed JSON, or a string that is no JSON. */
function response(status, body) {
    return {
        status,
        json: async () => {
            if (typeof body === 'string') throw new SyntaxError('Unexpected token <');
            return body;
        },
    };
}

const plain = (v) => JSON.parse(JSON.stringify(v));

test('ondisos JSON is passed on, also with an error status', async () => {
    const result = await handler().readSubmitResponse(response(400, { success: false, error: 'Pflichtfeld fehlt' }));

    assert.deepEqual(plain(result), { success: false, error: 'Pflichtfeld fehlt' });
});

test('an HTML block page becomes a transport failure with its status', async () => {
    const result = await handler().readSubmitResponse(response(403, '<html>Wordfence</html>'));

    assert.deepEqual(plain(result), { success: false, transport: { status: 403 } });
});

test('JSON without a success flag is no ondisos answer', async () => {
    const result = await handler().readSubmitResponse(response(200, { message: 'blocked' }));

    assert.equal(result.transport.status, 200);
});

test('no answer at all is status 0', async () => {
    context.fetch = async () => { throw new TypeError('Failed to fetch'); };
    const result = await handler().postSubmission('save.php', {});

    assert.deepEqual(plain(result), { success: false, transport: { status: 0 } });
});

test('the status decides what the box says', () => {
    assert.equal(Base.submitFailureKind(403), 'blocked');
    assert.equal(Base.submitFailureKind(406), 'blocked');
    assert.equal(Base.submitFailureKind(413), 'too_large');
    assert.equal(Base.submitFailureKind(502), 'unreachable');
    assert.equal(Base.submitFailureKind(429), 'unreachable');
    assert.equal(Base.submitFailureKind(200), 'unexpected');
    assert.equal(Base.submitFailureKind(0), 'offline');
});

test('the technical line names status and time for the school', () => {
    const texts = handler().submitFailureTexts({ status: 403 }, new Date(2026, 11, 7, 11, 8, 29));

    assert.match(texts.technical, /HTTP 403/);
    assert.match(texts.technical, /11:08:29/);
    assert.match(texts.text, /Sicherheitsfilter/);
});

test('without connection the technical line says so instead of a status', () => {
    const texts = handler().submitFailureTexts({ status: 0 });

    assert.match(texts.technical, /keine Verbindung/);
});

test('texts from messages.php replace the defaults', () => {
    const texts = handler({ 'submit.blocked': 'Gesperrt.', 'contact.support_text': 'Sekretariat: 0721 1234' })
        .submitFailureTexts({ status: 403 });

    assert.equal(texts.text, 'Gesperrt.');
    assert.equal(texts.contact, 'Sekretariat: 0721 1234');
});

test('no contact line and no "[missing" text when nothing is set', () => {
    const texts = handler().submitFailureTexts({ status: 200 });

    assert.equal(texts.contact, '');
    assert.equal(texts.hint, '');
    assert.ok(!Object.values(texts).some(t => t.includes('[missing')));
});

test('the base msg() (backend preview) also gets the default texts', () => {
    const h = Object.create(Base.prototype);

    assert.equal(h.submitText('retry'), 'Erneut senden');
    assert.equal(h.contactText(), '');
});
