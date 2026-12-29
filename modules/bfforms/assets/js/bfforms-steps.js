// Builder-first forms (PoC): one step at a time when a Form holds page breaks.
// A top-level row holding a page break starts the next step; the rest of that row belongs to the
// new step, several breaks in one row count once and a break in the first row is ignored (the server counts pages the same way:
// Canvas::fields). Next checks the visible fields with
// the browser's own validation; the plugin still validates every page on the final submit, and
// the step holding its first error is shown again.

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

    /** @param {number} i */
    const show = (i) => {
        current = Math.max(0, Math.min(i, steps.length - 1));
        steps.forEach((rows, n) => rows.forEach((row) => { row.hidden = n !== current; }));
        back.hidden = current === 0;
        next.hidden = current === steps.length - 1;
        send.hidden = current !== steps.length - 1;
        form.dataset.bfformsStep = String(current + 1);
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

    next.addEventListener('click', () => { if (valid()) show(current + 1); });
    back.addEventListener('click', () => show(current - 1));

    // Enter on an earlier step moves on instead of sending (runs before bfforms.js' listener).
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
        if (step !== -1 && step !== current) show(step);
    });

    show(0);
}

for (const form of /** @type {NodeListOf<HTMLFormElement>} */ (document.querySelectorAll('form[data-bfforms-canvas]'))) setup(form);
