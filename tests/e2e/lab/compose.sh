#!/usr/bin/env bash
# docker compose for this lab. Finds the commercial packages (never committed) in the nearest "yootheme" and
# "plugins-sandbox" folders above the repository, or in YOOTHEME_ZIPS and FORM_PLUGIN_ZIPS.
set -euo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
export YOOTHEME_VERSION="${YOOTHEME_VERSION:-5.0.60}"
find_up() { # <file>: the folder that holds it, looking upwards
    local dir="$here"
    while [[ "$dir" != / ]]; do
        dir="$(dirname "$dir")"
        [[ ! -f "$dir/$1" ]] || { dirname "$dir/$1"; return; }
    done
    echo "lab: $1 not found above the repository" >&2
    exit 2
}
YOOTHEME_ZIPS="${YOOTHEME_ZIPS:-$(find_up "yootheme/yootheme_wp_$YOOTHEME_VERSION.zip")}"
FORM_PLUGIN_ZIPS="${FORM_PLUGIN_ZIPS:-$(find_up plugins-sandbox/gravityforms.zip)}"
export YOOTHEME_ZIPS FORM_PLUGIN_ZIPS
[[ "${1:-}" != zips ]] || { printf '%s\n%s\n' "$YOOTHEME_ZIPS" "$FORM_PLUGIN_ZIPS"; exit 0; }
exec docker compose -f "$here/docker-compose.yml" --profile tools "$@"
