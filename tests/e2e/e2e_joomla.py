"""Builder-first forms on Joomla, end to end over HTTP (spec 0.5.0, J0).

Runs on the lab (tests/e2e/lab/setup.sh) with this plugin installed, see run.sh:
[E2E_SITE=joomla54|joomla-php85] python3 -I tests/e2e/e2e_joomla.py
It leaves its forms and modules in the lab (titles start with "E2E"). The test add-on event-probe/ is
installed for the run and removed at the end.
"""
import atexit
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
SITE = os.environ.get('E2E_SITE', 'joomla')
PORT, DATABASE = {'joomla': (8821, 'joomla6'), 'joomla54': (8822, 'joomla54'), 'joomla-php85': (8824, 'joomla85')}[SITE]
ROOT = f'http://127.0.0.1:{PORT}'
ADMIN = ROOT + '/administrator/index.php'
SCREEN = ADMIN + '?option=com_ajax&plugin=bfforms&group=system&format=html'
# Throwaway credentials of the local stack.
COMPOSE = open(os.path.join(HERE, 'lab/docker-compose.yml'), encoding='utf8').read()
RUN = str(int(time.time()))
failed = 0


def check(name, ok, detail=''):
    global failed
    failed += not ok
    print(('ok   ' if ok else 'FAIL ') + name + ('' if ok else f'  {str(detail)[:700]}'))


def db(sql):
    cmd = ['docker', 'exec', '-i', 'bfforms-lab-db-1', 'mariadb', '-uroot', '-plab-local', '-N', '--raw', DATABASE]
    return subprocess.run(cmd, input=sql, capture_output=True, text=True, check=True).stdout.strip()


def quote(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "''") + "'"


class Client:
    def __init__(self):
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def go(self, url, data=None, headers=None):
        if isinstance(data, dict):
            data = urllib.parse.urlencode(data).encode()
        try:
            r = self.op.open(urllib.request.Request(url, data, headers or {}), timeout=40)
        except urllib.error.HTTPError as e:
            r = e
        return r.status, r.geturl(), r.read().decode('utf8', 'replace')


WEB = f'bfforms-lab-{SITE}-1'
# Next to the plugin's own modules, so YOOtheme loads it without a second Joomla plugin.
PROBE = '/var/www/html/plugins/system/bfforms/modules/event-probe'
LOG = PROBE + '/events.jsonl'


def events(name):
    r = subprocess.run(['docker', 'exec', WEB, 'cat', LOG], capture_output=True, text=True, check=False)
    return [e for e in map(json.loads, r.stdout.splitlines()) if e['event'] == name]


def remove_probe():
    subprocess.run(['docker', 'exec', WEB, 'rm', '-rf', PROBE], check=True)


remove_probe()
atexit.register(remove_probe)
subprocess.run(['docker', 'exec', '-u', 'www-data', WEB, 'mkdir', PROBE], check=True)
subprocess.run(['docker', 'cp', '-q', os.path.join(HERE, 'event-probe/bootstrap.php'), f'{WEB}:{PROBE}/bootstrap.php'], check=True)


def form(form_id):
    return json.loads(db(f'select params from jl_convertforms where id={int(form_id)}'))


admin, guest = Client(), Client()
_, _, page = admin.go(ADMIN)
token = re.search(r'name="([0-9a-f]{32})" value="1"', page).group(1)
password = re.search(r'JOOMLA_ADMIN_PASSWORD:\s*(\S+)', COMPOSE).group(1)
admin.go(ADMIN, {'username': 'admin', 'passwd': password, 'option': 'com_login', 'task': 'login', token: 1})
_, _, page = admin.go(SCREEN)
token = re.search(r'<input type="hidden" name="([0-9a-f]{32})" value="1">', page).group(1)
check('admin screen', 'New form' in page)

# --- create ---------------------------------------------------------------------------------
status, url, page = admin.go(SCREEN, {'bfforms_title': f'E2E contact {RUN}', token: 1})
check('creating a design opens the customizer', 'p=customizer' in url and status == 200, (status, url))
design = re.search(r'bfforms_design%3D(\d+)|bfforms_design=(\d+)', url)
design = next(g for g in design.groups() if g)
style = re.search(r'templateStyle=(\d+)', url).group(1)
row = db(f'select published, position, content from jl_modules where id={design}').split('\t')
check('the design is an unpublished module without a position', row[:2] == ['0', ''], row)


def module(method, data=None):
    q = f'?option=com_ajax&p=module&format=raw&templateStyle={style}'
    if method == 'GET':
        return admin.go(f'{ADMIN}{q}&id={design}')
    return admin.go(ADMIN + q, json.dumps(data).encode(), {'Content-Type': 'application/json', 'X-XSRF-Token': token})


status, _, body = module('GET')
layout = json.loads(body)['content']


def canvas(node):
    if node.get('type') == 'bfforms_canvas':
        return node
    return next((c for c in map(canvas, node.get('children') or []) if c), None)


def field(kind, **props):
    return {'type': 'bfforms_input', 'props': {'field_kind': kind, **props}}


def row_of(*nodes):
    return {'type': 'row', 'children': [{'type': 'column', 'props': {}, 'children': list(nodes)}]}


def save(node):
    status, _, body = module('POST', {'id': design, 'data': {'content': node}})
    stored = json.loads(db(f'select content from jl_modules where id={design}'))
    return status, body, stored


canvas(layout)['props']['probe_list'] = 'news'
canvas(layout)['children'] = [
    row_of(field('email', label='Email', field_required=True, field_placeholder='you@site')),
    row_of(field('select', label='Plan', field_choices_text='Basic\nPro|pro')),
    row_of(field('checkbox', label='Extras', field_choices_text='Gift wrap')),
    row_of({'type': 'bfforms_pagebreak', 'props': {}}),
    row_of(field('consent', label='I agree', field_required=True)),
    row_of(field('textarea', label='Note')),
]
status, body, stored = save(layout)
props = canvas(stored)['props']
check('the save creates a Convert Forms form', status == 200 and props.get('form_id') and not props.get('sync_error'), (status, body, props))
form_id = props['form_id']
synced = events('synced')[-1:]
check('an add-on gets the settings of the saved form, from its first save', len(synced) == 1 and (synced[0]['provider'], synced[0]['formId'], synced[0]['formKey'], synced[0]['props'].get('probe_list')) == ('convertforms', str(form_id), props['form_key'], 'news'), synced)
params = form(form_id)
fields = {f['label']: f for f in params['fields'].values() if f['type'] != 'submit'}
check('its fields match the layout', list(fields) == ['Email', 'Plan', 'Extras', 'Consent', 'Note'], list(fields))
check('Convert Forms defaults are set and tasks are not', params.get('save_data_to_db') == '1' and 'tasks' not in params, list(params))
check('the owner is recorded', db(f"select owner from jl_bfforms_owners where provider='convertforms' and form_id={form_id}") == props['form_key'])

# --- edits in Convert Forms show in the builder -----------------------------------------------
key = next(k for k, f in params['fields'].items() if f['label'] == 'Note')
params['fields'][key].update(label='Your note', name='note', description='Up to you')
db(f'update jl_convertforms set params={quote(json.dumps(params))} where id={form_id}')
layout = json.loads(module('GET')[2])['content']
nodes = [r['children'][0]['children'][0] for r in canvas(layout)['children']]
inputs = [n['props'] for n in nodes if n['type'] == 'bfforms_input']
check('the page break stays where it was', [n['type'] for n in nodes].index('bfforms_pagebreak') == 3, nodes)
check('a label edited in Convert Forms shows in the builder', inputs[4]['label'] == 'Your note', inputs[4])
check('a one-choice Checkboxes field stays one', inputs[2]['label'] == 'Extras' and inputs[2]['field_choices_text'] == 'Gift wrap', inputs[2])
status, body, stored = save(layout)
note = form(form_id)['fields'][key]
check('the next save keeps it, with the options the builder does not model', (note['label'], note['name'], note['description']) == ('Your note', 'note', 'Up to you'), note)
check('no error, nothing overwritten', not canvas(stored)['props'].get('sync_error') and not canvas(stored)['props'].get('sync_overwritten'), canvas(stored)['props'])

# --- import -----------------------------------------------------------------------------------
source = json.load(open(HERE + '/../Unit/fixtures/convertforms-5.2.7-all-types.json', encoding='utf8'))
imported = dict(form(form_id), fields={f"fields{f['key']}": f for f in source['fields']})
new = db(f"insert into jl_convertforms (name, state, created, params) values ('E2E import {RUN}', 1, now(), {quote(json.dumps(imported))}); select last_insert_id();")
_, url, page = admin.go(SCREEN, {'bfforms_import': f'convertforms:{new}', token: 1})
m = re.search(r'bfforms_design(?:%3D|=)(\d+)', url)
check('importing a form opens its design', bool(m), url)
if m:
    first, design = design, m.group(1)
    before = form(new)['fields']
    layout = json.loads(module('GET')[2])['content']
    status, body, stored = save(layout)
    after = form(new)['fields']
    check('the first save after an import loses no field', set(before) <= set(after) and not canvas(stored)['props'].get('sync_error'), canvas(stored)['props'].get('sync_error'))
    # Convert Forms itself names the fields that have no name when it saves a form.
    drop = lambda f: {k: v for k, v in f.items() if k not in ('required', *(['name'] if f['type'] in ('heading', 'html', 'submit') else []))}
    check('and changes no option', all(drop(after[k]) == drop(before[k]) for k in before), [k for k in before if drop(after[k]) != drop(before[k])])
    _, url, _ = admin.go(SCREEN, {'bfforms_import': f'convertforms:{new}', token: 1})
    check('importing it again opens the same design', re.search(r'bfforms_design(?:%3D|=)(\d+)', url).group(1) == design, url)
    design = first

# --- a page places the form; a visitor submits it ----------------------------------------------
ref = json.dumps({'type': 'fragment', 'children': [row_of({'type': 'bfforms_form_ref', 'props': {'definition': design}})]}, separators=(',', ':'))
db("update jl_modules set published=0 where title like 'E2E page%';"
   "insert into jl_modules (title, note, content, ordering, position, published, module, access, showtitle, params, client_id, language) "
   f"values ('E2E page {RUN}', '', {quote(ref)}, 1, 'top', 1, 'mod_yootheme_builder', 1, 0, '{{}}', 0, '*');"
   'insert into jl_modules_menu (moduleid, menuid) values (last_insert_id(), 0);')
status, _, page = guest.go(ROOT + '/index.php')
m = re.search(r'<form[^>]*action="([^"]*bfforms[^"]*)".*?</form>', page, re.S)
check('the page shows the form to a visitor', bool(m), page[-300:])
if m:
    action = urllib.parse.urljoin(ROOT, html.unescape(m.group(1)))
    names = re.findall(r'<(?:input|select|textarea)[^>]*\bname="([^"]+)"', m.group(0))
    hidden = [(html.unescape(n), html.unescape(v)) for tag in re.findall(r'<input[^>]*type="hidden"[^>]*>', m.group(0))
              for n, v in [(re.search(r'name="([^"]*)"', tag).group(1), (re.search(r'value="([^"]*)"', tag) or [0, ''])[1])]]
    check('a renamed field posts its Convert Forms name', any('note' in n for n in names), names)

    def named(part):
        return next(html.unescape(n) for n in names if part in n)

    values = [(named('email'), f'e2e{RUN}@example.com'), (named('dropdown'), 'pro'), (named('checkbox_3'), 'Gift wrap'), (named('note'), 'Hello')]
    consent = named('checkbox_4')
    time.sleep(4)
    send = lambda v: guest.go(action, urllib.parse.urlencode(hidden + v).encode(), {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'})
    status, _, body = send(values)
    check('a missing consent is refused on its field', status == 422 and 'checkbox_4' in body, (status, body))
    status, _, body = send(values + [(consent, '1')])
    check('the submission is accepted', status == 200, (status, body))
    row = db(f"select params from jl_convertforms_conversions where form_id={form_id} order by id desc limit 1")
    got = json.loads(row) if row else {}
    check('and stored by Convert Forms', got.get('email_1') == f'e2e{RUN}@example.com' and got.get('note') == 'Hello' and got.get('dropdown_2') == 'pro', got)
    heard = events('submitted')
    check('an add-on hears of it once, with values and consent', len(heard) == 1 and (heard[0]['provider'], heard[0]['formId'], heard[0]['formKey']) == ('convertforms', str(form_id), props['form_key'])
          and heard[0]['values'].get('email_1') == f'e2e{RUN}@example.com' and consent[2:-1] in heard[0]['consents'], heard)
    ids = [i for y in [e for e in events('synced') if e['formKey'] == props['form_key']][-1]['fields'] for i in y['ids']]
    check('the field ids an add-on got at save time are those of the submission', ids == list(heard[0]['values']), (ids, heard))
    status, _, body = send([(n, 'Break the add-on' if v == 'Hello' else v) for n, v in values] + [(consent, '1')])
    check('a failing add-on does not reach the visitor', status == 200 and json.loads(body)['status'] == 'sent', (status, body))

_, _, page = admin.go(SCREEN)
check('the screen says where the design is placed', f'>E2E page {RUN}</a>' in page and 'PLG_SYSTEM_BFFORMS' not in page, page[-900:])
_, _, page = guest.go(f'{ROOT}/index.php?bfforms_design={design}&x={RUN}')
check('the design URL shows a visitor the ordinary page', page.count('bfforms_canvas') == 0 and '<header' in page, len(page))
status, _, body = Client().go(SCREEN)
check('a guest cannot open the screen', 'New form' not in body, status)
status, _, body = admin.go(SCREEN, {'bfforms_title': 'No token'})
check('a POST without a token is refused', status == 403, status)

print('failed:', failed)
sys.exit(1 if failed else 0)
