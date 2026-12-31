#!/usr/bin/env bash
# The whole suite on the lab's sites, from freshly built zips: requests (forms of every plugin, add-on events),
# what a visitor could lose, what an attacker would send, a real browser, then the plugin's own faults.
# What needs no browser runs in Chrome's run only: page.e2e.js is all Firefox and WebKit add.
# PHP must report nothing about the plugin meanwhile; on the two sites with the newest PHP that includes deprecations
# and notices.
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/run.sh [all|"<site> <site>..."]   (several sites: at the same time)
#   Sites: wordpress joomla joomla54 wordpress-php86 joomla-php85 (all: these five)
# PLAYWRIGHT_CLI must drive that browser; for Firefox and WebKit "gate.sh record" sets it.
# VERSION=0.8.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="wordpress joomla joomla54 wordpress-php86 joomla-php85"
version="${VERSION:-0.0.0-dev}"
browser="${BROWSER:-chrome}"
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
if [[ "$browser" != chrome && -z "${PLAYWRIGHT_CLI:-}" ]]; then
    echo "run: BROWSER=$browser needs PLAYWRIGHT_CLI, or this would test Chrome again" >&2
    exit 2
fi
[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all "$version" >/dev/null
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    VERSION="$version" side_by_side "$here/run.sh" $sites
    exit
fi
site="$sites"
session="bfforms-$$"
work="$(mktemp -d)"
mkdir "$work/.playwright" # own playwright-cli workspace: other projects' browsers are not touched
# shellcheck disable=SC2329 # called by the trap
cleanup() { (cd "$work" && "$cli" -s="$session" close >/dev/null 2>&1) || true; rm -rf "${work:?}"; }
trap cleanup EXIT

script() { # <file> [args]: one of the Python suites; prints its failures only
    local out ok
    if out="$(E2E_SITE="$site" python3 -I "$here/$1" "${@:2}" 2>&1)"; then ok=1; else ok=0 failed=1; fi
    grep -vE '^(ok|PASS) ' <<<"$out" | grep -E 'FAIL|Error|Traceback' || true
    [[ $ok == 1 ]] || tail -5 <<<"$out"
    echo "$1 ${*:2}: $(grep -cE '^(ok|PASS) ' <<<"$out") passed"
    passed=$((passed + $(grep -cE '^(ok|PASS) ' <<<"$out" || true)))
}

(cd "$work" && "$cli" -s="$session" open about:blank >/dev/null)
runs "$site"
since="$(log_mark "$site")"
install_zip "$site" "$root/dist/$slug-$(kind "$site")-$version.zip"
sleep 3 # OPcache looks at files again every 2 s
forget "$site"
if [[ "$site" == wordpress* ]]; then
    if [[ "$browser" == chrome ]]; then script e2e_wp.py; script losses.py; fi
    pages="$(pages_of "$site")"
    forget "$site"
    if [[ "$browser" == chrome ]]; then script e2e_http.py "$(jq -r .bridge <<<"$pages")"; fi
else
    # Every browser needs the form it leaves on every page; its checks count in Chrome's run.
    if [[ "$browser" == chrome ]]; then script e2e_joomla.py; else E2E_SITE="$site" python3 -I "$here/e2e_joomla.py" >/dev/null || true; fi
    pages="$(pages_of "$site")"
fi
forget "$site"
code="$(cat "$here/page.e2e.js")"
code="${code//SITE/$site}"
code="${code//WANTED/$browser}"
code="${code/= PAGES;/= $pages;}"
(cd "$work" && "$cli" -s="$session" run-code "$code") >"$work/out.txt" 2>&1 || true
if json="$(grep -m1 -E '^"\[' "$work/out.txt" | jq -r fromjson)" && [[ -n "$json" ]]; then
    jq -r '.[] | select(.pass | not) | "FAIL \(.name) \(.detail)"' <<<"$json"
    echo "$browser $site: $(jq '[.[] | select(.pass)] | length' <<<"$json") of $(jq length <<<"$json")"
    [[ "$(jq 'all(.pass)' <<<"$json")" == true ]] || failed=1
    passed=$((passed + $(jq '[.[] | select(.pass)] | length' <<<"$json")))
else
    echo "FAIL $site: no result from the browser"
    head -c 1500 "$work/out.txt"
    failed=1
fi
forget "$site"
if [[ "$browser" == chrome ]]; then
    "$here/language.sh" "$site" || failed=1
    script abuse.py "$site"
fi
silent "$site" "in the suites" "$since"
# A "failed" event is the plugin's own word for a fault it caught: none is expected before the fault test.
errors="$(log_since "$site" "$since" | grep '"event":"failed"' | grep -i bfforms || true)"
check "$site the plugin caught no fault of its own ${errors:0:600}" [ -z "$errors" ]
forget "$site"
if [[ "$browser" == chrome ]]; then "$here/faults.sh" "$site" || failed=1; fi
finish "$site"
