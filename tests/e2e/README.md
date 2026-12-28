# End-to-end checks (local WordPress and Joomla)

## Forms designed in the builder

Each script needs its own stack, with YOOtheme Pro, the form plugins and this plugin installed:

| Script | Stack | Covers |
|---|---|---|
| `python3 -I tests/e2e/e2e_wp.py` | `dev/wordpress/compose.yml` | Gravity Forms, Contact Form 7, WPForms: create, save twice, place, submit, the plugin's own mail, forged extra fields on Gravity Forms (needs `mail-sink.mu-plugin.php`, see below) |
| `python3 -I tests/e2e/e2e_joomla.py` | `dev/joomla/compose.yml` | Convert Forms: create, two-way sync, import, place, submit, refusals |
| `python3 -I tests/e2e/e2e_joomla_static.py ../exporter` | `dev/joomla/compose.yml` + Bifrost | The same form on the static copy: forwarded, queued while Joomla is stopped, replayed by the cron |

They also install `event-probe/`, a test add-on that listens to the plugin's events, and remove it at
the end.

They leave their forms and pages in the lab; titles start with "E2E".

## Bridged Form element (WordPress)

Run against a WordPress with YOOtheme Pro, Contact Form 7 and this plugin installed.

1. Copy `mail-sink.mu-plugin.php` into `wp-content/mu-plugins/`: every `wp_mail()` is written to
   `/tmp/wp-mail.jsonl` in the container instead of being sent.
2. Create a CF7 form with the tags of `contactForm()` in `tests/Support/Cf7Fakes.php`, add a
   Bridged Form bound to it on a page, sync and save.
3. Delete the `bfforms_rl_*` transients, then run `python3 -I tests/e2e/e2e_http.py`.

Covered: too-fast rejection, CF7 validation messages per field (422), honeypot, forged binding,
successful send with CF7's confirmation and mail, no-JS 303 (and no open redirect), rate limit.
Not covered here: the browser script (checked with playwright-cli), Turnstile against Cloudflare.
