# shellcheck shell=bash disable=SC2034,SC2016
# Shared by run.sh, faults.sh and upgrade.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-bridged-forms-for-yootheme-pro
lab=bfforms-lab
# A name that starts with "wordpress" is a WordPress site, any other a Joomla site. The last two run the newest PHP.
declare -A base=([wordpress]=http://localhost:8820 [joomla]=http://localhost:8821 [joomla54]=http://localhost:8822
    [wordpress-php86]=http://localhost:8823 [joomla-php85]=http://localhost:8824)
declare -A database=([wordpress]=wordpress [wordpress-php86]=wordpress86 [joomla]=joomla6 [joomla54]=joomla54 [joomla-php85]=joomla85)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { wp_on "${site:-wordpress}" "$@"; } # on the site the script works on
wp_on() { docker exec -i "$lab-wp-cli${1#wordpress}-1" wp "${@:2}" 2>/dev/null; } # <site> <arguments>; wp-cli stays on: a new container per command takes a second
sql() { compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N -e "$2"; } # <site> <query>, Joomla's prefix is jl_
kind() { if [[ "$1" == wordpress* ]]; then echo wordpress; else echo joomla; fi; }
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "$1: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

install_zip() { # <site> <zip on this machine>, through the CMS's own installer; $said is what the installer answered
    local refused=0
    said=
    if [[ "$1" == wordpress* ]]; then
        compose cp "$2" "$1:/var/www/html/plugin-test.zip" >/dev/null 2>&1
        said="$(docker exec -i "$lab-wp-cli${1#wordpress}-1" wp plugin install /var/www/html/plugin-test.zip --force --activate 2>&1)" || refused=1
        compose exec -T "$1" rm -f plugin-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" sh -c 'chown -R www-data: tmp; [ ! -d plugins/system/bfforms ] || chown -R www-data: plugins/system/bfforms'
        said="$(compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n 2>&1)" || refused=1
        [[ $refused == 1 ]] || sql "$1" "UPDATE jl_extensions SET enabled = 1 WHERE element = 'bfforms' AND folder = 'system'"
    fi
    [[ $refused == 0 ]] || { echo "FAIL $1: could not install $2" >&2; return 1; }
}
runs() { # <site>: the versions under test, for the record of a run
    if [[ "$1" == wordpress* ]]; then
        echo "$1: WordPress $(wp_on "$1" core version), YOOtheme Pro $(wp_on "$1" theme get yootheme --field=version), PHP $(compose exec -T "$1" php -r 'echo PHP_VERSION;'), $(wp_on "$1" plugin list --status=active --fields=name,version --format=csv | grep -E '^(contact-form-7|fluentform|gravityforms|wpforms)' | tr ',\n' '  ')"
    else
        compose exec -T "$1" php -r 'define("_JEXEC", 1); require "libraries/src/Version.php";
            echo $argv[1], ": Joomla ", (new Joomla\CMS\Version())->getShortVersion(), ", YOOtheme Pro ", simplexml_load_file("templates/yootheme/templateDetails.xml")->version, ", PHP ", PHP_VERSION,
                ", Convert Forms ", simplexml_load_file("administrator/components/com_convertforms/convertforms.xml")->version, "\n";' "$1"
    fi
}
log_mark() { # <site>: writes a line of its own into the site's log, and prints it
    local line="e2e-$EPOCHSECONDS-$RANDOM$RANDOM$RANDOM"
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c 'echo "$1" >/proc/1/fd/2' sh "$line"
    echo "$line"
}
log_since() { # <site> <that line>: what the web server and PHP logged after it. Docker collects the output with a delay: a second line, written now, shows that nothing is missing
    local end from="${2#e2e-}" text
    end="$(log_mark "$1")"
    for _ in $(seq 200); do
        if text="$(docker logs --since "${from%%-*}" "$lab-$1-1" 2>&1 | awk -v from="$2" -v to="$end" \
            'index($0, to) { end = 1 } start && !end { print } index($0, from) { start = 1 } END { exit !(start && end) }')"; then
            echo "$text"
            return
        fi
        sleep 0.05
    done
    echo "FAIL $1: the log does not show the lines written into it" >&2
    return 1
}
silent() { # <site> <when> <a line of log_mark> [kinds]: since then PHP reported nothing about this plugin (its files, its name).
    # Counted: every kind, or only those named. What PHP says about other code is printed as a note. Only the sites on the
    # newest PHP report everything; the others keep their images' list, without notices and deprecations.
    local said ours kinds="${4:-Deprecated|Notice|Warning|Fatal error|Parse error|Recoverable fatal error}"
    said="$(log_since "$1" "$3" | { grep -oE 'PHP (Deprecated|Notice|Warning|Fatal error|Parse error|Recoverable fatal error):.*' || true; } | sed -E 's/, referer: .*//' | sort | uniq -c | sort -rn)"
    ours="$({ grep -iE 'bfforms|bridged-forms' || true; } <<<"$said" | { grep -E "PHP ($kinds):" || true; })"
    # Other code: one line per kind and file, with how often. The form plugins say a lot about forms this plugin wrote.
    { grep -viE 'bfforms|bridged-forms' || true; } <<<"$said" | sed -E '/^$/d; s/^ *([0-9]+) PHP ([A-Za-z ]+):.* in ([^ :]+)( on line [0-9]+|:[0-9]+).*$/\1 \2 in \3/' | cut -c1-300 \
        | awk '{ n = $1; $1 = ""; count[$0] += n } END { for (line in count) print count[line] line }' | sort -rn \
        | sed -E "s/^([0-9]+) /note $1 $2, PHP about other code, \\1 times: /"
    check "$1 $2: PHP reports nothing about the plugin" [ -z "$ours" ]
    [[ -z "$ours" ]] || sed -E 's/^ *([0-9]+) /    \1 times: /' <<<"$ours" | cut -c1-600
}
look_at_files() { # <site> <always|usual>: PHP looks at changed files every 2 s; a script that changes them all the time lets it look at every request.
    # Everything else runs with that default, as real sites do: it counts in the load test and in an update.
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c '
        old="$(cat /proc/1/task/1/children)" ini=/usr/local/etc/php/conf.d/zz-e2e.ini
        if [ "$1" = always ]; then echo opcache.revalidate_freq=0 >"$ini"; else rm -f "$ini"; fi
        apache2ctl graceful 2>/dev/null
        for process in $old; do # done when the last process with the old setting is gone
            n=0
            while [ -d "/proc/$process" ] && [ "$n" -lt 200 ]; do n=$((n + 1)); sleep 0.05; done
        done' sh "$2"
}
side_by_side() { # <script> <sites...>: one job per site, each with its own container, database and browser; the output comes site by site
    local script="$1" out site status=0
    local -A jobs=()
    shift
    out="$(mktemp -d)"
    # Cut off: stops every process of each job, then waits until the site is cleaned up.
    trap 'kill -- "${jobs[@]/#/-}" 2>/dev/null; while kill -0 -- "${jobs[@]/#/-}" 2>/dev/null; do sleep 0.2; done; exit 1' INT TERM
    for site in "$@"; do
        setsid "$script" "$site" </dev/null >"$out/$site" 2>&1 &
        jobs[$site]=$!
    done
    for site in "$@"; do
        wait "${jobs[$site]}" || status=1
        cat "$out/$site"
    done
    rm -rf "${out:?}"
    return "$status"
}
plugin() { # <site> on|off: the plugin active or not; its forms and settings stay
    if [[ "$1" == wordpress* ]]; then
        wp_on "$1" plugin "$([[ $2 == on ]] && echo activate || echo deactivate)" "$slug" >/dev/null
    else
        sql "$1" "UPDATE jl_extensions SET enabled = $([[ $2 == on ]] && echo 1 || echo 0) WHERE element = 'bfforms' AND folder = 'system'"
    fi
}
forget() { # <site>: empties the rate-limit counters, and makes Fluent Forms' entries older: it takes five in 30 seconds from an address
    if [[ "$1" == wordpress* ]]; then
        sql "$1" "DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_%bfforms\\_rl\\_%'; UPDATE wp_fluentform_submissions SET created_at = created_at - INTERVAL 1 MINUTE"
    else
        sql "$1" "DELETE FROM jl_bfforms_limits"
    fi
}
pages_of() { # <site>: {name: address} of the test pages, as JSON; on Joomla e2e_joomla.py must have run once
    if [[ "$1" == wordpress* ]]; then
        wp_on "$1" --user=admin eval-file - <"$here/wp_pages.php" | grep -o '^{.*}$'
    else
        echo "{\"convertforms\":\"${base[$1]}/index.php\"}"
    fi
}
