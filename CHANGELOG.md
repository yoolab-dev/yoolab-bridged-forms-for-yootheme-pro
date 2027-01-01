# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- **The administration is in Brazilian Portuguese, Spanish and German too.** Until now only what visitors read was
  translated. Now the elements' settings in the builder, the notices and errors on a form, the list of forms
  (Appearance → Forms, Components → Bridged Forms), the privacy text of WordPress, and the installer and description on
  Joomla follow the language of the administrator, while the page keeps its own. On a multilingual site the two may
  differ. The names of the elements and the PHP error log stay in English.
- Your own folder for languages can hold these texts as well, in a folder `admin` inside it (README, Language).

### Changed

- Joomla: when Convert Forms is missing at the moment a form is sent, the visitor reads "The form could not be sent" in
  the language of the page, and no longer an English sentence about the extension.

### Fixed

- The builder says "1 field synced" instead of "1 fields synced", and no longer "field field" for a plugin field
  without a type.

## [0.11.0] - 2027-01-01

### Added

- **Fluent Forms, the free edition (7.0.0 or newer), on WordPress.** Design a form in the builder and the plugin creates
  and keeps it in Fluent Forms, or bind a form that is already there; Fluent Forms checks, stores and mails what
  visitors send. Text, email, website, paragraph, number, drop-down, radio buttons, checkboxes, consent, date, name and
  hidden fields, its conditional logic, its Turnstile, embed mode.
- **The builder says what an editor should know about a Fluent Forms form**, with a link to the place to change it:
  nobody gets a mail (a new Fluent Forms form has its notification off, and that stays so until you switch it on), the
  form is switched off, its captcha is one this plugin cannot show, a field gets its value from Fluent Forms only, or
  the installed version is too old to be used.

### Changed

- Embed mode: a second submission that is answered with the same words is now told to other scripts too
  (`bfforms:sent`), when the form plugin puts a new message on the page for it.
- For developers: `AdapterInterface::submit()` has a fifth parameter, the visitor's address. An adapter of your own
  needs it in its signature.

## [0.10.1] - 2026-12-31

### Changed

- **Sites on Joomla 5.4.12 get updates again.** The minimum is now the latest patch of every line that Joomla still
  maintains: today 5.4.12 on Joomla 5 and 6.2.2 on Joomla 6. WordPress stays at 7.2. Version 0.10.0 asked for Joomla
  6.2.2 and so left every Joomla 5 site without updates. A site below the minimum of its line keeps the plugin it has
  and gets no more updates, security fixes included, until it updates Joomla; the installer says which version the site
  runs and which one it needs.
- The code is now checked against WordPress's and Joomla's own code, on both Joomla lines, and for functions they have
  deprecated; it was checked against signatures written by hand. Where Joomla promises less than those signatures did,
  the code now checks what it gets. Nothing changes on your site.
- Development: the unit tests are now tested themselves. `composer mutate` puts some 1700 small faults into the core and
  the update notice, one at a time, and fails when the tests notice fewer than 78 % of them. Nothing changes on your site.
- Development: a deprecation or a notice now fails the unit tests on every PHP. The test lab has a Joomla 5.4 site again
  and two sites on the newest PHP (8.6 for WordPress, 8.5 for Joomla), where PHP must report nothing about the plugin,
  and its images get their updates like every other dependency. Nothing changes on your site.

### Fixed

- **Keyboard and screen readers: after Send the focus was on nothing.** The Send button is switched off while the form
  is sent, and a browser then takes the focus off it: who uses the keyboard or a screen reader was at the top of the
  page again, after an accepted answer as after a refused one in a form with steps. The focus now goes back to the
  button, or to the first refused field.
- **Forms with steps, with the keyboard:** Next and Back hide themselves on the last and on the first step, and the
  focus went with them. Who presses them with the keyboard now continues at the first field of the step; a click or a
  tap does what it did before. An answer that is refused on an earlier step now puts the focus on the refused field.
- **Forms with steps: Enter in a field of an earlier step did nothing** when a later step had a required field that was
  still empty. It moves on to the next step now, as it already did in forms without such a field.

## [0.10.0] - 2026-12-30

### Changed

- **WordPress 7.2 and Joomla 6.2.2 or newer are required** (they were 6.7 and 5.4): only the newest CMS versions are
  supported from now on. A site below them keeps the version it has and gets no more updates of this plugin, security
  fixes included, until its CMS is updated. PHP 8.4 stays.
- **Contact Form 7: the mail of a new form has the visitor's answers.** It used to be Contact Form 7's example mail,
  which knows only the fields of its own example form. Now it has a line for each field, attaches uploads and lets you
  reply to the visitor, and it follows the fields until you edit its text in Contact Form 7. You can change
  who sends and gets it (*From* and *To*) at any time. Forms you already have keep their mail.
- **Contact Form 7: a new field called "Name" or "Day" becomes `your-name` or `your-day` there.** WordPress keeps such
  names for itself, and so do some plugins: a form with a field `name` ends in "page not found" when it is sent to a
  page without JavaScript. Fields you already have keep their names.
- The notice about fields missing from that mail says in plain words what is missing and where to add it. It no longer
  counts a required consent.

### Added

- A page builder that saves by itself while you type can now say so (builder param `autosave`). The form in your form
  plugin is then neither created nor changed until you save (README, "Extend").

## [0.9.0] - 2026-12-30

### Changed

- **WordPress 6.7 or newer is required** (it was 6.4).
- The rate limit's code for an IP address is now made with the site's secret key. Before, somebody who could already
  read the database could find an IPv4 address by trying them all.
- Joomla's list of updates marks releases that fix a security flaw.
- **Author:** Yoolab (https://yoolab.dev, hello@yoolab.dev) in the plugin headers and the licence. Nothing changes on your site.

### Added

- **The plugin's own messages and buttons follow the language of the page:** Dutch, French, German, Italian, Portuguese
  and Spanish, besides English. They were always in English. A site can change a text or add a language in a folder
  that updates do not touch (README, "Language"). Form elements you already have keep the English word on their
  buttons until you clear the field.
- WordPress: a suggested text for your privacy policy, under *Settings → Privacy → Policy Guide*.

### Fixed

- **Joomla, embed mode: the answer of the form plugin showed twice.** The rule that hides the original was not loaded.
- WordPress: a backslash in the name of a new form was lost.

## [0.8.0] - 2026-12-29

### Changed

- **PHP 8.4 or newer is now required** (it was 8.3). A site on PHP 8.3 keeps 0.7.2, which has all security fixes known
  so far, but gets no later version: raise PHP first, then update. Neither CMS installs this version on an older PHP.

### Added

- **WordPress: notice of new versions.** The plugins screen shows new releases, with WordPress's own "update now" and
  automatic updates (off until you turn them on). The downloaded file must match the checksum of the release, or
  nothing is installed. Versions up to 0.7.2 do not look for updates: install this one by hand, once. Joomla already
  does this.
- Each release comes with a list of what is inside it (SBOM, CycloneDX format).

### Fixed

- **A fault in the plugin no longer takes the page down.** Whatever fails (a form plugin, an interrupted update), the
  page is served without the form, and a submission is answered with "could not be sent", never with the reason. The
  PHP error log gets one line. Running out of memory or time cannot be caught this way.
- **Embed mode, Contact Form 7: the first click or tap on Send counts.** After a refused submission it could be lost:
  the last corrected field's message disappeared while the button was being pressed, and the button moved away. A
  second click was needed.
- **Without JavaScript, a form designed in the builder shows its answer** after sending. The visitor used to come
  back to a page that said nothing.

## [0.7.2] - 2026-12-29

### Security

These three flaws are in 0.7.1 and older. They let anyone who can open a page with a form disturb the site.
They do not give access to the site, to its data or to submitted forms. **What to do: update.** On Joomla,
use *System → Update → Extensions*. On WordPress, install the new zip by hand: this plugin shows no update
notice there yet. Forms, designs and settings are kept.

- **One crafted request could use up the memory PHP may use (WordPress and Joomla).** Repeated, such requests
  could make a small server slow or unreachable. Tokens that are too long are now refused before they are read.
- **Joomla: the limit of 10 submissions in 10 minutes could be passed** by sending many at the same moment, and
  it did not work at all when Joomla's cache folder was not writable. A form could receive more spam than it
  should. Submissions are now counted in a small database table (`#__bfforms_limits`), which the update creates.
  It holds hashes, never IP addresses in clear. On WordPress the count works differently and held in the same
  test.
- **Forged requests could fill the PHP error log (WordPress and Joomla):** each one wrote a line, and over time
  that could fill the disk. Now at most ten lines are written per kind of refusal and form in ten minutes.

### Fixed

- **Parts of a submission no longer disappear while the visitor reads "sent".** This happened with text above
  65,535 characters and, on WordPress, with more than 10 files in one field or, in WPForms, a file the server
  refused for its size. The visitor now gets a message on that field, and nothing is sent until it is corrected.
- **WordPress: forms designed in the builder show the form plugin's Turnstile** (Contact Form 7, WPForms). It was
  missing, so the form plugin refused every submission.
- **Joomla: a Convert Forms field named `form_id`** can no longer replace the number of the form. In a form with such a
  field, a visitor could send the entry to another form of the site.

## [0.7.1] - 2026-12-28

### Security

- **WordPress, Gravity Forms:** a visitor could add an extra value to a submission and make Gravity
  Forms save a draft instead of checking the form. Required fields, captcha and spam filters were
  skipped, no entry was stored, and the bridge still reported the form as sent to add-ons: with the
  Newsletter Bridge, any address could be subscribed to the list. Only the form's own fields reach
  Gravity Forms now, and a draft never counts as a submission. Contact Form 7, WPForms and Convert
  Forms were not affected.

### Fixed

- **WordPress, Gravity Forms:** backslashes typed by a visitor are kept.

## [0.7.0] - 2026-12-28

### Added

- **Events for add-ons**, the same on WordPress and Joomla (README, "Extend"): `bfforms.submitted`
  after a form plugin accepts a submission, `bfforms.synced` after a save writes a form to its plugin.
  An add-on that fails is logged and changes nothing for the visitor. Submissions that Gravity Forms
  or WPForms file as spam do not fire the event; the visitor still sees the usual confirmation.

## [0.6.0] - 2026-12-24

### Changed

- **The plugin is now called Yoolab Bridged Forms for YOOtheme Pro** (on Joomla: System - Yoolab
  Bridged Forms for YOOtheme Pro). Nothing else changes in how it works.
  - **WordPress:** the folder and text domain are now `yoolab-bridged-forms-for-yootheme-pro`, so an
    earlier copy (folder `bfforms`) shows as a second plugin. Activate the new one, then deactivate
    and delete the older one: forms and settings are kept. The new copy waits, and says so, while
    both are active.
  - **Joomla** updates in place.
- Release files are named `yoolab-bridged-forms-for-yootheme-pro-<cms>-<version>.zip`.
- The repository is now `yoolab-dev/yoolab-bridged-forms-for-yootheme-pro`; the old links redirect.

## [0.5.0] - 2026-12-24

Upgrading from 0.4.0 keeps every design, its form plugin form and settings.

### Added

- **Design forms in the builder on Joomla with Convert Forms.** *Components → Bridged Forms* lists
  the designs, creates one or imports a Convert Forms form, and opens it in the YOOtheme builder with
  a live preview. Saving writes the Convert Forms form; edits made in Convert Forms show up in the
  builder. The *Saved form* element places a design on any page. Needs YOOtheme Pro 5.0.60. No email
  is added: a new form gets Convert Forms' own defaults. It also works on a static export of the site,
  like the forms designed on WordPress.

### Changed

- The *Type* list of a Form field offers only the kinds the active form plugin can store (WPForms
  Lite: no Pro-only kinds; Convert Forms: no date, name or file upload). *Page break* is not offered
  on WPForms Lite.
- A new Contact Form 7 form keeps Contact Form 7's own default mail instead of one listing every
  field; the Form element says which fields that mail leaves out. Existing forms do not change.
- A new Gravity Forms form gets Gravity Forms' own default admin notification, as if it had been
  created in its editor; before, it sent no email at all. Existing forms do not change.
- Minimum YOOtheme Pro raised to 5.0.60, the release that fixes CVE-2026-154967 in YOOtheme.

### Fixed

- WPForms: submitting without ticking a required consent no longer logs a PHP warning.

## [0.4.0] - 2026-12-13

Upgrading from 0.3.0 keeps every design, its form plugin form and settings. Bridged Form elements
that use WPForms keep working as before.

### Added

- **Design forms in the builder with WPForms:** the Form element now writes a WPForms form too
  (Lite and Pro). The form is created with WPForms' own handler, so it gets WPForms' default
  notification and confirmation; each save updates labels, required, choices, placeholders, order
  and pages, and keeps field ids, choice keys and every setting the builder does not model (CSS
  classes, limits, descriptions, notifications). Edits made in the WPForms builder show up in our
  builder.
- WPForms pages: *Page break* elements become WPForms page breaks, with the closing break WPForms
  expects; a progress indicator set in WPForms is kept.
- Conditional logic set in WPForms runs in the browser (show/hide, all/any; is, is not, contains,
  starts with, ends with, greater, less; rules on a choice use its label), and WPForms applies it
  again on submit.
- **Import** a WPForms form from *Appearance → Forms*: each field becomes a Form field, by page; a
  Name in the *simple* format becomes a Text field. Fields the builder does not model (HTML,
  dynamic choices, Name formats other than first-last and first-middle-last, …) become Plugin
  fields and keep their WPForms settings.
- Every Form field kind maps to WPForms: Phone, Website, Date, File upload, Hidden and Page break
  need WPForms Pro. On WPForms Lite a save that needs them is refused before anything is written,
  and the builder lists the fields.
- Entries link: with WPForms Pro, the Forms screen links each WPForms form to its entries.
- Static export of a WPForms design: forward, queue and replay, files included, multi-page and
  conditional logic in the browser.

### Changed

- Builder texts and *Appearance → Forms* name WPForms next to Gravity Forms and Contact Form 7.
- Uninstall keeps `_bfforms_owner` on WPForms forms as well, so a reinstall finds them again.

## [0.3.0] - 2026-12-13

Upgrading from 0.2.0 keeps every design, its Gravity Forms form and settings: forms saved before
0.3.0 are read as Gravity Forms forms.

### Added

- **Design forms in the builder with Contact Form 7:** the Form element now writes a Contact Form 7
  form too. Each save regenerates its form template from the layout, keeps tag names (so mail tags
  keep working), CF7-only tag options, tags you did not place and `[submit]`. Edits made in the CF7
  editor (labels, required, choices, placeholders) show up in the builder.
- **Choose the form plugin per form:** a *Form plugin* setting on the Form element and on
  *Appearance → Forms* (New form). The import list groups forms by plugin; each row links to its
  plugin's editor and, for Contact Form 7, to Flamingo's inbox when Flamingo is active.
- A new Contact Form 7 form gets a mail listing every field, with Reply-To set to the first email
  field and uploads attached. After a save, the builder lists fields the CF7 mail does not mention.
- Every Form field kind maps to Contact Form 7, including Name (two text tags, `<id>-first` and
  `<id>-last`) and a drop-down prompt (`first_as_label`).
- Static export of a Contact Form 7 design: forward, queue and replay, files included, multi-step in
  the browser.

### Changed

- Builder texts name the form plugin of each form instead of Gravity Forms.
- Uninstall keeps the ownership markers on form plugin forms (`bfforms.owner` in Gravity Forms,
  `_bfforms_owner` on Contact Form 7 forms), so a reinstall finds its forms again.

## [0.2.0] - 2026-12-13

Upgrading from 0.1.0 keeps every Bridged Form element, its binding and settings. Pages cached
before the update may answer "sent too quickly" once (see Security).

### Added

- **Design forms in the builder (Gravity Forms):** a **Form** element whose rows, columns and
  **Form field** elements become a Gravity Forms form on save, kept in step on every save (field
  ids kept, unmodelled Gravity Forms settings untouched). **Page break** makes it multi-page; the
  conditional logic set in Gravity Forms runs in the browser too.
- **Shared form definitions:** *Appearance → Forms* lists each form with its Gravity Forms form and
  the pages that place it; create a form there, or import an existing Gravity Forms form. Place it
  anywhere with the **Saved form** element.
- **Two-way sync rules:** the builder wins when a field changed in both places, with a notice of the
  replaced value; fields deleted in the builder are listed as unplaced, with *Place* to bring them
  back; a Gravity Forms setting the builder cannot show keeps a **Plugin field** placeholder.
- **Convert** button on the 0.1.0 Bridged Form element: imports its Gravity Forms form as a design.
- Writing to a Gravity Forms form needs Gravity Forms' own create/edit capability, and a form
  belongs to the one design that created or imported it (another layout cannot overwrite it).
- Front-end scripts carry a content hash in `?ver=`, so a cache never serves an old copy.

### Changed

- **Licence:** MIT instead of GPL-2.0-or-later, for the source and both packages. Release 0.1.0
  keeps its GPL-2.0-or-later grant.
- **PHP 8.3 or newer** (was 8.1, end of life). WordPress shows it as "Requires PHP: 8.3"; the
  Joomla package refuses to install on older PHP or on Joomla below 5.4 (new installer script).
- **Joomla:** the plugin is a namespaced service-provider plugin (`services/provider.php`) instead
  of the legacy `PlgSystemBfforms` class, which Joomla 7 removes; it loads after YOOtheme whatever
  the plugin order. The manifest names an update server, and each build writes its update feed
  (`bfforms-joomla-update.xml`, with the zip's SHA-512) to publish next to the release.
- **WordPress:** the header declares `Update URI` (an unrelated plugin named `bfforms` on
  WordPress.org can never be offered as an update), `Plugin URI` and `License URI`. Admin strings
  are translatable (text domain `bfforms`).
- Deleting the plugin on WordPress removes its technical data (definitions index, rate-limit
  counters). Form definitions stay, since layouts may point to them, and so do the forms and
  entries in the form plugin.
- `SECURITY.md` names the plugin checks the bridge replaces with its own (WPForms, Convert Forms,
  static exports).
- Release zips are reproducible (file times from the commit, sorted entries) and come with
  `SHA256SUMS`.
- **Element picker:** the Bridged Form element moved from "Basic" to its own **Yoolab** section, where
  all of our elements are grouped, with a blue icon (#4f5bf0) to tell it apart from YOOtheme's.
- **Author:** now stated in the WordPress plugin header and the
  Joomla manifest, which showed no author before.

### Security

- **Render stamp:** the signed fill-time stamp is now bound to its form and expires after two days,
  so a stamp scraped from one page no longer works on every form forever. Pages served from a cache
  fetch a fresh stamp on first use; static-export submissions are exempt (they carry the export
  time). Pages cached before the update show "sent too quickly" once and work after a reload.
- **Rate limit:** IPv6 visitors are counted per /64 network. New `BFFORMS_TRUSTED_PROXIES`
  (constant or environment variable) reads the visitor address behind a reverse proxy instead of
  putting every visitor in the proxy's bucket.
- **Gravity Forms:** logged-in visitors' submissions carry a WordPress nonce, so another site can no
  longer submit a form as the signed-in user (Gravity Forms has no token of its own).
- **WPForms uploads:** a "modern" upload field's file is checked (field extensions, WordPress type
  check) before it is written to WPForms' tmp folder; staged files are removed even after a fatal.
- **Rate limit (WordPress):** counted atomically, so parallel posts cannot pass the limit. Joomla
  logs a warning when its cache cannot hold the counter (the limit is then off).
- **Rate limit on dual-stack servers:** an IPv4 visitor reported as an IPv4-mapped IPv6 address
  (`::ffff:a.b.c.d`) is counted by its own address; before, all of them shared one bucket, so one
  visitor could block a form for every IPv4 visitor. Trusted proxies match such addresses too.
- **Import:** *Appearance → Forms* lists Gravity Forms forms for import only to users who may edit
  them, and an import that fails leaves no form owned by a design that does not exist.
- Builder style and size settings are printed only from their allowed values.

## [0.1.0] - 2026-12-11

First release.

### Added

- **Bridged Form** element for the YOOtheme Pro builder: pick a form of an existing form plugin,
  sync its fields into child elements rendered with UIkit, and keep layout and label edits on
  re-sync.
- Adapters: Contact Form 7, Gravity Forms and WPForms (WordPress); Convert Forms (Joomla). Each
  submission runs the plugin's own pipeline (validation, spam filters, entries, notifications);
  only its JavaScript-bound checks are replaced by the bridge's own for that call.
- Bridge layer: signed form binding, honeypot, minimum fill time, per-visitor rate limit, no-JS
  fallback (303 back to the page).
- Embed mode: the plugin's own markup restyled with the theme's UIkit classes, its messages
  mirrored into a `uk-alert`.
- File uploads: CF7 `file`, Gravity Forms single and multiple files, WPForms classic and modern;
  the plugin's type, size and count rules, storage and mail attachments apply.
- Static export support (with the static exporter's Cloudflare Worker): forwarded submissions are
  trusted only with the exporter's forward secret; queued submissions are replayed without the
  rate limit.
- `bfforms:sent` / `bfforms:failed` front-end events.
