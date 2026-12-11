# End-to-end checks (local WordPress)

Run against a WordPress with YOOtheme Pro, Contact Form 7 and this plugin installed.

1. Copy `mail-sink.mu-plugin.php` into `wp-content/mu-plugins/`: every `wp_mail()` is written to
   `/tmp/wp-mail.jsonl` in the container instead of being sent.
2. Create a CF7 form with the tags of `contactForm()` in `tests/Support/Cf7Fakes.php`, add a
   Bridged Form bound to it on a page, sync and save.
3. Delete the `bfforms_rl_*` transients, then run `python3 -I tests/e2e/e2e_http.py`.

Covered: too-fast rejection, CF7 validation messages per field (422), honeypot, forged binding,
successful send with CF7's confirmation and mail, no-JS 303 (and no open redirect), rate limit.
Not covered here: the browser script (checked with playwright-cli), Turnstile against Cloudflare.
