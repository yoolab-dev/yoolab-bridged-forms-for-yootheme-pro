# End-to-end checks (local WordPress and Joomla)

The lab has WordPress and Joomla, both with YOOtheme Pro and the form plugins, in the newest versions: the only ones a
release accepts. YOOtheme Pro, Gravity Forms, WPForms and Convert Forms are commercial or need an account: their zips
are found next to the repository or through `YOOTHEME_ZIPS` and `FORM_PLUGIN_ZIPS`, and are never committed.

```bash
tests/e2e/lab/setup.sh          # start and install; safe to run again
tests/e2e/run.sh                # everything below, from freshly built zips, both sites at the same time
tests/e2e/upgrade.sh            # published release → this one → a later one, through each CMS's updater
tests/e2e/lab/compose.sh stop   # keeps the data; "down -v" removes it
```

With `BROWSER=firefox` or `webkit` it runs `page.e2e.js` only: the rest needs no browser, so Chrome's run covers it.

| Script | Covers |
|---|---|
| `e2e_wp.py` | Gravity Forms, Contact Form 7, WPForms: create, save twice, place, submit, the plugin's own mail (Contact Form 7: with every field), add-on events, forged extra fields |
| `e2e_joomla.py` | Convert Forms: create, two-way sync, import, place, submit, refusals, add-on events |
| `e2e_http.py <page>` | The Bridged Form element with Contact Form 7: messages per field, honeypot, forged binding, mail, no-JS redirect, rate limit |
| `losses.py` | What a visitor could lose: files that are too large or too many, long texts, the form plugin's Turnstile (Cloudflare's test keys, so it needs the network) |
| `abuse.py <site>` | What a stranger could send: a burst, huge tokens, forged posts, odd shapes |
| `page.e2e.js` | A real browser: steps, a rule, refused and accepted answers, no JavaScript, embed mode |
| `language.sh <site>` | A German site: the page, refused submissions, no JavaScript, a text of the site's own, the stylesheet of embed mode |
| `faults.sh <site>` | The plugin broken on purpose: missing files, a broken form plugin, a missing table |
| `stress.sh` | Not part of `run.sh`. Load on the page with the form, and valid submissions from many visitors (`load_targets.py`) |
| `e2e_joomla_static.py ../exporter` | Not part of `run.sh`. A form on the static copy: forwarded, queued while Joomla is stopped, replayed by the cron. Needs the static exporter and its connector |

The suites leave their forms and pages in the lab; titles start with "E2E". They install `event-probe/`, a test
add-on that listens to the plugin's events, and remove it at the end. WordPress' mail goes to `/tmp/wp-mail.jsonl` in
the container (`mail-sink.mu-plugin.php`).

Not covered: HTTPS, a proxy in front of the site, a real Turnstile key, WPForms Lite, Convert Forms Pro.
