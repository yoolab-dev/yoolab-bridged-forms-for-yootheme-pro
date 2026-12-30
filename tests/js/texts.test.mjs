// Unit tests for the texts bfforms.js shows by itself (node --test, no dependencies).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { textsFrom } from '../../modules/bfforms/assets/js/bfforms.js';

test('uses the page language, and English for what is missing', () => {
    assert.equal(textsFrom('{"sent":"Danke"}').sent, 'Danke');
    assert.match(textsFrom('{"sent":"Danke"}').network, /^The form could not be sent/);
});

test('keeps English without texts or with damaged ones', () => {
    for (const json of [undefined, '', 'null', '{broken']) {
        assert.equal(textsFrom(json).sent, 'Thank you, your message has been sent.');
    }
});
