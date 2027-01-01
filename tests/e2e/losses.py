"""What a visitor sends arrives whole, or the visitor is told: too large files, too many files, very long
texts, and the captcha of the form plugin.

Runs on a WordPress site of the lab with this plugin installed, see run.sh:
[E2E_SITE=wordpress-php86] python3 -I tests/e2e/losses.py
It leaves its forms and pages in the lab (titles start with "E2E").
"""
import atexit
import html
import json
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
SITE = os.environ.get('E2E_SITE', 'wordpress')  # the lab names its containers after the site
CLI = ['docker', 'exec', '-i', f'bfforms-lab-wp-cli{SITE.removeprefix("wordpress")}-1', 'wp', '--user=admin']
DATABASE = {'wordpress': 'wordpress', 'wordpress-php86': 'wordpress86'}[SITE]
failed = 0


def check(name, ok, detail=''):
    global failed
    failed += not ok
    print(('ok   ' if ok else 'FAIL ') + name + ('' if ok else f'  {str(detail)[:600]}'))


def wp(code):
    r = subprocess.run(CLI + ['eval-file', '-'], input=code, capture_output=True, text=True, check=False)
    if r.returncode:
        sys.exit(r.stdout + r.stderr)
    return json.loads(r.stdout[r.stdout.index('{'):])


CREATE = r"""<?php
use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriters;
use Bfforms\WordPress\Definitions\WpDefinitionStore;
use YOOtheme\Builder;
use function YOOtheme\app;
$out = [];
foreach (app(FormWriters::class)->active() as $writer) {
    $id = app(WpDefinitionStore::class)->create("E2E losses {$writer->label()}", $writer->provider());
    $layout = json_decode((string) app(Bfforms\Builder\DefinitionStore::class)->layout((string) $id) ?: preg_replace('/^<!--\s*|\s*-->$/', '', get_post($id)->post_content));
    $field = static fn(string $kind, array $props): object => (object) ['type' => Canvas::INPUT, 'props' => (object) (['field_kind' => $kind] + $props)];
    Canvas::find($layout)->children = [Canvas::row($field('textarea', ['label' => 'Story']))];
    if (in_array('file', $writer->kinds(), true)) { // not in the free Fluent Forms
        Canvas::find($layout)->children[] = Canvas::row($field('file', ['label' => 'Papers', 'field_accept_text' => 'txt', 'field_multiple' => $writer->provider() !== 'cf7', 'field_maxfiles' => '20']));
    }
    $node = app(Builder::class)->withParams(['context' => 'save'])->load(json_encode($layout));
    $json = json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    wp_update_post(['ID' => $id, 'post_content' => wp_slash("<!-- {$json} -->")]);
    $props = Canvas::find(json_decode($json))->props;
    $page = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => "E2E losses page {$writer->provider()}", 'post_content' => wp_slash('<!-- ' . json_encode(['type' => 'layout', 'children' => [['type' => 'section', 'props' => new stdClass(), 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [['type' => Canvas::REF, 'props' => ['definition' => (string) $id]]]]]]]]]]) . ' -->')]);
    $out[] = ['provider' => $writer->provider(), 'form' => $props->form_id ?? '', 'error' => $props->sync_error ?? '', 'page' => get_permalink($page)];
}
echo json_encode(['forms' => $out]);
"""

# Cloudflare's public test keys: the widget always passes, and so does its answer.
TURNSTILE_ON = r"""<?php
$cf7 = (array) get_option('wpcf7'); $cf7['turnstile'] = ['1x00000000000000000000AA' => '1x0000000000000000000000000000000AA']; update_option('wpcf7', $cf7);
$s = (array) get_option('wpforms_settings'); $s = ['captcha-provider' => 'turnstile', 'turnstile-site-key' => '1x00000000000000000000AA', 'turnstile-secret-key' => '1x0000000000000000000000000000000AA'] + $s; update_option('wpforms_settings', $s);
$form = wpforms()->obj('form')->get(%d); $data = wpforms_decode($form->post_content); $data['settings']['recaptcha'] = '1';
global $wpdb; $wpdb->update($wpdb->posts, ['post_content' => wp_json_encode($data)], ['ID' => $form->ID]); clean_post_cache($form->ID);
update_option('_fluentform_turnstile_details', ['siteKey' => '1x00000000000000000000AA', 'secretKey' => '1x0000000000000000000000000000000AA', 'theme' => 'auto', 'size' => 'flexible', 'appearance' => 'always']);
update_option('_fluentform_turnstile_keys_status', true);
$form = \FluentForm\App\Models\Form::find(%d); $fields = json_decode($form->form_fields, true);
$fields['fields'][] = ['element' => 'turnstile', 'attributes' => ['name' => 'cf-turnstile-response'], 'settings' => ['label' => '', 'validation_rules' => []], 'uniqElKey' => 'el_e2e'];
$form->form_fields = wp_json_encode($fields); $form->save();
echo '{}';
"""
TURNSTILE_OFF = r"""<?php
$cf7 = (array) get_option('wpcf7'); unset($cf7['turnstile']); update_option('wpcf7', $cf7);
$s = (array) get_option('wpforms_settings'); unset($s['captcha-provider'], $s['turnstile-site-key'], $s['turnstile-secret-key']); update_option('wpforms_settings', $s);
delete_option('_fluentform_turnstile_details'); delete_option('_fluentform_turnstile_keys_status');
echo '{}';
"""


def forget():
    """Empties the rate-limit counters, and makes Fluent Forms' entries older: it takes five in 30 seconds from an address."""
    subprocess.run(['docker', 'exec', '-i', 'bfforms-lab-db-1', 'mariadb', '-uroot', '-plab-local', DATABASE],
                   input="DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_%bfforms\\_rl\\_%'; UPDATE wp_fluentform_submissions SET created_at = created_at - INTERVAL 1 MINUTE", text=True, check=True)


def visit(page):
    text = urllib.request.urlopen(page, timeout=30).read().decode()
    form = re.search(r'<form[^>]*action="([^"]*bfforms[^"]*)".*?</form>', text, re.S)
    hidden = [(html.unescape(n), html.unescape(v)) for n, v in re.findall(r'<input type="hidden" name="([^"]*)" value="([^"]*)"', form.group(0))]
    story = html.unescape(re.search(r'<textarea[^>]*name="([^"]*)"', form.group(0)).group(1))
    papers = re.search(r'<input[^>]*type="file"[^>]*name="([^"]*)"', form.group(0))
    return html.unescape(form.group(1)), hidden, story, papers and html.unescape(papers.group(1)), form.group(0)


def post(action, fields, files=()):
    forget()
    boundary = 'bf-e2e-boundary'
    body = b''
    for name, value in fields:
        body += f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode()
    for name, filename, content in files:
        body += f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"; filename="{filename}"\r\nContent-Type: text/plain\r\n\r\n'.encode() + content + b'\r\n'
    body += f'--{boundary}--\r\n'.encode()
    request = urllib.request.Request(action, body, {'Accept': 'application/json', 'Content-Type': f'multipart/form-data; boundary={boundary}'})
    try:
        r = urllib.request.urlopen(request, timeout=60)
    except urllib.error.HTTPError as e:
        r = e
    return r.status, json.loads(r.read())


def told(answer, field):
    """Refused, with a message on the field itself."""
    status, body = answer
    return status == 422 and list(body['errors']) == [re.sub(r'^f\[(.*?)\](\[\])?$', r'\1', field)]


atexit.register(wp, TURNSTILE_OFF)
wp(TURNSTILE_OFF)
forms = wp(CREATE)['forms']
visits = {}
for f in forms:
    check(f"{f['provider']}: the design is saved", f['form'] and not f['error'], f)
    visits[f['provider']] = visit(f['page'])
time.sleep(4)
for provider, (action, hidden, story, papers, _) in visits.items():
    ordinary = [(papers, 'a.txt', b'one')] if papers else []
    answer = post(action, hidden + [(story, 'Hello')], ordinary)
    check(f'{provider}: an ordinary submission{" with a file" if papers else ""} is sent', answer[0] == 200, answer)
    if papers:
        answer = post(action, hidden + [(story, 'Hello')], [(papers, 'big.txt', b'x' * 3_000_000)])
        check(f'{provider}: a file PHP refused for its size is reported', told(answer, papers), answer)
    if papers and papers.endswith('[]'):
        answer = post(action, hidden + [(story, 'Hello')], ordinary + [(papers, 'big.txt', b'x' * 3_000_000)])
        check(f'{provider}: also next to a good one', told(answer, papers), answer)
        answer = post(action, hidden + [(story, 'Hello')], [(papers, f'{i}.txt', b'one') for i in range(12)])
        check(f'{provider}: more files than the bridge carries are reported', told(answer, papers), answer)
    answer = post(action, hidden + [(story, 'x' * 70_000)])
    check(f'{provider}: a text longer than the bridge carries is reported', told(answer, story), answer)

wp(TURNSTILE_ON % tuple(int(next(f['form'] for f in forms if f['provider'] == p)) for p in ('wpforms', 'fluentform')))
for f in forms:
    if f['provider'] != 'gf':
        visits[f['provider']] = visit(f['page'])
        check(f"{f['provider']}: its captcha is on the form", 'class="uk-margin-top cf-turnstile"' in visits[f['provider']][4], visits[f['provider']][4][-900:])
time.sleep(4)
for f in forms:
    if f['provider'] != 'gf':
        action, hidden, story, papers, form = visits[f['provider']]
        answer = post(action, hidden + [(story, 'Hello')])
        check(f"{f['provider']}: without its answer the submission is refused", answer[0] in (400, 422), answer)
        name = re.search(r'data-response-field-name="([^"]*)"', form)
        answer = post(action, hidden + [(story, 'Hello'), (name.group(1) if name else 'none', 'XXXX.DUMMY.TOKEN.XXXX')])
        check(f"{f['provider']}: with it, it is sent", answer[0] == 200, answer)

print('failed:', failed)
sys.exit(1 if failed else 0)
