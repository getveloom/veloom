# Releasing veloom

veloom ships as **two editions from one monorepo**:

- **veloom (Free)** — GPLv2, distributed on WordPress.org.
- **veloom Premium** — proprietary, distributed from veloom.co.

Both editions live together on the `development` branch. The Free and Premium
code is **separated at build time** by `build/build.php`, not by Git merges.

---

## Versioning

veloom uses **calendar-based monthly versioning**: `YYYY.M.PATCH`.

- First release under this scheme: `2026.9.0`.
- The version string must match in all of these places (kept in sync manually):
  - `veloom-free.php` — plugin header `Version:` and `define('VELOOM_VERSION', …)`
  - `veloom-premium.php` — same two spots
  - `readme.txt` — `Stable tag:` and the top `== Changelog ==` heading
  - `CHANGELOG.md` — top entry
  - `README.md` / `ROADMAP.md` (root) / `docs/product/ROADMAP.md` — "Current version"

Patch releases within a month bump the third segment (`2026.9.1`, `2026.9.2`, …).

---

## How the Free edition reaches `main` without Premium code

**Key point:** `main` does **not** receive a `git merge` from `development`. A merge
would drag the Premium source into `main`. Instead, `main` holds the **Free build
artefact** produced by stripping Premium code at build time.

### Branch model

| Branch | Contains | Purpose |
|---|---|---|
| `development` | Full monorepo (Free + Premium) | Day-to-day work, PR target |
| `main` | Free edition only (build output) | WordPress.org distribution source |

### The build strips Premium code

`php build/build.php free` copies the tree to `builds/veloom/` and removes every
Premium path listed in `PREMIUM_PATHS` (see `build/build.php`), including:

- `src/GraphQL`, `src/License`, `src/Observability`
- Premium CDN providers + `CdnPurgeManager` (Free keeps `CdnHeaderMiddleware`)
- Premium Multilingual providers (Free keeps `MultilingualProviderRegistry` + contracts)
- `src/Deployment`, `src/Developer`, `src/Editorial`, `src/Extensions`, `src/Studio`,
  `src/Syndication`, `src/AI`
- Premium Auth (JWT, scopes, IP ACL, audit log, multitenant), Redis/Memcached adapters,
  Redis SSE backend, media-optimization classes, premium SDK generators, and all
  Premium-only REST controllers
- `veloom-premium.php`, `src/BootstrapPremium.php`, `src/Bootstrap.php` (deprecated)

It then renames `veloom-free.php` → `veloom.php`, writes a Free-only `composer.json`,
runs `composer install --no-dev --optimize-autoloader`, and removes dev artefacts.

The Free build has been boot-verified: it contains no references to stripped Premium
classes on its boot path (see the release-hardening audit shipped in `2026.9.0`).

### Recommended release procedure (Option A — build-to-main)

1. Merge the release PR into `development` (as usual).
2. From `development`, run the Free build:
   ```bash
   composer install
   php build/build.php free --out=builds/veloom
   ```
3. Publish the **contents of `builds/veloom/`** to `main`. Two equivalent options:
   - **Squash-commit the artefact**: check out `main`, replace its contents with
     `builds/veloom/`, commit, and tag `2026.9.0`. `main` then mirrors exactly what
     WordPress.org ships — no Premium code, ever.
   - **Push straight to the WordPress.org SVN** `trunk` + `tags/2026.9.0` from the
     build output and skip storing it in `main` at all.
4. Tag the release on `development` too (`git tag 2026.9.0`) so the source that
   produced the build is traceable.

Because step 3 publishes the **stripped artefact** (not a branch merge), Premium code
can never leak into `main` or WordPress.org.

### Why not a plain `git merge development → main`?

A merge copies the whole tree, including `src/GraphQL`, `src/License`, the Premium
bootstrap, and `veloom-premium.php`. That would ship proprietary code under the GPLv2
WordPress.org listing — both a licensing problem and a leak of paid features. The
build-and-publish flow is the only correct path.

### Alternative — Option B (two repositories)

If you prefer `main` to stay a normal branch of the monorepo, keep the public Free
release in a **separate repository** and have CI push the `build/build.php free`
output there on each tag. Same stripping guarantee, different destination. Choose this
if the private monorepo should never be public at all.

---

## Pre-release checklist

- [ ] Version string synced across all files (see "Versioning" above)
- [ ] `composer test` green
- [ ] `composer lint` (phpcs) clean
- [ ] `php build/build.php free` and `php build/build.php premium` both succeed
- [ ] Free artefact contains no stripped Premium directories
- [ ] `CHANGELOG.md` top entry describes the release
- [ ] `readme.txt` `Stable tag` matches the plugin header
