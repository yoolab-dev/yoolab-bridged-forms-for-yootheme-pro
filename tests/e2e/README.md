# End-to-end checks (local WordPress and Joomla)

The lab has five sites, all with YOOtheme Pro and the form plugins in their newest versions: WordPress (`wordpress`),
Joomla 6 (`joomla`) and Joomla 5.4 (`joomla54`) on PHP 8.4, the lowest PHP the plugin accepts, and WordPress on PHP 8.6
(`wordpress-php86`) and Joomla 6 on PHP 8.5 (`joomla-php85`), the newest ones. Each site is on the latest patch of its
line: the only versions a release accepts. YOOtheme Pro, Gravity Forms, WPForms and Convert Forms are commercial or need
an account: their zips are found next to the repository or through `YOOTHEME_ZIPS` and `FORM_PLUGIN_ZIPS`, and are
never committed.

```bash
npm ci                          # axe-core for a11y.e2e.js
tests/e2e/lab/setup.sh          # start and install; safe to run again
tests/e2e/run.sh                # everything below, from freshly built zips, the five sites at the same time
tests/e2e/run.sh "joomla54"     # one site, or several in quotes
tests/e2e/upgrade.sh            # published release → this one → a later one, through each CMS's updater
tests/e2e/lab/compose.sh stop   # keeps the data; "down -v" removes it
```

On every site PHP must report nothing that names the plugin while the suites run; on the two sites with the newest PHP
that includes deprecations and notices. What PHP reports about other code is told in a `note` line and not counted.

With `BROWSER=firefox` or `webkit` it runs `page.e2e.js` and `a11y.e2e.js` only: the rest needs no browser, so
Chrome's run covers it.

| Script | Covers |
|---|---|
| `e2e_wp.py` | Gravity Forms, Contact Form 7, WPForms, Fluent Forms: create, save twice, place, submit, the plugin's own mail (Contact Form 7: with every field; Fluent Forms: after its notification is switched on), add-on events, forged extra fields |
| `e2e_joomla.py` | Convert Forms: create, two-way sync, import, place, submit, refusals, add-on events |
| `e2e_http.py <page>` | The Bridged Form element with Contact Form 7: messages per field, honeypot, forged binding, mail, no-JS redirect, rate limit |
| `losses.py` | What a visitor could lose: files that are too large or too many, long texts, the form plugin's Turnstile (Cloudflare's test keys, so it needs the network) |
| `abuse.py <site>` | What a stranger could send: a burst, huge tokens, forged posts, odd shapes |
| `page.e2e.js` | A real browser: steps, a rule, refused and accepted answers, no JavaScript, embed mode (Fluent Forms with its own script too) |
| `a11y.e2e.js` | The pages with a form, at desktop and phone width, first with the plugin off (the page then has no form: the measure), then with it on: axe-core finds nothing in the form and nothing more around it, every control has a name, Tab reaches each in its order and the focus shows, the page around the form is as before. Then the keyboard alone: steps, a refused answer, an accepted one; the focus stays on something of the form that shows, the answer is in a live region |
| `language.sh <site>` | A German site: the page, refused submissions, no JavaScript, a text of the site's own, the stylesheet of embed mode |
| `faults.sh <site>` | The plugin broken on purpose: missing files, a broken form plugin, a missing table |
| `upgrade.sh` | Not part of `run.sh`. On `wordpress`, `joomla` and `joomla54`: the published release, the update to this build and to a later one through the CMS's own updater, forms and settings kept; then the CMS made one patch older than the minimum of its line, where the installer must refuse and say why |
| `stress.sh` | Not part of `run.sh`. Load on the page with the form, and valid submissions from many visitors (`load_targets.py`). It stops with a message when the plugin is not installed on the site, or is the made-up version the upgrade test leaves |
| `e2e_joomla_static.py ../exporter` | Not part of `run.sh`. A form on the static copy: forwarded, queued while Joomla is stopped, replayed by the cron. Needs the static exporter and its connector |

The suites leave their forms and pages in the lab; titles start with "E2E". They install `event-probe/`, a test
add-on that listens to the plugin's events, and remove it at the end. WordPress' mail goes to `/tmp/wp-mail.jsonl` in
the container (`mail-sink.mu-plugin.php`).

Not covered: HTTPS, a proxy in front of the site, a real Turnstile key, the Turnstile widget with the keyboard and
axe-core, a screen reader itself, WPForms Lite, Convert Forms Pro, Fluent Forms Pro, Fluent Forms on a static copy.
