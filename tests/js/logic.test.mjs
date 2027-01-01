// Unit tests for the conditional logic evaluator (node --test, no dependencies).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { matches, evaluate } from '../../modules/bfforms/assets/js/bfforms-logic.js';

const rule = (field, op, value) => ({ field, op, value });

test('operators compare like Gravity Forms', () => {
    assert.ok(matches('is', 'Pro', 'pro'));
    assert.ok(matches('isnot', 'Free', 'Pro'));
    assert.ok(matches('contains', 'Lisbon, PT', 'bon'));
    assert.ok(matches('starts_with', 'Yoolab', 'yoo'));
    assert.ok(matches('ends_with', 'Yoolab', 'LAB'));
    assert.ok(matches('>', '41', '18'));
    assert.ok(matches('<', '2.5', '10'));
    assert.ok(!matches('>', 'abc', '1'), 'non-numbers never compare as greater');
    assert.ok(!matches('>', '', '1'));
    assert.ok(!matches('regex', 'a', 'a'), 'unknown operators never match');
});

test('an exact rule tells capital letters apart, as Fluent Forms does', () => {
    assert.ok(!matches('is', 'Yes', 'yes', true));
    assert.ok(matches('is', 'Yes', 'Yes', true));
    assert.ok(!matches('contains', 'Lisbon, PT', 'lis', true));
    const of = () => ['sales'];
    assert.equal(evaluate({ action: 'show', match: 'all', rules: [{ ...rule('1', 'is', 'Sales'), exact: true }] }, of), false);
    assert.equal(evaluate({ action: 'show', match: 'all', rules: [{ ...rule('1', 'isnot', 'Sales'), exact: true }] }, of), true);
});

test('show when all rules hold, hide when any holds', () => {
    const values = { 1: ['Pro'], 2: ['41'] };
    const of = (id) => values[id] ?? null;
    assert.equal(evaluate({ action: 'show', match: 'all', rules: [rule('1', 'is', 'Pro'), rule('2', '>', '18')] }, of), true);
    assert.equal(evaluate({ action: 'show', match: 'all', rules: [rule('1', 'is', 'Pro'), rule('2', '>', '50')] }, of), false);
    assert.equal(evaluate({ action: 'show', match: 'any', rules: [rule('1', 'is', 'Free'), rule('2', '>', '18')] }, of), true);
    assert.equal(evaluate({ action: 'hide', match: 'any', rules: [rule('1', 'is', 'Pro')] }, of), false);
});

test('checkboxes: is = one ticked choice, is not = that choice unticked', () => {
    const of = () => ['Forms', 'SEO'];
    assert.equal(evaluate({ action: 'show', match: 'all', rules: [rule('3', 'is', 'SEO')] }, of), true);
    assert.equal(evaluate({ action: 'show', match: 'all', rules: [rule('3', 'isnot', 'SEO')] }, of), false);
    assert.equal(evaluate({ action: 'show', match: 'all', rules: [rule('3', 'isnot', 'Speed')] }, of), true);
});

test('an empty field equals the empty string', () => {
    const of = () => [];
    assert.equal(evaluate({ action: 'show', match: 'all', rules: [rule('4', 'is', '')] }, of), true);
    assert.equal(evaluate({ action: 'show', match: 'all', rules: [rule('4', 'isnot', '')] }, of), false);
});

test('a rule on a field the page does not render leaves the field visible', () => {
    const of = () => null;
    assert.equal(evaluate({ action: 'show', match: 'all', rules: [rule('9', 'is', 'x')] }, of), true);
    assert.equal(evaluate({ action: 'hide', match: 'all', rules: [rule('9', 'is', 'x')] }, of), true);
});
