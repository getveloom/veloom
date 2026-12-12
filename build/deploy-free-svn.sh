#!/usr/bin/env bash
# =============================================================================
# veloom — Free edition WP.org SVN deployer
#
# Builds the Free plugin (or reuses an existing build), checks out the
# WordPress.org SVN repository, syncs the new code into trunk and the
# versioned tag, and commits everything in one step.
#
# Usage:
#   ./build/deploy-free-svn.sh [OPTIONS]
#
# Options:
#   --version=<ver>      Plugin version to deploy (default: read from veloom-free.php)
#   --svn-url=<url>      WP.org SVN URL (default: https://plugins.svn.wordpress.org/veloom)
#   --svn-dir=<dir>      Local SVN checkout directory (default: /tmp/veloom-svn)
#   --build-dir=<dir>    Built Free plugin directory (default: builds/veloom)
#   --skip-build         Skip the PHP build step (use existing build-dir)
#   --dry-run            Do everything except 'svn commit' — inspect before pushing
#   --username=<user>    SVN username  (or set env var SVN_USERNAME)
#   --password=<pass>    SVN password  (or set env var SVN_PASSWORD)
#
# What this script does:
#   1. Optionally builds the Free edition via build/build.php
#   2. Checks out the WP.org SVN repository (trunk + tags) sparsely
#   3. Syncs the build artefact into svn/trunk/ using rsync
#   4. Creates a versioned tag (tags/<version>/) as a copy of trunk
#   5. Stages all changes with 'svn add --force' and 'svn delete' for removals
#   6. Commits trunk and the new tag with a standardised commit message
#
# Requirements:
#   php, composer, svn, rsync
#
# Environment variables (alternative to --username / --password):
#   SVN_USERNAME    WP.org SVN username
#   SVN_PASSWORD    WP.org SVN password (consider using ~/.subversion/auth instead)
#
# Example (dry run first, then live):
#   ./build/deploy-free-svn.sh --version=1.2.0 --dry-run
#   ./build/deploy-free-svn.sh --version=1.2.0 --username=veloom --password=secret
# =============================================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"

# --------------------------------------------------------------------------
# Defaults
# --------------------------------------------------------------------------
VERSION=""
SVN_URL="https://plugins.svn.wordpress.org/veloom"
SVN_DIR="/tmp/veloom-svn"
BUILD_DIR="${ROOT_DIR}/builds/veloom"
SKIP_BUILD=false
DRY_RUN=false
SVN_USERNAME="${SVN_USERNAME:-}"
SVN_PASSWORD="${SVN_PASSWORD:-}"

# --------------------------------------------------------------------------
# Argument parsing
# --------------------------------------------------------------------------
for arg in "$@"; do
    case "$arg" in
        --version=*)   VERSION="${arg#*=}" ;;
        --svn-url=*)   SVN_URL="${arg#*=}" ;;
        --svn-dir=*)   SVN_DIR="${arg#*=}" ;;
        --build-dir=*) BUILD_DIR="${arg#*=}" ;;
        --skip-build)  SKIP_BUILD=true ;;
        --dry-run)     DRY_RUN=true ;;
        --username=*)  SVN_USERNAME="${arg#*=}" ;;
        --password=*)  SVN_PASSWORD="${arg#*=}" ;;
        *) echo "Unknown option: $arg" >&2; exit 1 ;;
    esac
done

# --------------------------------------------------------------------------
# Resolve version
# --------------------------------------------------------------------------
if [[ -z "$VERSION" ]]; then
    ENTRY_FILE="${ROOT_DIR}/veloom-free.php"
    if [[ ! -f "$ENTRY_FILE" ]]; then
        ENTRY_FILE="${ROOT_DIR}/veloom.php"
    fi
    if [[ -f "$ENTRY_FILE" ]]; then
        VERSION=$(grep -m1 'Version:' "$ENTRY_FILE" | sed 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')
    fi
    if [[ -z "$VERSION" ]]; then
        echo "ERROR: Could not determine version. Pass --version=x.y.z or ensure Version: header exists in plugin entry file." >&2
        exit 1
    fi
fi

# --------------------------------------------------------------------------
# SVN auth flags
# --------------------------------------------------------------------------
SVN_AUTH_FLAGS=()
if [[ -n "$SVN_USERNAME" ]]; then
    SVN_AUTH_FLAGS+=(--username "$SVN_USERNAME")
fi
if [[ -n "$SVN_PASSWORD" ]]; then
    SVN_AUTH_FLAGS+=(--password "$SVN_PASSWORD" --no-auth-cache)
fi

# --------------------------------------------------------------------------
# Banner
# --------------------------------------------------------------------------
echo ""
echo "============================================================"
echo "  veloom — Free Edition WP.org SVN Deployer"
echo "============================================================"
echo "  Version    : ${VERSION}"
echo "  SVN URL    : ${SVN_URL}"
echo "  SVN dir    : ${SVN_DIR}"
echo "  Build dir  : ${BUILD_DIR}"
echo "  Dry run    : ${DRY_RUN}"
echo "============================================================"
echo ""

# --------------------------------------------------------------------------
# Pre-flight checks
# --------------------------------------------------------------------------
for cmd in php composer svn rsync; do
    if ! command -v "$cmd" &>/dev/null; then
        echo "ERROR: '${cmd}' is required but not installed." >&2
        exit 1
    fi
done

# --------------------------------------------------------------------------
# Step 1 — Build Free edition
# --------------------------------------------------------------------------
if [[ "$SKIP_BUILD" == "false" ]]; then
    echo "[1/6] Building Free edition..."
    cd "$ROOT_DIR"
    php build/build.php free --out="$BUILD_DIR"
    echo "      Build complete."
else
    echo "[1/6] Skipping build (--skip-build)."
    if [[ ! -d "$BUILD_DIR" ]]; then
        echo "ERROR: --skip-build specified but '${BUILD_DIR}' does not exist." >&2
        exit 1
    fi
fi

# --------------------------------------------------------------------------
# Step 2 — Verify build artefact
# --------------------------------------------------------------------------
echo ""
echo "[2/6] Verifying build artefact..."

REQUIRED_FILES=("veloom.php" "readme.txt" "composer.json" "vendor/autoload.php")
MISSING=0
for f in "${REQUIRED_FILES[@]}"; do
    if [[ ! -e "${BUILD_DIR}/${f}" ]]; then
        echo "  ERROR: Required file missing: ${f}" >&2
        MISSING=$((MISSING + 1))
    fi
done
if [[ $MISSING -gt 0 ]]; then
    echo "  Build verification failed — ${MISSING} file(s) missing." >&2
    exit 1
fi

# Verify readme.txt has Stable tag matching the version being deployed
STABLE_TAG=$(grep -m1 'Stable tag:' "${BUILD_DIR}/readme.txt" | sed 's/.*Stable tag:[[:space:]]*//' | tr -d '[:space:]')
if [[ "$STABLE_TAG" != "$VERSION" ]]; then
    echo ""
    echo "  WARNING: readme.txt Stable tag (${STABLE_TAG}) does not match deploy version (${VERSION})."
    echo "           Update 'Stable tag: ${VERSION}' in readme.txt before deploying."
    echo ""
    read -r -p "  Continue anyway? [y/N] " CONFIRM
    if [[ "$CONFIRM" != "y" && "$CONFIRM" != "Y" ]]; then
        echo "  Aborting."
        exit 1
    fi
fi

echo "      Verification passed (Stable tag: ${STABLE_TAG})."

# --------------------------------------------------------------------------
# Step 3 — Checkout / update SVN working copy
# --------------------------------------------------------------------------
echo ""
echo "[3/6] Preparing SVN working copy at: ${SVN_DIR}"

if [[ -d "${SVN_DIR}/.svn" ]]; then
    echo "      Updating existing SVN checkout..."
    svn update "${SVN_AUTH_FLAGS[@]}" "$SVN_DIR" 2>&1 | sed 's/^/      /'
else
    echo "      Checking out SVN repository (trunk + tags, sparse)..."
    mkdir -p "$SVN_DIR"
    svn checkout "${SVN_AUTH_FLAGS[@]}" \
        --depth immediates \
        "$SVN_URL" "$SVN_DIR" 2>&1 | sed 's/^/      /'

    # Expand trunk and tags to full depth
    svn update "${SVN_AUTH_FLAGS[@]}" --set-depth infinity \
        "${SVN_DIR}/trunk" 2>&1 | sed 's/^/      /'
    svn update "${SVN_AUTH_FLAGS[@]}" --set-depth immediates \
        "${SVN_DIR}/tags" 2>&1 | sed 's/^/      /'
fi

# --------------------------------------------------------------------------
# Step 4 — Sync build artefact into trunk
# --------------------------------------------------------------------------
echo ""
echo "[4/6] Syncing build into trunk..."

TRUNK_DIR="${SVN_DIR}/trunk"
mkdir -p "$TRUNK_DIR"

# rsync: copy build → trunk, deleting files that no longer exist in the build.
# Exclude SVN metadata and OS noise.
rsync -rlc --delete \
    --exclude='.svn' \
    --exclude='.DS_Store' \
    --exclude='*.log' \
    "${BUILD_DIR}/" "${TRUNK_DIR}/"

echo "      rsync complete."

# Stage new files (svn add) and flag deleted files (svn delete)
echo "      Staging SVN changes..."

# Add any untracked files
svn status "$TRUNK_DIR" | grep '^?' | awk '{print $2}' | while read -r f; do
    svn add --force "$f" 2>&1 | sed 's/^/        /'
done

# Remove files tracked by SVN that no longer exist on disk
svn status "$TRUNK_DIR" | grep '^!' | awk '{print $2}' | while read -r f; do
    svn delete "$f" 2>&1 | sed 's/^/        /'
done

# Show diff summary
SVN_CHANGES=$(svn status "$TRUNK_DIR" | grep -v '^$' | wc -l | tr -d ' ')
echo "      ${SVN_CHANGES} file(s) changed in trunk."

# --------------------------------------------------------------------------
# Step 4b — Sync plugin assets (icon, banner, screenshots) into SVN assets/
# --------------------------------------------------------------------------
# WordPress.org serves the plugin icon, banner, and screenshots from the
# SVN-level assets/ directory — NOT from trunk/. Only ship the WP.org-facing
# asset files: icon.svg, icon-*.png, banner-*.jpg/png, screenshot-*.png/jpg.
echo ""
echo "[4b/6] Syncing WP.org assets into assets/..."
ASSETS_SVN_DIR="${SVN_DIR}/assets"
mkdir -p "$ASSETS_SVN_DIR"
rsync -rlc \
    --exclude='.svn' \
    --exclude='.DS_Store' \
    --include='icon.svg' \
    --include='icon-*.png' \
    --include='banner-*.png' \
    --include='banner-*.jpg' \
    --include='screenshot-*.png' \
    --include='screenshot-*.jpg' \
    --exclude='*' \
    "${ROOT_DIR}/assets/" "${ASSETS_SVN_DIR}/"
svn status "$ASSETS_SVN_DIR" | grep '^?' | awk '{print $2}' | while read -r f; do
    svn add --force "$f" 2>&1 | sed 's/^/        /'
done
ASSET_CHANGES=$(svn status "$ASSETS_SVN_DIR" | grep -v '^$' | wc -l | tr -d ' ')
echo "      ${ASSET_CHANGES} asset file(s) staged in assets/."

# --------------------------------------------------------------------------
# Step 5 — Create versioned tag
# --------------------------------------------------------------------------
echo ""
echo "[5/6] Creating SVN tag: tags/${VERSION}"

TAG_URL="${SVN_URL}/tags/${VERSION}"
TRUNK_URL="${SVN_URL}/trunk"

# Check if the tag already exists
if svn info "${SVN_AUTH_FLAGS[@]}" "$TAG_URL" &>/dev/null 2>&1; then
    echo "      Tag tags/${VERSION} already exists — skipping tag creation."
    echo "      To overwrite, delete the tag first:"
    echo "        svn delete ${TAG_URL} -m 'Remove stale tag'"
    SKIP_TAG=true
else
    SKIP_TAG=false
fi

# --------------------------------------------------------------------------
# Step 6 — Commit
# --------------------------------------------------------------------------
echo ""
echo "[6/6] Committing to WP.org SVN..."

COMMIT_MSG="Release ${VERSION}"
SVN_COMMIT_FLAGS=("${SVN_AUTH_FLAGS[@]}" -m "$COMMIT_MSG")

if [[ "$DRY_RUN" == "true" ]]; then
    echo ""
    echo "  *** DRY RUN — no commit will be made ***"
    echo ""
    echo "  Would commit trunk with message: '${COMMIT_MSG}'"
    if [[ "$SKIP_TAG" == "false" ]]; then
        echo "  Would copy trunk → tags/${VERSION}"
    fi
    echo ""
    echo "  SVN status summary:"
    svn status "$TRUNK_DIR" | head -30 | sed 's/^/    /'
    echo ""
    echo "  Re-run without --dry-run to push live."
else
    # Commit trunk
    svn commit "${SVN_COMMIT_FLAGS[@]}" "$TRUNK_DIR" 2>&1 | sed 's/^/      /'

    # Create the versioned tag by copying trunk on the server (atomic, no re-upload)
    if [[ "$SKIP_TAG" == "false" ]]; then
        svn copy "${SVN_AUTH_FLAGS[@]}" \
            "$TRUNK_URL" \
            "$TAG_URL" \
            -m "Tag ${VERSION}" 2>&1 | sed 's/^/      /'
        echo "      Tag created: ${TAG_URL}"
    fi

    echo ""
    echo "============================================================"
    echo "  SVN deployment complete"
    echo "------------------------------------------------------------"
    echo "  Version : ${VERSION}"
    echo "  Trunk   : ${TRUNK_URL}"
    echo "  Tag     : ${TAG_URL}"
    echo "============================================================"
    echo ""
    echo "  WP.org processes new releases within a few minutes."
    echo "  Check plugin status at: https://wordpress.org/plugins/veloom/"
    echo ""
fi
