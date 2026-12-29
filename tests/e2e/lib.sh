# shellcheck shell=bash disable=SC2034
# Shared by run.sh, faults.sh and upgrade.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-bridged-forms-for-yootheme-pro
declare -A base=([wordpress]=http://localhost:8820 [joomla]=http://localhost:8821 [joomla54]=http://localhost:8822)
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { compose run --rm -T wp-cli wp "$@" 2>/dev/null; }
sql() { compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N -e "$2"; } # <site> <query>, Joomla's prefix is jl_
kind() { if [[ "$1" == wordpress ]]; then echo wordpress; else echo joomla; fi; }
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "checks: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

install_zip() { # <site> <zip on this machine>, through the CMS's own installer
    if [[ "$1" == wordpress ]]; then
        compose cp "$2" wordpress:/var/www/html/plugin-test.zip >/dev/null 2>&1
        wp plugin install /var/www/html/plugin-test.zip --force --activate >/dev/null
        compose exec -T wordpress rm -f plugin-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" sh -c 'chown -R www-data: tmp; [ ! -d plugins/system/bfforms ] || chown -R www-data: plugins/system/bfforms'
        compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n >/dev/null || { echo "FAIL $1: could not install $2" >&2; return 1; }
        sql "$1" "UPDATE jl_extensions SET enabled = 1 WHERE element = 'bfforms' AND folder = 'system'"
    fi
}
log_since() { compose logs --since "$2" "$1" 2>&1; } # <site> <time>: the web server's and PHP's log
now() { date -u +%FT%TZ; }
forget() { # <site>: empties the rate-limit counters
    if [[ "$1" == wordpress ]]; then
        sql wordpress "DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_%bfforms\\_rl\\_%'"
    else
        sql "$1" "DELETE FROM jl_bfforms_limits"
    fi
}
pages_of() { # <site>: {name: address} of the test pages, as JSON; on Joomla e2e_joomla.py must have run once
    if [[ "$1" == wordpress ]]; then
        compose run --rm -T wp-cli wp --user=admin eval-file - <"$here/wp_pages.php" 2>/dev/null | grep -o '^{.*}$'
    else
        echo "{\"convertforms\":\"${base[$1]}/index.php\"}"
    fi
}
