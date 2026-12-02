#!/bin/bash
# Proxy-safe `composer install` for Claude Code cloud sessions.
# The cloud egress proxy blocks GitHub zipball downloads (api.github.com / codeload), so when the
# normal dist install fails we:
#   1. seed composer's dist cache for dist-only packages (e.g. phpstan/phpstan) by cloning via git,
#   2. install everything else from git sources,
#   3. prune each source checkout exactly like its dist archive would be (.gitattributes export-ignore),
#      so vendor/ matches what CI and production get (no stray App\ classes from tool repos).
# On normal networks (CI, VPS, laptops) step 1 succeeds and nothing else runs.
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
export COMPOSER_ALLOW_SUPERUSER=1
# Source checkouts are pruned after install (see below); let composer discard those local deletions.
export COMPOSER_DISCARD_CHANGES=true

if composer install --no-interaction --prefer-dist "$@"; then
  exit 0
fi

echo "[composer-install] dist install failed — falling back to git sources" >&2
php scripts/composer-seed-dist-cache.php composer.lock || exit 1
composer install --no-interaction --prefer-source "$@" || exit 1
php scripts/composer-prune-sources.php
composer dump-autoload --no-interaction --quiet
