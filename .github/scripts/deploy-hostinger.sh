#!/usr/bin/env bash
set -euo pipefail
umask 077

stage=${1:?Missing staging directory}
revision=${2:?Missing release revision}
domain=/home/u410503041/domains/dunesdiscoverytourism.com
core=$domain/dunes-laravel
public=$domain/public_html
mirror=/home/u410503041/public_html

[[ "${stage%/*}" == "$domain/.deploy" && "${stage##*/}" =~ ^[0-9]+-[0-9]+$ && "$revision" =~ ^[a-f0-9]{40}$ ]]
[[ -d "$core" && -d "$public" && -d "$mirror" && -s "$core/.env" ]]
command -v rsync >/dev/null
command -v tar >/dev/null

php_bin=/opt/alt/php84/usr/bin/php
if [[ ! -x "$php_bin" ]]; then
    php_bin=$(command -v php8.4 || command -v php84 || command -v ea-php84 || command -v php)
fi

mkdir -- "$stage/core" "$stage/public" "$stage/rollback"
tar -xpzf "$stage/core.tar.gz" -C "$stage/core"
tar -xpzf "$stage/public.tar.gz" -C "$stage/public"
test -s "$stage/core/artisan"
test -s "$stage/public/index.php"
test -s "$stage/public/build/manifest.json"
test "$(cat "$stage/public/build/revision.txt")" = "$revision"
"$php_bin" "$stage/core/vendor/composer/platform_check.php"

# Load the deploy account's existing configuration in the staged application.
# All build caches and filesystem writes during this check stay under staging.
ln -s -- "$core/.env" "$stage/core/.env"
mkdir -p "$stage/core/storage/framework/"{cache,sessions,views} "$stage/core/storage/logs"
(
    cd "$stage/core"
    "$php_bin" artisan about --only=environment --json | "$php_bin" -r '
        $environment = json_decode(stream_get_contents(STDIN), true)["environment"] ?? [];
        if (($environment["environment"] ?? null) !== "production" || ($environment["debug_mode"] ?? true)) {
            fwrite(STDERR, "Staged configuration must use production mode with debugging disabled.\n");
            exit(1);
        }
    '
    "$php_bin" artisan migrate:status --no-interaction > /dev/null
    "$php_bin" artisan optimize --no-interaction
)

cd "$core"
if [[ -e storage/framework/down || -e storage/framework/maintenance.php ]]; then
    echo "Production is already in maintenance mode. Release activation stopped." >&2
    exit 1
fi

core_options=(-a --delete-delay --exclude=/.env --exclude=/.env.* --exclude=/storage/ --exclude=/bootstrap/cache/)
rsync "${core_options[@]}" ./ "$stage/rollback/core/"
rsync "${core_options[@]}" --dry-run "$stage/core/" ./
rsync -a --dry-run "$stage/public/" "$public/"
rsync -a --dry-run "$stage/public/" "$mirror/"

"$php_bin" artisan app:backup-database --verify

rebuild_caches() {
    "$php_bin" artisan clear-compiled &&
    "$php_bin" artisan config:clear &&
    "$php_bin" artisan route:clear &&
    "$php_bin" artisan event:clear &&
    "$php_bin" artisan package:discover &&
    "$php_bin" artisan optimize
}

maintenance_started=0
migration_started=0
restore_if_safe() {
    local status=$?
    trap - ERR
    if (( maintenance_started && ! migration_started )); then
        if rsync "${core_options[@]}" --delay-updates "$stage/rollback/core/" ./ &&
           rebuild_caches && "$php_bin" artisan up; then
            echo 'Previous application restored. No release migrations ran.' >&2
            exit "$status"
        fi
    fi

    echo "Release activation failed. Preserve the database backup and $stage/rollback, and verify migration state before restoring service." >&2
    exit "$status"
}

trap restore_if_safe ERR
"$php_bin" artisan down --retry=30
maintenance_started=1
rsync "${core_options[@]}" --delay-updates "$stage/core/" ./
rebuild_caches
migration_started=1
"$php_bin" artisan migrate --force

# Keep existing uploads, runtime media and old fingerprinted assets available.
rsync -a --delay-updates --backup --backup-dir="$stage/rollback/public" "$stage/public/" "$public/"
rsync -a --delay-updates --backup --backup-dir="$stage/rollback/mirror" "$stage/public/" "$mirror/"
"$php_bin" artisan up
