/*
 * Front-end for Bridged Forms (spec §8.1). Progressive enhancement: without this script the
 * form still posts and the server answers with a 303 back to the page.
 *
 * Messages from the form plugin are inserted as text, never as HTML.
 *
 * Events (bubble from the <form>, so `document` listeners can filter by target):
 *   bfforms:sent    detail { key }           — e.g. a Builder Popups "page event" trigger
 *   bfforms:failed  detail { key, status }   — invalid | error | rate_limited | network
 * No field values are ever put in `detail`.
 */

const TURNSTILE_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
/**
 * What the form says by itself. A page in another language carries these in `data-bfforms-texts`.
 * @type {Record<string, string>}
 */
const FALLBACK = {
    sent: 'Thank you, your message has been sent.',
    invalid: 'Some fields are not valid. Please check them and send again.',
    rate_limited: 'Too many submissions. Try again in a few minutes.',
    error: 'The form could not be sent. Please try again later.',
    network: 'The form could not be sent. Check your connection and try again.',
};

function loadTurnstile() {
    // The form plugin may already load it (CF7 does when its Turnstile integration is on).
    if (window.turnstile || document.querySelector(`script[src^="${TURNSTILE_SRC}"]`)) return;
    const script = document.createElement('script');
    script.src = TURNSTILE_SRC;
    script.async = true;
    script.defer = true;
    document.head.append(script);
}

/**
 * @param {HTMLFormElement} form
 * @param {string} id
 * @returns {NodeListOf<HTMLInputElement>}
 */
function controlsFor(form, id) {
    const name = CSS.escape(`f[${id}]`);
    return form.querySelectorAll(`[name="${name}"], [name="${CSS.escape(`f[${id}][]`)}"]`);
}

/**
 * @param {HTMLElement} box
 * @param {'sent' | 'error'} kind
 * @param {string} text
 */
function showStatus(box, kind, text) {
    const alert = document.createElement('div');
    alert.className = `uk-alert ${kind === 'sent' ? 'uk-alert-success' : 'uk-alert-danger'}`;
    alert.textContent = text;
    box.replaceChildren(alert);
    box.hidden = false;
}

/** @param {HTMLFormElement} form */
function clearErrors(form) {
    for (const el of /** @type {NodeListOf<HTMLElement>} */ (form.querySelectorAll('[data-bfforms-error]'))) {
        el.textContent = '';
        el.hidden = true;
    }
    for (const el of form.querySelectorAll('[aria-invalid]')) el.removeAttribute('aria-invalid');
}

/**
 * @param {HTMLFormElement} form
 * @param {Record<string, string> | undefined} errors
 */
function showErrors(form, errors) {
    /** @type {HTMLInputElement | null} */
    let first = null;
    for (const [id, message] of Object.entries(errors ?? {})) {
        /** @type {HTMLElement | null} */
        const box = form.querySelector(`[data-bfforms-error="${CSS.escape(id)}"]`);
        if (box) {
            box.textContent = message;
            box.hidden = false;
        }
        for (const control of controlsFor(form, id)) {
            control.setAttribute('aria-invalid', 'true');
            first ??= control;
        }
    }
    first?.focus();
}

/**
 * Whether the focus is on nothing. A browser takes it off the Send button while that is switched off for the
 * request; for the keyboard and a screen reader the visitor is then at the top of the page.
 *
 * @param {{ activeElement: unknown, body: unknown }} doc
 */
export function focusLost(doc) {
    return doc.activeElement === null || doc.activeElement === doc.body;
}

/**
 * @param {HTMLFormElement} form
 * @param {string} name
 * @param {Record<string, unknown>} detail
 */
function emit(form, name, detail) {
    form.dispatchEvent(new CustomEvent(name, { bubbles: true, detail: { key: form.dataset.bfformsKey, ...detail } }));
}

/**
 * @param {string | undefined} json `data-bfforms-texts`
 * @returns {Record<string, string>}
 */
export function textsFrom(json) {
    try {
        return { ...FALLBACK, ...JSON.parse(json || '{}') };
    } catch {
        return FALLBACK;
    }
}

/** @param {HTMLFormElement} form */
function bind(form) {
    const texts = textsFrom(form.dataset.bfformsTexts);
    /** @type {HTMLButtonElement | null} */
    const button = form.querySelector('button[type="submit"]');
    /** @type {HTMLElement | null} */
    const status = form.querySelector('.el-status');
    /** @type {HTMLElement | null} */
    const captcha = form.querySelector('[data-bfforms-captcha="turnstile"]');

    // Without the place for an answer the form still posts the plain way.
    if (!status) return;
    if (captcha) loadTurnstile();

    // A 303 back from a submission made without this script (?bf_status=…&bf_form=<key>).
    // The live page renders it on the server; a static export cannot, so show it here.
    const params = new URLSearchParams(window.location.search);
    if (status.hidden && params.get('bf_form') === form.dataset.bfformsKey) {
        const outcome = params.get('bf_status');
        if (outcome === 'sent') showStatus(status, 'sent', form.dataset.bfformsSuccess || texts.sent);
        else if (outcome) showStatus(status, 'error', Object.hasOwn(FALLBACK, outcome) ? texts[outcome] : texts.error);
    }

    // Pages served from a cache carry an old render stamp, which the server refuses after two
    // days: on the first interaction, swap in a fresh one when the stamp is over an hour old.
    form.addEventListener('focusin', () => refreshStamp(form), { once: true });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (button?.disabled) return;

        clearErrors(form);
        status.hidden = true;
        const sender = button !== null && document.activeElement === button;
        if (button) button.disabled = true;
        form.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const result = await response.json().catch(() => ({ status: 'error' }));

            if (result.status === 'sent') {
                form.reset();
                showStatus(status, 'sent', form.dataset.bfformsSuccess || result.message || texts.sent);
                emit(form, 'bfforms:sent', {});
            } else {
                if (result.status === 'invalid') showErrors(form, result.errors);
                showStatus(status, 'error', result.message || texts.error);
                emit(form, 'bfforms:failed', { status: String(result.status ?? 'error') });
            }
        } catch {
            showStatus(status, 'error', texts.network);
            emit(form, 'bfforms:failed', { status: 'network' });
        } finally {
            // Captcha tokens are single-use: every attempt needs a fresh one.
            if (captcha && window.turnstile) window.turnstile.reset(captcha);
            if (button) button.disabled = false;
            form.removeAttribute('aria-busy');
            // Back to the button the visitor sent with, unless the answer put the focus on a refused field.
            if (sender && button && focusLost(document)) button.focus();
        }
    });
}

const STAMP_MAX_AGE = 3600;

/**
 * Age in seconds of a signed `_bf_t` stamp (its payload is readable JSON: [time, …]).
 *
 * @param {string} token
 */
export function stampAge(token, now = Date.now() / 1000) {
    try {
        const [time] = JSON.parse(atob(token.split('.')[0].replace(/-/g, '+').replace(/_/g, '/')));
        return Number.isInteger(time) ? now - time : Infinity;
    } catch {
        return Infinity;
    }
}

/**
 * The stamp route next to the submit route; null for the static export's Worker action.
 *
 * @param {string} action
 */
export function stampUrl(action) {
    const url = action.replace(/bfforms(\/|%2F)submit/i, 'bfforms$1stamp');
    return url === action ? null : url;
}

/** @param {HTMLFormElement} form */
async function refreshStamp(form) {
    /** @type {HTMLInputElement | null} */
    const stamp = form.querySelector('input[name="_bf_t"]');
    /** @type {HTMLInputElement | null} */
    const binding = form.querySelector('input[name="_bf_form"]');
    const url = stampUrl(form.action);
    if (!stamp || !binding || !url || stampAge(stamp.value) < STAMP_MAX_AGE) return;
    try {
        const target = new URL(url, window.location.href);
        target.searchParams.set('b', binding.value);
        const response = await fetch(target, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const result = await response.json();
        if (typeof result.stamp === 'string') stamp.value = result.stamp;
    } catch {
        // Keep the old stamp: the server answers with a clear "reload" message if it expired.
    }
}

if (typeof document !== 'undefined') {
    for (const form of /** @type {NodeListOf<HTMLFormElement>} */ (document.querySelectorAll('form[data-bfforms="v1"]'))) bind(form);
}
