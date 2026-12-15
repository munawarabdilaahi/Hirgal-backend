#!/usr/bin/env bash
set -euo pipefail

echo "=========================================================="
echo " Starting Hirgal Zero-Downtime Production Deployment"
echo " Date: $(date -u '+%Y-%m-%d %H:%M:%SZ')"
echo "=========================================================="

APP_DIR="${APP_DIR:-/var/www/hirgal}"
cd "$APP_DIR"

# 1. Activate maintenance mode if desired (bypass cookie allowed)
echo "[1/8] Setting maintenance mode with secret bypass..."
php artisan down --secret="hirgal-release-bypass" --render="errors::503" || true

# 2. Pull latest code from repository
echo "[2/8] Fetching latest release commit..."
git pull origin main

# 3. Install composer dependencies (optimized for production)
echo "[3/8] Installing production PHP dependencies..."
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

# 4. Run automated database backup before schema migration
echo "[4/8] Creating pre-migration database snapshot..."
if [ "${VERIFY_BACKUP_ON_DEPLOY:-false}" = "true" ]; then
    php artisan hirgal:db-backup --compress --verify-restore
else
    php artisan hirgal:db-backup --compress
fi

# 5. Run database migrations safely
echo "[5/8] Running database migrations..."
php artisan migrate --force --no-interaction

# 6. Build frontend assets
echo "[6/8] Building frontend assets..."
if [ -d "frontend" ]; then
    npm --prefix frontend ci --production=false
    npm --prefix frontend run build
fi

# 7. Cache Laravel configuration, routes, views, and events
echo "[7/8] Optimizing Laravel application caches..."
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# 8. Restart queue workers and disable maintenance mode
echo "[8/8] Restarting queue workers and lifting maintenance mode..."
php artisan queue:restart
php artisan up

echo "=========================================================="
echo " Verifying post-deployment production health..."
echo "=========================================================="
php artisan hirgal:verify-production

echo "Deployment completed successfully!"
