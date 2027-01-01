#!/usr/bin/env bash
# Load test. Run run.sh first: it installs the plugin and makes the pages. Two parts:
#   1. The page with the form, compared with the same site while this plugin is off. All limits of the load test
#      script count.
#   2. One submission after every three page views, each accepted and handed to the form plugin. With the plugin
#      off nobody answers a submission, so there is nothing to compare its time and memory with: those two lines of
#      the script are shown, not counted. Instead not one request may fail, in the burst neither, and 1200 more
#      requests may not make the web server grow by more than 16 MB (its processes fill up once, a leak goes on).
#
# Usage: [FORM=fluentform] STRESS=<path of the load test script> tests/e2e/stress.sh <wordpress|joomla|joomla54> [more options for it]
# The form is Contact Form 7's on WordPress and Convert Forms' on Joomla. FORM=fluentform takes the one of Fluent Forms,
# which stores every submission in the database and has a limit of its own for each address.
# The script gets --container, --off, --on and --targets or --url; it runs vegeta and compares errors, times, memory.
set -euo pipefail
self="$(readlink -f "${BASH_SOURCE[0]}")"
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "$self")/lib.sh"
form="${FORM:-}"
ours="response LIKE '%load@bf-e2e.test%'" # Fluent Forms' entries of this test
# shellcheck disable=SC2016 # awk reads the $ signs
memory() { compose exec -T "$1" awk '$1 == "anon" { print int($2 / 1048576) }' /sys/fs/cgroup/memory.stat; } # <site>, in MB
received() { # <site>: submissions of this test the form plugin has handled
    if [[ "$form" == fluentform ]]; then
        sql "$1" "SELECT COUNT(*) FROM wp_fluentform_submissions WHERE $ours"
    elif [[ "$1" == wordpress* ]]; then
        compose exec -T "$1" sh -c "grep -c 'load@bf-e2e.test' /tmp/wp-mail.jsonl || true"
    else
        sql "$1" "SELECT COUNT(*) FROM jl_convertforms_conversions WHERE params LIKE '%load@bf-e2e.test%'"
    fi
}

if [[ "${1:-}" == switch ]]; then # <site> <0|1>: also forgets the rate limits of the last attack
    site="$2"
    forget "$site"
    if [[ "$site" == wordpress* ]]; then
        wp plugin "$([[ $3 == 1 ]] && echo activate || echo deactivate)" "$slug" >/dev/null
    else
        sql "$site" "UPDATE jl_extensions SET enabled = $3 WHERE element = 'bfforms' AND folder = 'system'"
        compose exec -T "$site" rm -rf {,administrator/}cache/{com_plugins,_system}
    fi
    sleep 3
    exit
fi

site="${1:?wordpress, joomla or joomla54}"
shift
running() { # the version the site runs, nothing when the plugin is not installed
    if [[ "$site" == wordpress* ]]; then
        wp plugin get "$slug" --field=version || true
    else
        sql "$site" "SELECT JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '\$.version')) FROM jl_extensions WHERE element = 'bfforms' AND folder = 'system'"
    fi
}
# A new lab has no plugin yet, and the upgrade test ends on a made-up version: say so, instead of stopping without a
# word or measuring something else.
version="$(running)"
[[ -n "$version" ]] || { echo "stress: the plugin is not installed on $site, run tests/e2e/run.sh $site first" >&2; exit 2; }
[[ "$version" != 9.9.9 ]] || { echo "stress: $site runs $version, the made-up version the upgrade test leaves, run tests/e2e/run.sh $site first" >&2; exit 2; }
[[ -x "${STRESS:-}" ]] || { echo "stress: set STRESS to the load test script" >&2; exit 2; }
# The lab believes the visitor addresses of the load test, as a site behind a proxy does.
trust="<?php define('BFFORMS_TRUSTED_PROXIES', '10.0.0.0/8,172.16.0.0/12,192.168.0.0/16');"
config=defines.php # Joomla reads this file when it is there
[[ "$site" != wordpress* ]] || config=wp-content/mu-plugins/bfforms-stress.php
work="$(mktemp -d)"
# shellcheck disable=SC2329 # called by the trap
restore() {
    compose exec -T "$site" rm -f "$config"
    "$self" switch "$site" 1
    if [[ "$site" != wordpress* ]]; then sql "$site" "DELETE FROM jl_convertforms_conversions WHERE params LIKE '%load@bf-e2e.test%'"; fi
    if [[ "$form" == fluentform ]]; then
        sql "$site" "DELETE FROM wp_fluentform_entry_details WHERE submission_id IN (SELECT id FROM wp_fluentform_submissions WHERE $ours); DELETE FROM wp_fluentform_submissions WHERE $ours"
    fi
    rm -rf "${work:?}"
}
trap restore EXIT
compose exec -T "$site" sh -c "mkdir -p \"\$(dirname $config)\" && cat >$config" <<<"$trust"
"$self" switch "$site" 1
page="$(pages_of "$site" | jq -r --arg form "${form:-bridge}" '.[$form] // .convertforms')"
[[ "$site" != wordpress* ]] || page="$(curl -s -o /dev/null -L -w '%{url_effective}' "$page")" # a redirect counts as failed
attack() { # <name> <options for the script...>
    "$STRESS" --container "bfforms-lab-$site-1" --off "'$self' switch $site 0" --on "'$self' switch $site 1" "${@:2}" 2>&1 | tee "$work/$1.log" || true
    check "$1: the test got to its end" grep -qE '^(PASS|FAIL) failed requests in the burst' "$work/$1.log"
}
echo "== the page with the form: $page"
attack page --url "$page" "$@"
if grep -q '^FAIL' "$work/page.log"; then failed=1; fi
echo "== one submission per three page views"
python3 -I "$here/load_targets.py" "$page" 2000 3 "$work" >"$work/targets"
before="$(received "$site")"
attack submissions --targets "$work/targets" "$@"
check "submissions: the script's other limits" [ -z "$(grep '^FAIL' "$work/submissions.log" | grep -vE 'median p95|extra memory growth|in the burst' || true)" ]
check "submissions: no failed request in the burst" grep -qE 'in the burst \([0-9]+/s\): 0 ' "$work/submissions.log"
memory=()
for _ in 1 2 3 4; do
    forget "$site"
    code="$(vegeta attack -targets "$work/targets" -rate 20 -duration 20s -timeout 15s | vegeta report -type json | jq -c .status_codes)"
    check "submissions: every request of the long run is answered with 200, got $code" [ "$code" == '{"200":400}' ]
    memory+=("$(memory "$site")")
done
echo "memory after each 400 requests: ${memory[*]} MB"
check "submissions: memory stays level" [ $((memory[3] - memory[0])) -le 16 ]
handled=$(($(received "$site") - before))
echo "submissions the form plugin handled: $handled"
check "submissions reached the form plugin" [ "$handled" -gt 0 ]
finish "$site load"
