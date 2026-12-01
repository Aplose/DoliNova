#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VER=$(grep -oP "version = '\K[^']+" "$ROOT/dolinovadolibarr/core/modules/modDoliNova.class.php" | head -1)
OUT="$ROOT/dist/dolinova-${VER}.zip"
mkdir -p "$ROOT/dist"
rm -f "$OUT"
(
  cd "$ROOT/dolinovadolibarr"
  zip -r "$OUT" . \
    -x 'test/*' \
    -x '*.md' \
    -x 'app/browser/*map'
)
echo "Wrote $OUT"
