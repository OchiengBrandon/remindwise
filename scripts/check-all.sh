#!/bin/bash
# Runs every gate required before a commit (CLAUDE.md §5.4). Usage: scripts/check-all.sh [--fix]
set -euo pipefail
cd "$(dirname "$0")/.."
export COMPOSER_ALLOW_SUPERUSER=1
if [ "${1:-}" = "--fix" ]; then
  composer lint:fix >/dev/null
  npx prettier --write resources/js >/dev/null
  npx eslint . --fix >/dev/null || true
fi
composer lint
composer test
php artisan wayfinder:generate --with-form >/dev/null
npm run check
npm run build >/dev/null
echo "ALL CHECKS GREEN"
