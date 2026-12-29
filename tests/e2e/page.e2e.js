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

  for (const name of Object.keys(pages).filter(n => !['bridge', 'embed'].includes(n))) {
    await visit(name, { viewport: { width: 1280, height: 800 } }, async page => {
      await page.evaluate(() => {
        window.seen = [];
        for (const type of ['bfforms:sent', 'bfforms:failed']) document.addEventListener(type, e => window.seen.push([type, e.detail.status ?? '', typeof e.detail.key]));
      });
      const next = page.locator('[data-bfforms-next]'), send = page.locator('[data-bfforms-submit]'), email = page.locator(`${FORM} input[type=email]`), text = page.locator(`${FORM} textarea`);
      check(`${name}: starts on the first step`, await email.isVisible() && !await text.isVisible() && await next.isVisible() && !await send.isVisible());
      const rule = page.locator('[data-bfforms-logic]');
      if (name === 'gf') check(`${name}: a field with an unmet rule is hidden`, await rule.count() === 1 && !await rule.isVisible());
      await next.click();
      check(`${name}: an empty required field keeps the step`, await email.isVisible() && !await text.isVisible());
      await fill(page, 'a@b'); // fine for the browser, refused by every form plugin
      if (name === 'gf') check(`${name}: the rule shows it`, await rule.isVisible());
      await next.click();
      check(`${name}: goes on to the next step`, await text.isVisible() && !await email.isVisible() && await send.isVisible());
      await fill(page, '');
      await page.waitForTimeout(3500); // faster than a person is refused
      await send.click();
      const alert = page.locator('.el-status .uk-alert');
      await alert.waitFor({ state: 'visible' });
      const message = email.locator('xpath=ancestor::*[.//*[@data-bfforms-error]][1]//*[@data-bfforms-error]');
      check(`${name}: a refused answer goes back to its field and says why`, await email.isVisible() && (await message.textContent()).trim() !== '' && await email.getAttribute('aria-invalid') === 'true', await page.locator('.el-status').innerHTML());
      check(`${name}: what was typed is still there`, await text.inputValue() === 'Hello from a browser');
      await email.fill('visitor@bf-e2e.test');
      await next.click();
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
  }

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
  }
  return JSON.stringify(results);
}
