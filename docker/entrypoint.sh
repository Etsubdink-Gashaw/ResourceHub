#!/bin/sh
# Docker entrypoint for the ResourceHub API container.
#
# 1. Waits for MySQL (port 3306) to become available.
# 2. Writes backend/db_config.php from environment variables.
# 3. Applies db/schema.sql and db/seed.sql idempotently (safe on restarts).
# 4. Hands off to Apache.

set -e

DB_HOST="${DB_HOST:-db}"
DB_NAME="${DB_NAME:-resourcehub}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-}"

echo "[entrypoint] Waiting for MySQL at ${DB_HOST}:3306 ..."
for i in $(seq 1 30); do
    if mysqladmin ping -h"${DB_HOST}" -u"${DB_USER}" -p"${DB_PASS}" --silent 2>/dev/null; then
        echo "[entrypoint] MySQL is up."
        break
    fi
    echo "[entrypoint] Attempt ${i}/30 — retrying in 3s ..."
    sleep 3
done

echo "[entrypoint] Writing db_config.php ..."
cat > /var/www/html/backend/db_config.php <<PHP
<?php
return [
    'host'     => '${DB_HOST}',
    'dbname'   => '${DB_NAME}',
    'username' => '${DB_USER}',
    'password' => '${DB_PASS}',
];
PHP

echo "[entrypoint] Applying schema and seed ..."
mysql -h"${DB_HOST}" -u"${DB_USER}" -p"${DB_PASS}" < /var/www/html/db/schema.sql
mysql -h"${DB_HOST}" -u"${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" < /var/www/html/db/seed.sql

echo "[entrypoint] Starting Apache ..."
exec apache2-foreground
