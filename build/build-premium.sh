#!/usr/bin/env bash
# ---------------------------------------------------------------------------
# veloom — Premium edition build script
#
# Usage:
#   ./build/build-premium.sh [--out=<dir>]
#
# Output:
#   builds/veloom-premium/  — full Premium plugin, ready for distribution
#
# The output directory contains:
#   veloom.php              — Premium entry point
#   src/                       — Full source including all Premium classes
#   vendor/                    — Composer production dependencies
#   assets/                    — Plugin SVG assets
#   languages/                 — Translation files (if present)
#
# Distribution: zip the output directory and upload to veloom.io.
#   zip -r builds/veloom-premium-1.0.0.zip builds/veloom-premium/
# ---------------------------------------------------------------------------

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"
OUT_ARG="${1:-}"

# Read version from veloom.php (same source of truth as the build pipeline)
# so manually running this script never mislabels the ZIP as "1.0.0".
if [ -z "${VELOOM_VERSION:-}" ]; then
    VERSION="$(grep -m1 -E '^\s*\*\s*Version:' "$ROOT_DIR/veloom.php" | sed -E 's/.*Version:\s*//' | tr -d '[:space:]')"
    if [ -z "$VERSION" ]; then
        echo "ERROR: Could not read version from veloom.php" >&2
        exit 1
    fi
else
    VERSION="$VELOOM_VERSION"
fi

echo "============================================"
echo " veloom Premium Edition Build"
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
OUT_DIR="${ROOT_DIR}/builds/veloom-premium"
ZIP_PATH="${ROOT_DIR}/builds/veloom-premium-${VERSION}.zip"

if command -v zip &> /dev/null; then
    echo ""
    echo "[veloom build] Creating distributable ZIP: ${ZIP_PATH}"
    (cd "${ROOT_DIR}/builds" && zip -r "veloom-premium-${VERSION}.zip" veloom-premium/ -x "*.DS_Store")
    echo "[veloom build] ZIP created: ${ZIP_PATH}"
fi

echo ""
echo "============================================"
echo " Premium edition build complete."
echo " Output : ${OUT_DIR}"
echo " ZIP    : ${ZIP_PATH}"
echo "============================================"
