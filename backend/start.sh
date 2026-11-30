#!/bin/bash
set -e

echo "========================================="
echo "   Laravel Startup Script                "
echo "========================================="

RESOLVED_DB_HOST="${DB_HOST:-127.0.0.1}"
RESOLVED_DB_PORT="${DB_PORT:-3306}"
RESOLVED_DB_DATABASE="${DB_DATABASE:-laravel}"
RESOLVED_DB_USERNAME="${DB_USERNAME:-root}"
RESOLVED_DB_PASSWORD="${DB_PASSWORD:-}"
RESOLVED_DB_URL="${DB_URL:-${DATABASE_URL:-}}"

# Generate .env from environment variables
cat > .env << EOF
APP_NAME=${APP_NAME:-Laravel}
APP_ENV=${APP_ENV:-production}
APP_KEY=${APP_KEY:-}
APP_DEBUG=${APP_DEBUG:-false}
APP_URL=${APP_URL:-http://localhost}
FRONTEND_URL=${FRONTEND_URL:-http://localhost:3000}

DB_CONNECTION=${DB_CONNECTION:-mysql}
DB_HOST=${RESOLVED_DB_HOST}
DB_PORT=${RESOLVED_DB_PORT}
DB_DATABASE=${RESOLVED_DB_DATABASE}
DB_USERNAME=${RESOLVED_DB_USERNAME}
DB_PASSWORD=${RESOLVED_DB_PASSWORD}
DB_URL=${RESOLVED_DB_URL}

SESSION_DRIVER=${SESSION_DRIVER:-database}
SESSION_LIFETIME=${SESSION_LIFETIME:-120}
SESSION_ENCRYPT=${SESSION_ENCRYPT:-false}
SESSION_PATH=${SESSION_PATH:-/}
SESSION_DOMAIN=${SESSION_DOMAIN:-}
SESSION_SECURE_COOKIE=${SESSION_SECURE_COOKIE:-true}
SESSION_HTTP_ONLY=${SESSION_HTTP_ONLY:-true}
SESSION_SAME_SITE=${SESSION_SAME_SITE:-none}

CACHE_STORE=${CACHE_STORE:-database}
QUEUE_CONNECTION=${QUEUE_CONNECTION:-database}
LOG_CHANNEL=${LOG_CHANNEL:-stderr}
FILESYSTEM_DISK=${FILESYSTEM_DISK:-public}

CORS_ALLOWED_ORIGINS=${CORS_ALLOWED_ORIGINS:-}
EOF

echo "✓ Generated .env file successfully"
echo "APP_URL = ${APP_URL:-http://localhost}"
echo "FRONTEND_URL = ${FRONTEND_URL:-http://localhost:3000}"
echo "DB_HOST = ${RESOLVED_DB_HOST}:${RESOLVED_DB_PORT}"
echo "DB_DATABASE = ${RESOLVED_DB_DATABASE}"
echo "DB_USERNAME = ${RESOLVED_DB_USERNAME}"

# Check APP_KEY
if [ -z "$APP_KEY" ]; then
    echo "⚠️  APP_KEY is not set. Generating key automatically..."
    php artisan key:generate --force
else
    echo "✓ APP_KEY is configured"
fi

# Check DB Password
if [ -z "$RESOLVED_DB_PASSWORD" ] && [ -z "$RESOLVED_DB_URL" ]; then
    echo "⚠️  WARNING: DB_PASSWORD kosong!"
fi

# Create storage link
php artisan storage:link || echo "⚠ Storage link already exists or skipped"

# Clear old configuration cache
echo "Clearing configuration cache..."
php artisan config:clear

# Run migrations
echo "Running database migrations..."
if php artisan migrate --force; then
    echo "✓ Migrations executed successfully."

    # Auto-seed initial master data and admin accounts
    echo "Ensuring initial master data and default accounts (seeder)..."
    php artisan db:seed --force || echo "⚠ Seeder note: skipped or table already populated"

    # Only cache config after successful setup
    php artisan config:cache || echo "⚠ Config caching failed"
else
    echo "❌ Migration failed! Cek kembali konfigurasi koneksi database Anda."
    echo "   Pastikan service database aktif dan DB_PASSWORD sudah sesuai."
fi

SERVER_PORT="${PORT:-8080}"
echo "=== Starting Laravel Server on port ${SERVER_PORT} ==="
exec php artisan serve --host=0.0.0.0 --port="${SERVER_PORT}"
