#!/usr/bin/env bash
# ---------------------------------------------------------------------------
# TypeBlock — Premium edition build script
#
# Usage:
#   ./build/build-premium.sh [--out=<dir>]
#
# Output:
#   builds/typeblock-premium/  — full Premium plugin, ready for distribution
#
# The output directory contains:
#   typeblock.php              — Premium entry point
#   src/                       — Full source including all Premium classes
#   vendor/                    — Composer production dependencies
#   assets/                    — Plugin SVG assets
#   languages/                 — Translation files (if present)
#
# Distribution: zip the output directory and upload to typeblock.io.
#   zip -r builds/typeblock-premium-1.0.0.zip builds/typeblock-premium/
# ---------------------------------------------------------------------------

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"
OUT_ARG="${1:-}"
VERSION="${TYPEBLOCK_VERSION:-1.0.0}"

echo "============================================"
echo " TypeBlock Premium Edition Build"
echo "============================================"

# Verify PHP is available.
if ! command -v php &> /dev/null; then
    echo "ERROR: php is not installed or not in PATH." >&2
    exit 1
fi

# Verify Composer is available.
if ! command -v composer &> /dev/null; then
    echo "ERROR: composer is not installed or not in PATH." >&2
    exit 1
fi

cd "$ROOT_DIR"

# Run the PHP build script.
php build/build.php premium ${OUT_ARG:+"$OUT_ARG"}

# Optionally create a distributable ZIP.
OUT_DIR="${ROOT_DIR}/builds/typeblock-premium"
ZIP_PATH="${ROOT_DIR}/builds/typeblock-premium-${VERSION}.zip"

if command -v zip &> /dev/null; then
    echo ""
    echo "[TypeBlock build] Creating distributable ZIP: ${ZIP_PATH}"
    (cd "${ROOT_DIR}/builds" && zip -r "typeblock-premium-${VERSION}.zip" typeblock-premium/ -x "*.DS_Store")
    echo "[TypeBlock build] ZIP created: ${ZIP_PATH}"
fi

echo ""
echo "============================================"
echo " Premium edition build complete."
echo " Output : ${OUT_DIR}"
echo " ZIP    : ${ZIP_PATH}"
echo "============================================"
