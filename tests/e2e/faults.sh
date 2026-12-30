#!/usr/bin/env bash
# What a visitor gets when the plugin breaks: the page without the form, or an answer that says nothing was
# sent; never an error page, and one log line for the owner. Each fault is undone again, also when the script
# stops halfway.
#
# Usage: tests/e2e/faults.sh <wordpress|joomla>   (run.sh installs the plugin; on Joomla
#        e2e_joomla.py must have left its form)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="$1"
url="$(pages_of "$site" | jq -r '.cf7 // .convertforms')"
plugin="plugins/system/bfforms"
[[ "$site" != wordpress ]] || plugin="wp-content/plugins/$slug"
switch=wp-content/mu-plugins/bfforms-fault.php
off=() # files moved away
repair() {
    local file
    for file in "${off[@]}"; do compose exec -T "$site" mv "$plugin/$file.off" "$plugin/$file"; done
    off=()
    if [[ "$site" == wordpress ]]; then compose exec -T wordpress rm -f "$switch"; else sql "$site" "RENAME TABLE IF EXISTS jl_bfforms_limits_off TO jl_bfforms_limits" 2>/dev/null || true; fi
}
trap 'repair || true; look_at_files "$site" usual' EXIT
remove() { # <file of the plugin>, as an update that stopped halfway leaves it
    compose exec -T "$site" mv "$plugin/$1" "$plugin/$1.off"
    off+=("$1")
}
page() { curl -s -w '\nstatus=%{http_code}' "$url"; }
# shellcheck disable=SC2329 # called through check
served() { has "$1" status=200 && has "$1" '</html>' && lacks "$1" 'data-bfforms="v1"' && lacks "$1" 'Fatal error' && lacks "$1" 'Class "Bfforms'; }

look_at_files "$site" always
form="$(page)"
check "$site healthy: the form is on the page" has "$form" 'data-bfforms="v1"'
action="$(grep -o 'action="[^"]*bfforms[^"]*"' <<<"$form" | head -1 | cut -d'"' -f2)"
[[ "$action" == http* ]] || action="${base[$site]}$action"
fields=()
while IFS= read -r input; do
    fields+=(--form-string "$(sed -E 's/.* name="([^"]*)" value="([^"]*)".*/\1=\2/' <<<"$input")")
done < <(grep -oE '<input type="hidden" name="_bf_[^>]*>' <<<"$form")
send() { curl -s -w '\nstatus=%{http_code} %{redirect_url}' "${fields[@]}" "$@" "$action"; } # an empty form
json=(-H 'Accept: application/json')
sleep 4 # a form sent within three seconds of being rendered is refused
forget "$site"
check "$site healthy: an empty form is refused by the form plugin" has "$(send "${json[@]}")" status=422

since="$(log_mark "$site")"
remove modules/bfforms/src/Submit/FormRenderer.php
check "$site the form cannot be prepared: the page is served without it" served "$(page)"
check "$site and the log names it" has "$(log_since "$site" "$since")" '"event":"failed"'
repair

since="$(log_mark "$site")"
remove modules/bfforms/src/Submit/SubmitHandler.php
answer="$(send "${json[@]}")"
check "$site the submission cannot be handled: a plain 500" has "$answer" status=500
check "$site that says it was not sent" has "$answer" 'could not be sent'
check "$site without the reason" lacks "$answer" SubmitHandler
check "$site and without scripts, back on the page with the error" has "$(send -H "Referer: $url")" bf_status=error
check "$site and the log names it" has "$(log_since "$site" "$since")" bfforms.submit.failed
repair

since="$(log_mark "$site")"
if [[ "$site" == wordpress ]]; then # the form plugin itself, or an add-on of it, breaks
    compose exec -T wordpress sh -c "cat >$switch" <<<'<?php add_filter("wpcf7_validate", fn() => throw new Error("injected fault for visitor@example.com"));'
    answer="$(send "${json[@]}")"
    check "$site the form plugin breaks: the visitor is told it was not sent" has "$answer" '"status":"error"'
    check "$site without the reason" lacks "$answer" 'injected fault'
    logged="$(log_since "$site" "$since")"
    check "$site the log has the place, not the text" lacks "$(grep bfforms <<<"$logged")" visitor@
else # the plugin's table is gone
    sql "$site" "RENAME TABLE jl_bfforms_limits TO jl_bfforms_limits_off"
    check "$site no rate limit table: visitors can still send" has "$(send "${json[@]}")" status=422
    check "$site and the log names it" has "$(log_since "$site" "$since")" bfforms.ratelimit.unavailable
fi
repair

since="$(log_mark "$site")"
remove vendor/autoload.php
check "$site incomplete files: the page is served without the plugin" served "$(page)"
check "$site and the log names them" has "$(log_since "$site" "$since")" 'Missing file'
[[ "$site" != wordpress ]] || check "$site and the owner is told" has "$(wp --user=admin eval 'do_action("admin_notices");')" 'could not start'
repair
check "$site complete again: the form is back" has "$(page)" 'data-bfforms="v1"'
forget "$site"
finish "$site faults"
