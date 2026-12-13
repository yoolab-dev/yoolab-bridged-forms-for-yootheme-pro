// Builder-first forms: show/hide fields from the plugin's conditional logic (spec §7.5).
// The server writes each field's rule as data-bfforms-logic (GfFormWriter::logicOf): only rules
// the browser can evaluate. A rule on a field this page does not render cannot be evaluated: the
// field stays visible and the plugin decides on submit. A hidden field's inputs are disabled, so
// the browser neither validates nor sends them; the plugin re-checks the same rules on submit.

const lower = (v) => String(v ?? '').toLowerCase();
const number = (v) => (String(v).trim() !== '' && Number.isFinite(Number(v)) ? Number(v) : null);

/** One GF operator on one value (GF compares strings case-insensitively, numbers as numbers). */
export function matches(op, actual, expected) {
    const a = lower(actual);
    const e = lower(expected);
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
 */
export function evaluate(logic, valuesOf) {
    const results = [];
    for (const rule of logic.rules) {
        const values = valuesOf(rule.field);
        if (values === null) return true;
        const list = values.length ? values : [''];
        // "is not" holds when no value equals it (a checkbox with that choice unticked).
        results.push(rule.op === 'isnot'
            ? list.every((v) => matches('isnot', v, rule.value))
            : list.some((v) => matches(rule.op, v, rule.value)));
    }
    const met = logic.match === 'any' ? results.some(Boolean) : results.every(Boolean);
    return logic.action === 'hide' ? !met : met;
}

function setup(form) {
    const fields = [...form.querySelectorAll('[data-bfforms-logic]')].map((el) => {
        try {
            return { el, logic: JSON.parse(el.dataset.bfformsLogic) };
        } catch {
            return null;
        }
    }).filter(Boolean);
    if (!fields.length) return;

    const controls = (id) => {
        const exact = form.querySelectorAll(`[name="f[${id}]"], [name="f[${id}][]"]`);
        // A rule on one checkbox choice ("11.2") reads the whole checkbox field.
        return exact.length || !id.includes('.') ? exact : controls(id.split('.')[0]);
    };
    const valuesOf = (id) => {
        const list = [...controls(id)];
        if (!list.length) return null;
        // A field hidden by its own rule counts as empty (GF does the same).
        if (list.every((c) => c.closest('[data-bfforms-logic]')?.hidden)) return [];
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
                for (const c of el.querySelectorAll('input, select, textarea')) c.disabled = !visible;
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
    for (const form of document.querySelectorAll('form[data-bfforms-canvas]')) setup(form);
}
