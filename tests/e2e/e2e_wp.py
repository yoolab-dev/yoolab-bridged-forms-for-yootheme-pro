"""Builder-first forms on WordPress, end to end (spec 0.5.0): Gravity Forms, Contact Form 7, WPForms.

Runs against dev/wordpress/compose.yml with YOOtheme Pro, the form plugins, this plugin and
mail-sink.mu-plugin.php installed:  python3 -I tests/e2e/e2e_wp.py
It leaves its forms and pages in the lab (titles start with "E2E").
"""
import html
import http.cookiejar
import json
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
CLI = ['docker', 'compose', '-f', os.path.join(HERE, '../../dev/wordpress/compose.yml'), 'run', '--rm', '-T', 'cli', 'wp', '--user=admin']
WEB = 'bfforms-wp-web-1'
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


def mails():
    r = subprocess.run(['docker', 'exec', WEB, 'cat', '/tmp/wp-mail.jsonl'], capture_output=True, text=True, check=False)
    return [json.loads(line) for line in r.stdout.splitlines() if line]


data = wp(open(os.path.join(HERE, 'wp_builder.php'), encoding='utf8').read())
visits = []
for f in data['forms']:
    p = f['provider']
    check(f'{p}: a save creates the form and a second save changes nothing', f['form'] and f['stable'] and not f['error'], f)
    if p == 'cf7':
        mail = {k: v for k, v in f['mail'].items() if k in ('subject', 'body', 'additional_headers', 'attachments')}
        check('cf7: the mail is its own default', mail == {k: f['default_mail'][k] for k in mail}, mail)
        check('cf7: the editor is told what the mail leaves out', 'Plan, I agree' in ''.join(f['notices']), f['notices'])
    client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    page = client.open(f['page'], timeout=30).read().decode()
    m = re.search(r'<form[^>]*action="([^"]*bfforms[^"]*)".*?</form>', page, re.S)
    check(f'{p}: the page shows the form', bool(m), page[-300:])
    if m:
        visits.append((f, client, html.unescape(m.group(1)), m.group(0)))

time.sleep(4)
for f, client, action, form in visits:
    p = f['provider']
    before = len(mails())
    hidden, names = [], []
    for tag in re.findall(r'<(?:input|select|textarea)[^>]*>', form):
        name = re.search(r'\bname="([^"]*)"', tag)
        if not name:
            continue
        value = re.search(r'\bvalue="([^"]*)"', tag)
        pair = (html.unescape(name.group(1)), html.unescape(value.group(1)) if value else '')
        (hidden if 'type="hidden"' in tag else names).append(pair + (tag,))
    # Everything is posted as printed; the visitor fills the visible fields.
    values = [(n, v) for n, v, _ in hidden]
    for n, v, tag in names:
        if 'type="email"' in tag:
            values.append((n, 'visitor@bf-e2e.test'))
        elif 'type="checkbox"' in tag:
            consent = (n, v or '1')
        elif tag.startswith('<select'):
            values.append((n, 'Pro'))
        elif n.startswith('f['):
            values.append((n, 'Ada Lovelace'))

    def send(v):
        r = urllib.request.Request(action, urllib.parse.urlencode(v).encode(), {'Accept': 'application/json', 'Referer': f['page']})
        try:
            a = client.open(r, timeout=30)
        except urllib.error.HTTPError as e:
            a = e
        return a.status, a.read().decode()

    status, body = send(values)
    check(f'{p}: a missing consent is refused', status == 422, (status, body))
    status, body = send(values + [consent])
    check(f'{p}: the submission is accepted', status == 200, (status, body))
    # Gravity Forms mails in a background request: wait for the first one, then for a duplicate.
    deadline = time.time() + 10
    while len(mails()) == before and time.time() < deadline:
        time.sleep(0.5)
    time.sleep(1)
    sent = mails()[before:]
    check(f'{p}: its own mail goes out, once', len(sent) == 1 and 'Ada Lovelace' in sent[0]['message'], sent)

print('failed:', failed)
sys.exit(1 if failed else 0)
