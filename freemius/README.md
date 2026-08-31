# Freemius WordPress SDK (vendored) — drop-in location

This directory is the **vendored home of the official Freemius WordPress SDK**
for veloom Premium. It ships **only in the Premium build** (see
`build/build.php` → `PREMIUM_PATHS`) and is never included in the Free
(WordPress.org) package.

## Status: placeholder

The real SDK is **not yet committed**. `FreemiusManager` (`src/License/FreemiusManager.php`)
loads `freemius/start.php` only if it exists and `fs_dynamic_init()` becomes
available; until then the integration stays dormant and veloom Premium keeps
using its built-in `/api/licenses/*` contract. Nothing breaks in the meantime.

## How to vendor the real SDK

1. Create the veloom product in the Freemius dashboard and note the
   **plugin/module ID** and **public key**.
2. Obtain the official SDK, either:
   - the ZIP offered by the Freemius dashboard when you set up the product, or
   - the official repository: `Freemius/wordpress-sdk` (the SDK's entrypoint is
     `start.php`).
3. Replace the contents of this `freemius/` directory with the SDK so that
   **`freemius/start.php`** exists (plus the SDK's `includes/`, `assets/`,
   `templates/`, etc.). Keep the directory name `freemius/`.
4. Set the credentials in `wp-config.php` (see `docs/guides/WP_CONFIG_GUIDE.md`):

   ```php
   define('VELOOM_FS_ID',         '12345');
   define('VELOOM_FS_PUBLIC_KEY', 'pk_xxxxxxxxxxxxxxxxxxxxxxxxxxxxx');
   // Optional and secret — inject via env, never commit:
   // define('VELOOM_FS_SECRET_KEY', 'sk_...');
   ```

5. On the next premium boot, `FreemiusManager::boot()` will call
   `fs_dynamic_init()` and register the `veloom/premium_is_active` bridge so the
   REST premium gate (`Routes::wrapPremiumEndpoints()`) follows the Freemius
   license state automatically.

## Notes

- Do **not** add this directory to `ALWAYS_EXCLUDE` in `build/build.php` — that
  would strip it from Premium too. It is listed in `PREMIUM_PATHS`, which
  excludes it from the Free build only.
- The Freemius SDK is a third-party component under its own license; keep its
  license file intact when vendoring.
- `git` intentionally ignores the bulky SDK payload (see `.gitignore` entry) so
  the large vendor tree isn't committed to this repo; only this README and the
  placeholder loader are tracked. Drop the SDK in at deploy/build time.
