# Freemius WordPress SDK (vendored)

This directory contains the **official Freemius WordPress SDK**, vendored for
veloom Premium. It ships **only in the Premium build** (see `build/build.php` →
`PREMIUM_PATHS`) and is never included in the Free (WordPress.org) package.

- **Version:** 2.13.4 (from the official `Freemius/wordpress-sdk` repository).
- **Entry point:** `start.php` (defines `fs_dynamic_init()`), loaded on demand by
  `src/License/FreemiusManager.php`.
- **License:** the SDK is a third-party component under its own license — see
  `LICENSE.txt` in this directory. Keep it intact.

## How veloom uses it

`FreemiusManager` (`src/License/FreemiusManager.php`) `require`s `freemius/start.php`
and calls `fs_dynamic_init()` with the `VELOOM_FS_*` constants, then bridges the
Freemius license state into veloom's premium gate via the `veloom/premium_is_active`
filter. It stays dormant until `VELOOM_FS_ID` + `VELOOM_FS_PUBLIC_KEY` are set
(see `docs/guides/WP_CONFIG_GUIDE.md`), so the plugin keeps working (built-in
contract) before the Freemius product is live.

## Updating the SDK

To bump the vendored SDK, replace this directory's runtime files from the
official repository at the desired tag, keeping the same layout
(`start.php`, `require.php`, `config.php`, `index.php`, `includes/`, `assets/`,
`languages/`, `templates/`, `LICENSE.txt`). Development-only tooling from the SDK
repo (`.github/`, `gulptasks/`, `patches/`, `package*.json`, `.phpstan/`, tests)
is intentionally **not** vendored — only the runtime is shipped.

## Build note

`freemius/` is listed in `PREMIUM_PATHS` (excluded from the Free build only).
Do **not** add it to `ALWAYS_EXCLUDE` — that would strip it from Premium too.
