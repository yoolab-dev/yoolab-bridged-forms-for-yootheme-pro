#!/usr/bin/env bash
# Starts the e2e lab and installs YOOtheme Pro and the form plugins on its three sites. Safe to run again.
# Needs yootheme_{wp,j}_<version>.zip, gravityforms.zip, wpforms.zip and convert_forms_*.zip, see compose.sh.
# Contact Form 7 comes from WordPress.org, newest version.
#
# Usage: [YOOTHEME_VERSION=5.0.60] tests/e2e/lab/setup.sh
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

export YOOTHEME_VERSION="${YOOTHEME_VERSION:-5.0.60}"
{ read -r yootheme; read -r forms; } < <(./compose.sh zips)
convertforms="$(find "$forms" -name 'convert_forms_*.zip' | sort -V | tail -1)"
for file in "$yootheme/yootheme_wp_$YOOTHEME_VERSION.zip" "$yootheme/yootheme_j_$YOOTHEME_VERSION.zip" \
    "$forms/gravityforms.zip" "$forms/wpforms.zip" "$convertforms"; do
    [[ -f "$file" ]] || { echo "lab: missing ${file:-convert_forms_*.zip}" >&2; exit 2; }
done

wait_for() { # <url>
    for _ in $(seq 60); do
        [[ "$(curl -sL -o /dev/null -w '%{http_code}' "$1")" == 200 ]] && return
        sleep 2
    done
    echo "lab: $1 does not answer" >&2
    exit 2
}

wordpress() {
    wp() { ./compose.sh run --rm -T wp-cli wp "$@" 2>/dev/null; }
    wait_for http://localhost:8820/wp-login.php
    wp core is-installed || wp core install --url=http://localhost:8820 --title="Bridged Forms Lab" \
        --admin_user=admin --admin_password=yootheme-local-123 --admin_email=admin@example.test --skip-email
    wp theme install /pkg/yootheme_wp.zip --force --activate >/dev/null
    wp plugin install contact-form-7 /pkg/gravityforms.zip /pkg/wpforms.zip --force --activate >/dev/null
    ./compose.sh exec -T -u www-data wordpress mkdir -p wp-content/mu-plugins
    ./compose.sh cp ../mail-sink.mu-plugin.php wordpress:/var/www/html/wp-content/mu-plugins/ 2>/dev/null
    echo "lab: WordPress $(wp core version), YOOtheme $(wp theme get yootheme --field=version), $(wp plugin list --status=active --fields=name,version --format=csv | tail -n +2 | tr '\n' ' ')"
}

joomla() { # <service> <port> <database>
    sql() { ./compose.sh exec -T db mariadb -uroot -plab-local "$1" -N -e "$2"; }
    wait_for "http://localhost:$2/administrator/index.php"
    local zip
    for zip in "$yootheme/yootheme_j_$YOOTHEME_VERSION.zip" "$convertforms"; do
        # The Joomla 6 CLI refuses packages outside the site root.
        ./compose.sh cp "$zip" "$1:/var/www/html/tmp/package.zip" 2>/dev/null
        ./compose.sh exec -T "$1" chown www-data:www-data tmp/package.zip
        ./compose.sh exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/package.zip -n >/dev/null
        ./compose.sh exec -T "$1" rm -f tmp/package.zip
    done
    sql "$3" "UPDATE jl_template_styles SET home = IF(template = 'yootheme', '1', '0') WHERE client_id = 0"
    echo "lab: $1 $(./compose.sh exec -T -u www-data "$1" php cli/joomla.php --version -n | tr -d '\n'), YOOtheme style $(sql "$3" "SELECT id FROM jl_template_styles WHERE template = 'yootheme' AND home = '1'"), $(sql "$3" "SELECT CONCAT('Convert Forms ', JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '\$.version'))) FROM jl_extensions WHERE element = 'com_convertforms'")"
}

taskset -c 0-7 ./compose.sh up -d --build --wait db wordpress joomla joomla54 >/dev/null 2>&1
wordpress & wp_pid=$!
joomla joomla 8821 joomla6 & j6_pid=$!
joomla joomla54 8822 joomla54 & j54_pid=$!
failed=0
for pid in "$wp_pid" "$j6_pid" "$j54_pid"; do wait "$pid" || failed=1; done
exit "$failed"
