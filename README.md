# Yoolab Bridged Forms for YOOtheme Pro

Design forms in the YOOtheme Pro builder while an existing form plugin keeps processing them.
The builder renders every field with UIkit; each field is bound to a field of a form in
Contact Form 7, Gravity Forms, WPForms, Fluent Forms (WordPress) or Convert Forms (Joomla), so validation,
notifications, entries and add-ons stay the plugin's job.

**Website:** [yoolab.dev/plugins/bridged-forms](https://yoolab.dev/plugins/bridged-forms/) · **Guide:** [yoolab.dev/docs/bridged-forms](https://yoolab.dev/docs/bridged-forms/)

- **Versions:** see [`CHANGELOG.md`](CHANGELOG.md). WordPress 7.2 or newer; Joomla 5.4.12 or newer on Joomla 5 and 6.2.2 or newer on Joomla 6 (the latest patch of each line that Joomla maintains); YOOtheme Pro 5.0 (5.0.60 or newer); PHP 8.4 or newer.
- **Form plugins:** Contact Form 7, Gravity Forms, WPForms Lite/Pro, the free Fluent Forms 7.0 or newer (WordPress); Convert Forms Free/Pro (Joomla).
- **Licence:** MIT. Release 0.1.0 stays available under GPL-2.0-or-later. YOOtheme Pro and the form plugins are not included; see `NOTICE`.

## Install

1. Download `yoolab-bridged-forms-for-yootheme-pro-wordpress-<version>.zip` or
   `yoolab-bridged-forms-for-yootheme-pro-joomla-<version>.zip` from the release.
2. WordPress: *Plugins → Add New → Upload Plugin*, then activate. Joomla: *System → Install →
   Extensions*, then enable *System - Yoolab Bridged Forms for YOOtheme Pro*.
3. In the YOOtheme builder, add a **Bridged Form** element, pick a form of your form plugin and
   click **Sync fields**. Each field becomes a child element you can resize and relabel.

Coming from 0.5.0 or older on WordPress: the plugin folder changed, so the older copy (folder
`bfforms`) shows as a second plugin. Activate the new one, deactivate the older one, then delete it;
forms and settings are kept. Joomla updates in place.

## Updates

Joomla lists new releases under *System → Update → Extensions*, WordPress (since 0.8.0) on the plugins screen. For
that, the site asks this repository on GitHub for a small file with the newest version. GitHub sees the server's IP
address, as with any request; the site's address is not sent. The downloaded zip must match the checksum in that file.
WordPress in a network (multisite): activate the plugin for the network, or the network admin sees no notice.

## When something fails

| What fails | What visitors get | What you see |
|---|---|---|
| A form cannot be prepared or printed | The page without the form | A notice in the builder, a line in the PHP error log |
| A submission cannot be handled | "The form could not be sent", never the reason | `bfforms.submit.failed` in the log: class and place, no submitted text |
| The rate limit cannot be counted | The form works; the other checks still run | `bfforms.ratelimit.unavailable` |
| An add-on that listens to the events | The form is sent as usual | `bfforms.listener_error` |
| Plugin files are missing (interrupted update) | The page without the plugin | A line in the log; on WordPress also a notice in the admin |
| Saving a design cannot write the form | Nothing changes | The builder saves the layout and shows the error on the form |

## Language

What this plugin itself says to visitors ("The form could not be sent", the *Send* button, …) follows the language of
the page: English, Dutch, French, German, Italian, Portuguese and Spanish. Messages about a field come from your form
plugin, in its own language.

- **Another language, or another wording:** copy a file of `modules/bfforms/languages/`, name it after your locale
  (`sv_SE.json`), and put it into `wp-content/languages/yoolab-bridged-forms-for-yootheme-pro/` (WordPress) or
  `media/bfforms/languages/` (Joomla). Updates do not touch those folders. Keep only the lines you change.
- **What you see as the administrator** (the builder, the customizer, the list of forms, notices) follows your own
  language: English, Portuguese, Spanish and German. Its files are in `modules/bfforms/languages/admin/` (your own go into
  a folder `admin` inside the ones above), and the texts only one system shows are in `languages/` (WordPress) and
  `language/` (Joomla). The names of the elements stay in English.
- **Buttons:** leave *Send*, *Next* and *Back* empty in the element and they follow the language too. Elements added
  before this version hold the English word: clear the field once.

## Privacy

- The plugin keeps no copy of what visitors write. The form plugin stores or sends it, under its own settings.
- The rate limit counts submissions per IP address for 10 minutes. It keeps a code made from the address with the
  site's secret key, never the address.
- The PHP error log names the event and the form, never what was typed.
- When the form plugin uses Cloudflare Turnstile, the page loads it from Cloudflare.
- WordPress: a text to copy is under *Settings → Privacy → Policy Guide*.

## Design a form in the builder

Build the whole form in YOOtheme, the way you lay out a page, and let the plugin create and keep
its form in step in Gravity Forms, Contact Form 7, WPForms or Fluent Forms (WordPress) or Convert Forms
(Joomla, since 0.5.0). The layout belongs to YOOtheme; behaviour (notifications or mail, confirmations,
feeds, extra field settings) belongs to the form plugin: a new form starts with that plugin's own
defaults (Contact Form 7: with a mail that lists your fields), and what you change there stays.

1. *Appearance → Forms* on WordPress, *Components → Bridged Forms* on Joomla: **New form** opens an
   empty form in the builder (with several form plugins active, pick the *Form plugin*); **Import**
   turns an existing form into a design (one element per field, by page). Each row links to the form
   in its plugin and to the pages that show it.
2. In the builder, the **Form** element holds rows, columns and any builder element. Add
   **Form field** elements for the inputs (Text, Email, Phone, Website, Paragraph, Number,
   Drop-down, Radio buttons, Checkboxes, Consent, Date, Name, File upload, Hidden) and **Page
   break** for a multi-page form. The *Type* list offers only what the active form plugin can
   store. Every Yoolab element is grouped in the picker's *Yoolab* section.
3. Save the layout: the plugin's form is created on the first save and updated on every save
   (labels, required, choices, placeholders, order, pages). Field ids and Contact Form 7 tag names
   are kept, so entries, feeds and mail tags stay attached. Settings the builder does not model are
   left untouched (Contact Form 7: tag options such as `autocomplete:`, tags you did not place, and
   `[submit]`; free HTML in its form template is replaced by the layout).
4. Place the same form on any page with the **Saved form** element.

Two-way rules: a field edited in both places keeps the builder's value and the builder shows which
plugin value it replaced. A field deleted in the builder stays in the form plugin and is listed
as *unplaced*; *Place* puts it back on the canvas. Conditional logic set in Gravity Forms, WPForms or
Fluent Forms runs in the browser too (show/hide, all/any, is/is not/greater/less/contains…), and the plugin
applies it again on submit. Only the user who may edit the plugin's forms can make a
layout write to one, and a form belongs to the one design that created or imported it.

Convert Forms specifics (Joomla): each design is stored as an unpublished *YOOtheme Builder* module
(at most 64 KB; the design page warns from 80 %). No email is added, as in Convert Forms itself: add
one under its *Tasks*. Date, Name and File upload are not offered; *Page break* steps run in the
browser.

Contact Form 7 specifics: a form created here gets a mail with a line for each field, and uploads attached.
Replies go to the visitor when the form has an Email field; a field called "Subject" gives the subject, else the
form's name does. The mail follows the fields on every save until you change what it says in
Contact Form 7's *Mail* tab. From then on it is yours and stays as it is, and the Form element lists the fields it
leaves out. The *To* and *From* boxes you can change at any time; the mail goes on following the fields. Any other box,
*Additional headers* with a Cc or Bcc included, counts as your text. Forms made by an earlier version, and imported
ones, keep their mail too.
A required consent is not in the mail, since nobody can send the form without it. Make the Email field required,
or Contact Form 7 may show a configuration warning about the reply address.
CF7 has no pages, so *Page break* steps run in the browser only. A Name field becomes two text tags
(`<id>-first`, `<id>-last`); radio buttons are always required in CF7; choices post their label,
as CF7 expects.

WPForms specifics: a new form gets WPForms' default notification and confirmation. Phone, Website,
Date, File upload, Hidden and Page break need WPForms Pro: WPForms Lite does not offer them, and a
layout copied from a Pro site that uses them is refused before anything is written, with the list. A WPForms Name in the *simple*
format imports as a Text field; choices post their label, as WPForms expects.

Fluent Forms specifics (the free edition, 7.0 or newer):

- **No mail until you switch it on.** A new form starts with Fluent Forms' own default: its admin notification is off.
  The Form element says so in the builder, with a link to the switch. Entries are stored either way.
- **Older versions are not used.** Below 7.0.0 Fluent Forms has known security holes in the way it takes submissions.
  The visitor then sees no form, and the builder and *Appearance → Forms* ask you to update it.
- **Fields:** everything but Phone, File upload and Page break, which belong to Fluent Forms Pro. A layout that uses
  them is refused before anything is written, with the list. Pro itself is not supported yet.
- **Columns, section breaks and texts** made in Fluent Forms stay there. A container keeps its fields and moves as one.
- **Values that Fluent Forms fills in itself** when it shows a form (`{user.user_email}`, `{embed_post.ID}`…) start empty
  here; the builder names those fields.
- **Its own limit** of five submissions in 30 seconds from one address, over all its forms, applies as well.

An old **Bridged Form** element (0.1.0) has a **Convert** button that imports its Gravity Forms form
as a design; swap the element for a Saved form when you are ready (nothing is rewritten for you).

| Works | Not yet |
|---|---|
| Gravity Forms 3.x and WPForms 2.x: multi-page, conditional logic. Contact Form 7 6.x: every field kind above, multi-step in the browser. All three: file, name, consent and hidden fields. Fluent Forms 7.x (free): text, email, website, paragraph, number, drop-down, radio, checkbox, consent, date, name and hidden fields, conditional logic. Convert Forms 5.x (Joomla): text, email, phone, website, paragraph, number, drop-down, radio, checkbox, consent and hidden fields, multi-step in the browser. All but Fluent Forms, where it was not run yet: static export (forward, queue, replay) | Conditional logic for Contact Form 7 (it has none of its own) and Convert Forms |

Choose *Bridge* mode (the builder renders the fields) or *Embed* mode (the plugin's own markup,
restyled with UIkit) per element. A form with a field the bridge cannot render is shown with the
reason, and works in Embed mode.

## What works, and what does not yet

| Works | Not yet |
|---|---|
| "Bridged Form" element, form picker, **Sync fields** (keeps width/label edits per field) | Embed-mode forms on a static export |
| Submission through Contact Form 7's own pipeline: its validation messages per field, its confirmation, its mail | reCAPTCHA pass-through (builder warns; use Embed mode or CF7 Turnstile) |
| Our layer: signed binding, honeypot, a signed render stamp bound to the form (3 s minimum fill time, 2-day maximum age; a cached page fetches a fresh stamp on first use when it is over an hour old), rate limit (10 / 10 min per IP+form, IP hashed, IPv6 counted per /64). Behind a reverse proxy that does not restore the visitor address, set `BFFORMS_TRUSTED_PROXIES` (constant in `wp-config.php` or environment variable: comma-separated addresses/CIDR ranges); otherwise every visitor shares the proxy's bucket | The Turnstile of Contact Form 7, WPForms and Fluent Forms, and the static exporter's, were run end to end with Cloudflare's test keys, not with a real site key |
| Limits of one submission: 10 files per field, 65,535 characters per text, 200 choices per field. Above them the visitor gets a message on the field and nothing is sent | |
| CF7 checks keep running (spam filters, nonce for logged-in users when enabled); nothing is bypassed | Embed styling: file inputs stay native; Gravity Forms, WPForms and Fluent Forms errors stay on their own tips and summary (only their confirmation is mirrored) |
| No-JS fallback: 303 back to the page with `?bf_status=` (same-origin only) | Quiz and CF7 captcha tags → unsupported, use Embed mode |
| File uploads (CF7 `file` tag, Gravity Forms single and "multiple files" uploads, WPForms "classic" and "modern" uploads): rendered with UIkit's custom file control and the plugin's own `accept`, size limit and file count; the files reach the plugin the way its own markup delivers them (`$_FILES` entries for the call; for WPForms "modern", staged in its tmp folder as its asynchronous uploader leaves them), so its type/size/count rules, storage and mail attachments apply unchanged | Convert Forms uploads (Pro only); the plugins' own drag-and-drop uploaders are not reproduced (a native multiple file input is used); on a static export, files are forwarded live. When the origin is down they wait in a private EU R2 bucket and are deleted once delivered, or after 7 days |
| Gravity Forms through `GFAPI::submit_form()`: its validation (including its rejected-email list), spam checks, entry, notifications and feeds; only GF's JavaScript-dependent checks are skipped, ours replace them. Name fields become one text field per visible input; dates are posted in the field's own format | Gravity Forms: multi-page, address, list, time, product fields, email confirmation, "Other" radio choice, date drop-downs → unsupported; conditional logic is not mirrored in the builder (GF still applies it on submit); GF captcha/Turnstile add-ons not passed through |
| WPForms (Lite or Pro) through `WPForms_Process::process()`: its validation, spam filters (Akismet, keyword/country filters), entry, notifications. Only its JavaScript-bound checks are switched off, for the bridge's own call only: the admin-ajax-only rule for AJAX forms, the signed render time; a redirect confirmation becomes the element's message instead of `exit`. The legacy anti-spam token is generated server-side; the v3 honeypot passes because the bridge sends only the form's fields. Turnstile is passed through when WPForms uses it; the nonce is printed for logged-in visitors | WPForms: multi-page, address, email confirmation, "Other" choice, dynamic choices, date-time/time and date drop-downs → unsupported; conditional logic not mirrored in the builder; WPForms reCAPTCHA/hCaptcha not passed through |
| Fluent Forms (free) through its own `SubmissionHandlerService`: its validation, limits, spam filters (Akismet, CleanTalk), entry, notifications and integrations. Its honeypot and token inputs are put into a form by its own markup and script, so the bridge supplies them for its own call (ours replace them); its nonce is printed and checked when the site asks for it. Turnstile is passed through when Fluent Forms uses it. Dates are posted in the field's own format | Fluent Forms: conversational forms and forms with a payment, address and country lists, "Other" choice, choices in groups, dates with a time, numbers with a display format or a calculation → unsupported; reCAPTCHA/hCaptcha not passed through |
| Convert Forms (Joomla, Free or Pro) through its own `createConversion()`: validation, spam rules, save, notifications and tasks. Its honeypot and time-to-submit inputs are browser-side, so the bridge supplies them empty for its own call (ours replace them); its CSRF token is printed and checked when the component asks for it. The rate limit counts in a table of its own | Convert Forms stops at the first invalid field, so only one error shows at a time; file upload, editor, password and captcha fields → unsupported |
| Embed mode: the plugin's own markup and script, with the theme's UIkit classes (inputs, button, tips) and its message mirrored into a `uk-alert`; option *Embed style → Plugin* keeps the plugin's look | |
| Static export (with the separate static exporter's Cloudflare Worker, WordPress and Joomla): the form posts to the Worker (`/_forms/bfforms`), which forwards it to this plugin on the origin with the forward secret; the form plugin validates and mails as on the live site. The origin trusts `X-Forwarded-For` only with that secret (checked against the exporter connector's stored hash: a WordPress option, a Joomla table row) | On a static copy the 3 s fill-time check always passes and the maximum age is not applied (the stamp is the export's): rely on Turnstile + the plugin's checks |
| Origin down or no origin (F5): the Worker validates against the exported page's own form, queues in D1 (IP only as an HMAC) and replays into the plugin every 5 min with the forward secret; the origin skips its rate limit for a replay | Visitor sees "sent" before the plugin validates; plugin captcha tokens expire before a replay (use the exporter's Turnstile) |

0.11.0 was tested with YOOtheme Pro 5.0.60 on five sites: WordPress 7.2 on PHP 8.4.29 and on PHP 8.6.1, with Fluent Forms 7.0.1 (free), Gravity Forms 3.3.0, Contact Form 7 6.2.7 and WPForms Pro 2.0.5.3; Joomla 6.2.2 on PHP 8.4.29 and on PHP 8.5.14, and Joomla 5.4.12 on PHP 8.4.29, with Convert Forms 5.2.7 Free. On each of them: everything listed for 0.10.1, and on WordPress the same for Fluent Forms: design, sync, bind, submit, its own mail after its notification is switched on, refusals, its limit per address, its honeypot, token and nonce, stored spam, Turnstile with Cloudflare's test keys, embed mode, the form with the keyboard alone and with axe-core. Fluent Forms 6.1.17 is refused, and its forms come back after the update. Upgrade from 0.10.1 and to a later version through each CMS's updater. Load on the page and on submissions on WordPress, with Fluent Forms too, and on both Joomla lines. Not run: Fluent Forms Pro, a real Turnstile key, static export, WPForms Lite, Convert Forms Pro, PostgreSQL.

0.10.1 was tested with YOOtheme Pro 5.0.60 on five sites: WordPress 7.2 on PHP 8.4.29 and on PHP 8.6.1, with Gravity Forms 3.3.0, Contact Form 7 6.2.7 and WPForms Pro 2.0.5.3; Joomla 6.2.2 on PHP 8.4.29 and on PHP 8.5.14, and Joomla 5.4.12 on PHP 8.4.29, with Convert Forms 5.2.7 Free. On each of them, in Chrome, Firefox and WebKit: everything listed for 0.10.0, and the forms with the keyboard alone and with axe-core. On the two sites with the newest PHP, PHP reported nothing about the plugin, deprecations included. Upgrade from 0.10.0 (on Joomla 5.4 from 0.9.0, the last version it could run) and to a later version through each CMS's updater; one patch below each minimum (WordPress 7.1.9, Joomla 6.2.1 and 5.4.11) the installer refuses with the version the site needs. Load on the page and on submissions on WordPress and on both Joomla lines. Not run: static export, WPForms Lite, Convert Forms Pro, PostgreSQL.

0.10.0 was tested with YOOtheme Pro 5.0.60 and PHP 8.4.29, on WordPress 7.2 + Gravity Forms 3.3.0 + Contact Form 7 6.2.7 + WPForms Pro 2.0.5.3, and on Joomla 6.2.2 + Convert Forms 5.2.7 Free: design, sync, submit, mail (Contact Form 7: of a new form, after a field was added, after its text was edited), add-on events, uploads and limits, the plugin's messages in the language of the page, attacks on the public routes, injected faults, steps and embed mode in Chrome, Firefox and WebKit, upgrade from 0.9.0 and to a later version through each CMS's updater, load on the page and on submissions. On Joomla 5.4.12 the package refuses to install and the update is not offered. Not run: static export, WPForms Lite, Convert Forms Pro, PostgreSQL.

0.9.0 was tested with YOOtheme Pro 5.0.60 and PHP 8.4.29, on WordPress 7.2 + Gravity Forms 3.3.0 + Contact Form 7 6.2.7 + WPForms Pro 2.0.5.3, and on Joomla 6.2.2 and 5.4.12 + Convert Forms 5.2.7 Free: design, sync, submit, mail, add-on events, uploads and limits, the plugin's messages in the language of the page, attacks on the public routes, injected faults, steps and embed mode in Chrome, Firefox and WebKit, upgrade from 0.8.0 and to a later version through each CMS's updater, load on the page and on submissions, and on Joomla the static export of a design (forward, queue and replay). The WordPress tests also ran in Chrome on WordPress 6.7.12, with Contact Form 7 6.1.7 (from 6.2 on it needs WordPress 7.1). Not run: static export on WordPress, WPForms Lite, Convert Forms Pro, PostgreSQL. No native speaker has checked the translations.

0.8.0 was tested with YOOtheme Pro 5.0.60 and PHP 8.4.29, on WordPress 7.2 + Gravity Forms 3.3.0 + Contact Form 7 6.2.7 + WPForms Pro 2.0.5.3, and on Joomla 6.2.2 and 5.4.12 + Convert Forms 5.2.7 Free: design, sync, submit, mail, add-on events, uploads and limits, attacks on the public routes, injected faults, steps and embed mode in Chrome, Firefox and WebKit, upgrade from 0.7.2 (and 0.7.1) and to a later version through each CMS's updater, load on the page and on submissions, and on Joomla the static export of a design (forward, queue and replay). The Joomla table for the rate limit was also run on PostgreSQL 18. Not run: static export on WordPress, WPForms Lite, Convert Forms Pro.

0.7.2 was tested with YOOtheme Pro 5.0.60 and PHP 8.4.29, on WordPress 7.2 + Gravity Forms 3.3.0 + Contact Form 7 6.2.7 + WPForms Pro 2.0.5.3, and on Joomla 6.2.2 and 5.4.12 + Convert Forms 5.2.7 Free: design, sync, submit, mail, add-on events, uploads and limits, attacks on the public routes, steps and embed mode in Chrome, Firefox and WebKit, load on the page and on submissions, and the upgrade from 0.7.1 (on Joomla through its updater). On Joomla 5.4.12 the design, submit and attack tests also ran with PHP 8.3. Newsletter Bridge 0.1.0 passed its own tests with it. Turnstile ran with Cloudflare's test keys, not a real one. Not run: WordPress on PHP 8.3 (unit tests only), static export, WPForms Lite, PostgreSQL, Convert Forms Pro.

0.7.0 was tested with YOOtheme Pro 5.0.60, on WordPress 7.2 + Gravity Forms 3.2.2 + Contact Form 7 6.2.7 + WPForms Pro 2.0.5.3 and Lite 2.0.6 (design, sync, submit, the plugin's own mail, both add-on events, stored spam on Gravity Forms and WPForms Pro; clean install, uninstall and upgrade from 0.6.0), on Joomla 6.2.2 + Convert Forms 5.2.7 Free (the same design and event tests, upgrade in place, and the static export: forward, queue and replay, with the event fired once), and on Joomla 5.4.12 + PHP 8.3 (the same design and event tests, clean install, uninstall and upgrade from 0.6.0). Not run: spam that WPForms Lite stores through Akismet, PostgreSQL and Convert Forms Pro.

0.6.0 only changes the name and the WordPress folder. It ran the same tests as 0.5.0 on WordPress 7.2 and Joomla 6.2.2 (not on Joomla 5.4), static export of a Joomla design included, plus the move from 0.5.0: both copies active, the older one deactivated and deleted, every form kept; on Joomla, an update in place.

0.5.0 was tested with YOOtheme Pro 5.0.60, on Joomla 6.2.2 + Convert Forms 5.2.7 Free (design, two-way sync, import, two pages, submit; clean install, uninstall and upgrade from 0.4.0; the static export of a design: forward, queue and replay), on Joomla 5.4.12 + PHP 8.3 (clean install and the same design tests), and on WordPress 7.2 + Gravity Forms 3.2.2 + Contact Form 7 6.2.6 + WPForms Pro 2.0.5.3 (design, sync, submit and the plugin's own mail; uninstall and upgrade from 0.4.0); on WPForms Lite 2.0.6, creating a form and the fields offered. PostgreSQL and Convert Forms Pro were not run.

0.4.0 was tested on WordPress 7.2 + YOOtheme Pro 5.0.58 + WPForms Pro 2.0.5.3 + Contact Form 7 6.2.6 + Gravity Forms 3.2.2 (builder-first WPForms forms: design, two-way sync, import, every field kind, pages, conditional logic in the browser, kind change, unplaced fields, file upload, submit, mail; Gravity Forms and Contact Form 7 submits after the upgrade; clean install, uninstall and upgrade from 0.3.0) and on Joomla 6.2.2 (upgrade from 0.3.0, uninstall); the static export of a WPForms design (forward, queue and replay, file included) was run end to end. WPForms Lite was not run: its refusal of Pro-only fields is unit-tested only. 0.3.0 was tested on WordPress 7.2 + YOOtheme Pro 5.0.58 + Contact Form 7 6.2.6 + Gravity Forms 3.2.2 (builder-first Contact Form 7 forms: design, two-way sync, import, every field kind, mail, file upload, multi-step, submit; both plugins on one page; clean install, uninstall and upgrade from 0.2.0) and on Joomla 6.2.2 (upgrade from 0.2.0, uninstall); the static export of a Contact Form 7 design (forward, queue and replay, file included) was run end to end. 0.2.0 was tested on WordPress 7.1 + YOOtheme Pro 5.0.56 + Gravity Forms 3.2.2 (builder-first forms: design, sync, import, multi-page, conditional logic, submit; clean install, uninstall and upgrade from 0.1.0) and on Joomla 6.2.2 (clean install, upgrade from 0.1.0, uninstall); the static export of builder-first forms (forward, queue and replay) was run end to end. 0.1.0 was tested with CF7 6.2.6, WPForms Pro 2.0.5.3 and Convert Forms 5.2.7 Free, whose adapters did not change in behaviour.

Front-end events bubble from the `<form>`: `bfforms:sent` (`detail.key`) and `bfforms:failed`
(`detail.key`, `detail.status`). Use them in a Builder Popups "page event" trigger, analytics, etc.

Set `BFFORMS_DEBUG=1` (env var or PHP constant) to also log `info` events; warnings and errors
are always logged as one JSON object per line, with ids and outcomes only — never field values.

## Extend

Other plugins can react to a form through two YOOtheme events, the same on WordPress and Joomla:

| Event | When | Payload |
|---|---|---|
| `bfforms.submitted` | A form plugin accepted a submission and did not file it as spam | `Bfforms\Submit\Submission`: provider, form id, form key, fields, values, `consented($fieldId)`, `replay` |
| `bfforms.synced` | Saving a layout wrote a Form element to its form plugin | `Bfforms\Builder\SyncedForm`: provider, form id, form key, the element's settings, and its fields with their settings and submission ids |

```php
// bootstrap.php of your YOOtheme module
return [
    'events' => [
        'bfforms.submitted' => [MyListener::class => '@submitted'],
    ],
];

// MyListener: type the parameter as object, never Submission (YOOtheme would try to build one).
public function submitted(object $submission): void
```

- **Settings:** add your own to the Form or Form field element with YOOtheme's `builder.type` event. A submission
  does not carry them, so keep what you need on the server when `bfforms.synced` fires, under
  provider + form id.
- **Autosave:** a builder that stores unfinished work passes the builder param `autosave => true`
  (`$builder->withParams(['context' => 'save', 'autosave' => true])`): the page is stored, the form plugin's form
  and `bfforms.synced` wait for the next save without it.
- **Be quick:** listeners run while the visitor waits. Queue API calls and send them later.
- **Consent:** ask `consented()` about the one field the site owner chose, never about "any consent".
- **Personal data:** the values are the visitor's. Do not log them; store only what you need.
- **Not covered:** embed mode and forms outside the builder, which the form plugin handles alone. For
  a submission queued on a static export, `acceptedAt` is the delivery time, not the visitor's click.

`tests/e2e/event-probe/` is a small working example.

## Layout

```
modules/bfforms/             CMS-neutral: schema, adapter contract, builder routes, elements, customizer JS
modules/bfforms-wordpress/   WordPress adapters (Contact Form 7, Gravity Forms, WPForms, Fluent Forms)
modules/bfforms-joomla/      Joomla adapter (Convert Forms) and the table-backed rate limit
build/{wordpress,joomla}/    plugin entry files (from the YOOtheme Starter Plugin, MIT — see NOTICE)
stubs/                       signatures of YOOtheme Pro and the form plugins, for PHPStan only (the CMSs: their own code)
```

## Develop

Requires PHP ≥ 8.4, Composer and Node.js.

```bash
composer install && npm ci   # npm: the type checker and axe-core for the browser tests, nothing of it is shipped
composer check               # Pint, PHPStan level 10, TypeScript check of the scripts, Pest and node tests;
                             # a deprecation or a notice fails the unit tests, on every PHP
composer mutate              # do the unit tests notice a wrong core? About 45 seconds, see below
bin/build.sh all 0.0.0-dev   # dist/: both zips, their update files, SBOMs and SHA256SUMS
tests/e2e/lab/setup.sh       # WordPress, Joomla 6 and Joomla 5.4 with YOOtheme Pro and the form plugins (needs their
                             # zips); two more sites on the newest PHP
tests/e2e/run.sh             # requests, losses, attacks, a browser, the keyboard and axe-core without and with the
                             # plugin, injected faults; PHP must report nothing about the plugin
tests/e2e/upgrade.sh         # published release → this one → a later one, through each CMS's updater, and the refusal
                             # one patch below each minimum
tests/e2e/stress.sh          # load: the page with a form, and submissions (needs a load test script, see the file)
```

PHPStan checks the code against the CMSs' own code, and a call to a function they have deprecated fails the check
(`phpstan/phpstan-deprecation-rules`). Signatures written by hand exist only for what is proprietary or commercial:
YOOtheme Pro and the form plugins (`stubs/`), and for constants that each site sets itself.

- **WordPress:** `php-stubs/wordpress-stubs`, generated from WordPress's code. Its version is the WordPress version.
- **Joomla:** `composer analyse` first runs `bin/joomla-source.sh`, which downloads the official packages once (refused
  unless their SHA-256 is the one pinned in the script) and keeps their `libraries/` in `vendor/joomla-cms/`. The Joomla
  code is checked twice: against the newest line (`phpstan.neon`) and against the oldest one supported
  (`phpstan.joomla5.neon`), so an API that only one of them has is found.
- **At a release:** `composer require --dev php-stubs/wordpress-stubs:<the WordPress version>`, and the version and
  checksum of each Joomla line at the top of `bin/joomla-source.sh`, which says where Joomla publishes them. That
  script, the mutation runner and the tests of the update notice are the same files in every Yoolab plugin, generated
  from one source.

Builder routes (`bfforms/forms`, `bfforms/schema`) keep YOOtheme's defaults: CSRF header
required and, on WordPress, the `edit_theme_options` capability.

**Mutation testing.** `composer mutate` changes the core and the update notice one detail at a time (`>` becomes `>=`, a
call is removed) and runs the unit tests against each of some 1700 changes. The score is the share the tests noticed: 78 %
today, and a run below the minimum in `tests/mutation/settings` fails. When it falls, a change came without a test that
would notice it going wrong; the run names each change that got through. How to read it, what is left out and which ones
are known to stay: [`tests/mutation/README.md`](tests/mutation/README.md). It runs before every push of plugin code, and
CI runs it in its own job.

YOOtheme Pro is commercial software and is not part of this repository; never commit its files.

## License

MIT (GPL-compatible, so it can be combined with WordPress and Joomla); see `LICENSE` and `NOTICE`.
Release 0.1.0 was published under GPL-2.0-or-later and stays available under it.

---

Independent project, not affiliated with or endorsed by YOOtheme GmbH. YOOtheme and YOOtheme Pro
are trademarks of YOOtheme GmbH.
