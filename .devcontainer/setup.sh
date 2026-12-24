#!/usr/bin/env bash
# One-time setup for GitHub Codespaces: SQLite database, fresh keys, synthetic demo data, built assets.
set -euo pipefail

composer install --no-interaction --prefer-dist
npm ci

if [ ! -f .env ]; then
    cp .env.example .env
    php artisan key:generate --force
    php artisan aid:keys
fi

# SQLite instead of MySQL, so nothing else needs installing.
sed -i 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/' .env
sed -i 's/^DB_DATABASE=.*/# DB_DATABASE= (database\/database.sqlite)/' .env
sed -i 's/^AID_ENFORCE_2FA=.*/AID_ENFORCE_2FA=false/' .env
grep -q '^AID_ENFORCE_2FA=' .env || echo 'AID_ENFORCE_2FA=false' >> .env
grep -q '^TRUSTED_PROXIES=' .env || echo 'TRUSTED_PROXIES=*' >> .env

# The forwarded address of port 8000, so generated links point to it.
if [ -n "${CODESPACE_NAME:-}" ]; then
    sed -i "s#^APP_URL=.*#APP_URL=https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}#" .env
fi

touch database/database.sqlite
php artisan migrate:fresh --seed --force   # synthetic data only (~30 s)
npm run build

echo "Ready. The app starts on port 8000; sign in with a demo account (password: password)."
