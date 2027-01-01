# Mutation testing

The unit tests and the code have one author, so a green suite says little by itself. This check asks the other
question: **when the code is wrong, does a test fail?**

Pest changes one detail of the code at a time (a *mutant*: `>` becomes `>=`, a call is removed, a `return` comes too
early) and runs the tests that execute that line. A mutant no test notices *survived*: the suite would let that wrong
answer through. The **score** is the share of mutants that were noticed. Code that no test runs counts against it.

## Run it

```bash
composer mutate                                                               # everything, about 45 seconds on 8 cores
tests/mutation/run.sh --path=modules/bfforms/src/Submit/Signer.php --min=0    # one class, while you write its tests
tests/mutation/run.sh --id=01612b013a4aa10d                                   # one mutant again, by the id printed with it
```

It needs PHP with a coverage driver (pcov). Where PHP has none, the script starts itself again in a PHP 8.4 container
(`Dockerfile`, built on first use on top of the lab's WordPress image). The container gets a copy of the repo, no
network and no privileges: a mutant is this plugin with a fault put in. CI installs pcov itself (job *Mutation tests*)
and needs no container.

Mutated: `modules/bfforms/src` (the core, 3082 lines) and `modules/bfforms-wordpress/src/Updates.php` (the update
notice). Left out: the adapters for the form plugins and the two CMSs (`modules/bfforms-wordpress`,
`modules/bfforms-joomla`, 9615 lines) and the elements' templates. Their unit tests run them against fakes of Contact
Form 7, Gravity Forms, WPForms, Fluent Forms and Convert Forms, so a mutant that survives there says as much about the
fake as about the code; what they do with the real plugins is tested in browsers and over HTTP (`tests/e2e/`). A new path goes into
`paths` in `settings` **and** into `<source>` in `phpunit.xml`; without the second, every mutant in it counts as not
covered.

## The number

`min` in `settings` (beside `run.sh`) is the lowest score a run may have; below it the command fails. It only moves up:
raise it when the score has risen by a whole percent.

| Run | Mutants | Noticed | Survived | Not covered | Score |
|---|---|---|---|---|---|
| 2026-12-31, first | 1698 | 1204 | 326 | 168 | 70.91 % |
| 2026-12-31, with the signature, the proxies' ranges and the limits of a submission at their edges | 1698 | 1289 | 248 | 161 | 75.91 % |
| 2026-12-31, with the public routes (forward secret, replay, way back) and the consent | 1698 | 1325 | 230 | 143 | 78.03 % |
| 2026-12-31, with broken markup in embed mode; the same number in CI's PHP (see Traps) | 1698 | 1326 | 229 | 143 | 78.09 % |

"Noticed" includes one mutant that made a test run forever and was stopped.

## When the score falls

A change came in without a test that would notice it going wrong.

1. Read the list above the score: every survivor has its file and line, the change that was made, and an id.
2. For each one in the code you changed, write the test that fails with that change. Compare whole results (`toBe`):
   a `toContain` lets output through that is wrong beside the match.
3. A mutant that no input can tell from the code is *equivalent*. Add it to the groups below, with the reason.
4. Never lower `min` to get a push through. If the score fell because code was removed, say so in the commit.

## Survivors that stay

**Not covered, 143.** 70 are on lines PHP does not execute: constants, property defaults, parameter defaults. Pest
reports a mutant there as not covered whatever the tests do. The limits those constants hold are tested at their edges
(3 seconds, two days and one second more, 200 fields, 65 535 characters, 10 files). The other 73 are code the unit tests
never run: `Assets` (19), `NoFormWriter` (19), `FormRenderer` (15), `AdminController` (6) and 14 single lines. The
browser suites run all of them; a unit test for each is open.

**Survived, in what a visitor's request passes** (`Submit/`, `Forward/`, `Controller/`, `Guard`, `Log`), **71.** Read
one by one on 2026-12-31:

| Kind | Mutants |
|---|---|
| The log line: its prefix and keys, the cut at 300 characters, the JSON flags, the debug switch | 25 |
| A cast or a default for a value that PHP or the caller always hands over (`UploadedFile::fromPhp`, `SubmitInput`, `SubmitResult`, `Returned`) | 24 |
| No input tells them apart: `json_decode` of a list as array or object, the limit of an `explode` whose first part alone is read, a mask after a shift that cleared the bit already, the check before `inet_pton`, which answers false for the same input | 12 |
| Not equivalent, no test yet: a space before the address in `X-Forwarded-For` (`ClientAddress.php:26`), `$_FILES` reaching the handler (`SubmitController.php:76`), the body of the stamp route's error (`PublicEndpoint.php:44`), token fields that are no text and two file loops (`SubmitHandler.php:108`, `234`, `238`), the text for `UPLOAD_ERR_FORM_SIZE` (`UploadedFile.php:34`), the message on the page without the script (`Returned.php:33`) | 10 |

**Survived, in what an editor's design passes, 158:** `Canvas` (49), `EmbedStyler` (24), `SyncedForm` (21), `Field` (20)
and ten smaller classes. Not read one by one yet. Most take an item out of a table (the kinds of field, the CSS hints of
embed mode) or put a text where an empty default stood.

## Traps

- **Never pass `--processes`.** Pest hands it to the run of every mutant, PHPUnit refuses the unknown option, and a run
  that fails counts as a mutant noticed: 100 % of the covered code, meaning nothing. `--parallel` alone uses the CPUs
  the process may use.
- **Every test file must run alone.** `--parallel` gives each file its own process; a class or function defined in
  another test file is not there, and the whole run ends after a second with exit code 2. Shared fakes live in
  `tests/Support/`, and each test file requires the ones it uses.
- **A mutant can depend on the machine.** The container has libxml 2.9, which complains about most of a form plugin's
  HTML; PHP in CI has a newer one, which keeps quiet about nearly all of it. So the mutant that lets those complaints
  out as PHP warnings (`EmbedStyler.php:33`) was noticed here and survived there: 77.97 % in CI against 78.03 % here,
  and the job failed. A test with a fault that every libxml reports settled it: 78.09 % in both. Run the CI job under
  `act` before you trust a new `min`.
- **`composer mutate` has no time limit** (Composer stops other scripts after 300 seconds).
- Ids change with the path of the repo and with every edit of the file: they are good for one sitting.
