# Freemius WordPress SDK (vendored)

This directory contains the **official Freemius WordPress SDK**, vendored for
veloom. It ships in **both editions**: Premium (paid plans, licensing, updates)
and Free (freemium mode — opt-in analytics + upgrade prompts, no paid features).
It is WordPress.org-compliant because Freemius keeps usage tracking strictly
opt-in.

- **Version:** 2.13.4 (from the official `Freemius/wordpress-sdk` repository).
- **Entry point:** `start.php` (defines `fs_dynamic_init()`), loaded on demand by
  `src/Freemius/FreemiusManager.php`.
- **License:** the SDK is a third-party component under its own license — see
  `LICENSE.txt` in this directory. Keep it intact.

## How veloom uses it

`FreemiusManager` (`src/Freemius/FreemiusManager.php`) `require`s `freemius/start.php`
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

`freemius/` is **not** listed in `PREMIUM_PATHS` — it ships in both the Free and
Premium builds. Do not add it to `PREMIUM_PATHS` (would strip it from Free) or to
`ALWAYS_EXCLUDE` (would strip it from both).
