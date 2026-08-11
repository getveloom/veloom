#!/usr/bin/env bash
# ---------------------------------------------------------------------------
# TypeBlock — Free edition build script
#
# Usage:
#   ./build/build-free.sh [--out=<dir>]
#
# Output:
#   builds/typeblock/          — sanitized Free edition, ready for WP.org SVN
#
# The output directory contains:
#   typeblock.php              — GPL-licensed plugin entry point
#   src/                       — Free-only PHP source (Premium classes stripped)
#   vendor/                    — Composer production dependencies
#   assets/                    — Plugin SVG assets
#   languages/                 — Translation files (if present)
#   readme.txt                 — WordPress.org directory readme
#
# After this script runs, commit builds/typeblock/ to the WP.org SVN trunk:
#   svn co https://plugins.svn.wordpress.org/typeblock ./svn
#   rsync -a --delete builds/typeblock/ ./svn/trunk/
#   svn add --force ./svn/trunk
#   svn ci ./svn/trunk -m "Release 1.0.0"
# ---------------------------------------------------------------------------

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"
OUT_ARG="${1:-}"

echo "============================================"
echo " TypeBlock Free Edition Build"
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
php build/build.php free ${OUT_ARG:+"$OUT_ARG"}

echo ""
echo "============================================"
echo " Free edition build complete."
echo " Output: ${ROOT_DIR}/builds/typeblock"
echo "============================================"
