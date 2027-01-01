// What a visitor reaches with the keyboard and with assistive technology, on the pages that carry a form of the plugin.
// run.sh runs this twice on the same pages: with the plugin off (the page then has no form; what axe finds and where Tab
// stops is the theme's and the content's: the measure, only told), then with it on. With it on, the form must add
// nothing for axe, every control of it must have a name, take the focus in its order and show it, and the page around
// it must stay as it was. Then the form is used with the keyboard: steps, a refused answer, an accepted one. After each
// of them the focus must be on something of the form that shows, and the answer must be told in a live region.
// Not looked at: the form plugin's Turnstile widget (the lab has it only in losses.py, and axe does not see into its frame).
// run.sh fills the site, the pages ({name: address}), the browser and the mode, and hands the second run what the first
// one saw; axe-core is the file axe.min.js beside the runner.
async main => {
  const site = 'SITE', mode = 'MODE', before = BEFORE_JSON, pages = PAGES;
  const FORM = 'form[data-bfforms="v1"]';
  // Known defects: a selector for their elements. What is wrong with those is told in every run and not counted.
  // None today: `:not(*)` matches nothing. Take an element out of the list when the plugin has dealt with it.
  const known = ':not(*)';
  // Rules of axe that judge where an element sits, not the element: on the Joomla page the form is in a module position
  // that the theme draws outside every landmark, and axe names each element of the form for it. The page's, so told.
  const placed = ['region'];
  const sizes = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 800 } };
  const results = [], notes = [], seen = {}, theirs = {};
  const check = (name, pass, detail = '') => results.push({ name: `${site} ${name}`, pass: !!pass, detail: pass ? '' : JSON.stringify(detail) });
  const browser = main.context().browser();
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await main.evaluate(() => navigator.userAgent);
  check('runs in WANTED', (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === 'WANTED', agent);
  const until = (page, timeout, test, value) => page.waitForFunction(test, value, { timeout, polling: 20 }).then(() => true, () => false);
  const alike = (a, b) => JSON.stringify(a) === JSON.stringify(b);

  // A new visitor's page, with axe-core in it. Not as a script element: a Content-Security-Policy does not stop this.
  async function open(url, viewport) {
    const context = await browser.newContext({ viewport });
    await context.addInitScript({ path: 'axe.min.js' });
    await context.addInitScript(() => {
      // How an element looks where a focus can show: on itself, on what follows it (a file field shows it there) and around it.
      window.e2eLook = el => [el, el.nextElementSibling, el.parentElement].filter(Boolean).map(e => {
        const s = getComputedStyle(e);
        return [s.outlineStyle, s.outlineWidth, s.outlineColor, s.outlineOffset, s.boxShadow, s.borderTopColor, s.borderBottomColor, s.borderBottomWidth, s.backgroundColor, s.color, s.textDecorationLine].join(' ');
      }).join(' | ');
    });
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    page.setDefaultNavigationTimeout(30000); // why: page.e2e.js
    const errors = [];
    // The "ResizeObserver loop" notice is the browser postponing a layout step (UIkit), not a script that failed.
    page.on('pageerror', e => /^ResizeObserver loop/.test(e.message) || errors.push(e.message));
    const response = await page.goto(url, { waitUntil: 'load' });
    const loaded = Date.now();
    // A colour on its way from one state to the other says nothing about either: every state is there at once.
    await page.addStyleTag({ content: '*, *::before, *::after { transition: none !important; }' });
    await finished(page);
    return { context, page, errors, status: response.status(), loaded };
  }

  // UIkit sets its elements up over some frames: finished is the page that has not changed for a tenth of a second.
  async function finished(page) {
    await until(page, 8000, () => document.readyState === 'complete' && window.UIkit && window.UIkit._initialized !== false);
    await page.evaluate(() => new Promise(done => {
      const finish = () => { observer.disconnect(); done(); };
      const observer = new MutationObserver(() => { clearTimeout(quiet); quiet = setTimeout(finish, 100); });
      let quiet = setTimeout(finish, 100);
      observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
      setTimeout(finish, 3000);
    }));
  }

  // The element that has the focus: its number on this page, what it is, how it looks now.
  const focused = page => page.evaluate(([FORM, known]) => {
    const el = document.activeElement;
    if (!el || el === document.body || el === document.documentElement) return null;
    const stops = window.e2eStops ??= [];
    const n = stops.includes(el) ? stops.indexOf(el) : stops.push(el) - 1;
    const box = el.getBoundingClientRect();
    const name = (el.getAttribute('aria-label') || el.labels?.[0]?.textContent || el.textContent || el.getAttribute('title') || '').trim().replace(/\s+/g, ' ').slice(0, 40);
    return {
      n, known: el.matches(known), inForm: !!el.closest(FORM), tag: el.localName, type: el.type ?? '', field: el.getAttribute('name') ?? '', name, href: el.getAttribute('href') ?? '',
      look: window.e2eLook(el), there: box.width > 0 && box.height > 0 && el.checkVisibility({ visibilityProperty: true }),
    };
  }, [FORM, known]);
  const what = s => `${s.tag} "${s.name}"${s.href && ` ${s.href}`}`;
  const id = c => `${c.tag}${c.type && ` ${c.type}`}${c.field && ` ${c.field}`}`;

  // Tab, on a page that was just loaded, until the focus leaves the page or is back at the first element. Once per page:
  // a second walk does not start at the top again in every browser. The focus shows on a stop that looks another way
  // with the focus than without it.
  async function walk(page) {
    const stops = [];
    let end = 'no end after 150 elements';
    while (stops.length < 150) {
      await page.keyboard.press('Tab');
      await until(page, 500, n => (window.e2eStops ?? [])[n] !== document.activeElement, stops.at(-1)?.n ?? -1); // Firefox moves the focus a moment after the key
      const stop = await focused(page);
      if (!stop || stop.n === stops[0]?.n) { end = ''; break; }
      if (stops.some(s => s.n === stop.n)) { end = `after ${what(stops.at(-1))} the focus is on ${what(stop)} again`; break; }
      stops.push(stop);
    }
    const calm = await page.evaluate(() => { document.activeElement?.blur?.(); return (window.e2eStops ?? []).map(el => window.e2eLook(el)); });
    for (const stop of stops) stop.shown = stop.there && stop.look !== calm[stop.n];
    return { stops, end };
  }

  // axe-core, every rule. Outside the form a finding is named by its rule and the start of its element: the form moves
  // the place of what follows it, not its HTML.
  const audit = page => page.evaluate(async ([FORM, known]) => {
    const found = await window.axe.run(document, { resultTypes: ['violations'], elementRef: true });
    return {
      rules: found.passes.length + found.violations.length,
      violations: found.violations.flatMap(v => v.nodes.map(node => ({
        rule: v.id, impact: v.impact, help: v.help, html: node.html.replace(/\s+/g, ' ').slice(0, 120),
        inForm: !!node.element?.closest(FORM), known: !!node.element?.matches(known),
      }))),
    };
  }, [FORM, known]);
  const told = list => list.map(v => `${v.rule} (${v.impact}): ${v.html}`);

  // What Tab must reach in the form, in the order of the page: every control that shows and is not switched off. One that
  // is taken out of the Tab order counts too, unless it is hidden from assistive technology as well (the text beside a
  // file field, which only shows the name of the chosen file).
  const controls = page => page.evaluate(FORM => {
    const form = document.querySelector(FORM);
    return [...form.querySelectorAll('input, select, textarea, button, a[href], [tabindex]')].filter(el => {
      const box = el.getBoundingClientRect();
      if (el.type === 'hidden' || el.disabled || el.closest('[aria-hidden="true"]') || !(box.width > 0 && box.height > 0) || !el.checkVisibility({ visibilityProperty: true })) return false;
      if (el.type !== 'radio') return true;
      // Tab stops once in a group of radio buttons: on the chosen one, or on the first.
      const group = [...form.querySelectorAll(`input[type=radio][name="${CSS.escape(el.name)}"]`)];
      return el === (group.find(r => r.checked) ?? group[0]);
    }).map(el => {
      const text = el.localName === 'button' || el.localName === 'a' ? el.textContent : '';
      const label = (el.getAttribute('aria-label') || [...(el.labels ?? [])].map(l => l.textContent).join(' ') || text).trim().replace(/\s+/g, ' ');
      const group = el.closest('fieldset');
      return { tag: el.localName, type: el.type ?? '', field: el.getAttribute('name') ?? '', label, group: group ? (group.querySelector('legend')?.textContent ?? '').trim() : null };
    });
  }, FORM);

  // Fills what is on screen; `email` is the address to try, none leaves the address as it is.
  const fill = async (page, email) => {
    for (const el of await page.locator(`${FORM} :is(input:not([type=hidden]), textarea, select)`).all()) {
      if (!await el.isVisible() || await el.evaluate(e => e.readOnly)) continue;
      const type = await el.evaluate(e => e.type);
      if (type === 'email') { if (email) await el.fill(email); }
      else if (type === 'checkbox') await el.check();
      else if (type === 'radio' || type === 'file') continue;
      else if (type.startsWith('select')) await el.selectOption({ index: 1 });
      else if (type === 'number') await el.fill('2');
      else if (type === 'tel') await el.fill('+49 30 1234567');
      else if (type === 'url') await el.fill('https://example.com');
      else if (type === 'date') await el.fill('2026-12-31');
      else await el.fill('Hello from a keyboard');
    }
  };

  // The form with the keyboard alone: Tab to an element, then a key on it. Never a click, never a focus set by a script.
  async function use(page, name, loaded) {
    const form = page.locator(FORM).first(), email = form.locator('input[type=email]').first();
    const next = form.locator('[data-bfforms-next]'), back = form.locator('[data-bfforms-back]'), send = form.locator('button[type=submit]');
    const step = n => until(page, 3000, ([FORM, n]) => document.querySelector(FORM).dataset.bfformsStep === String(n), [FORM, n]);
    const key = async (target, label, k) => {
      const on = () => target.evaluate(el => document.activeElement === el);
      for (const tab of ['Tab', 'Shift+Tab']) {
        for (let n = 0; n < 40 && !await on(); n++) {
          await page.keyboard.press(tab);
          await page.waitForTimeout(40); // Firefox moves the focus a moment after the key
        }
      }
      check(`${name}: Tab reaches ${label}`, await on());
      await page.keyboard.press(k);
    };
    // Who cannot see the page is where the focus is: on nothing, they are at the top of the page again.
    const held = async when => {
      const at = await page.evaluate(FORM => {
        const el = document.activeElement, box = el?.getBoundingClientRect(), inside = !!el?.closest(FORM);
        const shows = !!box && box.width > 0 && box.height > 0 && el.checkVisibility({ visibilityProperty: true });
        return { ok: inside && shows, what: !el || el === document.body ? 'nothing' : `${el.localName} ${el.getAttribute('name') ?? el.textContent.trim().slice(0, 20)}${inside ? '' : ', outside the form'}${shows ? '' : ', which does not show'}` };
      }, FORM);
      check(`${name}: ${when} the focus is on something of the form that shows`, at.ok, `the focus is on ${at.what}`);
    };
    const answer = () => page.evaluate(FORM => {
      const form = document.querySelector(FORM), box = form.querySelector('.el-status'), first = form.querySelector('[aria-invalid="true"]');
      const why = (first?.getAttribute('aria-describedby') ?? '').split(/\s+/).map(i => document.getElementById(i)).filter(e => e && e.checkVisibility()).map(e => e.textContent.trim()).join(' ');
      return {
        live: box.getAttribute('role') === 'status' && box.getAttribute('aria-live') === 'polite' && box.checkVisibility(), text: box.textContent.trim(),
        marked: form.querySelectorAll('[aria-invalid]').length, field: first?.getAttribute('name') ?? '', why, onIt: !!first && document.activeElement === first,
        focus: document.activeElement === document.body ? 'nothing' : `${document.activeElement.localName} ${document.activeElement.getAttribute('name') ?? document.activeElement.textContent.trim().slice(0, 20)}`,
      };
    }, FORM);

    const steps = await next.isVisible();
    await fill(page, 'a@b'); // fine for the browser, refused by every form plugin
    if (steps) {
      await key(email, 'the first field', 'Enter');
      check(`${name}: Enter in a field goes on to the next step`, await step(2));
      await held('after Enter in a field');
      await key(back, 'Back', 'Enter');
      check(`${name}: Back takes the keyboard`, await step(1));
      await held('after Back');
      await key(next, 'Next', 'Space');
      check(`${name}: Next takes the keyboard`, await step(2));
      await held('after Next');
      await fill(page, '');
    }
    await page.waitForTimeout(Math.max(0, 3500 - (Date.now() - loaded))); // faster than a person is refused
    await key(send, 'Send', 'Enter');
    await form.locator('.el-status .uk-alert-danger').waitFor({ state: 'visible' });
    await until(page, 3000, FORM => !document.querySelector(FORM).hasAttribute('aria-busy'), FORM);
    const refused = await answer();
    check(`${name}: a refused answer is told in a live region`, refused.live && refused.text !== '', refused);
    check(`${name}: the refused field is marked and says why to who cannot see it`, refused.marked > 0 && refused.why !== '', refused);
    check(`${name}: the focus goes to the refused field`, refused.onIt, `the focus is on ${refused.focus}, refused is ${refused.field}`);
    await held('after a refused answer');

    await email.fill('visitor@bf-e2e.test');
    if (steps) {
      await key(next, 'Next after the correction', 'Enter');
      check(`${name}: Next goes on after the correction`, await step(2));
    }
    await key(send, 'Send after the correction', 'Enter');
    await form.locator('.el-status .uk-alert-success').waitFor({ state: 'visible' });
    await until(page, 3000, FORM => !document.querySelector(FORM).hasAttribute('aria-busy'), FORM);
    const accepted = await answer();
    check(`${name}: an accepted answer is told in a live region`, accepted.live && accepted.text !== '', accepted);
    check(`${name}: nothing is marked as refused any more`, accepted.marked === 0, accepted);
    await held('after an accepted answer');
  }

  for (const [title, url] of Object.entries(pages)) {
    for (const [size, viewport] of Object.entries(sizes)) {
      const name = `${mode} the plugin, ${title}, ${size}`, was = before?.[`${title} ${size}`];
      const { context, page, errors, status, loaded } = await open(url, viewport);
      try {
        const forms = await page.locator(FORM).count();
        const { stops, end } = await walk(page);
        const found = await audit(page);
        check(`${name}: the page answers 200`, status === 200, status);
        check(`${name}: the page ${mode === 'with' ? 'carries the form' : 'carries no form'}`, mode === 'with' ? forms > 0 : forms === 0, forms);
        check(`${name}: axe looked at the page`, found.rules > 0, found.rules);
        check(`${name}: the walk with Tab has an end, nothing holds the focus`, end === '' && stops.length > 0, end || 'no element takes the focus');
        if (mode === 'with') {
          const outside = stops.filter(s => !s.inForm), inside = stops.filter(s => s.inForm), expected = await controls(page);
          const same = outside.length === was.stops.length && outside.every((s, n) => s.tag === was.stops[n].tag && s.href === was.stops[n].href && s.name === was.stops[n].name);
          const other = same ? outside.filter((s, n) => s.shown !== was.stops[n].shown) : [];
          const dark = inside.filter(s => !s.shown), unnamed = expected.filter(c => !c.label || c.group === '');
          const more = found.violations.filter(v => !v.inForm && !was.violations.some(w => w.rule === v.rule && w.html === v.html));
          const ours = found.violations.filter(v => v.inForm && !placed.includes(v.rule)), where = found.violations.filter(v => v.inForm && placed.includes(v.rule));
          check(`${name}: around the form Tab reaches the same elements in the same order as without the plugin`, same, { without: was.stops.map(what), with: outside.map(what) });
          check(`${name}: around the form the focus shows as without the plugin`, other.length === 0, other.map(what));
          check(`${name}: Tab reaches every control of the form, in its order`, alike(inside.map(id), expected.map(id)), { 'the form has': expected.map(id), 'Tab reached': inside.map(id) });
          check(`${name}: the focus shows on each control of the form`, dark.every(s => s.known), dark.filter(s => !s.known).map(id));
          check(`${name}: every control of the form has a name`, unnamed.length === 0, unnamed.map(id));
          check(`${name}: nothing more for axe around the form than without the plugin`, more.length === 0, told(more));
          check(`${name}: nothing for axe in the form`, ours.every(v => v.known), told(ours.filter(v => !v.known)));
          if (dark.some(s => s.known) || ours.some(v => v.known)) {
            notes.push(`${name}: known: no focus shows on ${dark.filter(s => s.known).map(id).join(', ') || 'none'}; for axe: ${[...new Set(ours.filter(v => v.known).map(v => `${v.rule} (${v.impact})`))].join(', ') || 'nothing'}`);
          }
          if (where.length) notes.push(`${name}: the page has the form outside a landmark: axe, ${[...new Set(where.map(v => `${v.rule} (${v.impact})`))].join(', ')}, ${where.length} times in the form`);
          await use(page, name, loaded);
        } else {
          for (const v of found.violations) (theirs[`axe, ${v.rule} (${v.impact}): ${v.help}`] ??= []).push(`${title} ${size}`);
          for (const s of stops.filter(s => !s.shown)) (theirs[`the focus does not show on ${what(s)}`] ??= []).push(`${title} ${size}`);
          seen[`${title} ${size}`] = { stops: stops.map(({ tag, name, href, shown }) => ({ tag, name, href, shown })), violations: found.violations.map(({ rule, html }) => ({ rule, html })) };
        }
        check(`${name}: no script error`, errors.length === 0, errors);
      } catch (e) {
        check(`${name}: runs to the end`, false, e.message.slice(0, 400));
      } finally {
        await context.close();
      }
    }
  }
  // Not the plugin's: told once, with the pages it was seen on.
  for (const [found, where] of Object.entries(theirs)) notes.push(`without the plugin, ${found}: ${where.length} times, on ${[...new Set(where)].join(', ')}`);
  return JSON.stringify({ results, notes, seen });
}
