"""HTTP-level e2e for the bfforms submit route against a local WordPress.

Needs: a page with a Bridged Form bound to a CF7 form shaped like tests/Support/Cf7Fakes.php's
contactForm(), and a mu-plugin writing wp_mail() to /tmp/wp-mail.jsonl in the container
(see tests/e2e/README.md). Clear the rate-limit transients before each run.

    BF_PAGE=http://localhost:8080/?page_id=557 BF_CONTAINER=yootheme-lab-wordpress-1 python3 -I tests/e2e/e2e_http.py
"""
import json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request

PAGE = os.environ.get("BF_PAGE", "http://localhost:8080/?page_id=557")
C = os.environ.get("BF_CONTAINER", "yootheme-lab-wordpress-1")

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
opener = urllib.request.build_opener(NoRedirect)

def mails():
    out = subprocess.run(["docker", "exec", C, "cat", "/tmp/wp-mail.jsonl"], capture_output=True, text=True).stdout
    return [json.loads(l) for l in out.splitlines() if l.strip()]

def page():
    html = urllib.request.urlopen(PAGE).read().decode()
    form = re.search(r'<form id="bf-[^"]+"[^>]*action="([^"]+)"', html).group(1).replace("&amp;", "&")
    tok = dict(re.findall(r'name="(_bf_[a-z]+)" value="([^"]*)"', html))
    return form, tok

def post(action, data, json_accept=True, referer=PAGE):
    body = urllib.parse.urlencode(data, doseq=True).encode()
    req = urllib.request.Request(action, data=body, method="POST")
    if json_accept: req.add_header("Accept", "application/json")
    req.add_header("Referer", referer)
    try:
        r = opener.open(req); return r.status, r.headers, r.read().decode()
    except urllib.error.HTTPError as e:
        return e.code, e.headers, e.read().decode()

VALID = {"f[your-name]": "Ada Lovelace", "f[your-email]": "ada@example.com", "f[topic]": "Support",
         "f[interests][]": ["Design", "Code"], "f[plan]": "Pro", "f[your-message]": "Hello from the bridge e2e.",
         "f[consent]": "1", "f[source]": "landing"}

results = []
def check(name, cond, detail=""):
    results.append(cond); print(("PASS " if cond else "FAIL ") + name + (f"  [{detail}]" if detail and not cond else ""))

action, tok = page()
base = {k: v for k, v in tok.items()}

s, _, b = post(action, {**base, **VALID})
check("too fast -> error, no plugin call", s == 400 and json.loads(b)["status"] == "error", f"{s} {b}")

time.sleep(4)
before = len(mails())

s, _, b = post(action, {**base, "f[your-name]": "", "f[your-email]": "not-an-email"})
j = json.loads(b)
check("invalid -> 422 with CF7 messages per field", s == 422 and j["status"] == "invalid"
      and {"your-name", "your-email", "topic", "your-message"} <= set(j["errors"]), f"{s} {b}")
print("     e.g. your-email:", j["errors"].get("your-email"))

s, _, b = post(action, {**base, **VALID, "_bf_hp": "http://spam.example"})
check("honeypot -> fake sent, no mail", s == 200 and json.loads(b)["status"] == "sent" and len(mails()) == before, f"{s} {b}")

s, _, b = post(action, {**base, **VALID, "_bf_form": base["_bf_form"][:-2] + "AA"})
check("forged binding -> 400", s == 400 and json.loads(b)["status"] == "error", f"{s} {b}")

s, _, b = post(action, {**base, **VALID})
j = json.loads(b); m = mails()
check("valid -> sent with CF7 confirmation", s == 200 and j["status"] == "sent", f"{s} {b}")
print("     message:", j["message"])
check("CF7 sent the mail with the posted values", len(m) == before + 1 and "Ada Lovelace" in m[-1]["message"]
      and "Hello from the bridge e2e." in m[-1]["message"], json.dumps(m[-1:])[:300])

s, h, _ = post(action, {**base, **VALID}, json_accept=False)
loc = h.get("Location", "")
check("no-JS -> 303 back to the page with status", s == 303 and "bf_status=sent" in loc and loc.startswith(urllib.parse.urljoin(PAGE, "/")) and "#bf-" in loc, f"{s} {loc}")

s, h, _ = post(action, {**base, **VALID}, json_accept=False, referer="https://evil.example/phish")
loc = h.get("Location", "")
check("no-JS with foreign Referer -> no open redirect", s == 303 and loc.startswith("/?"), f"{s} {loc}")

codes = [post(action, {**base, "f[your-name]": ""})[0] for _ in range(12)]
check("rate limit -> 429 after the window fills", 429 in codes, str(codes))

print(f"\n{sum(results)}/{len(results)} passed")
sys.exit(0 if all(results) else 1)
