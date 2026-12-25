#!/usr/bin/env bash
set -euo pipefail
umask 077

deploy_dir=$(cd -- "$(dirname -- "$0")" && pwd -P)
domain=${deploy_dir%/*}
core=$domain/dunes-laravel
public=$domain/public_html
php_bin=/opt/alt/php84/usr/bin/php

[[ -s "$deploy_dir/scheduler-release" ]] || exit 0
exec 9>"$deploy_dir/activation.lock"
flock -s -n 9 || exit 0

read -r revision job_hash < "$deploy_dir/scheduler-release"
[[ "$revision" =~ ^[a-f0-9]{40}$ && "$job_hash" =~ ^[a-f0-9]{64}$ ]]
[[ ! -e "$core/storage/framework/down" && ! -e "$core/storage/framework/maintenance.php" ]] || exit 0
[[ -r "$public/build/revision.txt" && "$(cat "$public/build/revision.txt")" == "$revision" ]] || exit 0

cd -- "$core"
printf '%s  %s\n' "$job_hash" app/Jobs/SendMetaCapiEvent.php | sha256sum --check --status

# Release the shared lock before schedule:run so runInBackground() child
# processes never inherit FD 9 or block subsequent deployments.
exec 9>&-

exec "$php_bin" artisan schedule:run --no-interaction
