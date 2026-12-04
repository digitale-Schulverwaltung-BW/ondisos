// The column handle of the builder (split.js): limits, stored widths, keys. Dragging is checked by the harness.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { SPLIT, clampSplit, splitFor, splitAfterKey } from '../../public/assets/survey-builder/split.js';

test('a width stays within the limits', () => {
    assert.equal(clampSplit(10), SPLIT.min);
    assert.equal(clampSplit(95), SPLIT.max);
    assert.equal(clampSplit('48.26'), 48.3);
});

test('something that is not a number is no width', () => {
    for (const v of [null, '', 'abc', NaN, Infinity]) { assert.equal(clampSplit(v), null, String(v)); }
});

test('each view has its own default, the preview wider than the tree', () => {
    assert.equal(splitFor('tree', null), SPLIT.defaults.tree);
    assert.equal(splitFor('preview', null), SPLIT.defaults.preview);
    assert.ok(SPLIT.defaults.preview > SPLIT.defaults.tree);
});

test('a stored width wins over the default, a broken one does not', () => {
    assert.equal(splitFor('preview', '61'), 61);
    assert.equal(splitFor('preview', 'kaputt'), SPLIT.defaults.preview);
    assert.equal(splitFor('unknown', null), SPLIT.defaults.tree);
});

test('arrow keys move by a step, Home and End go to the limits, other keys do nothing', () => {
    assert.equal(splitAfterKey(50, 'ArrowLeft'), 50 - SPLIT.step);
    assert.equal(splitAfterKey(50, 'ArrowRight'), 50 + SPLIT.step);
    assert.equal(splitAfterKey(SPLIT.max, 'ArrowRight'), SPLIT.max);
    assert.equal(splitAfterKey(50, 'Home'), SPLIT.min);
    assert.equal(splitAfterKey(50, 'End'), SPLIT.max);
    assert.equal(splitAfterKey(50, 'Enter'), null);
});
