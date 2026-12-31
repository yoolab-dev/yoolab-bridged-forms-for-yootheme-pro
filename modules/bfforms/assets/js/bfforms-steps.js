// Builder-first forms (PoC): one step at a time when a Form holds page breaks.
// A top-level row holding a page break starts the next step; the rest of that row belongs to the
// new step, several breaks in one row count once and a break in the first row is ignored (the server counts pages the same way:
// Canvas::fields). Next checks the visible fields with
// the browser's own validation; the plugin still validates every page on the final submit, and
// the step holding its first error is shown again.

/**
 * The first field of a step that can take the focus: where a visitor who moved on with the keyboard continues.
 * The button they pressed is hidden on the last step (Next) and on the first (Back), and a browser then leaves the
 * focus on nothing, which for the keyboard and a screen reader is the top of the page.
 *
 * @param {Iterable<ParentNode>} rows
 * @returns {HTMLElement | null}
 */
export function firstField(rows) {
    for (const row of rows) {
        for (const control of /** @type {NodeListOf<HTMLInputElement>} */ (row.querySelectorAll('input, select, textarea, button, a[href]'))) {
            if (control.type !== 'hidden' && !control.disabled && control.tabIndex >= 0 && control.getClientRects().length > 0) return control;
        }
    }
    return null;
}

/**
 * Whether Enter in this element sends a form by itself, as it does in a line of text or on a checkbox.
 * Not in a text area (a new line), on a button (a click) or on a file field (its dialog).
 *
 * @param {{ localName?: string, type?: string } | null} target
 */
export function sendsOnEnter(target) {
    return target?.localName === 'input' && !['button', 'submit', 'reset', 'image', 'file', 'hidden'].includes(target.type ?? '');
}

/**
 * Whether the visitor uses the keyboard on this element: only then the focus is moved for them. A tap or a click
 * keeps what it did before (on a phone a focus in a field opens the keyboard).
 *
 * @param {Element | null} el
 */
function byKeyboard(el) {
    try {
        return el !== null && el.matches(':focus-visible');
    } catch {
        return false; // a browser that does not know :focus-visible
    }
}

/** @param {HTMLFormElement} form */
function setup(form) {
    const box = form.querySelector('[data-bfforms-steps]');
    if (!box) return;

    /** @type {HTMLElement[][]} */
    const steps = [[]];
    for (const row of /** @type {HTMLCollectionOf<HTMLElement>} */ (box.children)) {
        /** @type {NodeListOf<HTMLElement>} */
        const breaks = row.querySelectorAll('[data-bfforms-break]');
        breaks.forEach((el) => { el.hidden = true; });
        // A break in the first row has no step before it.
        if (breaks.length && row !== box.firstElementChild) steps.push([]);
        steps[steps.length - 1].push(row);
    }
    if (steps.length < 2) return;

    /** @type {HTMLElement | null} */
    const back = form.querySelector('[data-bfforms-back]');
    /** @type {HTMLElement | null} */
    const next = form.querySelector('[data-bfforms-next]');
    /** @type {HTMLElement | null} */
    const send = form.querySelector('[data-bfforms-submit]');
    if (!back || !next || !send) return;
    let current = 0;

    /**
     * @param {number} i
     * @param {boolean} [follow] the visitor moved with the keyboard: the focus goes to the first field of the step
     */
    const show = (i, follow = false) => {
        current = Math.max(0, Math.min(i, steps.length - 1));
        steps.forEach((rows, n) => rows.forEach((row) => { row.hidden = n !== current; }));
        back.hidden = current === 0;
        next.hidden = current === steps.length - 1;
        send.hidden = current !== steps.length - 1;
        form.dataset.bfformsStep = String(current + 1);
        if (follow) firstField(steps[current])?.focus();
    };

    const valid = () => {
        for (const row of steps[current]) {
            for (const control of /** @type {NodeListOf<HTMLInputElement>} */ (row.querySelectorAll('input, select, textarea'))) {
                if (!control.checkValidity()) {
                    control.reportValidity();
                    return false;
                }
            }
        }
        return true;
    };

    next.addEventListener('click', () => { if (valid()) show(current + 1, byKeyboard(next)); });
    back.addEventListener('click', () => show(current - 1, byKeyboard(back)));

    // Enter in a field of an earlier step moves on instead of sending. Asked at the key: before a browser sends, it
    // checks the whole form, and with a required field of a later step still empty it does nothing at all.
    form.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.isComposing || event.defaultPrevented || current >= steps.length - 1) return;
        if (!sendsOnEnter(/** @type {HTMLInputElement | null} */ (event.target))) return;
        event.preventDefault();
        if (valid()) show(current + 1, true);
    });

    // Any other way to send on an earlier step moves on as well (runs before bfforms.js' listener).
    form.addEventListener('submit', (event) => {
        if (current < steps.length - 1) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (valid()) show(current + 1);
        }
    }, true);

    // The plugin refused the submission (bfforms.js emits this after showing the field errors):
    // show the step of the first one. Only on answers, so an old error never pulls back on Next.
    form.addEventListener('bfforms:failed', () => {
        const error = [.../** @type {NodeListOf<HTMLElement>} */ (form.querySelectorAll('[data-bfforms-error]'))].find((e) => !e.hidden && e.textContent.trim() !== '');
        if (!error) return;
        const step = steps.findIndex((rows) => rows.some((row) => row.contains(error)));
        if (step === -1 || step === current) return;
        show(step);
        // bfforms.js put the focus on the refused field while its step was hidden, which a browser ignores.
        /** @type {HTMLElement | null} */ (form.querySelector('[aria-invalid="true"]'))?.focus();
    });

    show(0);
}

if (typeof document !== 'undefined') {
    for (const form of /** @type {NodeListOf<HTMLFormElement>} */ (document.querySelectorAll('form[data-bfforms-canvas]'))) setup(form);
}
