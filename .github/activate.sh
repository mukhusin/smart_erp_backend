#!/usr/bin/env bash
set -euo pipefail
[[ $1 =~ ^[0-9]+-[0-9]+$ ]]
base="$HOME/erp-test/backend"
archive="$HOME/erp-backend-$1.tgz"
release="$base/releases/$1"
trap 'rm -f "$archive"' EXIT
mkdir -p "$base/releases"
mkdir "$release"
cd "$release"
tar -xzf "$archive"
shared="$base/shared"
test -s "$shared/.env"
mkdir -p "$shared/storage"/{app/{public,private},framework/{cache/data,sessions,views},logs}
ln -s "$shared/.env" .env
ln -s "$shared/storage" storage
ln -s "$shared/storage/app/public" public/storage
php artisan config:cache
php artisan route:list --json >/dev/null
if [[ $2 == yes ]]; then
  php artisan migrate --force
fi
ln -s "$release" "$base/next-$1"
mv -Tf "$base/next-$1" "$base/current"
