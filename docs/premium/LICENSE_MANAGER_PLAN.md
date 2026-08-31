# veloom License Manager — Implementation Plan

**Status:** Decisions locked (Section 0). Client-side plugin work done (`feat/license-manager-client`). Server (veloom.co) still to build to this spec.
**Goal:** Stand up the commercial infrastructure so a customer can **buy → receive a key → activate → use** veloom Premium, and so Premium can **auto-update**.
**Context:** The plugin already ships a complete *client-side* `LicenseManager`. What is missing is everything on the **server side** (a licensing API, a purchase/checkout flow, an update server) plus tests. This document is the build spec.

> This plan is deliberately written around the **client contract that already exists**, so the server can be built to match without touching the plugin — or with only minimal, well-scoped plugin changes.

---

## 0. TL;DR — decisions locked in

The hosting model and commercial terms are **decided**. This section is now the source of truth; the rest of the doc has been aligned to it.

- **Hosting model (decided): one veloom-owned Laravel platform on Stripe Managed Payments as MoR.** veloom.co becomes a **single Laravel application = marketing website + shop/checkout + customer account + license manager + update server**. Underneath sits **Stripe Managed Payments** as the **Merchant of Record** — it carries global sales tax / VAT / GST compliance, fraud, disputes, and a hosted customer portal — so we **never** process tax ourselves. The license manager is just one module of that platform. See Section 6.
- **MoR = Stripe Managed Payments (decided for Austria/EU; eligibility confirmed).** Stripe's onboarding recommends Managed Payments as the best fit for our location (Austria), and the product is explicitly built for **digital subscriptions sold from the EU worldwide** — veloom's exact case. It is a MoR, so tax/VAT/invoicing/chargebacks stay with Stripe. **Lemon Squeezy is deliberately skipped** — it now belongs to Stripe and is itself migrating onto Managed Payments, so starting on LS would mean building on a product that is being superseded. **Paddle** is retained only as a documented fallback MoR. Verified facts, constraints, and fees in Section 6.2.
- **No interim/transition backend.** We go **directly** to the own platform on Managed Payments — no Lemon Squeezy phase, therefore no later migration to unwind. Rationale in Section 6.1.
- **WooCommerce explicitly rejected.** A second business-critical WordPress store (Woo + Subscriptions + a license plugin + payment gateway) is the most maintenance-heavy path over time and redundant next to a MoR. Rationale in Section 6.3.
- **Backend stays swappable anyway.** Because the plugin only ever talks to `veloom.co/api/*`, the MoR/commerce backend can be changed later (e.g. Managed Payments → Paddle) with **zero plugin changes**. See Section 6.4.
- **Key format: platform-issued opaque keys.** License keys are minted by our platform (backed by the Managed Payments order/subscription), stored as opaque strings. We do **not** mint a custom `VLM-XXXX` format; the client already treats the key as opaque, so this needs no plugin change.
- **Billing: yearly subscription (recurring).** No one-off annual, no lifetime as a public plan. Matches the market (WP Rocket, SearchWP, ACF are all subscription/annual; none sell lifetime anymore — see Section 12).
- **Pricing & activation limits (public plans):**

  | Plan (slug) | Price / year | Site activations |
  | :--- | ---: | ---: |
  | `pro` | €99 | 1 |
  | `team` | €249 | 5 |
  | `agency` | €499 | 25 |

  Renewals discounted (~30% is the market norm; final number TBD before launch).
- **Non-public slugs kept in code, not launched as tiers:** `lifetime` (∞ activations) and `developer`. They remain in the client allowlist so we can issue **one-off special keys** (founders, investors, giveaways, internal/dev) without a plugin change, but they are **not** shown on the pricing page. This mirrors how `developer` was already handled.
- **Dev/staging sites consume a slot: No.** The server should not count `.test` / `.local` / `localhost` (and similar) against the activation cap. See Section 7.5.
- **Premium ZIP delivery:** download is **license-gated**, served by the license manager after key + active-plan verification. The raw ZIP alone is useless without a key, so we don't ship it publicly. Storage backend TBD (private object storage).
- **Revocation speed:** faster than the old 24 h stale window. Implemented client-side already — see Section 8.4.

Everything below is aligned to these decisions.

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
- Status is cached in the `veloom_license_status` option for **24 h**, using **stale-while-revalidate**: reads never block on the network, and an expired cache still grants access until a background `revalidate()` runs. **Fast revocation is now implemented:** when a background `revalidate()` receives an explicit `valid:false` from the server, the cached status is **dropped immediately** so `isPremiumActive()` denies at once — the 24 h window no longer keeps a revoked license alive. `deactivate()` also clears access immediately. → Effective revocation latency is now "next background re-check" (a stale cache schedules one within seconds; the daily cron is the floor), not a guaranteed 24 h. See Section 8.4.
- On HTTP `5xx` or transport error the client treats the server as *offline* and keeps the stale cache. Only `2xx`–`4xx` JSON bodies are parsed. → The server should return **`4xx` with a JSON body** for "invalid/expired", never `5xx`, so the client acts on it.
- `isPremiumActive()` requires `valid === true` **and** `plan` ∈ allowlist. The allowlist is `['pro','agency','lifetime','team','developer']`, filterable via `veloom/premium_plan_names`. **Plan strings are matched case-sensitively (lowercase).** Public tiers are `pro|team|agency`; `lifetime` and `developer` stay in the allowlist for special/internal keys but are not sold (Section 0).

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

Minimal schema that satisfies the contract. It is **owned by the Laravel platform** and is the source of truth for licensing, independent of the MoR (Stripe Managed Payments):

- **product** — `id`, `slug` (`veloom-premium`), `name`.
- **plan** — `id`, `slug` (`pro|team|agency` public; `lifetime|developer` internal-only), `activation_limit` (int: pro=1, team=5, agency=25, lifetime=∞/`NULL`), `price_year` (minor units, EUR), `term` (`yearly` for all public plans; `lifetime` reserved for the internal slug). No monthly billing.
- **license** — `id`, `key` (unique; **platform-issued opaque string**, backed by the Managed Payments order/subscription, no custom format), `plan_id`, `customer_id`, `status` (`active|expired|refunded|revoked`), `expires_at` (nullable for the internal lifetime slug), `created_at`.
- **activation** — `id`, `license_id`, `site_url` (normalised: lowercase, trailing slash), `activated_at`, `last_seen_at`. Unique on `(license_id, site_url)`.
- **customer** — `id`, `email`, external billing id (Stripe Managed Payments customer/order id).
- **release** — `product_id`, `version`, `zip_url` (private storage), `changelog_url`, `tested_up_to`, `min_wp`, `min_php`, `published_at`.

`isPremiumActive()` on the client maps to server logic:
`valid = (license.status == active) AND (expires_at is null OR expires_at >= today)`, `plan = plan.slug`.

---

## 5. Purchase / checkout flow (own platform + Stripe Managed Payments)

This is Blocker **B1** from `PREMIUM_BACKLOG.md` — currently entirely absent.

**Flow (the plan of record):**
1. In Stripe, model the three plans as **yearly-subscription** prices under one product (`veloom-premium`): `pro` (€99), `team` (€249), `agency` (€499). Activation caps (1 / 5 / 25) are **our own** rule, enforced in the platform/license logic (Section 7.5) — not something Stripe tracks.
2. Pricing page at `veloom.co/#pricing` (already linked from `LicenseSettingsPage`) → our checkout, backed by **Stripe Managed Payments** (MoR handles tax/VAT). `lifetime`/`developer` are **not** listed.
3. On a successful order, our platform **mints the license key** and records the customer/subscription; Stripe fires **webhooks** for the lifecycle (`checkout`/`invoice.paid`, `customer.subscription.updated/deleted`, refund/dispute events).
4. Our platform consumes the webhooks (verifying signatures) and upserts the `license`/`activation` tables (Section 4), which are the single source of truth for `/api/licenses/*`.
5. Renewals/refunds/cancellations/expiry arrive as webhooks → update `license.status`/`expires_at` → the plugin reflects it on the next background `validate` (dropped immediately on `valid:false` — Section 8.4).

**Special/internal keys (`lifetime`, `developer`):** minted directly in the platform (not via public checkout), e.g. founder/investor/giveaway or internal QA. They flow through the identical `/api/licenses/*` contract, so no plugin change is needed.

> The commerce backend behind `veloom.co/api/*` is **one veloom-owned Laravel platform on Stripe Managed Payments (MoR)** — built directly, no interim Lemon Squeezy phase. The plugin only ever sees `/api/licenses/*` + `/api/updates/*` and never changes.

---

## 6. Hosting strategy — one platform, Stripe Managed Payments as MoR

The commercial goal is **one veloom-owned platform** where everything runs: marketing website, shop/checkout, customer account, license manager, and update server. A **Merchant of Record (MoR)** sits underneath so we never process tax/VAT ourselves. We build this **directly** — no throwaway intermediate stack.

```
                 ┌──────────────────────────── veloom.co ────────────────────────────┐
                 │  ONE Laravel app:                                                  │
                 │   marketing site + shop/checkout + account + licenses + updates    │
                 │   serves the plugin contract:  /api/licenses/*   /api/updates/*    │
                 │      ▲ payment / tax / invoicing / disputes delegated              │
                 │      └──────── Stripe Managed Payments (Merchant of Record)        │
                 └───────────────────────────────────────────────────────────────────┘

The plugin only ever sees /api/licenses/* + /api/updates/*.
```

### 6.1 Why no interim (Lemon Squeezy) phase

An earlier draft used Lemon Squeezy as a fast Phase-1 MoR, then migrated to an own platform. That is **dropped**:

- **Lemon Squeezy now belongs to Stripe and is itself moving onto Stripe Managed Payments.** Starting on LS would mean building on a product that is being superseded, then migrating anyway.
- **Stripe Managed Payments is itself a MoR** — it satisfies our "never self-process tax" rule directly, so LS buys us nothing that Managed Payments doesn't already give us.
- Going straight to the own platform means **no migration to unwind** and a single integration to maintain — a better fit for the "everything runs on our own platform" goal.

### 6.2 MoR = Stripe Managed Payments (decided for Austria/EU)

Stripe's own onboarding, filled out for our Austrian account, **recommends Managed Payments as the best fit for our location**. It is a Merchant of Record: it takes on indirect-tax compliance (sales tax / VAT / GST) across 80+ countries, plus fraud prevention, dispute management, transaction-level customer support, and a hosted customer portal for purchase history and subscription management. We integrate its API + webhooks and **never touch card data or tax filing**. *(Vendor capability descriptions paraphrased for licensing compliance; see sources at end of section.)*

- **Why a MoR at all:** the rule is **MoR, always** — tax/VAT/invoicing/chargebacks are never ours. A bare processor (plain Stripe payments, or Stripe + Stripe Tax) would hand us the compliance/invoicing burden; Managed Payments explicitly does not.
- **Fallback:** **Paddle** is retained as a documented alternative MoR should Managed Payments ever stop fitting our case. Because we keep our own contract (Section 3), switching MoR is a backend change (Section 6.4).

> **Eligibility confirmed ✅.** Managed Payments is explicitly designed for **digital subscriptions sold from the EU to a worldwide customer base** — which is exactly veloom's case (digital plugin products sold from Austria, yearly subscriptions, EU VAT, global sales). Combined with Stripe's onboarding recommendation for the Austrian account, this closes the earlier "confirm eligibility before build" question: our product type, location, billing model, and market are all in scope.

#### Verified facts (Stripe docs, accessed 2026)

| Aspect | What the docs say | Fit for veloom |
| :--- | :--- | :--- |
| Intended use | Sell **digital products** — SaaS, software, digital content/downloads | ✅ exactly our product |
| MoR scope | Stripe is the seller of record; handles **indirect tax (sales tax / VAT / GST) in 80+ countries**, fraud, disputes, transaction-level customer support | ✅ tax never ours |
| Availability | **Generally available in ~39 business-location countries** (Australia added in the 2026 rollout) | ✅ EU/Austria in scope — confirm AT in dashboard |
| Product eligibility | Every product in a purchase must be an **eligible digital product**; supports subscriptions | ✅ single digital product, yearly subs |
| Seller-location rule | Business must be based in a **supported business location** | ✅ Austria (verify at signup) |

**Constraints to design around (verified):**
- **New subscriptions only via a Managed Payments Checkout Session.** You can only enable Managed Payments for *new* subscriptions bought through such a session — existing/legacy subs aren't retrofitted. We start fresh, so this is fine; just don't plan to "upgrade" a non-MoR sub into MoR in place.
- **Tax coverage exceptions:** Managed Payments handles domestic indirect tax everywhere it's available **except Singapore (B2B domestic) and Japan (all domestic)**. Irrelevant for an Austria-based seller, but noted.
- **Stripe customer portal limits:** the hosted portal lets customers update payment methods, view/download invoices, and **update or cancel existing** subscriptions — but **not create new** ones (new subs must go through our Checkout/API). Branding is limited (logo, colors, headline). → Our own account UI wraps/augments the portal for anything beyond that.

**Fees:** the Managed Payments **MoR surcharge is +3.5% per transaction**, charged **on top of** normal Stripe card processing (EEA consumer cards are cheaper than international/non-EEA cards; confirm the exact card-processing line for the Austrian account in the dashboard). Plan the MoR layer as a firm **+3.5% per sale** in the pricing/renewal math.

Worked example (illustrative, EU card, ignoring currency-conversion fees):

| Plan | Price/yr | MoR +3.5% | + card processing (~1.5% + €0.25, EEA card) | Net (approx.) |
| :--- | ---: | ---: | ---: | ---: |
| pro | €99 | −€3.47 | −€1.74 | ~€93.79 |
| team | €249 | −€8.72 | −€3.99 | ~€236.29 |
| agency | €499 | −€17.47 | −€7.74 | ~€473.79 |

So the MoR layer costs roughly **3.5% of gross**; total payment cost lands around **~5%** for EEA cards and higher for international cards. That is the price of never touching tax/VAT/invoicing/chargebacks ourselves — acceptable, and well below the double-digit effective rates typical of self-managed global tax. **Action:** confirm the exact card-processing rate (and any FX fees) for the Austrian account in the Stripe dashboard, then factor the full stack into the renewal-discount decision (Section 12).

*Sources: docs.stripe.com/payments/managed-payments, .../managed-payments/eligibility, .../managed-payments/changelog, .../managed-payments/tax-compliance, .../managed-payments/update-checkout, support.stripe.com billing customer portal, accessed 2026. The **+3.5% MoR surcharge** is Stripe's stated Managed Payments fee (confirmed for our account). Content paraphrased/summarised for licensing compliance.*

### 6.3 The platform is a Laravel app (not WooCommerce)

veloom.co becomes a **single Laravel application** in which the license manager is just one module:

- **Marketing website** — landing, features, docs, pricing, blog. The public face of veloom.
- **Shop / checkout** — our own pricing + checkout UX, backed by Managed Payments.
- **Customer account** — login, licenses, sites/activations, invoices, downloads, subscription management (can lean on Stripe's hosted portal where useful).
- **License manager** — the `/api/licenses/*` contract (Section 3), first-party.
- **Update server** — `/api/updates/*` + license-gated ZIP delivery (Section 3.4), from private object storage.
- **MoR underneath** — Stripe Managed Payments (Section 6.2). We integrate its API + webhooks.

**Why Laravel (not a second WordPress/Woo store):** we want a platform we **own and operate with low ongoing maintenance**, deployed via managed hosting (Laravel Cloud / Forge / Railway / Render) with git-push deploys and no server patching. Our license contract (Section 3) maps almost directly onto a Laravel resource + queued webhook consumers.

**Rejected — WooCommerce / self-hosted WordPress store.** Woo (+ Subscriptions + a License-Manager plugin + a payment gateway) *can* do all of this, but:

- **Operational load over time.** Running a second business-critical WordPress install with several interdependent plugins that must stay updated, compatible, and secure — the opposite of "low maintenance". Convenient on day 1, expensive on day 300.
- **Redundant next to a MoR.** With Managed Payments handling payment + tax, a full Woo commerce stack is duplicated machinery.
- **Contract impedance.** Woo license plugins expose their own API shapes; we'd still need a mapping layer to our contract, so we don't even save the adapter work.

Woo would only make sense if we wanted the *entire* store inside WordPress **and** accepted self-processed tax — neither is true here.

### 6.4 The backend stays swappable

Because the plugin only ever talks to `veloom.co/api/*`, the MoR/commerce backend can be changed later — e.g. Managed Payments → Paddle, or any future provider — as a **backend swap** with zero plugin changes:

1. Wire the new MoR's products/prices + webhooks into our license state.
2. Migrate customers/licenses/activations (our Section 4 schema is the source of truth, independent of any provider).
3. Re-point checkout links; the `/api/licenses/*` + `/api/updates/*` controllers stay the same.

Keeping our **own** contract (Section 3) — rather than exposing any vendor's raw shape — is exactly what makes such a swap painless. We do not expect to need it, but the option costs us nothing.

*Sources: docs.stripe.com/payments/managed-payments; Stripe onboarding recommendation for the Austrian account (2026). Content paraphrased for licensing compliance.*

---

## 7. Security considerations

1. **License key storage on client** — currently XOR+base64 obfuscation (`LicenseManager::encrypt`), explicitly *not* cryptography. That is acceptable **only because enforcement is server-side**. Do not treat the stored key as a secret. (Backlog item C2.) No change required for v1; document it.
2. **Update ZIP must be gated** — `download_url` has to verify key + active plan before serving the ZIP. An ungated URL = free Premium. This is the single most important server-side security control.
3. **Signed release metadata** (recommended) — sign the update JSON (or verify the ZIP checksum) so a MITM can't push a malicious "update". At minimum: HTTPS + checksum field.
4. **Rate limiting & abuse** — throttle `/activate` per key and per IP; cap activations per plan; log activation attempts with `site_url`.
5. **Site URL normalisation + dev-site exemption (decided)** — normalise `site_url` (scheme, trailing slash, `www`) server-side so staging/prod aren't double-counted. **Dev/staging sites do NOT consume an activation slot** (decided): the adapter must exempt local/dev hosts — at minimum `localhost`, `127.0.0.1`, and the `.test` / `.local` / `.localhost` / `*.ddev.site` / `*.lndo.site` TLDs — from the per-plan cap. They may still be recorded for telemetry but must not count toward `activations_used`.
6. **Webhook verification** — verify Stripe webhook signatures (Stripe-Signature header) before mutating license state.

---

## 8. Plugin-side changes

Status of the small, well-scoped client changes:

1. ✅ **Resolved the dead `premiumGate()` (Backlog C1)** — `BaseController::premiumGate()` was **removed**. `Routes::wrapPremiumEndpoints()` is the single, tested gate (HTTP 402 when inactive). Covered by `tests/Unit/API/RoutesGateTest.php`.
2. ⏳ **Grace-period / offline messaging** — surface "license check pending / offline" state in the status card so a transient outage doesn't look like a failure. (Client already keeps working; this is UX only.) *Not yet done — deferred.*
3. ✅ **Constant override `VELOOM_LICENSE_API_BASE`** — implemented in `LicenseManager::apiBase()` (reads the constant, strips a trailing slash, falls back to the production `API_BASE`). Documented in `docs/guides/WP_CONFIG_GUIDE.md`.
4. ✅ **Contract field names** — activate/deactivate/validate/update field names are already correct for the contract above; no change needed.

### 8.4 Fast revocation (implemented)

Old behaviour: a background `revalidate()` cached whatever the server returned, and the 24 h stale-while-revalidate window could keep a **revoked** license active until the cache aged out.

New behaviour in `LicenseManager::revalidate()`:
- Server returns **`valid:false`** (refund, cancellation, revocation, expiry) → the cached status option is **deleted immediately**. `isPremiumActive()` denies on the very next check. No 24 h grace for revoked licenses.
- Server is **offline** (`WP_Error` / `5xx`) → cache is **preserved** (stale-while-revalidate is intact; a transient outage never locks a paying customer out).
- Server returns **`valid:true`** → cache is refreshed as before (e.g. plan/expiry changes on renewal).

Because a stale cache also schedules a near-immediate background re-check (`RECHECK_NOW_HOOK`, within seconds), effective revocation latency is "next background re-check", with the daily cron as the floor. Covered by `LicenseManagerTest`.

---

## 9. Test plan (Backlog B4 — currently 0 tests)

All client-side, using the existing `veloomTestCase` + `WordPressState` stub convention (real `LicenseManager`; `wp_remote_post` responses are canned via `WordPressState::$remotePosts[$url]` in `tests/Stubs/wordpress.php` — no Brain Monkey needed). ✅ **Landed** in `feat/license-manager-client`: `LicenseManagerTest` (incl. fast-revocation cases) + `RoutesGateTest`.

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

**Stage 1 — Platform + backend foundation (Laravel app, veloom.co)**
1. ✅ Hosting decided — **own Laravel platform on Stripe Managed Payments (MoR)**, no interim LS (Section 0/6). Eligibility confirmed (digital subs, EU seller, global sales — Section 6.2). MoR surcharge known (**+3.5%/transaction**). Remaining pre-build check: confirm the exact card-processing rate (+ any FX fees) for the Austrian account in the Stripe dashboard and confirm Austria as a supported business location at signup.
2. Stand up the data model (Section 4).
3. Implement `/api/licenses/activate|validate|deactivate` to the exact contract (Section 3), returning correct HTTP statuses (Section 3.5).
4. Implement `/api/updates/veloom-premium` + a **license-gated** `download_url` (Section 3.4, 7.2).

**Stage 2 — Commerce (Stripe Managed Payments)**
5. Model plans as Stripe yearly-subscription prices; build our own checkout backed by Managed Payments (Section 5).
6. Consume Stripe webhooks → mint keys + upsert license/activation state (Section 5).
7. Build the `veloom.co` marketing site + `#pricing` page (already linked from the plugin).

**Phase 3 — Plugin hardening** ✅ *(done in `feat/license-manager-client`)*
8. ✅ `VELOOM_LICENSE_API_BASE` override for staging (Section 8, item 3).
9. ✅ Resolve `premiumGate()` duplication → removed; single gate (Section 8, item 1).
10. ✅ Fast revocation (Section 8.4).
11. ✅ Test suite — `LicenseManagerTest` + `RoutesGateTest` (Section 9).

**Phase 4 — End-to-end verification (Definition of Done)**
- [ ] Buy a plan on `veloom.co` → receive a key by email.
- [ ] Enter the key in **Settings → veloom → License** → activates, status card shows plan/expiry/activations.
- [ ] A premium REST endpoint returns 200 with a valid license; returns **402 `veloom_license_required`** without one.
- [ ] Deactivate frees a slot; re-activating on another site works within the plan cap.
- [ ] Dev/staging host (`localhost`, `*.test`) does **not** consume a slot.
- [ ] A published release makes WP Admin show an available update; updating pulls the **license-gated** ZIP.
- [ ] Refund/cancel/expiry flips the plugin to inactive **on the next background re-check** (fast revocation — Section 8.4), not after a full 24 h.
- [x] Client test suite green (client-side license + gate tests landed).
- [ ] `PREMIUM_BACKLOG.md` items B1–B4 checked off. **C1 done.**

---

## 11. Open questions — resolved

All pre-coding questions are now settled (see Section 0 for the authoritative summary):

1. **How do we host commerce + licensing?** → **One veloom-owned Laravel platform on Stripe Managed Payments (MoR)** (Section 6): marketing site + shop + account + licenses + updates, built directly (no interim Lemon Squeezy). Stripe's onboarding recommends Managed Payments for our Austrian location. WooCommerce rejected (Section 6.3); Paddle kept only as fallback MoR. Backend stays a zero-plugin-change swap (Section 6.4).
2. **Plan slugs** → public `pro|team|agency`; `lifetime` + `developer` kept in the allowlist as non-public/internal keys (no filter change needed — they were already in the default allowlist).
3. **Activation limits** → `pro`=1, `team`=5, `agency`=25, `lifetime`=∞ (internal only).
4. **Do dev/staging sites consume a slot?** → **No** (Section 7.5).
5. **Key format** → **platform-issued opaque keys** (no custom `VLM-` format), backed by the Managed Payments subscription. The UI placeholder is cosmetic only; the client treats the key as opaque.
6. **Renewal model** → **yearly subscription** (recurring). No one-off annual, no public lifetime.
7. **Pricing** → pro €99 / team €249 / agency €499 per year (Section 0). Benchmarks in Section 12.
8. **Premium ZIP delivery** → license-gated download from the license manager; private storage backend TBD.

---

## 12. Pricing benchmarks (verified market data)

Gathered to sanity-check our numbers (all annual/subscription pricing, verified late-2026):

| Tool | Entry (1 site) | Mid | Top tier | Model |
| :--- | :--- | :--- | :--- | :--- |
| ACF Pro | Personal $49/yr (1) | — | unlimited sites | yearly, domain-based |
| WP Rocket | Single $59/yr (1) | Plus $119 (3) | Multi $299 (50) | yearly, **no lifetime** |
| SearchWP | from $99/yr (1) | — | $399/yr (top) | yearly |

Takeaways that back our decisions:
- **Yearly subscription is the norm.** WP Rocket and SearchWP dropped lifetime; ACF is yearly. → validates our yearly-only, no-public-lifetime choice.
- **Renewal discount ~30%** is common (WP Rocket). → plan a similar renewal incentive.
- **Site-count is the standard tiering lever** (1 → 3/5 → 50/unlimited). → our 1 / 5 / 25 ladder fits.
- Our prices (€99/€249/€499) sit **above** single-purpose plugins, justified by veloom's broader headless/enterprise surface — closer to headless suites than to a single caching/search plugin.

*Sources: advancedcustomfields.com, wp-rocket.me, searchwp.com (accessed 2026). Content paraphrased for licensing compliance.*

---

*Owner: veloom maintainers · Companion to the Premium backlog and release guide. The plugin-side contract in Section 3 is authoritative and already implemented. Client-side plugin work (Section 8) landed in `feat/license-manager-client`; the commerce/licensing backend on veloom.co (one veloom-owned Laravel platform on Stripe Managed Payments as MoR) remains to be built to this spec.*
