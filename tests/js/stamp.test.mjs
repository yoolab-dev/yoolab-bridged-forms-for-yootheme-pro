// Unit tests for the render-stamp refresh helpers in bfforms.js (node --test, no dependencies).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { stampAge, stampUrl } from '../../modules/bfforms/assets/js/bfforms.js';

const b64url = (s) => Buffer.from(s).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

test('reads the age of a signed stamp', () => {
    assert.equal(stampAge(`${b64url('[1000,"gf","7","k"]')}.mac`, 4600), 3600);
    assert.equal(stampAge('garbage', 10), Infinity);
    assert.equal(stampAge(`${b64url('1000')}.mac`, 10), Infinity);
});

test('derives the stamp route from the submit route only', () => {
    assert.equal(stampUrl('https://site.test/index.php?yootheme=bfforms/submit'), 'https://site.test/index.php?yootheme=bfforms/stamp');
    assert.equal(stampUrl('https://site.test/index.php?option=com_ajax&p=bfforms%2Fsubmit'), 'https://site.test/index.php?option=com_ajax&p=bfforms%2Fstamp');
    assert.equal(stampUrl('https://static.test/_forms/bfforms'), null);
});
