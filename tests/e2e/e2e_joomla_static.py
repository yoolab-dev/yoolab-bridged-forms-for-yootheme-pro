"""A form designed on Joomla, on the static copy of the site (spec 0.5.0, J2).

Exports the lab's Joomla 6 site with Bifrost, serves the export with
`wrangler dev` and submits the form: forwarded to Convert Forms while Joomla answers, queued while
it is stopped, replayed by the cron afterwards. Nothing is deployed.

    python3 -I tests/e2e/e2e_joomla_static.py ../exporter

Needs: e2e_joomla.py run before (it places the form on every page), URL rewriting on in Joomla, the
exporter's connector (pkg_staticexport) installed and its plugins enabled, `npm ci` done in the exporter's worker/.
It stops and starts the stack's web container and replaces its connector token and forward secret.
The test add-on event-probe/ is installed for the run and removed at the end.
"""
import http.client
import json
import os
import re
import shutil
import signal
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

EXPORTER = os.path.abspath(sys.argv[1])
KEEP = '--keep' in sys.argv  # leave the Worker running for a look in the browser
WEB, DB = 'bfforms-lab-joomla-1', 'bfforms-lab-db-1'
ORIGIN, PORT = 'http://127.0.0.1:8821', 8335
SITE = f'http://127.0.0.1:{PORT}'
RUN = str(int(time.time()))
failed = 0
os.umask(0o077)
for s in (signal.SIGINT, signal.SIGTERM):
    signal.signal(s, signal.default_int_handler)  # always clean up below


def check(name, ok, detail=''):
    global failed
    failed += not ok
    print(('ok   ' if ok else 'FAIL ') + name + ('' if ok else f'  {str(detail)[:700]}'), flush=True)


def db(sql):
    cmd = ['docker', 'exec', '-i', DB, 'mariadb', '-uroot', '-plab-local', '-N', '--raw', 'joomla6']
    return subprocess.run(cmd, input=sql, capture_output=True, text=True, check=True).stdout.strip()


def secret(command):
    cmd = ['docker', 'exec', '-u', 'www-data', WEB, 'php', '/var/www/html/cli/joomla.php', f'staticexport:{command}', 'generate']
    return subprocess.run(cmd, capture_output=True, text=True, check=True).stdout.strip()


def up(url, seconds=30):
    end = time.time() + seconds
    while time.time() < end:
        try:
            return urllib.request.urlopen(url, timeout=5).status == 200
        except (OSError, http.client.HTTPException):
            time.sleep(0.5)
    return False


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def post(values, script=True):
    headers = {'Referer': SITE + '/', 'Origin': SITE, **({'Accept': 'application/json'} if script else {'Accept': 'text/html'})}
    request = urllib.request.Request(SITE + '/_forms/bfforms', urllib.parse.urlencode(values).encode(), headers)
    try:
        r = urllib.request.build_opener(NoRedirect).open(request, timeout=40)
    except urllib.error.HTTPError as e:
        r = e
    return r.status, r.headers.get('Location', ''), r.read().decode('utf8', 'replace')


# Next to the plugin's own modules, so YOOtheme loads it without a second Joomla plugin.
PROBE = '/var/www/html/plugins/system/bfforms/modules/event-probe'


def remove_probe():
    subprocess.run(['docker', 'exec', WEB, 'rm', '-rf', PROBE], check=True)


def heard(email):
    """What the add-on was told about this visitor: one replay flag per event."""
    r = subprocess.run(['docker', 'exec', WEB, 'cat', PROBE + '/events.jsonl'], capture_output=True, text=True, check=False)
    return [e['replay'] for e in map(json.loads, r.stdout.splitlines()) if e['event'] == 'submitted' and email in e['values'].values()]


def stored(email):
    return int(db(f"select count(*) from jl_convertforms_conversions where params like '%{email}%'"))


tmp = tempfile.mkdtemp(prefix='bfforms-static.')
out = os.path.join(tmp, 'out')
worker = None
remove_probe()
try:
    subprocess.run(['docker', 'exec', '-u', 'www-data', WEB, 'mkdir', PROBE], check=True)
    subprocess.run(['docker', 'cp', '-q', os.path.join(os.path.dirname(os.path.abspath(__file__)), 'event-probe/bootstrap.php'),
                    f'{WEB}:{PROBE}/bootstrap.php'], check=True)

    # --- export -------------------------------------------------------------------------------
    subprocess.run(['go', 'build', '-o', tmp + '/exporter', './cmd/exporter'], cwd=EXPORTER + '/engine', check=True)
    token, forward = secret('token'), secret('forward-secret')
    r = subprocess.run([tmp + '/exporter', 'export', '--origin', ORIGIN, '--public-url', SITE, '--out', out,
                        '--api-base', '/api/index.php/v1/static-export', '--worker-dir', EXPORTER + '/worker', '--pagefind-bin', 'none'],
                       env={**os.environ, 'EXPORTER_TOKEN': token}, capture_output=True, text=True, check=False)
    check('the export passes its gates', r.returncode == 0, r.stdout[:600] + r.stderr[-300:])
    page = open(out + '/site/index.html', encoding='utf8').read()
    m = re.search(r'<form[^>]*data-bfforms-canvas.*?</form>', page, re.S)
    check('the form posts to the Worker', bool(m) and 'action="/_forms/bfforms"' in m.group(0), page[-300:])
    form = m.group(0)
    key = re.search(r'data-bfforms-key="([^"]+)"', form).group(1)
    hidden = [(n, v) for tag in re.findall(r'<input type="hidden"[^>]*>', form) for n, v in re.findall(r'name="([^"]*)" value="([^"]*)"', tag)]
    files = [os.path.join(d, f) for d, _, names in os.walk(out) for f in names]
    check('the export holds no secret', not any(s.encode() in open(f, 'rb').read() for f in files for s in (token, forward)))

    # --- the Worker, locally ------------------------------------------------------------------
    # Everything in this environment becomes a variable of the Worker, so it holds only what is needed.
    env = {k: os.environ[k] for k in ('PATH', 'HOME') if k in os.environ}
    env |= {'ORIGIN_URL': ORIGIN, 'FORWARD_SECRET': forward, 'CLOUDFLARE_INCLUDE_PROCESS_ENV': 'true', 'WRANGLER_SEND_METRICS': 'false', 'CI': '1'}
    log = open(tmp + '/worker.log', 'w+', encoding='utf8')
    worker = subprocess.Popen([EXPORTER + '/worker/node_modules/.bin/wrangler', 'dev', '--config', 'wrangler.jsonc', '--ip', '127.0.0.1',
                               '--port', str(PORT), '--inspector-port', '0', '--local', '--persist-to', '.wrangler/state', '--test-scheduled'],
                              cwd=out, env=env, stdout=log, stderr=log, start_new_session=True)
    check('the static site is served', up(SITE + '/', 40), open(tmp + '/worker.log', encoding='utf8').read()[-600:])

    def fields(email, *extra):
        return [*hidden, ('_bf_hp', ''), ('f[email_1]', email), ('f[dropdown_2]', 'pro'), ('f[checkbox_3][]', 'Gift wrap'), ('f[note]', 'Static'), *extra]

    consent = ('f[checkbox_4]', '1')

    # --- Joomla answers: forward --------------------------------------------------------------
    time.sleep(4)  # the plugin refuses a form sent within seconds of being rendered
    live = f'live{RUN}@example.com'
    status, _, body = post(fields(live))
    check("Convert Forms' refusal reaches the visitor, on its field", status == 422 and 'checkbox_4' in body and not stored(live), (status, body))
    status, _, body = post(fields(live, consent))
    check('a submission reaches Convert Forms, once', status == 200 and stored(live) == 1, (status, body, stored(live)))
    check('an add-on is told once, and not about the refusal', heard(live) == [False], heard(live))
    plain = f'plain{RUN}@example.com'
    status, location, body = post(fields(plain, consent), script=False)
    check('it works without JavaScript', status == 303 and stored(plain) == 1, (status, location, body, stored(plain)))

    # --- Joomla is stopped: queue -------------------------------------------------------------
    subprocess.run(['docker', 'stop', '-t', '3', WEB], capture_output=True, check=True)
    late = f'late{RUN}@example.com'
    try:
        status, _, body = post(fields(late))
        check('the Worker itself refuses a missing consent', status == 422 and 'checkbox_4' in body, (status, body))
        status, _, body = post(fields(late, consent))
        check('a submission is accepted while Joomla is down', status == 200, (status, body))
    finally:
        subprocess.run(['docker', 'start', WEB], capture_output=True, check=True)
    check('Joomla is back', up(ORIGIN + '/', 40))
    check('nothing was stored meanwhile', stored(late) == 0)

    # --- replay -------------------------------------------------------------------------------
    cron = SITE + '/__scheduled?cron=*/5+*+*+*+*'
    urllib.request.urlopen(cron, timeout=30).read()
    check('the cron delivers it to Convert Forms', stored(late) == 1, stored(late))
    urllib.request.urlopen(cron, timeout=30).read()
    check('and only once', stored(late) == 1, stored(late))
    check('an add-on is told once, and that it is a replay', heard(late) == [True], heard(late))
    row = json.loads(db(f"select params from jl_convertforms_conversions where params like '%{late}%'") or '{}')
    check('with every value', (row.get('dropdown_2'), row.get('note')) == ('pro', 'Static') and row.get('checkbox_4'), row)
    text = open(tmp + '/worker.log', encoding='utf8').read()
    check('the Worker log holds no secret and no address', not any(s in text for s in (forward, token, late, live)))
    if KEEP:
        print(f'serving {SITE}; press Ctrl+C to stop', flush=True)
        worker.wait()
except KeyboardInterrupt:
    pass
finally:
    if worker:
        os.killpg(worker.pid, signal.SIGTERM)
        worker.wait(15)
    shutil.rmtree(tmp)
    remove_probe()

print('failed:', failed)
sys.exit(1 if failed else 0)
