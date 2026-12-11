# Bridged Forms for YOOtheme Pro

Design forms in the YOOtheme Pro builder while an existing form plugin keeps processing them.
The builder renders every field with UIkit; each field is bound to a field of a form in
Contact Form 7 or Gravity Forms (later Convert Forms, WPForms, …), so validation, notifications,
entries and add-ons stay the plugin's job.

Spec: [`../docs/specs/form-element.md`](../docs/specs/form-element.md).

## Status — F1 (CF7) + F2 (Gravity Forms) live submission + F3/F5 (static export: forward, then queue)

| Works | Not yet |
|---|---|
| "Bridged Form" element, form picker, **Sync fields** (keeps width/label edits per field) | File uploads on a static export; embed-mode forms on a static export |
| Submission through Contact Form 7's own pipeline: its validation messages per field, its confirmation, its mail | reCAPTCHA pass-through (builder warns; use Embed mode or CF7 Turnstile) |
| Our layer: signed binding, honeypot, 3 s minimum fill time, rate limit (10 / 10 min per IP+form, IP hashed) | Turnstile pass-through is unit-tested only: no end-to-end run against Cloudflare |
| CF7 checks keep running (spam filters, nonce for logged-in users when enabled); nothing is bypassed | Embed styling: file inputs stay native; Gravity Forms errors stay in its own summary (only its confirmation is mirrored) |
| No-JS fallback: 303 back to the page with `?bf_status=` (same-origin only) | File uploads, quiz, CF7 captcha tags → unsupported, use Embed mode |
| Gravity Forms through `GFAPI::submit_form()`: its validation (including its rejected-email list), spam checks, entry, notifications and feeds; only GF's JavaScript-dependent checks are skipped, ours replace them. Name fields become one text field per visible input; dates are posted in the field's own format | Gravity Forms: multi-page, file upload, address, list, time, product fields, email confirmation, "Other" radio choice, date drop-downs → unsupported; conditional logic is not mirrored in the builder (GF still applies it on submit); GF captcha/Turnstile add-ons not passed through |
| Embed mode: the plugin's own markup and script, with the theme's UIkit classes (inputs, button, tips) and its message mirrored into a `uk-alert`; option *Embed style → Plugin* keeps the plugin's look | Joomla: package builds, never loaded in a Joomla site; no adapter |
| Static export (exporter, WordPress): the form posts to the Worker (`/_forms/bfforms`), which forwards it to this plugin on the origin with the forward secret; CF7 validates and mails as on the live site. The origin trusts `X-Forwarded-For` only with that secret (checked against the exporter connector's stored hash) | On a static copy the 3 s fill-time check always passes (the stamp is the export's): rely on Turnstile + the plugin's checks |
| Origin down or no origin (F5): the Worker validates against the exported page's own form, queues in D1 (IP only as an HMAC) and replays into the plugin every 5 min with the forward secret; the origin skips its rate limit for a replay | Visitor sees "sent" before the plugin validates; plugin captcha tokens expire before a replay (use the exporter's Turnstile) |

Tested on WordPress 7.1 + YOOtheme Pro 5.0.56 + CF7 6.2.6 and Gravity Forms 3.2.2 (static export e2e run with CF7 only).

Front-end events bubble from the `<form>`: `bfforms:sent` (`detail.key`) and `bfforms:failed`
(`detail.key`, `detail.status`). Use them in a Builder Popups "page event" trigger, analytics, etc.

Set `BFFORMS_DEBUG=1` (env var or PHP constant) to also log `info` events; warnings and errors
are always logged as one JSON object per line, with ids and outcomes only — never field values.

## Layout

```
modules/bfforms/             CMS-neutral: schema, adapter contract, builder routes, elements, customizer JS
modules/bfforms-wordpress/   WordPress adapters (Contact Form 7, Gravity Forms)
build/{wordpress,joomla}/    plugin entry files (from the YOOtheme Starter Plugin, MIT — see NOTICE)
stubs/                       signatures of YOOtheme / CF7 / Gravity Forms classes for PHPStan only
```

## Develop

Requires PHP ≥ 8.1 and Composer.

```bash
composer install
composer check            # pint --test, phpstan (level 8), pest
bin/build.sh all 0.1.0    # dist/bfforms-{wordpress,joomla}-0.1.0.zip
```

Builder routes (`bfforms/forms`, `bfforms/schema`) keep YOOtheme's defaults: CSRF header
required and, on WordPress, the `edit_theme_options` capability.

YOOtheme Pro is commercial software and is not part of this repository; never commit its files.

## License

GPL-2.0-or-later. See `LICENSE` and `NOTICE`.
