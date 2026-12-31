"""The public endpoints in the hands of a stranger, over HTTP: too many, too large, forged and malformed requests.

Runs on the lab after e2e_wp.py or e2e_joomla.py, which leave a page with a form (see run.sh):
python3 -I tests/e2e/abuse.py <site>   (wordpress, wordpress-php86, joomla, joomla54, joomla-php85)
It empties the rate-limit counters it fills.
"""
import concurrent.futures
import html
import json
import re
import secrets
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

SITE = sys.argv[1]
PORT, DATABASE = {'wordpress': (8820, 'wordpress'), 'wordpress-php86': (8823, 'wordpress86'),
                  'joomla': (8821, 'joomla6'), 'joomla54': (8822, 'joomla54'), 'joomla-php85': (8824, 'joomla85')}[SITE]
WORDPRESS = SITE.startswith('wordpress')
ROOT = f'http://localhost:{PORT}'
WEB = f'bfforms-lab-{SITE}-1'
failed = 0


def check(name, ok, detail=''):
    global failed
    failed += not ok
    print(('ok   ' if ok else 'FAIL ') + f'{SITE}: {name}' + ('' if ok else f'  {str(detail)[:600]}'))


def db(sql):
    cmd = ['docker', 'exec', '-i', 'bfforms-lab-db-1', 'mariadb', '-uroot', '-plab-local', '-N', '--raw', DATABASE]
    return subprocess.run(cmd, input=sql, capture_output=True, text=True, check=True).stdout.strip()


def forget():
    """Empties the rate-limit counters."""
    if WORDPRESS:
        db("DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_%bfforms\\_rl\\_%'")
    else:
        subprocess.run(['docker', 'exec', WEB, 'sh', '-c', 'rm -rf cache/bfforms_rl administrator/cache/bfforms_rl'], check=True)
        if db("SHOW TABLES LIKE 'jl_bfforms_limits'"):
            db('DELETE FROM jl_bfforms_limits')


def request(url, data=None, headers=None):
    body = urllib.parse.urlencode(data).encode() if isinstance(data, (dict, list)) else data
    try:
        r = urllib.request.urlopen(urllib.request.Request(url, body, {'Accept': 'application/json', **(headers or {})}), timeout=60)
    except urllib.error.HTTPError as e:
        r = e
    return r.status, r.read().decode('utf8', 'replace')


def log_mark():
    """Writes a line of its own into the site's log."""
    line = f'e2e-{int(time.time())}-{secrets.token_hex(8)}'
    subprocess.run(['docker', 'exec', WEB, 'sh', '-c', 'echo "$1" >/proc/1/fd/2', 'sh', line], check=True)
    return line


def log(start):
    """What was logged since that line. Docker collects the output with a delay: a second line, written now, shows that nothing is missing."""
    end = log_mark()
    for _ in range(200):
        text = subprocess.run(['docker', 'logs', '--since', start.split('-')[1], WEB], stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, check=True).stdout
        if start in text and end in text:
            return text.split(start, 1)[1].split(end, 1)[0]
        time.sleep(0.05)
    sys.exit('the log does not show the lines written into it')


if WORDPRESS:
    PAGE = f"{ROOT}/?page_id=" + db("SELECT MAX(ID) FROM wp_posts WHERE post_title LIKE 'E2E page cf7%' AND post_status = 'publish'")
else:
    PAGE = ROOT + '/index.php'
page = request(PAGE, headers={'Accept': 'text/html'})[1]
form = re.search(r'<form[^>]*action="([^"]*bfforms[^"]*)".*?</form>', page, re.S)
action = urllib.parse.urljoin(ROOT, html.unescape(form.group(1)))
stamp_url = action.replace('submit', 'stamp')
hidden = {html.unescape(n): html.unescape(v) for n, v in re.findall(r'<input type="hidden" name="([^"]*)" value="([^"]*)"', form.group(0))}
time.sleep(4)
forget()

# --- the rate limit holds against a burst, and only stops the one who filled it ------------------
with concurrent.futures.ThreadPoolExecutor(40) as pool:
    codes = list(pool.map(lambda _: request(action, hidden)[0], range(80)))
let_in = sum(c != 429 for c in codes)
check('at most 10 of 80 simultaneous posts get past the rate limit', let_in <= 10 and codes.count(429) == 80 - let_in, {c: codes.count(c) for c in codes})
forget()
check('and the next window is open again', request(action, hidden)[0] == 422, request(action, hidden))
forget()

# --- a request made to exhaust the server ----------------------------------------------------------
since = log_mark()
status, body = request(action, {**hidden, '_bf_form': '.' * 7_000_000})
check('a form token of 7 MB is refused like any bad one', status == 400 and json.loads(body or '{}').get('status') == 'error', (status, body[:200]))
check('without exhausting the memory', 'Allowed memory size' not in log(since), log(since)[-400:])

# --- forged tokens cannot fill the disk through the log --------------------------------------------
since = log_mark()
with concurrent.futures.ThreadPoolExecutor(8) as pool:
    codes = list(pool.map(lambda _: request(action, {'_bf_form': 'x.y'})[0], range(60)))
lines = log(since).count('bfforms.submit.bad_binding')
check('60 forged posts write at most 10 log lines', set(codes) == {400} and 0 < lines <= 10, (set(codes), lines))
forget()

# --- odd shapes ------------------------------------------------------------------------------------
since = log_mark()
for name, data in {
    'nothing': b'',
    'lists where texts are expected': [('_bf_form[]', 'a'), ('_bf_t[]', 'a'), ('_bf_hp[]', 'a'), ('_bf_key[]', 'a'), ('f', 'a')],
    'a nested field': [*hidden.items(), ('f[a][b][c]', 'x')],
    'bytes that are not UTF-8': urllib.parse.urlencode(hidden).encode() + b'&f%5Ba%5D=%ff%fe',
}.items():
    status, body = request(action, data)
    check(f'{name}: a plain refusal', status in (400, 422) and json.loads(body)['status'] in ('error', 'invalid'), (status, body[:200]))
for query in ('', '?b=x', '?b[]=x', '?b=' + '.' * 6000):
    sep = '&' if '?' in stamp_url and query else ''
    status, body = request(stamp_url + sep + (query.lstrip('?') if sep else query))
    check(f'stamp{query[:8]}: a plain refusal', status == 400 and 'stamp' not in json.loads(body), (status, body[:200]))
problems = [line for line in log(since).splitlines() if re.search(r'PHP (Fatal|Warning|Notice|Deprecated)|"event":"failed"', line)]
check('no PHP errors from any of it', not problems, problems[:3])
forget()

print('failed:', failed)
sys.exit(1 if failed else 0)
