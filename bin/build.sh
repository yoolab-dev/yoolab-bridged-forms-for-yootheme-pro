#!/usr/bin/env bash
# Builds installable packages into dist/: yoolab-bridged-forms-for-yootheme-pro-<cms>-<version>.zip, the
# Joomla update feed bfforms-joomla-update.xml (its name never changes: installed sites read it) and,
# with target "all", SHA256SUMS. The WordPress zip installs into its slug folder ("bfforms" up to
# 0.5.0), the Joomla one into plugins/system/bfforms.
# Reproducible: dates and file times come from the last commit and entries are sorted, so the
# same commit gives the same zip bytes.
#
# Usage: bin/build.sh [wordpress|joomla|all] [version]   (default: all, 0.0.0-dev)
set -euo pipefail
# zip stores local time: pin the zone so every machine writes the same bytes.
export TZ=UTC

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
target="${1:-all}"
version="${2:-0.0.0-dev}"
# File times come from the last commit (SOURCE_DATE_EPOCH convention): the same commit gives the
# same bytes, and each release gets new times, so PHP's opcache (which compares mtimes) never keeps
# running the previous version after an update. A tree with uncommitted changes uses "now".
if epoch="$(git -C "$root" log -1 --format=%ct 2>/dev/null)" && [[ -z "$(git -C "$root" status --porcelain 2>/dev/null)" ]]; then
    :
else
    epoch="$(date -u +%s)"
fi
epoch="${SOURCE_DATE_EPOCH:-$epoch}"
date="$(date -u -d "@$epoch" +%Y-%m-%d)"
dist="$root/dist"
slug=yoolab-bridged-forms-for-yootheme-pro

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "build: invalid version '$version'" >&2
    exit 2
fi

# stage <cms> <folder> <module-glob...>: copies the plugin files and installs the runtime autoloader.
stage() {
    local cms="$1" folder="$2"
    shift 2
    local dir="$dist/$cms/$folder"

    rm -rf "${dist:?}/$cms"
    mkdir -p "$dir/modules"
    for module in "$@"; do
        cp -R "$root/modules/$module" "$dir/modules/"
    done
    cp "$root/composer.json" "$root/composer.lock" "$root/LICENSE" "$root/NOTICE" "$dir/"
    for file in "$root/build/$cms"/*; do
        # Folders (Joomla language/) are copied as they are.
        if [[ -d "$file" ]]; then
            cp -R "$file" "$dir/"
            continue
        fi
        sed -e "s/{{VERSION}}/$version/g" -e "s/{{DATE}}/$date/g" "$file" > "$dir/$(basename "$file")"
    done

    # No runtime dependencies: this only writes vendor/autoload.php for the plugin's classes.
    (cd "$dir" && taskset -c 0-7 composer install --no-dev --no-plugins --no-scripts \
        --optimize-autoloader --classmap-authoritative --no-interaction --quiet)
    rm "$dir/composer.json" "$dir/composer.lock"

    local zip="$dist/$slug-$cms-$version.zip"
    rm -f "$zip"
    find "$dir" -exec touch -h -d "@$epoch" {} +
    (cd "$dist/$cms" && find "$folder" -print | LC_ALL=C sort | zip -qX "$zip" -@)
    echo "build: $zip"
}

# update_xml: the Joomla update feed for this version (manifest <updateservers>). Published as a
# release asset, so ".../releases/latest/download/bfforms-joomla-update.xml" always names the newest.
# The minimums match build/joomla/script.php.
update_xml() {
    local zip="$slug-joomla-$version.zip"
    local sha
    sha="$(sha512sum "$dist/$zip" | cut -d' ' -f1)"
    cat > "$dist/bfforms-joomla-update.xml" <<XML
<?xml version="1.0" encoding="utf-8"?>
<updates>
    <update>
        <name>System - Yoolab Bridged Forms for YOOtheme Pro</name>
        <description>Yoolab Bridged Forms for YOOtheme Pro $version</description>
        <element>bfforms</element>
        <type>plugin</type>
        <folder>system</folder>
        <client>site</client>
        <version>$version</version>
        <infourl title="Release notes">https://github.com/yoolab-dev/yoolab-bridged-forms-for-yootheme-pro/releases/tag/v$version</infourl>
        <downloads>
            <downloadurl type="full" format="zip">https://github.com/yoolab-dev/yoolab-bridged-forms-for-yootheme-pro/releases/download/v$version/$zip</downloadurl>
        </downloads>
        <sha512>$sha</sha512>
        <targetplatform name="joomla" version="(5\.4|6\.\d)"/>
        <php_minimum>8.3</php_minimum>
    </update>
</updates>
XML
    echo "build: $dist/bfforms-joomla-update.xml"
}

case "$target" in
    wordpress) stage wordpress "$slug" bfforms bfforms-wordpress ;;
    joomla)
        stage joomla bfforms bfforms bfforms-joomla
        update_xml
        ;;
    all)
        stage wordpress "$slug" bfforms bfforms-wordpress
        stage joomla bfforms bfforms bfforms-joomla
        update_xml
        (cd "$dist" && sha256sum "$slug"-*-"$version".zip > SHA256SUMS)
        echo "build: $dist/SHA256SUMS"
        ;;
    *)
        echo "build: unknown target '$target' (wordpress|joomla|all)" >&2
        exit 2
        ;;
esac
