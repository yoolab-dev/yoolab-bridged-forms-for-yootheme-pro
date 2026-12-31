// Unit tests for where the keyboard focus goes in a form (node --test, no dependencies): the parts of bfforms.js and
// bfforms-steps.js that decide it, on stand-ins for the elements. Browsers check the whole in tests/e2e/a11y.e2e.js.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { focusLost } from '../../modules/bfforms/assets/js/bfforms.js';
import { firstField, sendsOnEnter } from '../../modules/bfforms/assets/js/bfforms-steps.js';

/** A control as firstField() reads it; `shown` false is a control inside something hidden. */
const control = (name, { type = 'text', disabled = false, tabIndex = 0, shown = true } = {}) => ({
    name, type, disabled, tabIndex, getClientRects: () => (shown ? [{}] : []),
});
const row = (...controls) => ({ querySelectorAll: () => controls });

test('the focus counts as lost on nothing and on the page itself, not on an element', () => {
    const body = {};
    assert.equal(focusLost({ activeElement: null, body }), true);
    assert.equal(focusLost({ activeElement: body, body }), true);
    assert.equal(focusLost({ activeElement: {}, body }), false);
});

test('a step continues at its first field that can take the focus', () => {
    const email = control('email'), note = control('note');
    assert.equal(firstField([row(email, note)]), email);
    assert.equal(firstField([row(), row(note)]), note, 'a row without fields is passed over');
});

test('a field that is hidden, switched off or out of the Tab order is passed over', () => {
    const note = control('note');
    for (const skipped of [
        control('token', { type: 'hidden' }),
        control('by a rule', { disabled: true }),
        control('honeypot', { tabIndex: -1 }),
        control('in a hidden row', { shown: false }),
    ]) {
        assert.equal(firstField([row(skipped, note)]), note, skipped.name);
    }
});

test('a step without a field to focus gives nothing, and the caller leaves the focus alone', () => {
    assert.equal(firstField([row(control('token', { type: 'hidden' }))]), null);
    assert.equal(firstField([]), null);
});

test('Enter moves on from a line of text, a number or a checkbox', () => {
    for (const type of ['text', 'email', 'tel', 'url', 'number', 'date', 'checkbox', 'radio']) {
        assert.equal(sendsOnEnter({ localName: 'input', type }), true, type);
    }
});

test('Enter keeps its own meaning in a text area, on a button, on a file field and in a list', () => {
    assert.equal(sendsOnEnter({ localName: 'textarea', type: 'textarea' }), false);
    assert.equal(sendsOnEnter({ localName: 'button', type: 'button' }), false);
    assert.equal(sendsOnEnter({ localName: 'select', type: 'select-one' }), false);
    for (const type of ['file', 'submit', 'button', 'reset', 'image', 'hidden']) {
        assert.equal(sendsOnEnter({ localName: 'input', type }), false, type);
    }
    assert.equal(sendsOnEnter(null), false);
});
