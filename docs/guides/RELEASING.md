# Releasing veloom

veloom ships as **one open-source codebase** under **AGPL-3.0-or-later**. Two
distributions are built locally from it:

- **veloom (Free)** — premium paths stripped, distributed on WordPress.org.
- **veloom Premium** — full source, distributed directly from veloom.co.

There is **one entry file** (`veloom.php`). `build/build.php` generates the
free (WordPress.org) and premium packages locally by copying the source tree
and stripping the premium paths (`PREMIUM_PATHS`) for the free build.

---

## The build model (how the split happens)

`build/build.php` produces both editions locally:

- **`composer build:free` / `zip:free`** — copies the source tree, removes
  `PREMIUM_PATHS`, and runs a fresh `composer install --no-dev`. The resulting
  ZIP is what gets submitted to WordPress.org.
- **`composer build:premium` / `zip:premium`** — full source, no strip. This is
  the complete (premium) package distributed from veloom.co.

### Runtime edition detection

`veloom.php` detects its edition at runtime by the **physical presence of a
premium sentinel** that the free build strips:

```php
define('VELOOM_PREMIUM_LOADED', is_readable(__DIR__ . '/src/BootstrapPremium.php'));
define('VELOOM_EDITION', VELOOM_PREMIUM_LOADED ? 'premium' : 'free');
```

When `src/BootstrapPremium.php` exists → Premium package → boot `BootstrapPremium`
+ `LicenseManager`. When it has been stripped → Free package → boot
`BootstrapFree` only. Every premium reference in the entry file (activation table
creation, deactivation cron clearing, the premium boot) is guarded by
`if (VELOOM_PREMIUM_LOADED)`, so no premium class is ever referenced at runtime
in the free package (whose premium files are gone).

This is more robust than a hard-coded constant: the edition can never disagree
with what actually shipped.

---

## Versioning

veloom uses **hybrid versioning**: SemVer (`Major.Minor.Patch`) in code; a quarterly CalVer label (`YYYY.Q`) shown in the admin dashboard.

- `VELOOM_VERSION` — SemVer string (e.g. `1.0.0-beta.1`, `1.1.0`, `2.0.0`). Used in the plugin header, update checks, and User-Agent strings.
- `VELOOM_MARKETING_VERSION` — quarterly CalVer label (e.g. `2026.4`, `2027.1`). Shown as a pill badge in the admin dashboard header only.

Increment rules:
- **Major** (`2.0.0`): breaking changes in the JSON API structure that force frontend updates.
- **Minor** (`1.1.0`): quarterly feature releases — bump `VELOOM_MARKETING_VERSION` alongside.
- **Patch** (`1.0.1`): bugfixes and hotfixes, no API changes.
- **Stable** (`1.0.0`, `1.1.0`): `Major.Minor.Patch` only.

The version string must match in all of these places (kept in sync manually):
  - `veloom.php` — plugin header `Version:`, `define('VELOOM_VERSION', …)`, and `define('VELOOM_MARKETING_VERSION', …)`
  - `readme.txt` — `Stable tag:` and the top `== Changelog ==` heading
  - `CHANGELOG.md` — top entry
  - `package.json` — `"version"`
  - `README.md` / `docs/product/ROADMAP.md` — "Current version"

> **Rule: version strings change ONLY on release branches — never on
> `development`.** Feature and fix PRs merged into `development` must leave every
> version string untouched (`development` stays on the last released version).
> The bump across all the files listed above happens exclusively on the
> `release/X.Y.Z` branch as part of finalizing the release. This keeps
> `development` from ever advertising a version that has not actually shipped,
> and keeps each version bump isolated to a single release commit that flows into
> `main` via the release PR.

---

## Branch model (standard git-flow)

`main` is the **production branch** and holds the **complete source code**. `development` is where features are
merged day to day. Releases reach `main` **only through a dedicated release
branch, via pull request** — never a direct `development → main` merge.

| Branch | Contains | Purpose |
|---|---|---|
| `development` | Full code | Day-to-day work, feature-PR target |
| `release/X.Y.Z` | Snapshot of `development` for a release | Version bump, changelog, release fixes; PR'd into `main` |
| `main` | Full code — production | Stable production, tags/releases |

> **Rule:** never merge `development` straight into `main`. Always cut a
> `release/X.Y.Z` branch from `development`, finalize the release on it, and open
> a PR into `main`. This keeps `main` a clean sequence of release merges.

| Distribution | Source | Destination |
|---|---|---|
| **Free** (public, AGPL) | `composer zip:free` → `builds/veloom-<version>.zip` | WordPress.org (SVN) |
| **Premium** (paid distribution of the same AGPL code) | `composer zip:premium` → `builds/veloom-premium-<version>.zip` | veloom.co customers |

---

## Building the packages

```bash
composer install
composer zip:free      # → builds/veloom-<version>.zip (premium paths stripped)
composer zip:premium   # → builds/veloom-premium-<version>.zip (full source)
```

### Strip verification

`build/build.php free` strips the premium paths locally. `composer smoke`
(`tests/smoke-free-build.php`) is the safety net for this model:
it copies the source minus the `PREMIUM_PATHS` paths, regenerates the
autoloader, and boots the real `veloom.php` entry — asserting the generated free
build does **not** fatal (e.g. from a free-shipped class resolving a stripped
premium class). It then boots the full source as premium in a subprocess. The
normal PHPUnit suite runs full source and cannot catch strip-induced fatals, so
`composer smoke` must pass before every release.

---

## Release procedure

1. Merge all feature PRs into `development` (as usual).
2. **Cut a release branch** from `development`: `git checkout -b release/1.0.0`.
   Do the version bump, changelog finalization, and any release-only fixes here.
3. Run the pre-release checklist below on the release branch.
4. **Promote to production via PR:** open a pull request `release/1.0.0 → main`
   and merge it. `main` now holds the complete, released production code. Never
   merge `development` directly into `main`.
5. **Tag** the release on `main`: `git tag 1.0.0 && git push origin 1.0.0`.
6. **Build + deploy the free package to WordPress.org:**
   ```bash
   composer zip:free     # → builds/veloom-<version>.zip
   # deploy to WP.org SVN (see build/deploy-free-svn.sh) or upload in the
   # WordPress.org plugin dashboard
   ```
7. **Build + distribute the premium package** from veloom.co:
   ```bash
   composer zip:premium  # → builds/veloom-premium-<version>.zip
   # upload to the veloom.co customer download area; the self-hosted update
   # checker (veloom.co/api/updates/veloom-premium) serves it to customers
   ```
8. Cut a GitHub Release for the tag (notes) for changelog/history.

---

## Pre-release checklist

- [ ] Version string synced across all files (see "Versioning" above)
- [ ] `composer test` green (619+ tests, PHP 8.3 / 8.4 / 8.5)
- [ ] `composer lint` (phpcs) clean
- [ ] `composer smoke` passes (generated free build boots; premium build boots)
- [ ] `composer zip:free` succeeds and the ZIP's top-level folder is `veloom/`
- [ ] `PREMIUM_PATHS` in `build/build.php` is up to date
- [ ] `CHANGELOG.md` top entry describes the release
- [ ] `readme.txt` `Stable tag` matches the plugin header
