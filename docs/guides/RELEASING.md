# Releasing veloom

veloom ships as **two editions from one monorepo**:

- **veloom (Free)** — GPLv2, distributed on WordPress.org.
- **veloom Premium** — proprietary, distributed from veloom.co.

Both editions live together in the repository (`main` = production, `development`
= active development). The Free and Premium code is **separated at build time**
by `build/build.php`, not by Git branches. WordPress.org is served over **SVN**,
completely separate from Git.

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

## Branch model (standard git-flow)

`main` is the **production branch** and holds the **complete production code**
(Free + Premium + the vendored Freemius SDK). `development` is where features are
merged day to day. Releases reach `main` **only through a dedicated release
branch, via pull request** — never a direct `development → main` merge.

| Branch | Contains | Purpose |
|---|---|---|
| `development` | Full code (Free + Premium) | Day-to-day work, feature-PR target |
| `release/X.Y.Z` | Snapshot of `development` for a release | Version bump, changelog, release fixes; PR'd into `main` |
| `main` | Full code (Free + Premium) — production | Stable production, tags/releases |

> **Rule:** never merge `development` straight into `main`. Always cut a
> `release/X.Y.Z` branch from `development`, finalize the release on it, and open
> a PR into `main`. This keeps `main` a clean sequence of release merges.

### Why it's safe for `main` to contain Premium

The private Git repository never ships to anyone. **WordPress.org is served only
over SVN**, and we push the **stripped Free build artefact** to that SVN — never
`main`, never a Git branch. Because the public Free distribution comes from the
artefact (not from `main`), it is impossible for Premium code to reach
WordPress.org even though `main` contains it.

| Distribution | Source | Destination |
|---|---|---|
| **Free** (public, GPLv2) | `php build/build.php free` artefact (Premium stripped) | WordPress.org **SVN** |
| **Premium** (paid, proprietary) | `php build/build.php premium` artefact | **Freemius** dashboard upload |

### The build strips Premium code (Free artefact)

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

### Release procedure

1. Merge all feature PRs into `development` (as usual).
2. **Cut a release branch** from `development`: `git checkout -b release/2026.9.0`.
   Do the version bump, changelog finalization, and any release-only fixes here.
3. Run the pre-release checklist below on the release branch.
4. **Promote to production via PR:** open a pull request `release/2026.9.0 → main`
   and merge it. `main` now holds the complete, released production code. Never
   merge `development` directly into `main`.
5. **Tag** the release on `main`: `git tag 2026.9.0 && git push origin 2026.9.0`.
6. **Publish the Free edition to WordPress.org (SVN only):**
   ```bash
   composer install
   composer zip:free                   # → builds/veloom/  +  builds/veloom-<version>.zip
   # copy builds/veloom/ into the WordPress.org SVN checkout:
   #   trunk/  and  tags/2026.9.0/    (or unzip the .zip there)
   svn ci -m "veloom 2026.9.0"
   ```
   Only the **stripped artefact** goes to SVN — never `main`, never a Git branch.
7. **Publish the Premium edition to Freemius** — automated via CI (see below), or manually:
   ```bash
   composer zip:premium                # → builds/veloom-premium-<version>.zip (incl. Freemius SDK)
   # upload builds/veloom-premium-<version>.zip in the Freemius dashboard
   ```
   (Or `composer zip:all` to build + zip both editions in one go.)
8. Cut a GitHub Release for the tag (notes + optional artefact) for changelog/history.

### Automated Freemius deploy (CI)

`.github/workflows/freemius-deploy.yml` builds the Premium ZIP and deploys it to
Freemius **when a GitHub Release is published** (or manually via *Actions → Deploy
Premium to Freemius → Run workflow*, where you pick `pending` / `beta` / `released`
and an optional sandbox run).

It uses the [buttonizer/freemius-deploy](https://github.com/marketplace/actions/deploy-on-freemius)
action. New uploads land in **pending** mode by default — you still promote them
in the Freemius dashboard, so an accidental release is not possible.

Required repository **secrets** (Settings → Secrets and variables → Actions):

| Secret | Value |
| :--- | :--- |
| `FREEMIUS_DEV_ID` | Developer ID (Freemius dashboard) |
| `FREEMIUS_PLUGIN_ID` | Product ID (e.g. `38183`) |
| `FREEMIUS_PLUGIN_SLUG` | Product slug (e.g. `veloom-premium`) |
| `FREEMIUS_PUBLIC_KEY` | Public key (`pk_…`) |
| `FREEMIUS_SECRET_KEY` | **Secret** key (`sk_…`) — store as a secret only; never commit it |

> The Freemius **secret key** is only ever used here, injected from GitHub
> Secrets at runtime. It must never appear in the plugin, the repo, or logs.

Because WordPress.org is fed the **stripped Free artefact over SVN** — not `main` —
Premium code can never reach the public listing even though `main` contains it.

### Never push `main` (or any Git branch) to WordPress.org SVN

`main` contains `src/GraphQL`, `src/License`, `veloom-premium.php`, the Premium
bootstrap, and the vendored Freemius SDK. Publishing that to the GPLv2 WordPress.org
listing would be both a licensing violation and a leak of paid features. The public
Free channel is **always** the `build/build.php free` artefact via SVN.

---

## Pre-release checklist

- [ ] Version string synced across all files (see "Versioning" above)
- [ ] `composer test` green
- [ ] `composer lint` (phpcs) clean
- [ ] `php build/build.php free` and `php build/build.php premium` both succeed
- [ ] Free artefact contains no stripped Premium directories
- [ ] `CHANGELOG.md` top entry describes the release
- [ ] `readme.txt` `Stable tag` matches the plugin header
