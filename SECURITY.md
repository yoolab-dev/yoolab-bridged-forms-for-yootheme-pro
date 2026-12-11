# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Once the repository is published, use its private vulnerability reporting: "Security" tab, then
  "Report a vulnerability".
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, the form
  plugin and its version, and the steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Scope notes

- **The form plugin stays in charge.** Validation, spam filters, nonces, mail and entries run in
  the bound plugin (Contact Form 7, Gravity Forms, WPForms or Convert Forms). The bridge never switches one of its checks off; a way
  to submit that skips a plugin check is a vulnerability.
- **Public submit route** (`bfforms/submit`, no session CSRF by design):
  - the target form comes from a token signed with the site secret (HMAC-SHA256), so a visitor
    cannot retarget an element to another form or plugin;
  - only fields in the plugin's current schema, plus a fixed list of plugin token fields
    (nonce, captcha response), reach the plugin;
  - honeypot, 3-second minimum fill time and a per-IP+form rate limit (IP stored only as a hash);
  - the no-JavaScript redirect only goes back to a same-origin `Referer`.
- **Builder routes** (`bfforms/forms`, `bfforms/schema`) require YOOtheme's CSRF header and, on
  WordPress, the `edit_theme_options` capability.
- **Output:** every plugin value and message is escaped in PHP templates and inserted as text in
  JavaScript, never as HTML.
- **Logs** carry ids and outcomes only — never field values, emails, IPs or tokens.
