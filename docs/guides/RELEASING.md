# Releasing veloom

veloom is fully open-source under **AGPL-3.0-or-later**. There is one codebase,
one distribution, and one release track.

---

## Build

```bash
composer install
php build/build.php --zip
# → builds/veloom-<version>.zip  (ready for WordPress.org)
```

The build script copies the source tree (minus dev tooling), runs
`composer install --no-dev`, and packages everything into a ZIP with
`veloom/` as the top-level folder.

---

## Versioning

SemVer (`Major.Minor.Patch`) in code; a quarterly CalVer label (`YYYY.Q`)
shown in the admin dashboard.

- `VELOOM_VERSION` — SemVer string. Used in plugin header, update checks, User-Agent.
- `VELOOM_MARKETING_VERSION` — CalVer label (e.g. `2026.4`). Admin dashboard only.

Increment rules:
- **Major** (`2.0.0`): breaking JSON API changes.
- **Minor** (`1.1.0`): quarterly feature releases; bump `VELOOM_MARKETING_VERSION`.
- **Patch** (`1.0.1`): bugfixes, no API changes.

Version strings must be synced across:
- `veloom.php` — plugin header `Version:` and `define('VELOOM_VERSION', …)`
- `readme.txt` — `Stable tag:` and top changelog entry
- `CHANGELOG.md` — top entry
- `package.json` — `"version"`
- `README.md` / `docs/product/ROADMAP.md` — "Current version"

> **Rule:** version strings change ONLY on release branches, never on `development`.

---

## Branch model

| Branch | Purpose |
|---|---|
| `development` | Day-to-day work, feature-PR target |
| `release/X.Y.Z` | Version bump + changelog; PR'd into `main` |
| `main` | Production — tags and releases |

Never merge `development` directly into `main`. Always use a `release/X.Y.Z` branch.

---

## Release procedure

1. Merge all feature PRs into `development`.
2. `git checkout -b release/1.0.1` from `development`.
3. Bump version across all files listed above.
4. Update `CHANGELOG.md` top entry.
5. Run pre-release checklist.
6. Open PR `release/1.0.1 → main`, merge.
7. Tag: `git tag 1.0.1 && git push origin 1.0.1`.
8. Build ZIP: `php build/build.php --zip` → `builds/veloom-1.0.1.zip`.
9. Submit ZIP to WordPress.org SVN (`build/deploy-free-svn.sh`).
10. Create GitHub Release with release notes.

---

## Pre-release checklist

- [ ] Version synced across all files
- [ ] `composer test` green (PHP 8.3 / 8.4 / 8.5)
- [ ] `composer lint` (phpcs) — 0 errors
- [ ] `composer analyse` (PHPStan level 7) — clean
- [ ] `php tests/smoke-free-build.php` passes
- [ ] `php build/build.php --zip` succeeds
- [ ] `CHANGELOG.md` top entry describes the release
- [ ] `readme.txt` `Stable tag` matches plugin header
