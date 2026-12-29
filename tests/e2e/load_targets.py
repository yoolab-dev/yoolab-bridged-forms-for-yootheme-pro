"""Requests for stress.sh: page views and valid submissions of the form on that page, as a load test target file.

python3 -I tests/e2e/load_targets.py <page address> <submissions> <page views before each> <folder for the bodies>
Every submission comes from its own address (X-Forwarded-For, which stress.sh makes the lab believe), because one
address may send ten in ten minutes.
"""
import html
import re
import sys
import time
import urllib.parse
import urllib.request

page, submissions, views, folder = sys.argv[1], int(sys.argv[2]), int(sys.argv[3]), sys.argv[4]
if urllib.parse.urlsplit(page).hostname != 'localhost':
    sys.exit('load_targets: only the lab on localhost')
form = re.search(r'<form[^>]*action="([^"]*bfforms[^"]*)".*?</form>', urllib.request.urlopen(page, timeout=30).read().decode(), re.S)
if not form:
    sys.exit('load_targets: no form on the page')
action = urllib.parse.urljoin(page, html.unescape(form.group(1)))


def attribute(tag, name):
    found = re.search(rf'\b{name}="([^"]*)"', tag)
    return html.unescape(found.group(1)) if found else ''


fields, chosen = [], set()
for element in re.findall(r'<input[^>]*>|<textarea[^>]*>|<select.*?</select>', form.group(0), re.S):
    tag = element[:element.index('>') + 1]
    name, kind = attribute(tag, 'name'), attribute(tag, 'type')
    if not name or kind == 'file':
        continue
    if element.startswith('<select'):
        value = next(v for v in (html.unescape(v) for v in re.findall(r'<option[^>]*value="([^"]*)"', element)) if v)
    elif kind in ('checkbox', 'radio'):
        if name in chosen:
            continue
        chosen.add(name)
        value = attribute(tag, 'value') or '1'
    elif name.startswith('f[') and kind != 'hidden':
        value = {'email': 'load@bf-e2e.test', 'url': 'https://example.com', 'tel': '+1 555 0100', 'number': '3', 'date': '2027-01-15'}.get(kind, 'Sent by the load test')
    else:
        value = attribute(tag, 'value')
    fields.append((name, value))
with open(f'{folder}/body', 'wb') as out:
    out.write(urllib.parse.urlencode(fields).encode())
time.sleep(4)  # a form sent within three seconds of being rendered is refused
for i in range(submissions):
    visitor = f'X-Forwarded-For: 198.18.{i // 256}.{i % 256}'
    print(f'GET {page}\n{visitor}\n\n' * views, end='')
    print(f'POST {action}\n{visitor}\nAccept: application/json\nReferer: {page}\nContent-Type: application/x-www-form-urlencoded\n@{folder}/body\n')
