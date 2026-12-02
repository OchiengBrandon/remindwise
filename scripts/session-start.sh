#!/bin/bash
# Runs at the start of every Claude Code session (cloud + local).
# Cloud-only work is guarded by CLAUDE_CODE_REMOTE. Safe to run repeatedly.
set -u
cd "$CLAUDE_PROJECT_DIR" || exit 0

if [ "${CLAUDE_CODE_REMOTE:-}" = "true" ]; then
  # Install anything the environment setup script did not provide (MySQL server, bcmath).
  if ! command -v mysqld >/dev/null 2>&1 || ! php -m 2>/dev/null | grep -qi '^bcmath$'; then
    export DEBIAN_FRONTEND=noninteractive
    (apt-get update -qq && apt-get install -y -qq mysql-server php8.3-bcmath php8.3-mysql) >/dev/null 2>&1 || true
  fi
  # Start MySQL (processes are not cached between sessions)
  if command -v mysqld >/dev/null 2>&1; then
    service mysql start >/dev/null 2>&1 || true
    mysql -uroot -e "CREATE DATABASE IF NOT EXISTS remindwise; CREATE DATABASE IF NOT EXISTS remindwise_test; \
      CREATE USER IF NOT EXISTS 'remindwise'@'localhost' IDENTIFIED BY 'secret'; \
      GRANT ALL ON remindwise.* TO 'remindwise'@'localhost'; GRANT ALL ON remindwise_test.* TO 'remindwise'@'localhost'; FLUSH PRIVILEGES;" 2>/dev/null || true
  fi
  service redis-server start >/dev/null 2>&1 || true
  # Test databases for `artisan test --parallel` (remindwise_test_1..N are created by the runner)
  mysql -uroot -e "GRANT ALL ON \`remindwise_test_%\`.* TO 'remindwise'@'localhost'; FLUSH PRIVILEGES;" 2>/dev/null || true
fi

# Nothing more to do until the Laravel app has been scaffolded (M01-T01).
[ -f composer.json ] || exit 0

# Composer deps (skip if lock unchanged)
if [ ! -d vendor ] || ! sha256sum --check --status vendor/.lock.sha256 2>/dev/null; then
  bash scripts/composer-install.sh && sha256sum composer.lock > vendor/.lock.sha256 || true
fi

# Node deps (skip if lock unchanged)
if [ -f package-lock.json ]; then
  if [ ! -d node_modules ] || ! sha256sum --check --status node_modules/.lock.sha256 2>/dev/null; then
    npm ci && sha256sum package-lock.json > node_modules/.lock.sha256 || true
  fi
fi

# Local env files for dev/test in the cloud VM (never committed)
if [ "${CLAUDE_CODE_REMOTE:-}" = "true" ] && [ ! -f .env ] && [ -f .env.example ]; then
  cp .env.example .env
  sed -i 's/^DB_CONNECTION=.*/DB_CONNECTION=mysql/; s/^#\? *DB_DATABASE=.*/DB_DATABASE=remindwise/; s/^#\? *DB_USERNAME=.*/DB_USERNAME=remindwise/; s/^#\? *DB_PASSWORD=.*/DB_PASSWORD=secret/; s/^APP_ENV=.*/APP_ENV=local/' .env
  grep -q '^REMINDWISE_RUNTIME_MODE=' .env || echo 'REMINDWISE_RUNTIME_MODE=shared' >> .env
  php artisan key:generate --force >/dev/null 2>&1 || true
fi
exit 0
