# veloom License Manager — Implementation Plan

**Status:** Planning — ready to implement.
**Goal:** Stand up the commercial infrastructure so a customer can **buy → receive a key → activate → use** veloom Premium, and so Premium can **auto-update**.
**Context:** The plugin already ships a complete *client-side* `LicenseManager`. What is missing is everything on the **server side** (a licensing API, a purchase/checkout flow, an update server) plus tests. This document is the build spec.

> This plan is deliberately written around the **client contract that already exists**, so the server can be built to match without touching the plugin — or with only minimal, well-scoped plugin changes.

---

## 0. TL;DR — the decision to make first

We choose **one** of two hosting models. Everything else in this doc branches from that choice:

- **Option A — Cloud / managed (fastest):** use **Lemon Squeezy** (Merchant of Record) for checkout + tax + license keys, and add a thin veloom.co adapter for the two endpoints WordPress needs. Least to build, no PCI/tax burden, revenue share.
- **Option B — Self-hosted (most control):** run **Easy Digital Downloads (EDD) + Software Licensing** on `veloom.co`. Our existing client contract already matches the EDD mental model 1:1. No revenue share, but we own hosting, payments (Stripe), tax, and uptime.

**Recommendation:** Start with **Option A (Lemon Squeezy)** to reach "customers can pay and activate" in days, not weeks; keep the server contract (Section 3) as our own stable interface so we can migrate to Option B later without changing the plugin. Rationale in Section 6.

Either way, the plugin talks to **our** endpoints under `https://veloom.co/api/...` (Section 3). The commerce platform sits *behind* those endpoints. This indirection is the single most important design decision: **the plugin never talks to Lemon Squeezy/EDD directly**, only to our adapter. That keeps the plugin stable and the backend swappable.

---

## 1. What already exists (client side — do NOT rebuild)

All of this is implemented in the plugin today and must be treated as the fixed contract the server has to satisfy.

| Piece | File | Behaviour |
| :--- | :--- | :--- |
| `LicenseManager` | `src/License/LicenseManager.php` | `activate()`, `deactivate()`, `revalidate()`, `isPremiumActive()`, `getStatus()`, `getLicenseKey()`, `scheduleDailyCheck()` |
| License admin UI | `src/Settings/LicenseSettingsPage.php` | Activate/deactivate forms, status card, admin-post handlers |
| Feature gate | `src/API/Routes.php` → `wrapPremiumEndpoints()` | Returns **HTTP 402** `veloom_license_required` on premium routes when inactive |
| Update checker | `veloom-premium.php` | `update_plugins_veloom.co` filter → `GET https://veloom.co/api/updates/veloom-premium` |
| Boot wiring | `src/BootstrapPremium.php` | Singleton `LicenseManager`; daily cron `veloom_license_check`; single-event `veloom_license_recheck_now` |

**Client behaviour that constrains the server:**
- Status is cached in the `veloom_license_status` option for **24 h**, using **stale-while-revalidate**: reads never block on the network, and an expired cache still grants access until a background `revalidate()` writes a fresh `valid:false`. Only `deactivate()` clears access immediately. → **Revocation is not instant; it takes effect within ~24 h.** Acceptable for v1; note it in the DoD.
- On HTTP `5xx` or transport error the client treats the server as *offline* and keeps the stale cache. Only `2xx`–`4xx` JSON bodies are parsed. → The server should return **`4xx` with a JSON body** for "invalid/expired", never `5xx`, so the client acts on it.
- `isPremiumActive()` requires `valid === true` **and** `plan` ∈ allowlist. The allowlist is `['pro','agency','lifetime','team','developer']`, filterable via `veloom/premium_plan_names`. **Plan strings are matched case-sensitively (lowercase).**

---

## 2. What is missing (what we are building)

1. **Licensing API** — `POST /api/licenses/{activate,deactivate,validate}` on `veloom.co`.
2. **Purchase / checkout flow** — a way to buy a plan and be issued a key.
3. **Update API** — `GET /api/updates/veloom-premium` serving signed release metadata + the ZIP.
4. **Tests** — client-side unit tests for the whole chain (currently zero).
5. **Cleanup** — resolve the dead `premiumGate()` vs `wrapPremiumEndpoints()` duplication; upgrade key storage story.

---

## 3. The server contract (authoritative — build the backend to this)

The plugin already sends and expects these exact shapes. **Do not change field names on the client unless this section is updated in lockstep.**

### 3.1 `POST https://veloom.co/api/licenses/activate`

Request (JSON):
```json
{ "license_key": "VLM-XXXX-XXXX-XXXX", "site_url": "https://customer-site.com/", "plugin": "veloom-premium" }
```

Success response (HTTP 200):
```json
{
  "valid": true,
  "plan": "pro",
  "message": "License activated.",
  "expires_at": "2027-09-01",
  "activations_used": 1,
  "activations_allowed": 3
}
```

Failure response (HTTP 200 or 4xx — must include a JSON body, never 5xx):
```json
{
  "valid": false,
  "plan": "",
  "message": "This license key has reached its activation limit."
}
```

Field rules the client enforces:
- `valid` (bool) — **required**. Anything falsy → activation fails with `message`.
- `plan` (string) — **must be lowercase** and one of `pro|agency|lifetime|team|developer` (or a value added to the `veloom/premium_plan_names` filter). Any other value → gate denies even if `valid:true`.
- `message` (string) — shown to the admin on failure.
- `expires_at`, `activations_used`, `activations_allowed` — surfaced in the status card. Optional but recommended.

Server responsibilities on activate:
- Validate the key exists, is paid/active, not expired.
- Register `site_url` as an activation; enforce the per-plan activation cap; increment `activations_used`.
- Return the full status.

### 3.2 `POST https://veloom.co/api/licenses/validate`

Same request body. Called by the daily cron and the single-event recheck. Same response shape as activate. Use this to reflect **renewals, expiry, refunds, and revocations** — the client caches the result for 24 h.

### 3.3 `POST https://veloom.co/api/licenses/deactivate`

Same request body. Frees one activation slot for the given `site_url`. Response body is ignored by the client (it always self-reports success and clears local state), but return `{ "valid": false, "message": "Deactivated." }` for good hygiene.

### 3.4 `GET https://veloom.co/api/updates/veloom-premium`

Response (JSON):
```json
{
  "version": "2026.10.0",
  "download_url": "https://veloom.co/api/updates/veloom-premium/download?key=...&site=...",
  "details_url": "https://veloom.co/changelog",
  "tested_up_to": "6.8"
}
```
Client maps `tested_up_to → tested`, `details_url → url`, `download_url → package`. `requires`/`requires_php` are hardcoded client-side (6.8 / 8.2). The `download_url` **must be license-gated** — verify the key + an active plan before streaming the ZIP, otherwise Premium leaks for free.

### 3.5 HTTP status conventions (important)
- Valid states, invalid keys, expired, activation-limit → **HTTP 200 (or 4xx) with a JSON body**. The client parses these and acts.
- Only real outages → **5xx** (client treats as offline, keeps stale cache).

---

## 4. Data model (server side)

Minimal schema that satisfies the contract, regardless of Option A or B:

- **product** — `id`, `slug` (`veloom-premium`), `name`.
- **plan** — `id`, `slug` (`pro|agency|lifetime|team|developer`), `activation_limit` (int), `term` (`monthly|yearly|lifetime`).
- **license** — `id`, `key` (unique, format `VLM-XXXX-XXXX-XXXX`), `plan_id`, `customer_id`, `status` (`active|expired|refunded|revoked`), `expires_at` (nullable for lifetime), `created_at`.
- **activation** — `id`, `license_id`, `site_url` (normalised: lowercase, trailing slash), `activated_at`, `last_seen_at`. Unique on `(license_id, site_url)`.
- **customer** — `id`, `email`, external billing id (Lemon Squeezy order id / EDD customer id).
- **release** — `product_id`, `version`, `zip_url` (private storage), `changelog_url`, `tested_up_to`, `min_wp`, `min_php`, `published_at`.

`isPremiumActive()` on the client maps to server logic:
`valid = (license.status == active) AND (expires_at is null OR expires_at >= today)`, `plan = plan.slug`.

---

## 5. Purchase / checkout flow

This is Blocker **B1** from `PREMIUM_BACKLOG.md` — currently entirely absent.

**Option A (Lemon Squeezy):**
1. Create products + variants (plans) in Lemon Squeezy; enable its License Keys feature.
2. Pricing page at `veloom.co/#pricing` (already linked from `LicenseSettingsPage`) → Lemon Squeezy checkout.
3. On successful order, Lemon Squeezy issues a license key and fires a **webhook** (`order_created`, `subscription_created/updated/cancelled`, `license_key_created`).
4. Our veloom.co backend consumes the webhook and upserts our own `license`/`activation` tables (Section 4), so our `/api/licenses/*` endpoints stay the source of truth for the plugin.
5. Renewals/refunds/cancellations arrive as webhooks → update `license.status`/`expires_at` → the plugin picks it up on the next daily `validate`.

**Option B (EDD + Software Licensing):**
1. EDD store on veloom.co with Stripe; the Software Licensing addon issues keys and exposes its own `activate/deactivate/check` API.
2. Our `/api/licenses/*` endpoints become a thin translation layer over EDD's API (field-name mapping only), or we point the client at EDD directly (EDD's response shape is close to ours — see Section 6).
3. Tax handling is on us (or an EDD tax addon).

---

## 6. Option comparison & recommendation

| Criterion | A — Lemon Squeezy (cloud) | B — EDD + Software Licensing (self-hosted) |
| :--- | :--- | :--- |
| Time to first sale | **Days** | Weeks |
| Checkout + PCI | Handled | We integrate Stripe |
| Global tax / VAT (MoR) | **Handled** | On us |
| License API | We add a thin adapter | Built-in, near-1:1 to our contract |
| Update server | We build (Section 3.4) | We build (or EDD SL serves it) |
| Revenue share | Yes (platform fee) | No (only hosting + addon licence) |
| Ownership / lock-in | Platform-dependent | Full control |
| Ops burden | Low | Higher (uptime, security, backups) |

**Recommendation:** **Option A now, keep the door open for B.** Because the plugin only ever talks to `veloom.co/api/*` (our adapter), the commerce backend is an implementation detail we can swap later with zero plugin changes. Ship revenue fast, avoid tax/PCI complexity, migrate to self-hosted once volume justifies it.

**Key insight for B if chosen:** EDD Software Licensing's native API (`edd_action=activate_license`, response fields `license` (`valid`/`invalid`/`expired`), `expires`, `license_limit`, `site_count`) is *close but not identical* to our contract. Our adapter maps `license == 'valid' → valid:true`, `item plan → plan`, `expires → expires_at`, `license_limit → activations_allowed`, `site_count → activations_used`. Keeping our own contract (not adopting EDD's raw shape) is what makes A↔B migration painless.

---

## 7. Security considerations

1. **License key storage on client** — currently XOR+base64 obfuscation (`LicenseManager::encrypt`), explicitly *not* cryptography. That is acceptable **only because enforcement is server-side**. Do not treat the stored key as a secret. (Backlog item C2.) No change required for v1; document it.
2. **Update ZIP must be gated** — `download_url` has to verify key + active plan before serving the ZIP. An ungated URL = free Premium. This is the single most important server-side security control.
3. **Signed release metadata** (recommended) — sign the update JSON (or verify the ZIP checksum) so a MITM can't push a malicious "update". At minimum: HTTPS + checksum field.
4. **Rate limiting & abuse** — throttle `/activate` per key and per IP; cap activations per plan; log activation attempts with `site_url`.
5. **Site URL normalisation** — normalise `site_url` (scheme, trailing slash, `www`) server-side so staging/prod aren't double-counted unfairly; consider a "local/dev site doesn't consume a slot" rule (`.test`, `.local`, `localhost`).
6. **Webhook verification** — verify Lemon Squeezy/EDD/Stripe webhook signatures before mutating license state.

---

## 8. Plugin-side changes (small, well-scoped)

The client mostly stays as-is. Planned changes:

1. **Resolve the dead `premiumGate()` (Backlog C1)** — pick ONE gate. Recommendation: keep `Routes::wrapPremiumEndpoints()` (it already gates every premium route centrally and is what runs in production) and **delete** `BaseController::premiumGate()`, or vice-versa. One gate, tested.
2. **Grace-period / offline messaging** — surface "license check pending / offline" state in the status card so a transient outage doesn't look like a failure. (Client already keeps working; this is UX only.)
3. **Optional constant override** — allow `VELOOM_LICENSE_API_BASE` in `wp-config.php` to point the client at a staging licensing server for testing (mirrors the existing `VELOOM_JWT_SECRET` pattern; see `docs/WP_CONFIG_GUIDE.md`). Small change in `LicenseManager` (read constant, fall back to `API_BASE`).
4. **Nothing else** — activate/deactivate/validate/update field names are already correct for the contract above.

---

## 9. Test plan (Backlog B4 — currently 0 tests)

All client-side, using the existing `veloomTestCase` + `WordPressState` stub convention (real `LicenseManager`, `wp_remote_*` mocked via Brain Monkey):

**`tests/Unit/License/LicenseManagerTest.php`**
- `activate()` success → stores key + status, schedules cron, returns `success:true`.
- `activate()` invalid (`valid:false`) → returns `success:false` with server `message`, stores nothing.
- `activate()` offline (`wp_remote_post` returns `WP_Error` / 5xx) → "could not connect", cache untouched.
- `isPremiumActive()` allowlist: `pro` → true; `free`/`''`/`trial_expired`/unknown → false; `veloom/premium_plan_names` filter extends it.
- Cache TTL + stale-while-revalidate: fresh status returned directly; stale status still returned but schedules `RECHECK_NOW_HOOK` (only once).
- `deactivate()` → clears both options, clears cron, returns success even if the API call fails.
- `encrypt()/decrypt()` round-trip (incl. empty-salt fallback path).

**`tests/Unit/Settings/LicenseSettingsPageTest.php`**
- `handleActivate()` requires `manage_options` + nonce; stores transient; redirects.
- `renderStatusCard()` reads `plan`/`expires_at`/`activations_used`/`activations_allowed`.

**`tests/Unit/API/RoutesGateTest.php`** (or extend routing tests)
- `wrapPremiumEndpoints()`: inactive → 402 `veloom_license_required`; active → original callback runs; Free routes never gated.

Target: green suite stays green; add ~25–30 tests.

---

## 10. Step-by-step implementation order (for tomorrow)

**Phase 1 — Backend foundation (server, veloom.co)**
1. Decide Option A vs B (Section 0/6).
2. Stand up the data model (Section 4).
3. Implement `/api/licenses/activate|validate|deactivate` to the exact contract (Section 3), returning correct HTTP statuses (Section 3.5).
4. Implement `/api/updates/veloom-premium` + a **license-gated** `download_url` (Section 3.4, 7.2).

**Phase 2 — Commerce**
5. Wire checkout (Lemon Squeezy products/variants or EDD+Stripe).
6. Consume order/subscription webhooks → upsert license/activation state (Section 5).
7. Build the `veloom.co/#pricing` page (already linked from the plugin).

**Phase 3 — Plugin hardening**
8. Add `VELOOM_LICENSE_API_BASE` override for staging (Section 8.3).
9. Resolve `premiumGate()` duplication (Section 8.1).
10. Write the test suite (Section 9).

**Phase 4 — End-to-end verification (Definition of Done)**
- [ ] Buy a plan on `veloom.co` → receive a key by email.
- [ ] Enter the key in **Settings → veloom → License** → activates, status card shows plan/expiry/activations.
- [ ] A premium REST endpoint returns 200 with a valid license; returns **402 `veloom_license_required`** without one.
- [ ] Deactivate frees a slot; re-activating on another site works within the plan cap.
- [ ] A published release makes WP Admin show an available update; updating pulls the **license-gated** ZIP.
- [ ] Refund/cancel/expiry flips the plugin to inactive within ~24 h (documented grace period).
- [ ] Client test suite green.
- [ ] `PREMIUM_BACKLOG.md` items B1–B4 + C1 checked off.

---

## 11. Open questions to settle before coding

1. **Option A or B?** (drives everything).
2. **Plan slugs** — confirm the final set matches the client allowlist (`pro|agency|lifetime|team|developer`) or update the `veloom/premium_plan_names` filter default.
3. **Activation limits per plan** — what caps? (e.g. pro=1, team=5, agency=25, lifetime=∞).
4. **Do dev/staging sites consume a slot?** (recommend: no, for `.test/.local/localhost`).
5. **Key format** — confirm `VLM-XXXX-XXXX-XXXX` (the UI placeholder is `XXXX-XXXX-XXXX-XXXX`).
6. **Renewal model** — subscriptions (recurring) vs one-off annual vs lifetime.

---

*Owner: veloom maintainers · Companion to `docs/PREMIUM_BACKLOG.md` and `docs/RELEASING.md`. The plugin-side contract in Section 3 is authoritative and already implemented.*
