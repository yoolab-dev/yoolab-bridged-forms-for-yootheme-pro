#!/usr/bin/env bash
# The visitor's texts on a German site: the page, a refused submission, the way without scripts, a text of the site's
# own, and the stylesheet of embed mode. Run by run.sh after the forms of the other suites exist.
#
# Usage: tests/e2e/language.sh wordpress|joomla|joomla54
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="${1:?usage: language.sh wordpress|joomla|joomla54}"
url="${base[$site]}"

web() { compose exec -T -u www-data "$site" sh -c "$1"; }
if [[ "$site" == wordpress ]]; then
    own=wp-content/languages/yoolab-bridged-forms-for-yootheme-pro
    german() { wp language core install de_DE >/dev/null; wp site switch-language de_DE >/dev/null; }
    # shellcheck disable=SC2329 # called by restore
    back() { wp site switch-language en_US >/dev/null; }
else
    own=media/bfforms/languages
    # Joomla's own German package comes from the network; a copy of the English one under its tag is enough here.
    german() {
        web 'rm -rf language/de-DE && cp -R language/en-GB language/de-DE && sed -i "s/en-GB/de-DE/g" language/de-DE/langmetadata.xml'
        sql "$site" "UPDATE jl_extensions SET params = JSON_SET(params, '\$.site', 'de-DE') WHERE element = 'com_languages'"
    }
    # shellcheck disable=SC2329 # called by restore
    back() { sql "$site" "UPDATE jl_extensions SET params = JSON_SET(params, '\$.site', 'en-GB') WHERE element = 'com_languages'"; web 'rm -rf language/de-DE'; }
fi
# shellcheck disable=SC2329 # called by the trap
restore() {
    back
    web "rm -rf $own"
    [[ "$site" == wordpress ]] || sql "$site" "UPDATE jl_modules SET published = 0 WHERE title = 'E2E embed'"
}

pages="$(pages_of "$site")"
trap restore EXIT
if [[ "$site" == wordpress ]]; then
    page="$(jq -r .cf7 <<<"$pages")" embed="$(jq -r .embed <<<"$pages")"
else
    page="$url/index.php" embed="$url/index.php"
    form="$(sql "$site" 'SELECT MAX(id) FROM jl_convertforms WHERE state = 1')"
    layout="$(jq -nc --arg id "$form" '{type: "fragment", children: [{type: "row", children: [{type: "column", props: {}, children:
        [{type: "bfforms_form", props: {mode: "embed", form: {provider: "convertforms", id: $id, key: "e2eembed", title: "E2E"}}}]}]}]}')"
    sql "$site" "DELETE FROM jl_modules WHERE title = 'E2E embed';
        INSERT INTO jl_modules (title, note, content, ordering, position, published, module, access, showtitle, params, client_id, language)
        VALUES ('E2E embed', '', '${layout//\'/\'\'}', 2, 'top', 1, 'mod_yootheme_builder', 1, 0, '{}', 0, '*');
        INSERT INTO jl_modules_menu (moduleid, menuid) VALUES (LAST_INSERT_ID(), 0)"
fi

html="$(curl -s "$page")"
check "$site English page says Send" has "$html" '>Send<'
check "$site English page carries no texts for the script" lacks "$html" data-bfforms-texts
german
html="$(curl -s "$page")"
check "$site German page says Senden" has "$html" '>Senden<'
check "$site German page hands its texts to the script" has "$html" 'Vielen Dank, Ihre Nachricht wurde gesendet.'
value() { grep -o "name=\"$1\" value=\"[^\"]*\"" <<<"$html" | head -1 | sed 's/.*value="//; s/"$//'; }
check "$site German page names its language" has "$(value _bf_lang)" de

action="$(grep -oE 'action="[^"]*bfforms[^"]*"' <<<"$html" | head -1 | sed 's/^action="//; s/"$//; s/&amp;/\&/g')"
[[ "$action" == http* ]] || action="$url/${action#/}"
answer() { # <_bf_lang>: the message for a form sent at once, which is refused as too fast
    curl -s "$action" -H 'Accept: application/json' -H "Referer: $page" --data-urlencode "_bf_form=$(value _bf_form)" \
        --data-urlencode "_bf_t=$(value _bf_t)" --data-urlencode "_bf_key=$(value _bf_key)" --data-urlencode "_bf_lang=$1" | jq -r .message
}
html="$(curl -s "$page")" # a fresh stamp
check "$site German answer" has "$(answer "$(value _bf_lang)")" 'zu schnell gesendet'
check "$site the page's language wins over the site's" has "$(answer fr_FR)" 'envoyé'
check "$site a path instead of a language is ignored" has "$(answer ../../../../etc/passwd)" 'zu schnell gesendet'
returned="$(curl -s "$page$([[ "$page" == *\?* ]] && echo '&' || echo '?')bf_status=error&bf_form=$(value _bf_key)")"
check "$site German answer without scripts" has "$returned" 'Das Formular konnte nicht gesendet werden. Bitte versuchen'

web "mkdir -p $own && echo '{\"Send\": \"Abschicken\"}' > $own/de_DE.json"
html="$(curl -s "$page")"
check "$site a text of the site's own wins" has "$html" '>Abschicken<'
check "$site the other texts stay" has "$html" 'Vielen Dank, Ihre Nachricht wurde gesendet.'

html="$(curl -s "$embed")"
check "$site embed mode is on the page" has "$html" data-bfforms-embed
css="$(grep -oE '[^"'"'"']*bfforms-embed\.css[^"'"'"']*' <<<"$html" | head -1 || true)"
[[ -z "$css" || "$css" == http* ]] || css="$url$css"
check "$site embed mode loads its stylesheet (${css:-no link on the page})" has "$([[ -z "$css" ]] || curl -s "$css")" 'data-bfforms-response-hidden'
finish
