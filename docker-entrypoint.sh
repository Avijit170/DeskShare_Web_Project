#!/usr/bin/env bash
set -e

# Support dynamic $PORT provided by Render / Railway
PORT="${PORT:-80}"
sed -ri -e "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri -e "s/:80>/:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure upload directories exist and are writable
mkdir -p uploads/avatars uploads/spaces uploads/routines
chown -R www-data:www-data uploads

# Auto-initialize database schema and demo users when DB env vars are configured
if [ -n "${DB_HOST:-}" ] || [ -n "${MYSQL_URL:-}" ] || [ -n "${DATABASE_URL:-}" ]; then
    php database/init.php || echo "[WARN] database/init.php skipped or failed; continuing startup"
fi

exec apache2-foreground
