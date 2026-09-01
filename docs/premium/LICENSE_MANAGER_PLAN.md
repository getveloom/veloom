# veloom License Manager — Implementation Plan

**Status:** Commerce/licensing provider decided — **Freemius** (Merchant of Record + WordPress licensing). Client-side hardening already landed (`feat/license-manager-client`). Remaining work is the Freemius integration + store setup.
**Goal:** Stand up the commercial infrastructure so a customer can **buy → receive a license → activate → use** veloom Premium, and so Premium can **auto-update**.
**Context:** The plugin already ships a complete *client-side* `LicenseManager` that talks to a generic `/api/licenses/*` contract. Freemius provides the whole commercial stack (checkout, tax as MoR, licensing, updates) plus a WordPress SDK. This document decides how veloom adopts Freemius and what happens to the existing client code.

---

## 0. TL;DR — decisions locked in

- **Provider: Freemius (decided).** Freemius is the **Merchant of Record** *and* the licensing/update backend. It handles checkout, payment processing, **global sales tax / VAT**, refunds, disputes/chargebacks, subscriptions, licensing, and plugin auto-updates — through one platform. We do **not** build our own licensing server, our own checkout, or our own tax handling.
- **Why the switch away from Stripe Managed Payments:** Managed Payments is a payments/tax MoR but **does not do software licensing** (no license keys, no per-site activation, no plugin update delivery). veloom needs licensing as a first-class feature, so a licensing-native MoR (Freemius) is the right tool. All prior Stripe-Managed-Payments planning is superseded by this document.
- **Integration model (decision needed — see Section 6):** Freemius ships a **WordPress SDK** that already implements license activation/deactivation, freemium gating, and updates. Two paths:
  - **A — Adopt the Freemius SDK** in the Premium build (recommended by Freemius; least code, native updates + licensing UI).
  - **B — Keep our existing `LicenseManager`** and point it at Freemius's REST API behind our own thin adapter (keeps our current client untouched, more glue code).
  Recommendation and trade-offs in Section 6. This is the one open architectural choice.
- **Tiers, pricing & activation limits (public plans).** Names are **Solo / Studio / Scale** (slugs `solo` / `studio` / `scale`). Both **monthly** and **yearly** billing; **USD = EUR** (same round number per currency, no FX conversion):

  | Tier (slug) | Sites | Monthly | Yearly | Yearly effective/mo | Save |
  | :--- | ---: | ---: | ---: | ---: | ---: |
  | **Solo** (`solo`) | 1 | €12 / $12 | €99 / $99 | €8.25 | ~31% |
  | **Studio** (`studio`) | 5 | €29 / $29 | €249 / $249 | €20.75 | ~28% |
  | **Scale** (`scale`) | 25 | €59 / $59 | €499 / $499 | €41.58 | ~30% |

  Yearly is the cheaper path (~30% off the monthly run-rate), which also reduces our per-transaction fee load (Section 3) versus 12 monthly charges. Renewal discount TBD (~30% market norm — Section 10).
- **Non-public slugs kept in code, not launched as tiers:** `lifetime` (∞ activations) and `developer`. Kept in the client plan allowlist so we can issue **one-off special licenses** (founders, investors, giveaways, internal/dev) without a plugin change; **not** shown on the pricing page.
- **Billing: monthly + yearly subscription (recurring).** No one-off/lifetime public plan. Yearly is positioned as the default (best value); monthly lowers the entry barrier.
- **Currencies: EUR + USD**, same round figure in each (e.g. €99/$99). No auto-conversion; each currency's price is set explicitly per plan in Freemius.
- **Dev/staging sites don't consume a paid activation.** Freemius does this **natively** — by default a license can be activated on localhost/staging/dev environments without consuming a paid seat (Section 4).
- **Premium ZIP delivery:** handled by Freemius (license-gated updates + downloads). We do not host or gate the ZIP ourselves.
- **Fast revocation:** already implemented client-side (Section 7.3); complements Freemius's own activation/deactivation.

Everything below is aligned to these decisions.

---

## 1. What already exists (client side)

Implemented in the plugin today:

| Piece | File | Behaviour |
| :--- | :--- | :--- |
| `LicenseManager` | `src/License/LicenseManager.php` | `activate()`, `deactivate()`, `revalidate()`, `isPremiumActive()`, `getStatus()`, `getLicenseKey()`, `scheduleDailyCheck()` — talks to a generic `/api/licenses/*` contract |
| License admin UI | `src/Settings/LicenseSettingsPage.php` | Activate/deactivate forms, status card, admin-post handlers |
| Feature gate | `src/API/Routes.php` → `wrapPremiumEndpoints()` | Returns **HTTP 402** `veloom_license_required` on premium routes when inactive |
| Update checker | `veloom-premium.php` | `update_plugins_veloom.co` filter → `GET https://veloom.co/api/updates/veloom-premium` |
| Boot wiring | `src/BootstrapPremium.php` | Singleton `LicenseManager`; daily cron `veloom_license_check`; single-event `veloom_license_recheck_now` |

This code is provider-agnostic: it expects a `valid`/`plan` JSON contract and gates premium features on it. Under Freemius it is **either** replaced by the Freemius SDK (path A) **or** kept and fed by a Freemius-backed adapter (path B). See Section 6.

**Client behaviour worth keeping regardless of path:**
- Status cached in `veloom_license_status` for **24 h**, **stale-while-revalidate**: reads never block on the network. **Fast revocation** is implemented — an explicit `valid:false` drops the cache immediately (Section 7.3).
- Feature gate is central in `Routes::wrapPremiumEndpoints()` (single, tested gate; HTTP 402 when inactive).
- Plan allowlist `['solo','studio','scale','lifetime','developer']`, filterable via `veloom/premium_plan_names`; public tiers `solo|studio|scale`.

---

## 2. What Freemius provides (so we don't build it)

Verified from Freemius docs/site (accessed 2026; paraphrased for licensing compliance):

- **Merchant of Record** — the legal seller to the end customer: payment processing, **sales tax / VAT collection + remittance**, fraud, chargebacks/disputes, and regulatory compliance, with full legal liability per transaction. ([freemius.com/blog/best-merchant-of-record-software-developers](https://freemius.com/blog/best-merchant-of-record-software-developers/))
- **Software licensing** — issue licenses, manage per-site **activations/deactivations**, revoke access; customers activate on install. ([freemius.com/software-licensing](https://freemius.com/software-licensing/))
- **WordPress SDK** — a WordPress.org-guideline-compliant PHP SDK that handles license activation, freemium free/premium/trial gating, opt-in, and **software updates**; deactivating the plugin auto-detaches the license to free the activation slot. ([SDK licensing docs](https://freemius.com/help/documentation/wordpress-sdk/integration/software-licensing/))
- **Dev/staging for free** — by default, generated licenses activate on **localhost/staging/dev** without consuming a paid activation. ([license-utilization](https://freemius.com/help/documentation/wordpress/license-utilization/))
- **Subscriptions, dunning, cart recovery, affiliates, analytics** — built in.
- **Checkout + customer portal + invoicing** — hosted; nothing for us to build.

---

## 3. Pricing / fees (what Freemius costs us)

Verified from [freemius.com/help/documentation/getting-started/our-pricing](https://freemius.com/help/documentation/getting-started/our-pricing/) (accessed 2026):

- **No upfront, setup, or monthly fees** — pure revenue share; you pay only on a successful sale.
- **Base rev-share: 4.7%** per successful transaction.
- **WordPress & Templates solution: +2.3%** (dedicated WP hosting of the store/SDK infra) → **7.0% total** for a WordPress plugin like veloom.
- **Gateway fees (~3.5% avg effective)** — Stripe/PayPal processing, negotiated by Freemius; **Freemius takes no cut of this** and no FX cut (you can receive payouts in the native currency).
- **Rev-share is NOT applied to the VAT/sales-tax portion**, nor to payouts, subscription payments, cart-recovery, dunning, affiliate, or PayPal transactions (no surcharges on those).
- **Growth pricing:** above **$50k/mo** gross, the rev-share steps down progressively — as low as **0.5%** on the portion above $100k/mo.
- **Refunds:** rev-share returned proportionally (gateways don't refund their processing fee). **Disputes/chargebacks** handled by Freemius (a $15–20 processor fee applies if a dispute is lost).

**Effective cost for veloom (WordPress plugin):** roughly **7% (Freemius) + ~3.5% (gateway) ≈ ~10.5%** of the product price on a typical sale, with VAT excluded from the rev-share base and the rate dropping at scale. Factor this into pricing + the renewal-discount decision (Section 9).

> Worked example from Freemius (a $100 product + 20% VAT): Freemius rev-share $4.70 (applied to the $100, not the VAT) + gateway ~$4.20 = **~$8.90 total fees**. Their published comparison puts competing MoRs at ~10.7–19.1% and self-run Stripe at ~7.7–12.5% once tax/invoicing/international layers are added. *(Figures paraphrased from Freemius's own comparison; treat as vendor-sourced.)*

---

## 4. How licensing + activations work under Freemius

- **License issuance:** on purchase, Freemius issues the license and manages its lifecycle (active/expired/refunded/cancelled) tied to the subscription.
- **Per-site activations:** each plan has an activation limit (we set **pro=1, team=5, agency=25**; the internal `lifetime` slug = unlimited). Freemius enforces the cap.
- **Activation / deactivation:** handled by the SDK (path A) or Freemius's REST API (path B). Deactivating the plugin **auto-frees** the activation slot for reuse on another site.
- **Dev/staging exemption:** localhost/staging/dev activate **without** consuming a paid seat — this satisfies our earlier "dev sites don't consume a slot" decision natively, no custom `.test`/`.local` logic needed.
- **Updates:** Freemius serves license-gated plugin updates + the ZIP; no self-hosted update server or download gating required.
- **Plan → feature gating:** `isPremiumActive()` / the premium plan allowlist still decides which veloom REST features unlock. Under path A the plan/license state comes from the Freemius SDK; under path B from our adapter. The central gate stays `Routes::wrapPremiumEndpoints()`.

---

## 5. Purchase / checkout flow (Freemius)

This is Blocker **B1** from `PREMIUM_BACKLOG.md`.

1. Create the veloom product in the Freemius dashboard; define plans **Solo** (`solo`), **Studio** (`studio`), **Scale** (`scale`) with **both monthly and yearly** prices in **EUR and USD** (Solo €12/$12·mo / €99/$99·yr; Studio €29/$29·mo / €249/$249·yr; Scale €59/$59·mo / €499/$499·yr) and activation limits 1 / 5 / 25. Keep `lifetime`/`developer` as unlisted/internal plans. Ensure the Freemius plan titles map to the slugs in `FreemiusManager::PLAN_MAP`.
2. Freemius hosts the **pricing/checkout** (embeddable on `veloom.co/#pricing`, already linked from `LicenseSettingsPage`). It collects payment, applies VAT as MoR, and issues the license + invoice.
3. On purchase the customer gets a license key + a download of the Premium build; auto-updates flow through Freemius thereafter.
4. Renewals/refunds/cancellations/expiry are handled by Freemius; the plugin reflects license state via the SDK (A) or a periodic validate against Freemius's API (B).
5. **Special/internal licenses (`lifetime`, `developer`)** are issued from the Freemius dashboard (not the public pricing page) — founder/investor/giveaway/internal QA.

---

## 6. Integration model — the one open decision

Freemius can drive veloom two ways. Both are viable; pick one before build.

### Path A — Adopt the Freemius WordPress SDK (recommended)

Bundle the Freemius PHP SDK into the **Premium** build and let it own licensing, activation UI, and updates.

- **Pros:** least custom code; native license activation/deactivation UI, freemium gating, and auto-updates; maintained by Freemius; dev/staging exemption and slot management for free; no self-hosted update server.
- **Cons:** a third-party SDK in the Premium bundle (opt-in screen, its own admin UI); veloom's own `LicenseManager`/`LicenseSettingsPage`/update-checker become partly redundant and would be retired or reduced to a thin bridge; the SDK must stay out of the **Free** build (WordPress.org) unless we deliberately use its freemium mode.
- **Feature gate:** keep `Routes::wrapPremiumEndpoints()`; feed it `isPremiumActive()` derived from the SDK's `can_use_premium_code()` / plan check via the existing `veloom/premium_plan_names` mapping.

### Path B — Keep our `LicenseManager`, back it with Freemius's API

Leave the existing client untouched and implement a **thin adapter** (small serverless/Laravel endpoint, or direct calls) that maps Freemius's licensing API to our `/api/licenses/*` contract (`valid`/`plan`/`expires_at`/`activations_*`).

- **Pros:** zero change to the shipped plugin client; our contract stays provider-agnostic (swap providers later without touching the plugin); no third-party SDK/opt-in UI in the bundle.
- **Cons:** we maintain the adapter + still need an update path (either proxy Freemius updates or keep our `update_plugins_veloom.co` checker pointed at an adapter); more glue, more to test; re-implements things the SDK already gives us.

### Recommendation — **Path A (chosen)**

**Path A** for speed and lowest maintenance — it's what Freemius is designed for, and it removes the need for a self-hosted licensing server, update server, and ZIP gating entirely. Keep **Path B** documented as the fallback if we ever want to drop the SDK or change providers, since our contract already supports it.

**Client-side bridge implemented (`feat/freemius-sdk-integration`):**
- `src/License/FreemiusManager.php` boots the SDK via `fs_dynamic_init()` (Premium-only) using `VELOOM_FS_*` constants, maps the Freemius plan → veloom allowlist slug, and registers a **`veloom/premium_is_active`** filter that short-circuits `LicenseManager::isPremiumActive()`. The central gate stays `Routes::wrapPremiumEndpoints()`.
- `LicenseManager::isPremiumActive()` gained a provider bridge: a non-null `veloom/premium_is_active` result wins; `null` defers to the built-in `/api/licenses` contract (so the existing path + its tests stay intact — this is what keeps Path B available).
- The official Freemius SDK (**v2.13.4**) is **vendored under `freemius/`** and ships in **both editions** (verified present in both builds). `FreemiusManager` lives in `src/Freemius/` and is edition-aware: Free boots it in freemium mode (`is_premium => false`), Premium with `is_premium => true`.
- Booted from `veloom-premium.php` on `plugins_loaded`. The live product ID (`38183`) + public key are **built in** as defaults, so it activates as soon as the vendored SDK loads — no wp-config needed. Overridable via `VELOOM_FS_*` for a staging sandbox (`docs/guides/WP_CONFIG_GUIDE.md`).
- **14-day trial** configured (no payment method required up front); `is_premium_only` set.
- **Updates handed to Freemius:** when the SDK is active, `veloom-premium.php` does **not** register its own `update_plugins_veloom.co` checker (extracted to `veloom_register_self_update_checker()`, called only when Freemius is inactive) — avoiding a double update source.
- Covered by `tests/Unit/License/FreemiusManagerTest.php` + bridge cases in `LicenseManagerTest`.

**Live product:** Freemius product **ID 38183**, public key `pk_94960ea846cff3d50dfcd24dc8e7c` (public by design; built into the Premium build). The **secret key is never** in the plugin/repo — server-side admin API only (see `WP_CONFIG_GUIDE.md`).

**Still to do (needs the dashboard):** create the Solo/Studio/Scale plans (monthly + yearly, EUR + USD, limits 1/5/25; titles must map to `FreemiusManager::PLAN_MAP`), upload the Premium build to Freemius, then verify end-to-end (Section 12). Optionally retire the redundant custom `/api/licenses` client once Freemius is confirmed live.

> Whichever path: the **central premium gate stays `Routes::wrapPremiumEndpoints()`** and the **plan allowlist** stays the mapping point (`veloom/premium_plan_names`).

---

## 7. Plugin-side changes

### 7.1 Already done (`feat/license-manager-client`)
1. ✅ **Single premium gate** — dead `BaseController::premiumGate()` removed; `Routes::wrapPremiumEndpoints()` is the one tested gate (HTTP 402). Covered by `tests/Unit/API/RoutesGateTest.php`.
2. ✅ **`VELOOM_LICENSE_API_BASE` override** — `LicenseManager::apiBase()` (staging licensing endpoint); documented in `docs/guides/WP_CONFIG_GUIDE.md`. (Still useful under path B; harmless under path A.)
3. ✅ **Fast revocation** (Section 7.3).
4. ✅ **Client test suite** — `LicenseManagerTest` + `RoutesGateTest`.

### 7.2 Freemius integration — status

- ✅ **Path A client bridge implemented**: `FreemiusManager` + `veloom/premium_is_active` bridge + tests.
- ✅ **SDK vendored:** official Freemius WordPress SDK **v2.13.4** under `freemius/` (Premium-only build path).
- ✅ **Live credentials wired:** product ID 38183 + public key built in (overridable via `VELOOM_FS_*`); 14-day trial configured.
- ✅ **Updates handed to Freemius** when active (own checker stands down).
- ⏳ **Needs the dashboard:** create Solo/Studio/Scale plans + upload the Premium build to Freemius; then end-to-end verify (Section 12).
- ⏳ **Optional later:** retire the redundant custom `/api/licenses` client once Freemius is confirmed live in production.
- ⏳ **Grace-period / offline messaging** — status-card UX. *Deferred.*

### 7.3 Fast revocation (implemented)

`LicenseManager::revalidate()`:
- Server reports **`valid:false`** (refund/cancel/revoke/expiry) → cached status **deleted immediately**; `isPremiumActive()` denies at once (no 24 h grace for revoked licenses).
- **Offline** (`WP_Error` / `5xx`) → cache **preserved** (transient outage never locks out a paying customer).
- **`valid:true`** → cache refreshed (plan/expiry updates on renewal).

A stale cache also schedules a near-immediate background re-check (`RECHECK_NOW_HOOK`), so effective revocation latency is "next background re-check", daily cron as the floor. Covered by `LicenseManagerTest`.

---

## 8. Security considerations

1. **License key storage on client** — XOR+base64 obfuscation in `LicenseManager::encrypt` is *not* cryptography; acceptable only because enforcement is server-side (Backlog C2). Under path A the SDK manages the key; under path B keep the current storage. Do not treat the stored key as a secret.
2. **Update delivery** — under path A, Freemius serves license-gated updates + ZIP (nothing for us to gate). Under path B, any self-served `download_url` **must** verify license + active plan before streaming the ZIP.
3. **Feature gate is server-side** — premium REST features are gated in `Routes::wrapPremiumEndpoints()`; client-side plan state is a convenience, not the enforcement boundary.
4. **Rate limiting & abuse** — Freemius handles activation abuse/caps; our own endpoints keep their existing rate limiting.
5. **Free build hygiene** — the Freemius SDK / any premium licensing code must **never** ship in the Free (`veloom-free.php`) WordPress.org build. The build already excludes premium-only material; verify the SDK is Premium-only.

---

## 9. Pricing benchmarks (verified market data)

All annual/subscription pricing, verified late-2026:

| Tool | Entry (1 site) | Mid | Top tier | Model |
| :--- | :--- | :--- | :--- | :--- |
| ACF Pro | Personal $49/yr (1) | — | unlimited sites | yearly, domain-based |
| WP Rocket | Single $59/yr (1) | Plus $119 (3) | Multi $299 (50) | yearly, **no lifetime** |
| SearchWP | from $99/yr (1) | — | $399/yr (top) | yearly |

- **Subscription (not lifetime) is the norm** (WP Rocket + SearchWP dropped lifetime; ACF is yearly) → validates our no-public-lifetime choice. We add monthly alongside yearly to lower the entry barrier, with yearly as the best-value default.
- **Renewal discount ~30%** is common (WP Rocket) → plan a similar incentive; net it against the ~10.5% Freemius+gateway cost (Section 3).
- **Site-count tiering** (1 → 3/5 → 50/unlimited) → our 1 / 5 / 25 ladder fits.
- Our yearly prices (€99/€249/€499) sit **above** single-purpose plugins, justified by veloom's broader headless/enterprise surface.

*Sources: advancedcustomfields.com, wp-rocket.me, searchwp.com (accessed 2026). Paraphrased for licensing compliance.*

---

## 10. Open questions to settle

1. ✅ **Integration path** — **Path A chosen and client bridge implemented** (Section 6/7.2).
2. ✅ **Tiers, names, pricing, currencies** — Solo/Studio/Scale; monthly €12/€29/€59 + yearly €99/€249/€499; EUR = USD (Section 0).
3. ✅ **Freemius freemium mode?** → **Yes — SDK ships in both editions.** Free runs the SDK in freemium mode (opt-in analytics + upgrade prompts, no paid features), WordPress.org-compliant because tracking is strictly opt-in. `FreemiusManager` lives in `src/Freemius/` (not premium-only) and `freemius/` ships in both builds; the edition sets `is_premium` from `VELOOM_EDITION`.
4. ✅ **Trial?** → **14-day trial**, no payment method required up front (configured in `FreemiusManager`).
5. ✅ **Updates?** → **Freemius owns updates** when active; veloom's own checker stands down (Section 7.2).
6. **Renewal discount %** — confirm (market ~30%), net against ~10.5% fees. *(Set in the Freemius dashboard.)*

---

## 11. Step-by-step implementation order

1. Create the veloom product + plans (`solo`/`studio`/`scale`, monthly + yearly, EUR + USD, limits 1/5/25) in the Freemius dashboard; keep `lifetime`/`developer` unlisted.
2. **Decide path A vs B** (Section 6).
3. **Path A:** integrate the Freemius SDK into the Premium bootstrap; map plan/license → `isPremiumActive()`; keep `Routes::wrapPremiumEndpoints()` as the gate; retire redundant custom licensing/update code; verify the SDK is excluded from the Free build.
   **Path B:** build the Freemius→`/api/licenses/*` adapter + update path.
4. Embed Freemius checkout on `veloom.co/#pricing`.
5. Configure dev/staging free activations, trial (if any), renewal discount.
6. End-to-end verification (Section 12).

---

## 12. Definition of Done

- [ ] Buy a plan via Freemius checkout → receive a license + Premium download.
- [ ] Activate in **Settings → veloom → License** (or the Freemius opt-in UI under path A) → premium features unlock; status shows plan/expiry/activations.
- [ ] A premium REST endpoint returns 200 with a valid license; returns **402 `veloom_license_required`** without one.
- [ ] Deactivate frees a slot; re-activating on another site works within the plan cap.
- [ ] Dev/staging host does **not** consume a paid activation (Freemius default).
- [ ] WP Admin shows an available update; updating pulls the license-gated ZIP (via Freemius under path A).
- [ ] Refund/cancel/expiry flips the plugin to inactive on the next re-check (fast revocation — Section 7.3).
- [ ] Freemius SDK / premium licensing code is **absent** from the Free (`veloom-free.php`) build.
- [x] Client test suite green (client-side license + gate tests landed).
- [ ] `PREMIUM_BACKLOG.md` items B1–B4 checked off. **C1 done.**

---

*Owner: veloom maintainers · Companion to the Premium backlog and release guide. Provider = **Freemius** (Merchant of Record + WordPress licensing/updates). The one open decision is the integration path (Section 6, recommend A). Client-side hardening (Section 7.1) landed in `feat/license-manager-client`.*
