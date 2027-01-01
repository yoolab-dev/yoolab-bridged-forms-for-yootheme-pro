"""Builder-first forms on WordPress, end to end (spec 0.5.0): Gravity Forms, Contact Form 7, WPForms, Fluent Forms.

Runs on the lab (tests/e2e/lab/setup.sh) with this plugin installed, see run.sh:
[E2E_SITE=wordpress-php86] python3 -I tests/e2e/e2e_wp.py
It leaves its forms and pages in the lab (titles start with "E2E"). The test add-on event-probe/ is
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
SITE = os.environ.get('E2E_SITE', 'wordpress')  # the lab names its containers after the site
CLI = ['docker', 'exec', '-i', f'bfforms-lab-wp-cli{SITE.removeprefix("wordpress")}-1', 'wp', '--user=admin']
WEB = f'bfforms-lab-{SITE}-1'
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


def events(name):
    r = subprocess.run(['docker', 'exec', WEB, 'cat', LOG], capture_output=True, text=True, check=False)
    return [e for e in map(json.loads, r.stdout.splitlines()) if e['event'] == name]


def gf_stored(form):
    """Entries and "save and continue" drafts of a Gravity Forms form, and the newest entry's values."""
    return wp(f"""<?php global $wpdb; $id = {int(form)};
$last = GFAPI::get_entries($id, [], ['key' => 'id', 'direction' => 'DESC'], ['page_size' => 1])[0] ?? [];
echo json_encode(['entries' => GFAPI::count_entries($id), 'drafts' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {{$wpdb->prefix}}gf_draft_submissions WHERE form_id = $id"),
    'last' => (object) array_filter($last, 'is_numeric', ARRAY_FILTER_USE_KEY)]);""")


def ff_stored(form):
    """How many entries a Fluent Forms form has, and the newest one."""
    return wp(f"""<?php global $wpdb; $rows = $wpdb->get_results("SELECT status, response, source_url, ip FROM {{$wpdb->prefix}}fluentform_submissions WHERE form_id = {int(form)} ORDER BY id DESC");
echo json_encode(['entries' => count($rows), 'status' => $rows[0]->status ?? '', 'last' => (object) json_decode($rows[0]->response ?? '', true), 'from' => $rows[0]->source_url ?? '', 'ip' => $rows[0]->ip ?? '']);""")


MU = '/var/www/html/wp-content/mu-plugins/'
PROBE = [MU + 'event-probe', MU + 'event-probe.mu-plugin.php']
# In the shared volume: WP-CLI runs in another container.
LOG = PROBE[0] + '/events.jsonl'


def remove_probe():
    subprocess.run(['docker', 'exec', WEB, 'rm', '-rf', *PROBE], check=True)


remove_probe()
atexit.register(remove_probe)
subprocess.run(['docker', 'exec', '-u', 'www-data', WEB, 'mkdir', PROBE[0]], check=True)
subprocess.run(['docker', 'cp', '-q', os.path.join(HERE, 'event-probe/bootstrap.php'), f'{WEB}:{PROBE[0]}/bootstrap.php'], check=True)
subprocess.run(['docker', 'cp', '-q', os.path.join(HERE, 'event-probe/event-probe.mu-plugin.php'), f'{WEB}:{PROBE[1]}'], check=True)

data = wp(open(os.path.join(HERE, 'wp_builder.php'), encoding='utf8').read())
check('an add-on can add a setting to the Form element', data['probe_field'], data)
kept = data.get('kept_mail')
if kept:
    check('cf7: a new recipient stays and the mail goes on following the fields', kept['recipient'] == 'ana@example.com' and kept['body'].startswith('City: [city]\nDay: [your-day]\n'), kept)
    check('cf7: a new field gets no name a plugin keeps for itself', '\nOrders: [your-orders]\n' in kept['body'], kept)
    check('cf7: a mail saved in Contact Form 7 as it was goes on too', '\nPhone: [phone]\n' in data['resaved_mail']['body'], data['resaved_mail'])
    own, notice = data['edited_mail'], ''.join(data['edited_notices'])
    check('cf7: an edited text stays, and the editor is told what it leaves out', own['body'] == 'Hello Ana,\n[city] wants [your-orders].' and 'Company' in notice and '[company]' in notice, (own, notice))
PRO = wp("<?php echo json_encode(['pro' => wpforms()->is_pro()]);")['pro']  # spam in WPForms is made with a Pro-only filter
visits = []
for f in data['forms']:
    p = f['provider']
    check(f'{p}: a save creates the form and a second save changes nothing', f['form'] and f['stable'] and not f['error'], f)
    synced = [e for e in events('synced') if (e['provider'], e['formId'], e['formKey']) == (p, str(f['form']), f['key'])]
    check(f'{p}: an add-on gets the settings of the form on every save, the first included', [e['props'].get('probe_list') for e in synced] == ['news', 'news'], synced)
    if p == 'fluentform':
        check('fluentform: the builder says that nobody gets a mail, until its notification is on', len(f['advice'][0]) == 1 and 'Nobody gets an email' in f['advice'][0][0] and f['advice'][1] == [], f['advice'])
    if p == 'cf7':
        mail, own = f['mail'], f['default_mail']
        check('cf7: the mail has the fields of the form, above its own footer', mail['body'].startswith('Name: [your-name]\nYour email: [your-email]\nPlan: [plan]\n\n-- \n')
              and mail['body'].split('-- \n')[1] == own['body'].split('-- \n')[1], mail)
        check('cf7: sender and recipient are its own default', [mail[k] for k in ('sender', 'recipient')] == [own[k] for k in ('sender', 'recipient')], mail)
        check('cf7: nothing is missing from the mail', f['notices'] == [], f['notices'])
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

    def send(v, script=True):
        """The answer's body; without JavaScript, the address the browser is sent to."""
        r = urllib.request.Request(action, urllib.parse.urlencode(v).encode(), {'Accept': 'application/json' if script else 'text/html', 'Referer': f['page']})
        try:
            a = client.open(r, timeout=30)
        except urllib.error.HTTPError as e:
            a = e
        return a.status, a.read().decode() if script else a.geturl()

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

    # Events for add-ons: only the accepted submission, not the refused one before it.
    got = [e for e in events('submitted') if (e['provider'], e['formId']) == (p, str(f['form']))]
    check(f'{p}: an add-on hears of it once, with values and consent', len(got) == 1 and got[0]['formKey'] == f['key']
          and 'visitor@bf-e2e.test' in got[0]['values'].values() and len(got[0]['consents']) == 1, got)
    ids = [i for x in [e for e in events('synced') if e['formKey'] == f['key']][-1:] for y in x['fields'] for i in y['ids']]
    check(f'{p}: the field ids an add-on got at save time are those of the submission', got and ids == list(got[0]['values']), (ids, got))
    if p == 'cf7':
        check('cf7: the mail has the answers and goes back to the visitor', 'Plan: Pro' in sent[0]['message'] and 'Reply-To: visitor@bf-e2e.test' in sent[0]['headers'], sent)
    renamed = lambda text: [(n, text if v == 'Ada Lovelace' else v) for n, v in values] + [consent]
    status, body = send(renamed('Break the add-on'))
    check(f'{p}: a failing add-on does not reach the visitor', status == 200 and json.loads(body)['status'] == 'sent', (status, body))
    if p == 'gf':
        # Extra request fields are not form input: `gform_save` alone makes Gravity Forms store a draft
        # and skip every check, `input_<id>` is its own name for a field.
        told, had = len(events('submitted')), gf_stored(f['form'])
        forged = [('gform_save', '1'), ('gform_submit', str(f['form'])), (f"is_submit_{f['form']}", '1')]
        status, body = send(values + forged)
        check('gf: a forged "save" does not skip the checks', status == 422, (status, body))
        status, where = send(values + forged, script=False)
        check('gf: nor does it without JavaScript', 'bf_status=' in where and 'bf_status=sent' not in where, (status, where))
        check('gf: no draft, no entry, nothing told to add-ons', gf_stored(f['form']) == had and len(events('submitted')) == told, (had, gf_stored(f['form']), len(events('submitted')) - told))
        # `gform_save` stays out here, so that each of the next two stands on its own.
        send(renamed('Own value') + [(f'input_{i}', 'forged') for i in ids])
        last = gf_stored(f['form'])['last'].values()
        check('gf: a forged input is ignored', 'Own value' in last and not any('forged' in v for v in last), last)
        typed = 'C:\\new "x" \'y\''
        send(renamed(typed))
        check('gf: backslashes and quotes are kept', typed in gf_stored(f['form'])['last'].values(), gf_stored(f['form'])['last'])
        status, body = send(renamed('Complete') + forged)
        now = gf_stored(f['form'])
        check('gf: a complete form is an entry, never a draft', status == 200 and now['drafts'] == had['drafts'] and 'Complete' in now['last'].values(), (status, body, now))
        status, where = send(renamed('No script'), script=False)
        check('gf: a complete form is sent without JavaScript', 'bf_status=sent' in where and 'No script' in gf_stored(f['form'])['last'].values(), (status, where))
    if p == 'fluentform':
        # Names its own form uses for a field, for a conversational form and for its token are no input of ours.
        told, had = len(events('submitted')), ff_stored(f['form'])
        check('fluentform: an entry has the page it came from', had['from'].rstrip('/') == f['page'].rstrip('/'), had)
        forged = [(i, 'forged') for i in ids] + [('isFFConversational', 'true'), ('__ff_other_input__plan', 'forged'), (f"__fluent_protection_token_{f['form']}", 'forged')]
        status, body = send(values + forged)
        check('fluentform: forged inputs do not skip the checks', status == 422 and ff_stored(f['form'])['entries'] == had['entries'] and len(events('submitted')) == told, (status, body))
        typed = 'C:\\new "x" \'y\''
        status, body = send(renamed(typed) + forged)
        now = ff_stored(f['form'])
        check('fluentform: backslashes and quotes are kept, forged inputs ignored', status == 200 and now['last'].get(ids[0]) == typed and 'forged' not in json.dumps(now['last']), (status, body, now))
    if p != 'cf7':
        # Filed as spam by the plugin, which still confirms it to the visitor.
        before = len(events('submitted'))
        status, body = send(renamed('earn extra cash'))
        told = len(events('submitted')) - before
        if p == 'wpforms' and not PRO:
            check('wpforms: Lite has no keyword filter, so the message is an ordinary one', status == 200 and told == 1, (status, body, told))
        else:
            if p == 'fluentform':
                now = ff_stored(f['form'])
                check('Fluent Forms did store it as spam', now['status'] == 'spam' and 'earn extra cash' in now['last'].values(), now)
            check(f'{p}: stored spam looks sent and stays silent', status == 200 and told == 0, (status, body, told))

spam = wp("""<?php global $wpdb; $w = $wpdb->get_row("SELECT status, fields FROM {$wpdb->prefix}wpforms_entries ORDER BY entry_id DESC LIMIT 1");
$g = GFAPI::get_entries(0, ['status' => 'spam'], ['key' => 'id', 'direction' => 'DESC'], ['page_size' => 1])[0] ?? [];
echo json_encode(['wpforms' => $w ? $w->status . $w->fields : '', 'gf' => json_encode($g)]);""")
check('Gravity Forms did store it as spam', 'earn extra cash' in spam['gf'], spam)
if PRO:
    check('and so did WPForms', spam['wpforms'].startswith('spam') and 'earn extra cash' in spam['wpforms'], spam)

print('failed:', failed)
sys.exit(1 if failed else 0)
