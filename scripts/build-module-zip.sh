#!/usr/bin/env bash
# Build a Dolistore / GitHub release zip with top-level folder `dolinova/`.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VER=$(grep -oP "version = '\K[^']+" "$ROOT/dolinovadolibarr/core/modules/modDoliNova.class.php" | head -1)
STAGE="$ROOT/dist/staging-dolinova"
OUT="$ROOT/dist/module_dolinova-${VER}.zip"
LEGACY_OUT="$ROOT/dist/dolinova-${VER}.zip"

mkdir -p "$ROOT/dist"
rm -rf "$STAGE"
mkdir -p "$STAGE/dolinova"

# Sync module tree (built Angular app must already be in app/browser/)
rsync -a \
  --exclude 'test/' \
  --exclude 'node_modules/' \
  --exclude '.git/' \
  --exclude '*.map' \
  --exclude 'app/browser/**/*.map' \
  "$ROOT/dolinovadolibarr/" "$STAGE/dolinova/"

# Ensure ChangeLog is present for Dolistore reviewers
if [[ ! -f "$STAGE/dolinova/ChangeLog.md" && -f "$ROOT/CHANGELOG.md" ]]; then
  cp "$ROOT/CHANGELOG.md" "$STAGE/dolinova/ChangeLog.md"
fi

rm -f "$OUT" "$LEGACY_OUT"
(
  cd "$STAGE"
  zip -r "$OUT" dolinova
)
# Keep previous naming as alias for older scripts
cp -f "$OUT" "$LEGACY_OUT"
rm -rf "$STAGE"
echo "Wrote $OUT"
echo "Also $LEGACY_OUT"
