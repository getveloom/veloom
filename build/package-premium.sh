#!/usr/bin/env bash
# =============================================================================
# TypeBlock — Premium edition packager
#
# Builds the Premium plugin, creates a distributable .zip artefact, and
# verifies the result with a SHA-256 checksum file.
#
# Usage:
#   ./build/package-premium.sh [OPTIONS]
#
# Options:
#   --version=<ver>   Override version string  (default: read from typeblock-premium.php)
#   --out=<dir>       Override output directory (default: builds/typeblock-premium)
#   --zip-dir=<dir>   Directory for the final .zip (default: builds/)
#   --skip-build      Skip the PHP build step (use existing builds/typeblock-premium/)
#   --no-checksum     Skip SHA-256 checksum generation
#
# Outputs:
#   builds/typeblock-premium/              — Unpacked Premium plugin tree
#   builds/typeblock-premium-<ver>.zip     — Distributable ZIP
#   builds/typeblock-premium-<ver>.zip.sha256 — SHA-256 checksum
#
# Requirements:
#   php, composer, zip
#
# Example:
#   ./build/package-premium.sh --version=1.2.0
# =============================================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"

# --------------------------------------------------------------------------
# Defaults
# --------------------------------------------------------------------------
VERSION=""
OUT_DIR="${ROOT_DIR}/builds/typeblock-premium"
ZIP_DIR="${ROOT_DIR}/builds"
SKIP_BUILD=false
NO_CHECKSUM=false

# --------------------------------------------------------------------------
# Argument parsing
# --------------------------------------------------------------------------
for arg in "$@"; do
    case "$arg" in
        --version=*)  VERSION="${arg#*=}" ;;
        --out=*)      OUT_DIR="${arg#*=}" ;;
        --zip-dir=*)  ZIP_DIR="${arg#*=}" ;;
        --skip-build) SKIP_BUILD=true ;;
        --no-checksum) NO_CHECKSUM=true ;;
        *) echo "Unknown option: $arg" >&2; exit 1 ;;
    esac
done

# --------------------------------------------------------------------------
# Resolve version from plugin header if not supplied
# --------------------------------------------------------------------------
if [[ -z "$VERSION" ]]; then
    ENTRY_FILE="${ROOT_DIR}/typeblock-premium.php"
    if [[ ! -f "$ENTRY_FILE" ]]; then
        ENTRY_FILE="${ROOT_DIR}/typeblock.php"
    fi
    if [[ -f "$ENTRY_FILE" ]]; then
        VERSION=$(grep -m1 'Version:' "$ENTRY_FILE" | sed 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')
    fi
    if [[ -z "$VERSION" ]]; then
        VERSION="1.0.0"
        echo "  [warn] Could not read version from plugin header — defaulting to ${VERSION}"
    fi
fi

ZIP_FILENAME="typeblock-premium-${VERSION}.zip"
ZIP_PATH="${ZIP_DIR}/${ZIP_FILENAME}"
CHECKSUM_PATH="${ZIP_PATH}.sha256"

# --------------------------------------------------------------------------
# Banner
# --------------------------------------------------------------------------
echo ""
echo "============================================================"
echo "  TypeBlock — Premium Edition Packager"
echo "============================================================"
echo "  Version    : ${VERSION}"
echo "  Build dir  : ${OUT_DIR}"
echo "  ZIP output : ${ZIP_PATH}"
echo "============================================================"
echo ""

# --------------------------------------------------------------------------
# Pre-flight checks
# --------------------------------------------------------------------------
for cmd in php composer zip; do
    if ! command -v "$cmd" &>/dev/null; then
        echo "ERROR: '${cmd}' is required but not installed." >&2
        exit 1
    fi
done

mkdir -p "$ZIP_DIR"

# --------------------------------------------------------------------------
# Step 1 — PHP build
# --------------------------------------------------------------------------
if [[ "$SKIP_BUILD" == "false" ]]; then
    echo "[1/4] Running PHP build pipeline (premium)..."
    cd "$ROOT_DIR"
    php build/build.php premium --out="$OUT_DIR"
    echo "      Build complete."
else
    echo "[1/4] Skipping PHP build (--skip-build)."
    if [[ ! -d "$OUT_DIR" ]]; then
        echo "ERROR: --skip-build specified but '${OUT_DIR}' does not exist." >&2
        exit 1
    fi
fi

# --------------------------------------------------------------------------
# Step 2 — Verify required files are present
# --------------------------------------------------------------------------
echo ""
echo "[2/4] Verifying build artefact..."

REQUIRED_FILES=(
    "typeblock.php"
    "composer.json"
    "vendor/autoload.php"
    "src/BootstrapPremium.php"
)

MISSING=0
for f in "${REQUIRED_FILES[@]}"; do
    if [[ ! -e "${OUT_DIR}/${f}" ]]; then
        echo "  ERROR: Required file missing from build: ${f}" >&2
        MISSING=$((MISSING + 1))
    fi
done

if [[ $MISSING -gt 0 ]]; then
    echo "  Build verification failed — ${MISSING} file(s) missing." >&2
    exit 1
fi

echo "      Verification passed."

# --------------------------------------------------------------------------
# Step 3 — Create ZIP
# --------------------------------------------------------------------------
echo ""
echo "[3/4] Creating ZIP: ${ZIP_PATH}"

# Remove stale ZIP if present
[[ -f "$ZIP_PATH" ]] && rm "$ZIP_PATH"

# The plugin folder inside the ZIP must be named 'typeblock-premium' so WP
# extracts it into the correct wp-content/plugins/typeblock-premium/ path.
BUILD_PARENT="$(dirname "$OUT_DIR")"
BUILD_DIRNAME="$(basename "$OUT_DIR")"

(
    cd "$BUILD_PARENT"
    zip -r "$ZIP_PATH" "$BUILD_DIRNAME/" \
        --exclude "*.DS_Store" \
        --exclude "*/.git/*" \
        --exclude "*/node_modules/*" \
        --exclude "*/build/*" \
        --exclude "*/tests/*" \
        --exclude "*/.phpunit*"
)

ZIP_SIZE=$(du -sh "$ZIP_PATH" | cut -f1)
echo "      ZIP created: ${ZIP_FILENAME} (${ZIP_SIZE})"

# --------------------------------------------------------------------------
# Step 4 — SHA-256 checksum
# --------------------------------------------------------------------------
if [[ "$NO_CHECKSUM" == "false" ]]; then
    echo ""
    echo "[4/4] Generating SHA-256 checksum..."

    if command -v shasum &>/dev/null; then
        shasum -a 256 "$ZIP_PATH" > "$CHECKSUM_PATH"
    elif command -v sha256sum &>/dev/null; then
        sha256sum "$ZIP_PATH" > "$CHECKSUM_PATH"
    else
        echo "  [warn] Neither shasum nor sha256sum found — skipping checksum."
        NO_CHECKSUM=true
    fi

    if [[ "$NO_CHECKSUM" == "false" ]]; then
        CHECKSUM=$(cat "$CHECKSUM_PATH" | awk '{print $1}')
        echo "      SHA-256: ${CHECKSUM}"
        echo "      File   : ${CHECKSUM_PATH}"
    fi
else
    echo "[4/4] Skipping checksum (--no-checksum)."
fi

# --------------------------------------------------------------------------
# Summary
# --------------------------------------------------------------------------
echo ""
echo "============================================================"
echo "  Premium packaging complete"
echo "------------------------------------------------------------"
echo "  Plugin dir : ${OUT_DIR}"
echo "  ZIP file   : ${ZIP_PATH}"
if [[ "$NO_CHECKSUM" == "false" && -f "$CHECKSUM_PATH" ]]; then
    echo "  Checksum   : ${CHECKSUM_PATH}"
fi
echo "============================================================"
echo ""
echo "  Next steps:"
echo "    1. Test the ZIP by installing it on a staging WordPress site."
echo "    2. Upload builds/${ZIP_FILENAME} to typeblock.io distribution."
echo "    3. Update the update server version record to ${VERSION}."
echo ""
