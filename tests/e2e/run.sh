#!/usr/bin/env bash
# The whole suite on the lab's sites, from freshly built zips: requests (forms of every plugin, add-on events),
# what a visitor could lose, what an attacker would send, a real browser, then the plugin's own faults.
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/run.sh [wordpress|joomla|joomla54|all]
# PLAYWRIGHT_CLI must drive that browser; for Firefox and WebKit "gate.sh record" sets it.
# VERSION=0.8.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="wordpress joomla joomla54"
version="${VERSION:-0.0.0-dev}"
browser="${BROWSER:-chrome}"
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
if [[ "$browser" != chrome && -z "${PLAYWRIGHT_CLI:-}" ]]; then
    echo "run: BROWSER=$browser needs PLAYWRIGHT_CLI, or this would test Chrome again" >&2
    exit 2
fi
session="bfforms-$$"
work="$(mktemp -d)"
mkdir "$work/.playwright" # own playwright-cli workspace: other projects' browsers are not touched
# shellcheck disable=SC2329 # called by the trap
cleanup() { (cd "$work" && "$cli" -s="$session" close >/dev/null 2>&1) || true; rm -rf "${work:?}"; }
trap cleanup EXIT

script() { # <file> [args]: one of the Python suites; prints its failures only
    local out ok
    if out="$(python3 -I "$here/$1" "${@:2}" 2>&1)"; then ok=1; else ok=0 failed=1; fi
    grep -vE '^(ok|PASS) ' <<<"$out" | grep -E 'FAIL|Error|Traceback' || true
    [[ $ok == 1 ]] || tail -5 <<<"$out"
    echo "$1 ${*:2}: $(grep -cE '^(ok|PASS) ' <<<"$out") passed"
    passed=$((passed + $(grep -cE '^(ok|PASS) ' <<<"$out" || true)))
}

[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all "$version" >/dev/null
(cd "$work" && "$cli" -s="$session" open about:blank >/dev/null)
for site in $sites; do
    since="$(now)"
    install_zip "$site" "$root/dist/$slug-$(kind "$site")-$version.zip"
    sleep 3 # OPcache looks at files again every 2 s
    forget "$site"
    if [[ "$site" == wordpress ]]; then
        script e2e_wp.py
        script losses.py
        pages="$(pages_of wordpress)"
        forget wordpress
        script e2e_http.py "$(jq -r .bridge <<<"$pages")"
    else
        script e2e_joomla.py "$site"
        pages="$(pages_of "$site")" # the form e2e_joomla.py left on every page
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
    "$here/language.sh" "$site" || failed=1
    script abuse.py "$site"
    errors="$(log_since "$site" "$since" | grep -E 'PHP (Fatal|Warning|Parse|Deprecated|Notice)|"event":"failed"' | grep -i bfforms || true)"
    check "$site no PHP errors from the plugin ${errors:0:600}" [ -z "$errors" ]
    forget "$site"
    "$here/faults.sh" "$site" || failed=1
done
finish
