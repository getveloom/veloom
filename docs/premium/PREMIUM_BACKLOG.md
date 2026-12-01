# veloom Premium — Release Backlog

Status of the Premium edition as of `1.0.0-beta.2`.

> **Verdict: Premium is NOT release-ready.** The client-side licensing code is
> complete and well-built, but the commercial infrastructure behind it does not
> exist yet. A customer today can **neither buy nor activate** Premium. Premium
> therefore stays in `development` and is stripped from every public release by
> `build/build.php free`. The `1.0.0-beta.1` public release ships the **Free edition
> only**.

This document lists everything that must be built before Premium can ship.

---

## Current state — what already exists (client-side, in-plugin)

These pieces are implemented and look production-grade, but they all depend on a
server that does not exist yet.

| Component | File | State |
| :--- | :--- | :--- |
| License activation / deactivation / validation | `src/License/LicenseManager.php` | ✅ Implemented (client-side) |
| License admin UI (enter key, activate, deactivate, status card) | `src/Settings/LicenseSettingsPage.php` | ✅ Implemented |
| Per-request feature gating (HTTP 402 when no license) | `src/API/Routes.php` → `wrapPremiumEndpoints()` | ✅ Implemented |
| Update-checker wiring | `veloom-premium.php` | ✅ Client-side wired |
| Daily re-validation cron | `LicenseManager::scheduleDailyCheck()` | ✅ Implemented |

---

## Blockers — must be built before Premium can ship

### 🔴 B1 — No purchase / checkout flow (missing entirely)

There is **no way to buy Premium** anywhere in the codebase. No checkout, no
pricing, no payment integration (Stripe / WooCommerce / EDD / Freemius / Paddle).
The only "purchase" references are marketing links to `veloom.co/#pricing` — a
page for which no code exists.

**What's needed** (licensing backend decision reopened after the Freemius removal):
- A commerce system that sells license keys. The Freemius MoR option was
  removed with the open-source (AGPL) transition; the remaining paths are a
  self-hosted license server (the existing veloom.co `/api/licenses/*`
  endpoints already coded in `LicenseManager`) plus a payment provider
  (Stripe / Paddle / WooCommerce / EDD), or a hosted MoR such as Paddle /
  Lemon Squeezy.
- A pricing page and plan definitions matching the plan allowlist already coded
  in `LicenseManager::isPremiumActive()` — public tiers **Solo** / **Studio** /
  **Scale** (slugs `solo` / `studio` / `scale`); `lifetime` / `developer` kept
  internal-only.
- An in-plugin upgrade CTA that deep-links into the real checkout.

### 🔴 B2 — No licensing server (endpoint is a placeholder)

`LicenseManager` calls `https://veloom.co/api/licenses/{activate,deactivate,validate}`
(`src/License/LicenseManager.php`, `API_BASE` constant). **No server serves these
endpoints.** Consequently:
- Every activation attempt fails with *"Could not connect to the veloom licensing
  server."*
- Because a license can never become active, the gating in
  `Routes::wrapPremiumEndpoints()` locks **every** Premium endpoint behind HTTP
  402 permanently → Premium is not just unsellable, it is unusable.

**What's needed:**
- A licensing API implementing `activate`, `deactivate`, `validate` with:
  - key issuance tied to a purchase,
  - per-site activation slots (`activations_used` / `activations_allowed` are
    already consumed by the UI status card),
  - plan + expiry (`plan`, `expires_at`, `valid` are already consumed by the client),
  - revocation support (the daily cron already re-validates).
- The response contract must match what the client already expects (see
  `LicenseManager::activate()` / `getCachedStatus()` and the status card in
  `LicenseSettingsPage::renderStatusCard()`).

### 🟠 B3 — No update server (endpoint is a placeholder)

The update checker in `veloom-premium.php` queries
`https://veloom.co/api/updates/veloom-premium` (also declared as `Update URI`
in the plugin header and `update_uri` in `composer.json`). No server serves it,
so Premium would never receive updates. `download_url` also defaults to an empty
string, so even a responding server must serve a real signed package.

**What's needed:**
- An update API returning `{version, download_url, details_url, tested, requires,
  requires_php}` and gated on a valid license.
- A build/release pipeline that publishes the Premium ZIP to that endpoint.

### 🟠 B4 — Zero tests for the commercial chain

There are **no tests** for `LicenseManager`, `LicenseSettingsPage`, or the
`Routes` license gating. Coverage of the monetisation path is 0%.

**What's needed:**
- Unit tests for `LicenseManager`: activate success/failure, offline handling,
  cache TTL + stale grace period, plan allowlist, encrypt/decrypt round-trip.
- Tests for `LicenseSettingsPage` activate/deactivate handlers (nonce, capability,
  transient feedback).
- Tests for `Routes::wrapPremiumEndpoints()`: 402 when inactive, pass-through when
  active, Free routes never gated.

---

## Cleanup / smaller items

### ✅ C1 — Dead code: `BaseController::premiumGate()` — RESOLVED

`src/API/Controllers/BaseController.php` previously defined a fully-implemented
`premiumGate()` permission callback that **no controller called**. The active
gate is `Routes::wrapPremiumEndpoints()`, which wraps every Premium `/veloom/v1`
route centrally and returns HTTP 402 when the license is inactive.

**Resolution:** `premiumGate()` was removed. `Routes::wrapPremiumEndpoints()` is
now the single, tested gating path (see `tests/Unit/API/RoutesGateTest.php`).
`BearerTokenAuthenticator::checkIp()` — originally added for `premiumGate()` —
was kept as a general-purpose public method.

### 🟡 C2 — License key storage is obfuscation, not encryption

`LicenseManager::encrypt()/decrypt()` use XOR + base64 keyed off `wp_salt('auth')`.
The code itself documents this as *"Lightweight obfuscation — not a security
mechanism."* This is acceptable **only** because real enforcement must live
server-side (B2). Revisit once the licensing server exists; do not treat the
stored key as secret.

### 🟡 C3 — Placeholder domain hardcoded throughout

`veloom.co` is hardcoded in `LicenseManager` (API base), `veloom-premium.php`
(update URI + changelog fallback), `composer.json` (`update_uri`), and
`LicenseSettingsPage` (pricing link). Once the real endpoints exist, confirm
these URLs or move them behind a filter/constant for environment overrides.

---

## Definition of Done for Premium release-readiness

Premium may be considered for a public release only when **all** of the following hold:

- [ ] B1 — A customer can complete a purchase and receive a working license key.
- [ ] B2 — The licensing server serves `activate`/`deactivate`/`validate` and a real
      key activates Premium on a clean install (end-to-end verified).
- [ ] B3 — The update server serves real signed packages gated on a valid license.
- [ ] B4 — The commercial chain has meaningful automated test coverage.
- [ ] C1 — Exactly one feature-gating mechanism remains, and it is tested.
- [ ] A fresh install with a valid license unlocks Premium endpoints (no stray 402s).
- [ ] A fresh install without a license degrades gracefully (Free features keep working).

Until then: **ship Free only**. Premium code remains in `development` and is
removed from every public artefact by the Free build.

---

*Owner: veloom maintainers · Created alongside the `1.0.0-beta.1` release audit. Updated for `1.0.0-beta.2`.*
