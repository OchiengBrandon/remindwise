#!/usr/bin/env bash
# Packages a built checkout (composer --no-dev + public/build already present) into
# dist/release.tar.gz + dist/release.tar.gz.sha256 for remote-deploy.sh (spec 24 §3 step 5).
#   deploy/cpanel/package.sh [output dir]
set -euo pipefail

cd "$(dirname "$0")/../.."
OUT="${1:-dist}"

[[ -f public/build/manifest.json ]] || { echo "public/build is missing: run npm run build first" >&2; exit 1; }
[[ -f vendor/autoload.php ]] || { echo "vendor/ is missing: run composer install --no-dev first" >&2; exit 1; }

mkdir -p "$OUT"
trap 'rm -f REVISION' EXIT
git rev-parse --short HEAD > REVISION 2>/dev/null || echo unknown > REVISION

tar -czf "$OUT/release.tar.gz" --exclude-vcs \
  --exclude=./node_modules --exclude=./tests --exclude=./.git --exclude=./.github \
  --exclude=./docs --exclude=./resources/js --exclude=./dist --exclude="./$OUT" \
  --exclude=./storage --exclude=./.env --exclude=./public/storage --exclude=./public/hot \
  --exclude=./bootstrap/cache/*.php --exclude=./patches --exclude=./.claude \
  .

(cd "$OUT" && sha256sum release.tar.gz > release.tar.gz.sha256)
echo "$OUT/release.tar.gz ($(du -h "$OUT/release.tar.gz" | cut -f1)) $(cut -d' ' -f1 "$OUT/release.tar.gz.sha256")"
