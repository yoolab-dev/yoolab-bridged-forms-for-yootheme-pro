/*
 * Embed mode with the UIkit look: the form plugin keeps its own markup and script; this only
 * adds the theme's classes to what the plugin creates at runtime and mirrors its response
 * message into a uk-alert. Plugin text is copied as text, never as HTML.
 *
 * The visible mirror is aria-hidden: the plugin's own live region keeps announcing.
 * Emits the same events as bridge mode: bfforms:sent / bfforms:failed (bubbling).
 */

const TIP_CLASSES = ['uk-text-danger', 'uk-text-small', 'uk-display-block', 'uk-margin-small-top'];

/**
 * The form plugin's class names and events (EmbedHints on the server).
 *
 * @typedef {{ ok: string[], fail: string[], tip?: string, response?: string, sentEvent?: string, failEvents?: string[] }} Hints
 */

/** @param {HTMLElement} root */
function bind(root) {
    /** @type {Hints} */
    let hints;
    try {
        hints = JSON.parse(root.dataset.bfformsEmbed ?? '');
    } catch {
        return;
    }
    /** @type {HTMLElement | null} */
    const status = root.querySelector(':scope > .el-status');
    /** @param {string} name */
    const cls = (name) => `.${CSS.escape(name)}`;
    const key = root.dataset.bfformsKey;
    const stateless = !hints.ok.length && !hints.fail.length;
    /**
     * @param {string} name
     * @param {Record<string, unknown>} detail
     */
    const emit = (name, detail) => root.dispatchEvent(new CustomEvent(name, { bubbles: true, detail: { key, ...detail } }));

    const styleTips = () => {
        if (!hints.tip) return;
        // Some plugins (WPForms) put the same class on the invalid control itself: style messages only.
        for (const tip of root.querySelectorAll(cls(hints.tip))) {
            if (!tip.matches('input, select, textarea, button')) tip.classList.add(...TIP_CLASSES);
        }
    };

    // Only rebuild the mirror when the message or state actually changed. A new element is a new answer: Fluent Forms
    // puts one on the page for every submission, with the same words.
    /** @type {string | null} */
    let shown = null;
    /** @type {Element | null} */
    let from = null;
    const mirror = () => {
        const source = hints.response && root.querySelector(cls(hints.response));
        if (!source || !status) return;
        source.setAttribute('data-bfforms-response-hidden', '');
        const text = source.textContent.trim();
        // The state class sits on the form (CF7) or on a wrapper around it (Convert Forms).
        /** @param {string} state */
        const has = (state) => root.contains(source.closest(cls(state)));
        // A plugin without form states (Gravity Forms) only renders its response on success,
        // in place of the form; failures stay on its own field tips and summary.
        const ok = stateless || hints.ok.some(has);
        const fail = !stateless && hints.fail.some(has);
        const next = text && (ok || fail) ? `${ok ? 'ok' : 'fail'}|${text}` : '';
        if (next === shown && source === from) return;
        shown = next;
        from = source;
        if (stateless && next) emit('bfforms:sent', {});
        if (!next) {
            status.hidden = true;
            return;
        }
        const alert = document.createElement('div');
        alert.className = `uk-alert ${ok ? 'uk-alert-success' : 'uk-alert-danger'}`;
        alert.textContent = text;
        status.replaceChildren(alert);
        status.hidden = false;
    };

    // Our own writes are mutations too (classList.add rewrites the attribute even when nothing
    // changes), so the observer is paused while we apply them; otherwise it loops forever.
    const options = { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['class'] };
    const observer = new MutationObserver(() => update());
    const update = () => {
        observer.disconnect();
        try {
            styleTips();
            mirror();
        } finally {
            observer.observe(root, options);
        }
    };
    update();

    // Leaving a field makes the plugin check it, and pressing Send leaves the last one: its message comes or goes
    // between press and release, the button moves, and the browser sees no click on it. A release where the button was
    // when it was pressed is one. Only the mouse and touch get here: keys and screen readers click without a press.
    /** @type {{ button: HTMLElement, box: DOMRect } | null} */
    let pressed = null;
    document.addEventListener('mousedown', ({ target, button: which }) => {
        const button = target instanceof Element ? target.closest('button, input') : null;
        const sends = (button instanceof HTMLButtonElement || button instanceof HTMLInputElement) && button.type === 'submit' && !button.disabled;
        pressed = which === 0 && sends && root.contains(button) ? { button, box: button.getBoundingClientRect() } : null;
    }, true);
    document.addEventListener('mouseup', ({ target, button: which, clientX: x, clientY: y }) => {
        if (which !== 0 || !pressed) return;
        const { button, box } = pressed;
        pressed = null;
        if (target instanceof Node && button.contains(target)) return; // The browser's own click follows.
        if (x >= box.left && x <= box.right && y >= box.top && y <= box.bottom) button.click();
    }, true);

    // Capture phase: some plugins (Convert Forms) dispatch non-bubbling events on an inner node.
    // Only CustomEvents count, so an image's native `error` event is not mistaken for a failure.
    /**
     * @param {string} name
     * @param {() => void} handler
     */
    const on = (name, handler) =>
        root.addEventListener(name, (event) => event instanceof CustomEvent && handler(), true);
    if (hints.sentEvent) on(hints.sentEvent, () => emit('bfforms:sent', {}));
    for (const name of hints.failEvents ?? []) {
        on(name, () => emit('bfforms:failed', { status: name }));
    }
}

for (const root of /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-bfforms-embed]'))) bind(root);
