# Bridged Forms for YOOtheme Pro

Design forms in the YOOtheme Pro builder while an existing form plugin keeps processing them.
The builder renders every field with UIkit; each field is bound to a field of a form in
Contact Form 7, Gravity Forms, WPForms (WordPress) or Convert Forms (Joomla), so validation, notifications,
entries and add-ons stay the plugin's job.

- **Status:** 0.1.0 (see [`CHANGELOG.md`](CHANGELOG.md)). WordPress and Joomla, YOOtheme Pro 5.0.
- **Form plugins:** Contact Form 7, Gravity Forms, WPForms Lite/Pro (WordPress); Convert Forms Free/Pro (Joomla).
- **Licence:** MIT. Release 0.1.0 stays available under GPL-2.0-or-later. YOOtheme Pro and the form plugins are not included; see `NOTICE`.

## Install

1. Download `bfforms-wordpress-<version>.zip` or `bfforms-joomla-<version>.zip` from the release.
2. WordPress: *Plugins → Add New → Upload Plugin*, then activate. Joomla: *System → Install →
   Extensions*, then enable *System - Bridged Forms for YOOtheme Pro*.
3. In the YOOtheme builder, add a **Bridged Form** element, pick a form of your form plugin and
   click **Sync fields**. Each field becomes a child element you can resize and relabel.

Choose *Bridge* mode (the builder renders the fields) or *Embed* mode (the plugin's own markup,
restyled with UIkit) per element. A form with a field the bridge cannot render is shown with the
reason, and works in Embed mode.

## What works, and what does not yet

| Works | Not yet |
|---|---|
| "Bridged Form" element, form picker, **Sync fields** (keeps width/label edits per field) | Embed-mode forms on a static export |
| Submission through Contact Form 7's own pipeline: its validation messages per field, its confirmation, its mail | reCAPTCHA pass-through (builder warns; use Embed mode or CF7 Turnstile) |
| Our layer: signed binding, honeypot, a signed render stamp bound to the form (3 s minimum fill time, 2-day maximum age; a cached page fetches a fresh stamp on first use when it is over an hour old), rate limit (10 / 10 min per IP+form, IP hashed, IPv6 counted per /64). Behind a reverse proxy that does not restore the visitor address, set `BFFORMS_TRUSTED_PROXIES` (constant in `wp-config.php` or environment variable: comma-separated addresses/CIDR ranges); otherwise every visitor shares the proxy's bucket | A form plugin's own Turnstile (pass-through) is unit-tested only; the static exporter's Turnstile was run end to end with Cloudflare's test keys |
| CF7 checks keep running (spam filters, nonce for logged-in users when enabled); nothing is bypassed | Embed styling: file inputs stay native; Gravity Forms and WPForms errors stay on their own tips and summary (only their confirmation is mirrored) |
| No-JS fallback: 303 back to the page with `?bf_status=` (same-origin only) | Quiz and CF7 captcha tags → unsupported, use Embed mode |
| File uploads (CF7 `file` tag, Gravity Forms single and "multiple files" uploads, WPForms "classic" and "modern" uploads): rendered with UIkit's custom file control and the plugin's own `accept`, size limit and file count; the files reach the plugin the way its own markup delivers them (`$_FILES` entries for the call; for WPForms "modern", staged in its tmp folder as its asynchronous uploader leaves them), so its type/size/count rules, storage and mail attachments apply unchanged | Convert Forms uploads (Pro only); the plugins' own drag-and-drop uploaders are not reproduced (a native multiple file input is used); on a static export, files are forwarded live. When the origin is down they wait in a private EU R2 bucket and are deleted once delivered, or after 7 days |
| Gravity Forms through `GFAPI::submit_form()`: its validation (including its rejected-email list), spam checks, entry, notifications and feeds; only GF's JavaScript-dependent checks are skipped, ours replace them. Name fields become one text field per visible input; dates are posted in the field's own format | Gravity Forms: multi-page, address, list, time, product fields, email confirmation, "Other" radio choice, date drop-downs → unsupported; conditional logic is not mirrored in the builder (GF still applies it on submit); GF captcha/Turnstile add-ons not passed through |
| WPForms (Lite or Pro) through `WPForms_Process::process()`: its validation, spam filters (Akismet, keyword/country filters), entry, notifications. Only its JavaScript-bound checks are switched off, for the bridge's own call only: the admin-ajax-only rule for AJAX forms, the signed render time; a redirect confirmation becomes the element's message instead of `exit`. The legacy anti-spam token is generated server-side; the v3 honeypot passes because the bridge sends only the form's fields. Turnstile is passed through when WPForms uses it; the nonce is printed for logged-in visitors | WPForms: multi-page, address, email confirmation, "Other" choice, dynamic choices, date-time/time and date drop-downs → unsupported; conditional logic not mirrored in the builder; WPForms reCAPTCHA/hCaptcha not passed through |
| Convert Forms (Joomla, Free or Pro) through its own `createConversion()`: validation, spam rules, save, notifications and tasks. Its honeypot and time-to-submit inputs are browser-side, so the bridge supplies them empty for its own call (ours replace them); its CSRF token is printed and checked when the component asks for it. Rate limit uses Joomla's cache | Convert Forms stops at the first invalid field, so only one error shows at a time; file upload, editor, password and captcha fields → unsupported |
| Embed mode: the plugin's own markup and script, with the theme's UIkit classes (inputs, button, tips) and its message mirrored into a `uk-alert`; option *Embed style → Plugin* keeps the plugin's look | |
| Static export (with the separate static exporter's Cloudflare Worker, WordPress and Joomla): the form posts to the Worker (`/_forms/bfforms`), which forwards it to this plugin on the origin with the forward secret; the form plugin validates and mails as on the live site. The origin trusts `X-Forwarded-For` only with that secret (checked against the exporter connector's stored hash: a WordPress option, a Joomla table row) | On a static copy the 3 s fill-time check always passes and the maximum age is not applied (the stamp is the export's): rely on Turnstile + the plugin's checks |
| Origin down or no origin (F5): the Worker validates against the exported page's own form, queues in D1 (IP only as an HMAC) and replays into the plugin every 5 min with the forward secret; the origin skips its rate limit for a replay | Visitor sees "sent" before the plugin validates; plugin captcha tokens expire before a replay (use the exporter's Turnstile) |

Tested on WordPress 7.1 + YOOtheme Pro 5.0.56 + CF7 6.2.6, Gravity Forms 3.2.2 and WPForms Pro 2.0.5.3, and on Joomla 6.2.2 + Convert Forms 5.2.7 Free; the static export (forward, queue and replay) was run end to end with all four.

Front-end events bubble from the `<form>`: `bfforms:sent` (`detail.key`) and `bfforms:failed`
(`detail.key`, `detail.status`). Use them in a Builder Popups "page event" trigger, analytics, etc.

Set `BFFORMS_DEBUG=1` (env var or PHP constant) to also log `info` events; warnings and errors
are always logged as one JSON object per line, with ids and outcomes only — never field values.

## Layout

```
modules/bfforms/             CMS-neutral: schema, adapter contract, builder routes, elements, customizer JS
modules/bfforms-wordpress/   WordPress adapters (Contact Form 7, Gravity Forms, WPForms)
modules/bfforms-joomla/      Joomla adapter (Convert Forms) and cache-backed rate limit
build/{wordpress,joomla}/    plugin entry files (from the YOOtheme Starter Plugin, MIT — see NOTICE)
stubs/                       signatures of YOOtheme / Joomla / form plugin classes for PHPStan only
```

## Develop

Requires PHP ≥ 8.3 and Composer.

```bash
composer install
composer check            # pint --test, phpstan (level 8), pest
bin/build.sh all 0.1.0    # dist/bfforms-{wordpress,joomla}-0.1.0.zip
```

Builder routes (`bfforms/forms`, `bfforms/schema`) keep YOOtheme's defaults: CSRF header
required and, on WordPress, the `edit_theme_options` capability.

YOOtheme Pro is commercial software and is not part of this repository; never commit its files.

## License

MIT (GPL-compatible, so it can be combined with WordPress and Joomla); see `LICENSE` and `NOTICE`.
Release 0.1.0 was published under GPL-2.0-or-later and stays available under it.

---

Independent project, not affiliated with or endorsed by YOOtheme GmbH. YOOtheme and YOOtheme Pro
are trademarks of YOOtheme GmbH.
