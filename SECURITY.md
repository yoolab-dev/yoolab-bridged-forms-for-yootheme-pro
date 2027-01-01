# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use the repository's private vulnerability reporting: "Security" tab, then "Report a vulnerability".
- No GitHub account? Write to security@yoolab.dev.
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, the form
  plugin and its version, and the steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Supported versions

Only the latest release gets security fixes. Update before you report, if you can.

## Scope notes

- **Updates:** version, checksum and zip all come from this repository's releases over HTTPS. The checksum catches a
  damaged or swapped file, not a takeover of the repository itself. On WordPress the update file can only name a
  version: the download address is built by the plugin and always points here.
- **Faults:** errors are caught at every entry point and logged as one line. The public routes answer "could not be
  sent" (HTTP 500) without the reason, and their log lines carry the exception's class and place, never its message,
  which could quote a visitor.

- **The form plugin stays in charge.** Validation, spam filters, nonces, mail and entries run in
  the bound plugin (Contact Form 7, Gravity Forms, WPForms, Fluent Forms or Convert Forms). The bridge switches
  off only the checks listed below, for its own call only, each replaced by one of ours; any other
  way to submit that skips a plugin check is a vulnerability.
  - **WPForms:** the admin-ajax-only rule for AJAX forms (the bridge is its own endpoint) and the
    signed render time (WPForms' markup is not printed; our signed stamp and 3-second minimum
    apply instead). A redirect confirmation becomes a message instead of `exit`.
  - **Fluent Forms:** its honeypot and its token are inputs that its own markup and script put into a form. The
    bridge's form has neither, so the bridge supplies both, made by Fluent Forms itself as for its conversational
    forms; our honeypot, signed stamp and 3-second minimum apply instead. Its nonce is not replaced: where a site
    asks for it, the bridge prints it and Fluent Forms checks it. Versions below 7.0.0 are not used at all: they have
    known holes in the way they take submissions.
  - **Convert Forms:** honeypot v2 and time-to-submit read values its script adds after page load;
    the bridge declares its own honeypot name and runs its own honeypot and minimum fill time.
    Joomla's form token, which Convert Forms checks in a controller the bridge does not use, is
    checked by the bridge on the token it printed.
  - **Static exports:** the fill-time and maximum-age checks of the stamp do not apply to posts
    forwarded or replayed by the exporter's Worker with the forward secret (the stamp is the
    export's); Turnstile and the plugin's own checks carry the protection there.
- **Public submit route** (`bfforms/submit`, no session CSRF by design):
  - the target form comes from a token signed with the site secret (HMAC-SHA256), so a visitor
    cannot retarget an element to another form or plugin;
  - only fields in the plugin's current schema, plus a fixed list of plugin token fields
    (nonce, captcha response), reach the plugin;
  - honeypot, a signed render stamp bound to the form (3-second minimum fill time, 2-day maximum
    age) and a per-IP+form rate limit (IP stored only as a hash, IPv6 per /64; on Joomla in the table
    `#__bfforms_limits`, rows deleted after the window). If it cannot count, the visitor passes and a line is logged;
  - tokens longer than 1 KB are refused unread, and each kind of refusal logs at most 10 lines in 10 minutes;
  - 10 files per field, 65,535 characters per text and 200 choices per field; more is refused, never cut;
  - the no-JavaScript redirect only goes back to a same-origin `Referer`.
- **Public stamp route** (`bfforms/stamp`, GET): returns a fresh render stamp for a signed binding
  only, `Cache-Control: no-store`; it grants nothing beyond what the page already printed. The
  stamp keeps stale pages and scraped stamps out, it is not a bot defence: a script can fetch one
  and wait. The rate limit, the honeypot, the plugin's spam checks and Turnstile carry that.
- **Known limits:** a builder user without Gravity Forms view rights can still
  load a form's field data into the builder by its id (writes need Gravity Forms' edit or create
  capability and the form's owner key); a page copied with its form keeps the same owner key, so both
  copies may write that form; under object-cache eviction or a racing window reset the WordPress
  rate limit can let a few extra posts through.
- **Client address:** `X-Forwarded-For` is read only from proxies listed in
  `BFFORMS_TRUSTED_PROXIES`, or with the exporter's forward secret. The address found that way is passed on to Fluent
  Forms, which counts submissions by it and stores it with the entry; in every other case Fluent Forms finds the
  address itself, as it does for its own form.
- **Builder routes** (`bfforms/forms`, `bfforms/schema`) require YOOtheme's CSRF header and, on
  WordPress, the `edit_theme_options` capability.
- **Output:** every plugin value and message is escaped in PHP templates and inserted as text in
  JavaScript, never as HTML.
- **Add-on events** (`bfforms.submitted`, `bfforms.synced`) run inside the site, for plugins the owner
  installed; nothing new is reachable from outside. The first carries the submitted values. An add-on's
  exception is logged by class, code and place only, never by its message.
- **Logs** carry ids and outcomes only — never field values, emails, IPs or tokens.
