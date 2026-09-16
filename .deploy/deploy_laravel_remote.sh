#!/usr/bin/env bash
set -euo pipefail

archive="${1:?archive path is required}"
docroot="${2:-/home2/vigou0c5/nt.vigourtech.net}"
current="${docroot}/laravel"
timestamp="$(date +%Y%m%d%H%M%S)"
backup="/home2/vigou0c5/deploy-backups/laravel-${timestamp}"
release="${docroot}/laravel_release_${timestamp}"
previous="${docroot}/laravel_previous_${timestamp}"

test -f "${archive}"
test -d "${current}"
test -f "${current}/.env"

mkdir -p /home2/vigou0c5/deploy-backups
cp -a "${current}" "${backup}"

mkdir -p "${release}"
tar -xzf "${archive}" -C "${release}"
cp "${current}/.env" "${release}/.env"

if [ -d "${current}/vendor" ]; then
  cp -a "${current}/vendor" "${release}/vendor"
fi

if [ -d "${current}/storage/app" ]; then
  rm -rf "${release}/storage/app"
  cp -a "${current}/storage/app" "${release}/storage/app"
fi

mkdir -p \
  "${release}/bootstrap/cache" \
  "${release}/storage/framework/cache" \
  "${release}/storage/framework/sessions" \
  "${release}/storage/framework/views" \
  "${release}/storage/logs"

cd "${release}"
/opt/cpanel/composer/bin/composer install --no-dev --optimize-autoloader --no-interaction
php artisan config:clear
php artisan route:clear
php artisan view:clear

mv "${current}" "${previous}"
mv "${release}" "${current}"

cd "${current}"
php artisan migrate --force
php artisan storage:link || true
php artisan optimize
php artisan --version
php artisan route:list --path=api | head -80 || true

echo "DEPLOYED_RELEASE=${current}"
echo "BACKUP=${backup}"
echo "PREVIOUS=${previous}"
