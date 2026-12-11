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

function controlsFor(form, id) {
    const name = CSS.escape(`f[${id}]`);
    return form.querySelectorAll(`[name="${name}"], [name="${CSS.escape(`f[${id}][]`)}"]`);
}

function showStatus(box, kind, text) {
    const alert = document.createElement('div');
    alert.className = `uk-alert ${kind === 'sent' ? 'uk-alert-success' : 'uk-alert-danger'}`;
    alert.textContent = text;
    box.replaceChildren(alert);
    box.hidden = false;
}

function clearErrors(form) {
    for (const el of form.querySelectorAll('[data-bfforms-error]')) {
        el.textContent = '';
        el.hidden = true;
    }
    for (const el of form.querySelectorAll('[aria-invalid]')) el.removeAttribute('aria-invalid');
}

function showErrors(form, errors) {
    let first = null;
    for (const [id, message] of Object.entries(errors ?? {})) {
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

function emit(form, name, detail) {
    form.dispatchEvent(new CustomEvent(name, { bubbles: true, detail: { key: form.dataset.bfformsKey, ...detail } }));
}

function bind(form) {
    const button = form.querySelector('button[type="submit"]');
    const status = form.querySelector('.el-status');
    const captcha = form.querySelector('[data-bfforms-captcha="turnstile"]');

    if (captcha) loadTurnstile();

    // A 303 back from a submission made without this script (?bf_status=…&bf_form=<key>).
    // The live page renders it on the server; a static export cannot, so show it here.
    const params = new URLSearchParams(window.location.search);
    if (status.hidden && params.get('bf_form') === form.dataset.bfformsKey) {
        const outcome = params.get('bf_status');
        if (outcome === 'sent') showStatus(status, 'sent', form.dataset.bfformsSuccess || FALLBACK.sent);
        else if (outcome) showStatus(status, 'error', Object.hasOwn(FALLBACK, outcome) ? FALLBACK[outcome] : FALLBACK.error);
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (button?.disabled) return;

        clearErrors(form);
        status.hidden = true;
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
                showStatus(status, 'sent', form.dataset.bfformsSuccess || result.message || FALLBACK.sent);
                emit(form, 'bfforms:sent', {});
            } else {
                if (result.status === 'invalid') showErrors(form, result.errors);
                showStatus(status, 'error', result.message || FALLBACK.error);
                emit(form, 'bfforms:failed', { status: String(result.status ?? 'error') });
            }
        } catch {
            showStatus(status, 'error', FALLBACK.network);
            emit(form, 'bfforms:failed', { status: 'network' });
        } finally {
            // Captcha tokens are single-use: every attempt needs a fresh one.
            if (captcha && window.turnstile) window.turnstile.reset(captcha);
            if (button) button.disabled = false;
            form.removeAttribute('aria-busy');
        }
    });
}

for (const form of document.querySelectorAll('form[data-bfforms="v1"]')) bind(form);
