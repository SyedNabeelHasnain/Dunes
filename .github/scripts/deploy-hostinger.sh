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
command -v flock >/dev/null
command -v sha256sum >/dev/null

php_bin=/opt/alt/php84/usr/bin/php
test -x "$php_bin"

mkdir -- "$stage/core" "$stage/public" "$stage/rollback"
tar -xpzf "$stage/core.tar.gz" -C "$stage/core"
tar -xpzf "$stage/public.tar.gz" -C "$stage/public"
test -s "$stage/core/artisan"
test -s "$stage/run-hostinger-scheduler.sh"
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
deploy_dir=${stage%/*}
exec 9>"$deploy_dir/activation.lock"
flock -w 180 9

if [[ -e storage/framework/down || -e storage/framework/maintenance.php ]]; then
    echo "Production is already in maintenance mode. Release activation stopped." >&2
    exit 1
fi

core_options=(-a --delete-delay --exclude=/.env --exclude=/.env.* --exclude=/storage/ --exclude=/bootstrap/cache/)
rsync "${core_options[@]}" ./ "$stage/rollback/core/"
rsync "${core_options[@]}" --dry-run "$stage/core/" ./
rsync -a --dry-run "$stage/public/" "$public/"
rsync -a --dry-run "$stage/public/" "$mirror/"

# Pre-sync immutable fingerprinted Vite assets and additive media directories
# while the site is live so maintenance mode stays as brief as possible.
if [[ -d "$stage/public/build/assets" ]]; then
    mkdir -p "$public/build/assets" "$mirror/build/assets"
    rsync -a "$stage/public/build/assets/" "$public/build/assets/"
    rsync -a "$stage/public/build/assets/" "$mirror/build/assets/"
fi
for media_dir in images videos; do
    if [[ -d "$stage/public/$media_dir" ]]; then
        mkdir -p "$public/$media_dir" "$mirror/$media_dir"
        rsync -a "$stage/public/$media_dir/" "$public/$media_dir/"
        rsync -a "$stage/public/$media_dir/" "$mirror/$media_dir/"
    fi
done

pending_migrations=0
pending_output=$(cd "$stage/core" && "$php_bin" artisan migrate:status --pending --no-interaction)
if [[ "$pending_output" == *Pending* ]]; then
    pending_migrations=1
fi

if (( ! pending_migrations )); then
    # No schema migrations pending: take the verified InnoDB --single-transaction
    # release backup online before entering maintenance mode.
    (
        cd "$stage/core"
        LARAVEL_STORAGE_PATH="$core/storage" "$php_bin" artisan app:backup-database --release --prune=0
    )
fi

rebuild_caches() {
    "$php_bin" artisan clear-compiled &&
    "$php_bin" artisan config:clear &&
    "$php_bin" artisan route:clear &&
    "$php_bin" artisan event:clear &&
    "$php_bin" artisan package:discover &&
    "$php_bin" artisan optimize
}

maintenance_started=0
core_changed=0
migration_started=0
restore_if_safe() {
    local status=$?
    trap - ERR
    if (( maintenance_started && ! migration_started )); then
        if (( ! core_changed )) ||
           { rsync "${core_options[@]}" --delay-updates "$stage/rollback/core/" ./ && rebuild_caches; }; then
            if "$php_bin" artisan up; then
                echo 'Previous application restored. No release migrations ran.' >&2
                exit "$status"
            fi
        fi
    fi

    echo "Release activation failed. Preserve the database backup and $stage/rollback, and verify migration state before restoring service." >&2
    exit "$status"
}

trap restore_if_safe ERR
"$php_bin" artisan down --retry=15
maintenance_started=1
"$php_bin" artisan queue:restart || true
if (( pending_migrations )); then
    (
        cd "$stage/core"
        LARAVEL_STORAGE_PATH="$core/storage" "$php_bin" artisan app:backup-database --release --prune=0
    )
fi
core_changed=1
rsync "${core_options[@]}" --delay-updates "$stage/core/" ./
rebuild_caches
migration_started=1
"$php_bin" artisan migrate --force
"$php_bin" -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $migrator = $app->make("migrator");
    if (!$app->isProduction() ||
        !$migrator->repositoryExists() ||
        !in_array("2026_12_05_000002_add_marketing_consent_receipts", $migrator->getRepository()->getRan(), true) ||
        !Illuminate\Support\Facades\Schema::hasColumn("privacy_consents", "marketing_receipt_hash") ||
        !Illuminate\Support\Facades\Schema::hasColumn("booking_payments", "marketing_consent_record_id")) {
        fwrite(STDERR, "Scheduler consent prerequisites are missing.\n");
        exit(1);
    }
'

# Fast final public flip (manifest.json, revision.txt, index.php, .htaccess, etc.)
# while preserving existing uploads, runtime media and fingerprinted assets.
rsync -a --delay-updates --backup --backup-dir="$stage/rollback/public" "$stage/public/" "$public/"
rsync -a --delay-updates --backup --backup-dir="$stage/rollback/mirror" "$stage/public/" "$mirror/"
job_digest=$(sha256sum -- "$stage/core/app/Jobs/SendMetaCapiEvent.php")
job_hash=${job_digest%% *}
[[ "$job_hash" =~ ^[a-f0-9]{64}$ ]]
install -m 600 "$stage/run-hostinger-scheduler.sh" "$deploy_dir/run-scheduler.next"
mv -- "$deploy_dir/run-scheduler.next" "$deploy_dir/run-scheduler.sh"
printf '%s %s\n' "$revision" "$job_hash" > "$deploy_dir/scheduler-release.next"
"$php_bin" artisan up
mv -- "$deploy_dir/scheduler-release.next" "$deploy_dir/scheduler-release"
trap - ERR

# Post-up non-fatal pruning of stale (>7 days) unreferenced Vite build assets.
"$php_bin" -r '
    $manifestPath = $argv[1] ?? "";
    $assetDirs = array_slice($argv, 2);
    if ($manifestPath === "" || !is_file($manifestPath) || !is_readable($manifestPath)) {
        exit(0);
    }
    $raw = file_get_contents($manifestPath);
    if ($raw === false || trim($raw) === "") {
        exit(0);
    }
    $manifest = json_decode($raw, true);
    if (!is_array($manifest) || $manifest === []) {
        exit(0);
    }
    $active = [];
    foreach ($manifest as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        if (!empty($entry["file"]) && is_string($entry["file"])) {
            $active[basename($entry["file"])] = true;
        }
        foreach (["css", "assets"] as $listKey) {
            if (!empty($entry[$listKey]) && is_array($entry[$listKey])) {
                foreach ($entry[$listKey] as $rel) {
                    if (is_string($rel) && $rel !== "") {
                        $active[basename($rel)] = true;
                    }
                }
            }
        }
    }
    if ($active === []) {
        exit(0);
    }
    $cutoff = time() - (7 * 86400);
    foreach ($assetDirs as $dir) {
        if (!is_dir($dir) || is_link($dir)) {
            continue;
        }
        $entries = @scandir($dir);
        if (!is_array($entries)) {
            continue;
        }
        foreach ($entries as $name) {
            if ($name === "." || $name === ".." || isset($active[$name])) {
                continue;
            }
            $full = rtrim($dir, "/")."/".$name;
            if (!is_file($full) || is_link($full)) {
                continue;
            }
            $mtime = @filemtime($full);
            if ($mtime !== false && $mtime < $cutoff) {
                @unlink($full);
            }
        }
    }
' "$public/build/manifest.json" "$public/build/assets" "$mirror/build/assets" || true
