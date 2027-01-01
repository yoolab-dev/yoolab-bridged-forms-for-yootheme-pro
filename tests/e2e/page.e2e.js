// Forms as a visitor uses them: steps, a rule, a refused answer, an accepted one, the way without scripts,
// and embed mode. run.sh fills SITE, PAGES ({name: address}) and WANTED. Each visit has its own context.
async main => {
  const site = 'SITE', pages = PAGES;
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name: `${site} ${name}`, pass: !!pass, detail: pass ? '' : JSON.stringify(detail) });
  const browser = main.context().browser();
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await main.evaluate(() => navigator.userAgent);
  const engine = /Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit';
  check('runs in WANTED', engine === 'WANTED', agent);

  async function visit(name, options, steps) {
    const context = await browser.newContext(options);
    try {
      const page = await context.newPage();
      page.setDefaultTimeout(10000);
      // Five browsers that just started ask the lab for some hundred files at once, and its web server adds few processes a
      // second: a page without the plugin takes up to 4 s then. Speed is the load test's subject.
      page.setDefaultNavigationTimeout(30000);
      const errors = [];
      // The "ResizeObserver loop" notice is the browser postponing a layout step (UIkit), not a script that failed.
      page.on('pageerror', e => /^ResizeObserver loop/.test(e.message) || errors.push(e.message));
      const response = await page.goto(pages[name], { waitUntil: 'load' });
      check(`${name}: page answers 200`, response.status() === 200, response.status());
      await steps(page);
      check(`${name}: no script error`, errors.length === 0, errors);
    } catch (e) {
      check(`${name}: runs to the end`, false, e.message.slice(0, 400));
    } finally {
      await context.close();
    }
  }

  const FORM = 'form[data-bfforms-canvas]';
  // Fills what is on screen; `email` is the address to try.
  const fill = async (page, email) => {
    for (const el of await page.locator(`${FORM} :is(input:not([type=hidden]), textarea, select)`).all()) {
      if (!await el.isVisible()) continue;
      const type = await el.evaluate(e => e.type);
      if (type === 'email') await el.fill(email);
      else if (type === 'checkbox') await el.check();
      else if (type.startsWith('select')) await el.selectOption({ label: 'Pro' });
      else await el.fill('Hello from a browser');
    }
  };

  // At the same time: each form has its own page and its own visitors, and each of them waits as long as a person needs.
  await Promise.all(Object.keys(pages).filter(n => !['bridge', 'embed', 'ffembed'].includes(n)).map(async name => {
    await visit(name, { viewport: { width: 1280, height: 800 } }, async page => {
      await page.evaluate(() => {
        window.seen = [];
        for (const type of ['bfforms:sent', 'bfforms:failed']) document.addEventListener(type, e => window.seen.push([type, e.detail.status ?? '', typeof e.detail.key]));
      });
      const next = page.locator('[data-bfforms-next]'), send = page.locator('[data-bfforms-submit]'), email = page.locator(`${FORM} input[type=email]`), text = page.locator(`${FORM} textarea`);
      const steps = name !== 'fluentform', ruled = ['gf', 'fluentform'].includes(name); // the free Fluent Forms has no steps
      if (steps) check(`${name}: starts on the first step`, await email.isVisible() && !await text.isVisible() && await next.isVisible() && !await send.isVisible());
      else check(`${name}: shows the whole form`, await email.isVisible() && await text.isVisible() && !await next.isVisible() && await send.isVisible());
      const rule = page.locator('[data-bfforms-logic]');
      if (ruled) check(`${name}: a field with an unmet rule is hidden`, await rule.count() === 1 && !await rule.isVisible());
      if (steps) {
        await next.click();
        check(`${name}: an empty required field keeps the step`, await email.isVisible() && !await text.isVisible());
      }
      await fill(page, 'a@b'); // fine for the browser, refused by every form plugin
      if (ruled) check(`${name}: the rule shows it`, await rule.isVisible());
      if (steps) {
        await next.click();
        check(`${name}: goes on to the next step`, await text.isVisible() && !await email.isVisible() && await send.isVisible());
        await fill(page, '');
      }
      await page.waitForTimeout(3500); // faster than a person is refused
      await send.click();
      const alert = page.locator('.el-status .uk-alert');
      await alert.waitFor({ state: 'visible' });
      const message = email.locator('xpath=ancestor::*[.//*[@data-bfforms-error]][1]//*[@data-bfforms-error]');
      check(`${name}: a refused answer goes back to its field and says why`, await email.isVisible() && (await message.textContent()).trim() !== '' && await email.getAttribute('aria-invalid') === 'true', await page.locator('.el-status').innerHTML());
      check(`${name}: what was typed is still there`, await text.inputValue() === 'Hello from a browser');
      await email.fill('visitor@bf-e2e.test');
      if (steps) await next.click();
      await send.click();
      await page.locator('.el-status .uk-alert-success').waitFor({ state: 'visible' });
      check(`${name}: accepted, and the form is empty again`, await text.inputValue() === '' && await page.locator('[aria-invalid]').count() === 0);
      const seen = await page.evaluate(() => window.seen);
      check(`${name}: tells other scripts, without values`, JSON.stringify(seen) === JSON.stringify([['bfforms:failed', 'invalid', 'string'], ['bfforms:sent', '', 'string']]), seen);
    });

    await visit(name, { viewport: { width: 390, height: 800 }, javaScriptEnabled: false }, async page => {
      await fill(page, 'visitor@bf-e2e.test');
      const wide = await page.locator(FORM).evaluate(f => f.scrollWidth <= document.documentElement.clientWidth).catch(() => true);
      check(`${name}: fits a phone`, wide);
      await page.waitForTimeout(3500);
      await page.locator('[data-bfforms-submit]').click();
      await page.waitForURL(/bf_status=/);
      const alert = page.locator('.el-status .uk-alert-success');
      check(`${name}: without scripts the answer is on the page`, await alert.count() === 1 && await alert.isVisible(), page.url());
    });
  }));

  if (pages.embed) {
    await visit('embed', { viewport: { width: 1280, height: 800 } }, async page => {
      await page.evaluate(() => { window.seen = []; for (const type of ['bfforms:sent', 'bfforms:failed']) document.addEventListener(type, e => window.seen.push(type)); });
      await page.waitForFunction(() => window.wpcf7?.submit);
      await page.check('[name=consent]'); // Contact Form 7 keeps its button off until then
      await page.locator('form.wpcf7-form [type=submit]').click();
      await page.locator('.el-status .uk-alert-danger').waitFor({ state: 'visible' });
      check('embed: the plugin\'s refusal is shown in the site\'s look', await page.locator('.wpcf7-not-valid-tip.uk-text-danger').count() > 0);
      await page.selectOption('[name=topic]', 'Sales');
      // Leaving a field removes its message and moves the button up; a click started before that misses it.
      for (const [name, value] of [['your-name', 'Ada'], ['your-email', 'ada@example.com'], ['your-message', 'Hello from a browser']]) {
        await page.fill(`[name=${name}]`, value);
        await page.press(`[name=${name}]`, 'Tab');
      }
      await page.waitForFunction(() => !document.querySelector('.wpcf7-not-valid-tip'));
      await page.locator('form.wpcf7-form [type=submit]').click();
      await page.locator('.el-status .uk-alert-success').waitFor({ state: 'visible' });
      const seen = await page.evaluate(() => window.seen);
      check('embed: accepted, and other scripts are told', seen.at(-1) === 'bfforms:sent' && seen.includes('bfforms:failed'), seen);
    });

    // Contact Form 7 checks a field when the visitor leaves it. Going to Send with the mouse does that at the press:
    // the field's message goes away and the button with it, before the release.
    await visit('embed', { viewport: { width: 1280, height: 800 } }, async page => {
      let sent = 0;
      page.on('request', r => { if (r.method() === 'POST' && r.url().includes('/feedback')) sent++; });
      await page.waitForFunction(() => window.wpcf7?.submit);
      const send = page.locator('form.wpcf7-form [type=submit]'), refused = page.locator('.el-status .uk-alert-danger');
      const answered = async count => { // the request is out, and its answer is on the page
        await page.waitForFunction(() => !document.querySelector('form.wpcf7-form.submitting'));
        await page.waitForTimeout(1000);
        return sent === count;
      };
      // Fills everything and stays in the last field; returns the middle of the button, scrolled into view.
      const last = async () => {
        await page.selectOption('[name=topic]', 'Sales');
        // Typed: Firefox does not tell the page that a field filled by a script was changed.
        for (const [name, value] of [['your-name', 'Ada'], ['your-email', 'ada@example.com'], ['your-message', 'Hello from a browser']]) {
          await page.fill(`[name=${name}]`, '');
          await page.focus(`[name=${name}]`);
          await page.keyboard.type(value);
        }
        await page.waitForFunction(() => document.querySelectorAll('.wpcf7-not-valid-tip').length === 1);
        await send.scrollIntoViewIfNeeded();
        const box = await send.boundingBox();
        return { x: box.x + box.width / 2, y: box.y + box.height / 2, top: box.y };
      };
      await page.check('[name=consent]');
      await send.click();
      await refused.waitFor({ state: 'visible' });

      let at = await last();
      await page.mouse.move(at.x, at.y);
      await page.mouse.down();
      await page.waitForFunction(() => !document.querySelector('.wpcf7-not-valid-tip'));
      const moved = at.top - (await send.boundingBox()).y;
      check('embed click: the button moves away under the mouse', moved > 20, moved);
      await page.mouse.move(300, 5);
      await page.mouse.up();
      check('embed click: released elsewhere, nothing is sent', await answered(1), sent);

      // The message again: emptied, left, and written.
      await page.focus('[name=your-message]');
      await page.keyboard.press('ControlOrMeta+A');
      await page.keyboard.press('Delete');
      await page.keyboard.press('Tab');
      await page.waitForFunction(() => document.querySelector('.wpcf7-not-valid-tip'));
      at = await last();
      await page.mouse.move(at.x, at.y);
      await page.mouse.down();
      await page.waitForFunction(() => !document.querySelector('.wpcf7-not-valid-tip'));
      await page.mouse.up();
      check('embed click: the first click sends, once', await answered(2) && await page.locator('.el-status .uk-alert-success').isVisible(), sent);

      // Without a mouse: the keyboard, and what a screen reader does. Each asks once.
      await page.check('[name=consent]');
      await send.focus();
      await page.keyboard.press('Enter');
      check('embed click: Enter on the button asks once', await answered(3), sent);
      await page.keyboard.press('Space');
      check('embed click: the space bar too', await answered(4), sent);
      check('embed click: the keyboard stays on the button', await send.evaluate(b => b === document.activeElement));
      check('embed click: the refused fields say so to a screen reader', await page.locator('.wpcf7-form [name=your-message]').getAttribute('aria-invalid') === 'true' && (await page.locator('.screen-reader-response').textContent()).trim() !== '');
      await send.evaluate(b => b.click());
      check('embed click: a click without a mouse too', await answered(5), sent);
      await send.click();
      check('embed click: and an ordinary click', await answered(6), sent);
    });

    await visit('embed', { viewport: { width: 390, height: 800 }, hasTouch: true }, async page => {
      let sent = 0;
      page.on('request', r => { if (r.method() === 'POST' && r.url().includes('/feedback')) sent++; });
      await page.waitForFunction(() => window.wpcf7?.submit);
      const send = page.locator('form.wpcf7-form [type=submit]');
      await page.check('[name=consent]');
      await page.selectOption('[name=topic]', 'Sales');
      const type = async (name, value) => { await page.focus(`[name=${name}]`); await page.keyboard.type(value); };
      await type('your-name', 'Ada');
      await type('your-email', 'ada@example.com');
      await send.click();
      await page.locator('.el-status .uk-alert-danger').waitFor({ state: 'visible' });
      await type('your-message', 'Hello from a browser');
      await send.scrollIntoViewIfNeeded();
      const box = await send.boundingBox();
      await page.touchscreen.tap(box.x + box.width / 2, box.y + box.height / 2);
      await page.locator('.el-status .uk-alert-success').waitFor({ state: 'visible' }).catch(() => {});
      await page.waitForTimeout(1000);
      check('embed touch: the first tap sends, once', sent === 2 && await page.locator('.el-status .uk-alert-success').isVisible(), [sent, await page.inputValue('[name=your-email]'), await page.locator('.el-status').innerHTML(), await page.locator('.wpcf7-not-valid-tip').allTextContents()]);
    });
  }

  // Fluent Forms draws and sends its own form here; only the look and the messages are ours.
  if (pages.ffembed) {
    await visit('ffembed', { viewport: { width: 1280, height: 800 } }, async page => {
      await page.evaluate(() => { window.seen = []; for (const type of ['bfforms:sent', 'bfforms:failed']) document.addEventListener(type, e => window.seen.push(type)); });
      const form = page.locator('form.frm-fluent-form'), send = form.locator('[type=submit]');
      await page.waitForFunction(() => document.querySelector('form.frm-fluent-form.ff-form-loaded') && window.fluentFormApp);
      check('ffembed: the form has the site\'s look, its button the site\'s colour', await send.evaluate(b => { const own = document.body.appendChild(Object.assign(document.createElement('button'), { className: 'uk-button uk-button-primary' })); const same = getComputedStyle(b).backgroundColor === getComputedStyle(own).backgroundColor; own.remove(); return same; }) && await form.locator('input.uk-input').count() > 0 && await form.locator('textarea.uk-textarea').count() === 1 && await send.evaluate(b => b.classList.contains('uk-button')), await form.evaluate(f => f.outerHTML.slice(0, 1500)));
      await send.click();
      const tips = form.locator('.error.text-danger');
      await tips.first().waitFor({ state: 'visible' });
      check('ffembed: its messages are shown in the site\'s look', await tips.count() === 2 && await form.locator('.error.text-danger.uk-text-danger').count() === 2, await tips.evaluateAll(t => t.map(e => e.outerHTML)));
      await form.locator('input[type=email]').fill('visitor@bf-e2e.test');
      await form.locator('textarea').fill('Hello from a browser');
      await page.waitForTimeout(1600); // its script takes one submission in 1.5 seconds
      await send.click();
      await page.locator('.el-status .uk-alert-success').waitFor({ state: 'visible' });
      check('ffembed: accepted, and other scripts are told', (await page.evaluate(() => window.seen)).at(-1) === 'bfforms:sent', await page.evaluate(() => window.seen));
    });
  }
  return JSON.stringify(results);
}
