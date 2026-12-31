#!/usr/bin/env bash
# Upgrade test on the lab's sites, the way a site owner does it:
#   1. the published release FROM is installed; forms are designed, placed and sent with it; the zip in dist/ is refused
#      while the CMS says it is one patch older than the minimum of its line, and the installer says what is needed;
#   2. the zip in dist/ is installed over it: still active, designs, form links and the pages kept, forms still
#      sent by the same form of the form plugin;
#   3. a made-up later version is offered by the update file and installed by the CMS's own updater, and a
#      package that does not match its checksum is refused.
# GitHub is played by files on the site itself: WordPress through a must-use plugin that answers for
# github.com, Joomla through the update address in its database. Not covered: GitHub's own redirects.
#
# Usage: bin/build.sh all <version> && VERSION=<version> tests/e2e/upgrade.sh [wordpress|joomla|joomla54|all]   (all: at the same time)
#   FROM=0.10.0 (default), FROM54=0.9.0 on Joomla 5.4, which 0.10.0 refuses · needs gh to download those releases
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="wordpress joomla joomla54"
version="${VERSION:-0.0.0-dev}"
declare -A released=([wordpress]="${FROM:-0.10.0}" [joomla]="${FROM:-0.10.0}" [joomla54]="${FROM54:-0.9.0}")
declare -A below=([wordpress]=7.1.9 [joomla]=6.2.1 [joomla54]=5.4.11) # one patch below the minimum of the site's own line
declare -A refusal=( # what the installer answers there: what the site runs and what is needed
    [wordpress]='Your WordPress version is 7.1.9, however the uploaded plugin requires 7.2'
    [joomla]='needs Joomla 6.2.2 or newer (this site runs 6.2.1)'
    [joomla54]='needs Joomla 5.4.12 or newer (this site runs 5.4.11)'
)
later=9.9.9
repo=yoolab-dev/$slug
feed=bfforms-joomla-update.xml
fake=wp-content/mu-plugins/bfforms-github.php
work="${WORK:-}" # set by the run that fetched and built for every site
if [[ -z "$work" ]]; then
    work="$(mktemp -d)"
    trap 'rm -rf "${work:?}"' EXIT
    [[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all "$version" >/dev/null
    for release in $(printf '%s\n' "${released[@]}" | sort -u); do
        gh release download "v$release" --repo "$repo" --dir "$work/$release" >/dev/null
        (cd "$work/$release" && sha256sum --quiet -c SHA256SUMS)
    done
    DIST="$work/later" "$root/bin/build.sh" all "$later" >/dev/null
    if [[ "$sites" == *" "* ]]; then
        # shellcheck disable=SC2086 # one word per site
        VERSION="$version" WORK="$work" side_by_side "$here/upgrade.sh" $sites
        exit
    fi
fi
site="$sites"
kind="$(kind "$site")"
from="${released[$site]}"
# shellcheck disable=SC2329 # called by the trap
cleanup() {
    older "$site" 0 || true
    compose exec -T "$site" sh -c "rm -rf release-test $fake" || true
    [[ -n "${WORK:-}" ]] || rm -rf "${work:?}"
}
trap cleanup EXIT

installed() { # <site>: version as the CMS sees it, and whether it is on
    if [[ "$1" == wordpress ]]; then
        echo "$(wp plugin get "$slug" --field=version) $(wp plugin get "$slug" --field=status)"
    else
        sql "$1" "SELECT CONCAT(JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '\$.version')), IF(enabled = 1, ' active', ' inactive')) FROM jl_extensions WHERE element = 'bfforms' AND folder = 'system'"
    fi
}
stored() { # <site>: a fingerprint of everything the plugin or its owner stored: designs, links, forms, pages
    if [[ "$1" == wordpress ]]; then
        sql wordpress "SELECT ID, post_type, post_status, MD5(post_content) FROM wp_posts WHERE post_type IN ('page', 'wpcf7_contact_form', 'wpforms') OR post_type LIKE '%bfforms%' ORDER BY ID;
            SELECT post_id, meta_key, MD5(meta_value) FROM wp_postmeta WHERE meta_key LIKE '%bfforms%' ORDER BY meta_id;
            SELECT form_id, MD5(display_meta) FROM wp_gf_form_meta ORDER BY form_id"
    else
        sql "$1" "SELECT id, published, MD5(content) FROM jl_modules WHERE content LIKE '%bfforms%' ORDER BY id;
            SELECT * FROM jl_bfforms_definitions ORDER BY 1; SELECT * FROM jl_bfforms_owners ORDER BY 1, 2; SELECT id, MD5(params) FROM jl_convertforms ORDER BY id"
    fi
}
older() { # <site> <1|0>: the CMS says it runs a version below the plugin's minimum, or its own again
    local file=wp-includes/version.php edit="s/^\\\$wp_version = .*/\\\$wp_version = '${below[$1]}';/"
    [[ "$1" == wordpress ]] || { file=libraries/src/Version.php edit="s/PATCH_VERSION = .*;/PATCH_VERSION = ${below[$1]##*.};/"; }
    if [[ "$2" == 1 ]]; then
        compose exec -T "$1" sh -c "cp -p $file /tmp/bfforms-version && sed -i \"$edit\" $file"
    else
        compose exec -T "$1" sh -c "[ ! -f /tmp/bfforms-version ] || { cp -p /tmp/bfforms-version $file && rm /tmp/bfforms-version; }"
    fi
}
entries() { # <site>: submissions the form plugins keep or mailed
    if [[ "$1" == wordpress ]]; then
        echo "$(sql wordpress "SELECT COUNT(*) FROM wp_gf_entry") $(compose exec -T wordpress sh -c 'wc -l </tmp/wp-mail.jsonl')"
    else
        sql "$1" "SELECT COUNT(*) FROM jl_convertforms_conversions"
    fi
}
submit() { # <address>: sends the form on that page as a visitor; prints the status
    local form action names data=() name
    form="$(curl -s "$1" | tr '\n' ' ' | grep -oE '<form id="bf-.*</form>' || true)"
    [[ -n "$form" ]] || { echo "no form"; return; }
    action="$(grep -oE 'action="[^"]*"' <<<"$form" | head -1 | cut -d'"' -f2)"
    [[ "$action" == http* ]] || action="$(cut -d/ -f1-3 <<<"$1")$action"
    while IFS= read -r name; do
        data+=(--form-string "$(sed -E 's/.* name="([^"]*)" value="([^"]*)".*/\1=\2/' <<<"$name")")
    done < <(grep -oE '<input type="hidden" name="_bf_[^>]*>' <<<"$form")
    names="$(grep -oE '<(input|textarea|select)[^>]* name="f\[[^>]*>' <<<"$form")"
    while IFS= read -r name; do
        local key="${name#* name=\"}"
        key="${key%%\"*}"
        case "$name" in
            *'type="email"'*) data+=(--form-string "$key=visitor@bf-e2e.test") ;;
            *'type="checkbox"'*) data+=(--form-string "$key=$(grep -oE 'value="[^"]*"' <<<"$name" | cut -d'"' -f2)") ;;
            '<select'*) data+=(--form-string "$key=Basic") ;;
            *) data+=(--form-string "$key=Upgrade test") ;;
        esac
    done <<<"$names"
    sleep 4
    curl -s -H 'Accept: application/json' "${data[@]}" "$action" | jq -r '.status' 2>/dev/null || echo "no answer"
}
send_all() { # <site>: every page's form; prints the statuses
    local address out=()
    forget "$1" 2>/dev/null || true # before 0.7.2 Joomla has no table for it
    for address in $(jq -r 'del(.embed, .bridge)[]' <<<"$pages"); do out+=("$(submit "$address")"); done
    echo "${out[*]}"
}
publish() { # <site>: puts the later release where the site will look for it
    compose exec -T "$1" rm -rf release-test
    compose cp "$work/later" "$1:/var/www/html/release-test" >/dev/null 2>&1
    compose exec -T "$1" chown -R www-data: release-test
}
joomla_update() { # <site>: Extensions → Update, as an administrator; prints the page's messages
    local admin="${base[$1]}/administrator/index.php" jar="$work/$1.cookies" id
    token() { grep -oE 'name="[0-9a-f]{32}"' | head -1 | cut -d'"' -f2; }
    [[ -s "$jar" ]] || curl -s -L -o /dev/null -b "$jar" -c "$jar" --data-urlencode username=admin --data-urlencode passwd=yootheme-local-123 \
        -d option=com_login -d task=login -d "$(curl -s -c "$jar" "$admin" | token)=1" "$admin"
    compose exec -T -u www-data "$1" php cli/joomla.php update:extensions:check -n >/dev/null
    id="$(sql "$1" "SELECT update_id FROM jl_updates WHERE element = 'bfforms' AND version = '$later'")"
    [[ -n "$id" ]] || { echo "no update offered"; return; }
    curl -s -L -b "$jar" -c "$jar" -d option=com_installer -d task=update.update -d "cid[]=$id" \
        -d "$(curl -s -b "$jar" -c "$jar" "$admin?option=com_installer&view=update" | token)=1" "$admin?option=com_installer&view=update"
}

runs "$site"
# A clean start: uninstalled, so nothing of an earlier run counts as kept.
if [[ "$site" == wordpress ]]; then
    ! wp plugin is-installed "$slug" || wp plugin uninstall "$slug" --deactivate >/dev/null
else
    id="$(sql "$site" "SELECT extension_id FROM jl_extensions WHERE element = 'bfforms' AND folder = 'system'")"
    [[ -z "$id" ]] || compose exec -T -u www-data "$site" php cli/joomla.php extension:remove "$id" -n >/dev/null
    check "$site uninstall removes the rate-limit table" [ -z "$(sql "$site" "SHOW TABLES LIKE 'jl_bfforms_limits'")" ]
    sql "$site" "DELETE FROM jl_update_sites WHERE location LIKE '%$feed'"
fi

install_zip "$site" "$work/$from/$slug-$kind-$from.zip"
sleep 3 # OPcache
[[ "$site" == wordpress ]] || E2E_SITE="$site" python3 -I "$here/e2e_joomla.py" >/dev/null || true # leaves a design and a page
pages="$(pages_of "$site")"
sent="sent"
[[ "$site" != wordpress ]] || sent="sent sent sent"
check "$site $from installed" [ "$(installed "$site")" = "$from active" ]
got="$(send_all "$site")"
check "$site $from sends ($got)" [ "$got" = "$sent" ]
before="$(stored "$site")"
count="$(entries "$site")"

# Refused on one patch below the minimum, accepted right after on the site's real version: same zip, same installer.
older "$site" 1
install_zip "$site" "$root/dist/$slug-$kind-$version.zip" 2>/dev/null || true
older "$site" 0
said="$(tr -s '[:space:]' ' ' <<<"$said")" # the Joomla CLI breaks its lines
check "$site on ${below[$site]}, below the minimum: the installer says what it runs and what is needed (${said:0:300})" has "$said" "${refusal[$site]}"
check "$site on ${below[$site]}: $version is refused, $from stays" [ "$(installed "$site")" = "$from active" ]
echo "note $site on ${below[$site]} the installer said: ${said:0:240}"

since="$(log_mark "$site")"
install_zip "$site" "$root/dist/$slug-$kind-$version.zip"
sleep 3
check "$site $version installed over it, still on" [ "$(installed "$site")" = "$version active" ]
got="$(send_all "$site")"
check "$site the same pages still send ($got)" [ "$got" = "$sent" ]
check "$site and the form plugins got it" [ "$(entries "$site")" != "$count" ]
check "$site designs, links, forms and pages unchanged" [ "$(stored "$site")" = "$before" ]
[[ "$site" == wordpress ]] || check "$site schema version recorded" [ -n "$(sql "$site" "SELECT version_id FROM jl_schemas s JOIN jl_extensions e USING (extension_id) WHERE e.element = 'bfforms' AND e.folder = 'system'")" ]
[[ "$site" == wordpress ]] || check "$site the new table counts" [ "$(sql "$site" "SELECT COUNT(*) > 0 FROM jl_bfforms_limits")" = 1 ]

publish "$site"
if [[ "$site" == wordpress ]]; then
    compose exec -T wordpress sh -c "cat >$fake" <<PHP
<?php
add_filter('pre_http_request', function (\$reply, \$args, \$url) {
    if (!str_starts_with(\$url, 'https://github.com/$repo/releases/')) {
        return \$reply;
    }
    \$file = ABSPATH . 'release-test/' . basename(\$url);
    if (!empty(\$args['stream'])) {
        copy(\$file, \$args['filename']);
    }
    return ['headers' => [], 'body' => empty(\$args['stream']) ? file_get_contents(\$file) : '', 'response' => ['code' => is_file(\$file) ? 200 : 404, 'message' => ''], 'cookies' => [], 'filename' => \$args['filename']];
}, 10, 3);
PHP
    wp transient delete update_plugins --network >/dev/null
    check "$site offers $later" [ "$(wp plugin list --name="$slug" --field=update_version)" = "$later" ]
    # A form plugin here forgets the stored check between two WP-CLI calls, so ask again first.
    row="$(wp --user=admin eval "require_once ABSPATH . 'wp-admin/includes/admin.php'; wp_update_plugins(); set_current_screen('plugins'); wp_plugin_update_row('$slug/$slug.php', get_plugins()['$slug/$slug.php']);")"
    check "$site shows the notice on the plugins screen" has "$row" 'There is a new version of Yoolab Bridged Forms'
    compose exec -T wordpress sh -c "echo changed >> release-test/$slug-wordpress-$later.zip"
    compose exec -T wp-cli wp plugin update "$slug" >"$work/$site.out" 2>&1 || true
    check "$site refuses a zip that does not match" has "$(cat "$work/$site.out")" 'does not match the checksum'
    check "$site keeps $version then" [ "$(installed "$site")" = "$version active" ]
    publish "$site"
    wp plugin update "$slug" >/dev/null || true
else
    # Only the addresses change; the file is the one a release would carry.
    compose exec -T "$site" sed -i "s|https://github.com/$repo/releases/download/v$later/|http://localhost/release-test/|" "release-test/$feed"
    check "$site update address registered" [ "$(sql "$site" "SELECT COUNT(*) FROM jl_update_sites WHERE location LIKE 'https://github.com/$repo/%/$feed' AND enabled = 1")" = 1 ]
    sql "$site" "UPDATE jl_update_sites SET location = 'http://localhost/release-test/$feed' WHERE location LIKE '%$feed'"
    compose exec -T "$site" sh -c "echo changed >> release-test/$slug-joomla-$later.zip"
    joomla_update "$site" >"$work/$site.out"
    check "$site refuses a zip that does not match" [ "$(installed "$site")" = "$version active" ]
    check "$site had offered $later" lacks "$(cat "$work/$site.out")" 'no update offered'
    compose cp "$work/later/$slug-joomla-$later.zip" "$site:/var/www/html/release-test/" >/dev/null 2>&1
    joomla_update "$site" >"$work/$site.out"
fi
sleep 3
check "$site updated to $later by the CMS, still on" [ "$(installed "$site")" = "$later active" ]
got="$(send_all "$site")"
check "$site and the pages still send ($got)" [ "$got" = "$sent" ]
check "$site everything unchanged again" [ "$(stored "$site")" = "$before" ]
silent "$site" "in the update" "$since"
# A "failed" event is the plugin's own word for a fault it caught.
errors="$(log_since "$site" "$since" | grep '"event":"failed"' | grep -i bfforms || true)"
check "$site the plugin caught no fault of its own ${errors:0:600}" [ -z "$errors" ]
[[ "$site" == wordpress ]] || sql "$site" "UPDATE jl_update_sites SET location = 'https://github.com/$repo/releases/latest/download/$feed' WHERE location LIKE '%$feed'"
finish "$site upgrade"
