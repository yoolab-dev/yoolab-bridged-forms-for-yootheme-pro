// Builder-first forms: show/hide fields from the plugin's conditional logic (spec §7.5).
// The server writes each field's rule as data-bfforms-logic (GfFormWriter::logicOf): only rules
// the browser can evaluate. A rule on a field this page does not render cannot be evaluated: the
// field stays visible and the plugin decides on submit. A hidden field's inputs are disabled, so
// the browser neither validates nor sends them; the plugin re-checks the same rules on submit.

/** @typedef {{ action: string, match: string, rules: { field: string, op: string, value: string, exact?: boolean }[] }} Logic */

/** @param {unknown} v */
const lower = (v) => String(v ?? '').toLowerCase();
/** @param {unknown} v */
const number = (v) => (String(v).trim() !== '' && Number.isFinite(Number(v)) ? Number(v) : null);

/**
 * One operator on one value. GF compares strings case-insensitively, numbers as numbers; Fluent Forms tells "Yes" from
 * "yes" (`exact`).
 *
 * @param {string} op
 * @param {unknown} actual
 * @param {unknown} expected
 * @param {boolean} [exact]
 */
export function matches(op, actual, expected, exact = false) {
    const a = exact ? String(actual ?? '') : lower(actual);
    const e = exact ? String(expected ?? '') : lower(expected);
    switch (op) {
        case 'is': return a === e;
        case 'isnot': return a !== e;
        case 'contains': return a.includes(e);
        case 'starts_with': return a.startsWith(e);
        case 'ends_with': return a.endsWith(e);
        case '>':
        case '<': {
            const x = number(actual);
            const y = number(expected);
            if (x === null || y === null) return false;
            return op === '>' ? x > y : x < y;
        }
        default: return false;
    }
}

/**
 * Whether a field with this rule is visible. valuesOf(fieldId) gives the source field's values
 * (several for checkboxes; [] when empty) or null when the page does not render it: then the
 * rule cannot be evaluated and the field stays visible.
 *
 * @param {Logic} logic
 * @param {(field: string) => string[] | null} valuesOf
 */
export function evaluate(logic, valuesOf) {
    const results = [];
    for (const rule of logic.rules) {
        const values = valuesOf(rule.field);
        if (values === null) return true;
        const list = values.length ? values : [''];
        // "is not" holds when no value equals it (a checkbox with that choice unticked).
        results.push(rule.op === 'isnot'
            ? list.every((v) => matches('isnot', v, rule.value, rule.exact))
            : list.some((v) => matches(rule.op, v, rule.value, rule.exact)));
    }
    const met = logic.match === 'any' ? results.some(Boolean) : results.every(Boolean);
    return logic.action === 'hide' ? !met : met;
}

/** @param {HTMLFormElement} form */
function setup(form) {
    /** @type {{ el: HTMLElement, logic: Logic }[]} */
    const fields = [];
    for (const el of /** @type {NodeListOf<HTMLElement>} */ (form.querySelectorAll('[data-bfforms-logic]'))) {
        try {
            fields.push({ el, logic: JSON.parse(el.dataset.bfformsLogic ?? '') });
        } catch {
            // A rule the browser cannot read: the field stays visible, the plugin decides.
        }
    }
    if (!fields.length) return;

    /**
     * @param {string} id
     * @returns {NodeListOf<HTMLInputElement>}
     */
    const controls = (id) => {
        /** @type {NodeListOf<HTMLInputElement>} */
        const exact = form.querySelectorAll(`[name="f[${id}]"], [name="f[${id}][]"]`);
        // A rule on one checkbox choice ("11.2") reads the whole checkbox field.
        return exact.length || !id.includes('.') ? exact : controls(id.split('.')[0]);
    };
    /** @param {string} id */
    const valuesOf = (id) => {
        const list = [...controls(id)];
        if (!list.length) return null;
        // A field hidden by its own rule counts as empty (GF does the same).
        if (list.every((c) => /** @type {HTMLElement | null} */ (c.closest('[data-bfforms-logic]'))?.hidden)) return [];
        return list
            .filter((c) => !((c.type === 'checkbox' || c.type === 'radio') && !c.checked))
            .map((c) => c.value)
            .filter((v) => v !== '');
    };

    const apply = () => {
        // A few passes, so a field shown by another field's rule updates its own dependants.
        for (let pass = 0; pass < 5; pass++) {
            let changed = false;
            for (const { el, logic } of fields) {
                const visible = evaluate(logic, valuesOf);
                if (el.hidden === !visible) continue;
                el.hidden = !visible;
                for (const c of /** @type {NodeListOf<HTMLInputElement>} */ (el.querySelectorAll('input, select, textarea'))) c.disabled = !visible;
                changed = true;
            }
            if (!changed) break;
        }
    };

    form.addEventListener('input', apply);
    form.addEventListener('change', apply);
    apply();
}

if (typeof document !== 'undefined') {
    for (const form of /** @type {NodeListOf<HTMLFormElement>} */ (document.querySelectorAll('form[data-bfforms-canvas]'))) setup(form);
}
