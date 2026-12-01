# Premium / Freemius / License Reference Audit

**Branch:** `chore/remove-freemius-cleanup` (off `development`)  
**Date:** 2026 (audit run)  
**Goal:** Complete map of every change required to make veloom fully free and open-source — no premium tier, no license gating, no BootstrapPremium split, no Freemius.

---

## Summary Answer

There is **no Freemius SDK left in the tracked source tree** — it was already removed in a prior step. What remains is the **premium-tier architecture** built on top of the AGPL codebase: a `BootstrapPremium` class, a `LicenseManager`, a `LicenseSettingsPage`, a `Routes::wrapPremiumEndpoints()` license gate, an edition-detection constant system (`VELOOM_PREMIUM_LOADED` / `VELOOM_EDITION`), premium build scripts, and documentation/marketing copy that describes the Free vs Premium split.

**Primary work** to fully open-source: delete 5 source files (`src/BootstrapPremium.php`, `src/License/LicenseManager.php`, `src/Settings/LicenseSettingsPage.php`), simplify `veloom.php` and `src/API/Routes.php` to boot only `BootstrapFree` without any license gate, remove premium build artifacts and scripts, and update all documentation.

**Secondary work**: remove inline `// Premium` comments from code that now ships everything, update `readme.txt` / `README.md` / `CHANGELOG.md` / docs to remove Free-vs-Premium framing, and delete tests that exist only for the license system.

---

## Evidence — Complete Reference Map

### 1. `veloom.php` — Main Plugin Entry (SOURCE CODE gating premium at runtime)

The entry point implements the entire edition-detection and boot-branching system:

| Line | Content | Classification |
|------|---------|----------------|
| 6 | `Description: … Premium unlocks edge delivery, omnichannel, enterprise caching…` | DOCUMENTATION needing update |
| 43–44 | `define('VELOOM_PREMIUM_LOADED', is_readable(__DIR__ . '/src/BootstrapPremium.php'));` | SOURCE CODE gating — must be removed |
| 62 | `define('VELOOM_EDITION', VELOOM_PREMIUM_LOADED ? 'premium' : 'free');` | SOURCE CODE gating — replace with `'open'` or remove |
| 84–89 | `if (! VELOOM_PREMIUM_LOADED) { … BootstrapFree … return; }` | SOURCE CODE gating — remove branch; keep only BootstrapFree boot |
| 91–118 | Premium boot block: `veloom_register_self_update_checker()`, `new LicenseManager()`, license notice, `BootstrapPremium::boot()`, `scheduleDailyCheck()` | SOURCE CODE gating — delete entire block |
| 127–132 | `register_activation_hook`: `if (VELOOM_PREMIUM_LOADED) { AuditLog::createTable(); }` | SOURCE CODE gating — remove guard; `AuditLog::createTable()` can be retained or removed depending on feature retention decision |
| 141–148 | `register_deactivation_hook`: `if (VELOOM_PREMIUM_LOADED) { wp_clear_scheduled_hook(LicenseManager::CRON_HOOK); … }` | SOURCE CODE gating — remove entire guarded block (no license cron to clear) |
| 155–196 | `veloom_register_self_update_checker()` function — self-hosted update checker hitting `veloom.co/api/updates/veloom-premium` | SOURCE CODE gating — delete entire function |

**Recommended replacement for `veloom.php` boot section:** Remove the `VELOOM_PREMIUM_LOADED` constant definition and replace the branching boot logic with a single unconditional call: `(new \Veloom\BootstrapFree(VELOOM_FILE))->boot();`. Keep `VELOOM_EDITION` only if needed elsewhere, set to `'open'` unconditionally, or remove it.

---

### 2. `src/BootstrapPremium.php` — Premium Bootstrap (DEAD CODE / orphan → delete)

The entire file is the premium service-registration layer. It `extends BootstrapFree` and registers ~50 premium-only services including `LicenseManager`, JWT auth, Redis, CDN, edge delivery, omnichannel, GraphQL, SDK ecosystem, multisite, audit log, etc.

After the transition this class has no purpose. **Delete the file.**

Key references inside it:
- Line 88: `use Veloom\License\LicenseManager;`
- Line 147: `final class BootstrapPremium extends BootstrapFree`
- Lines 157–165: `LicenseManager` singleton registration + cron hooks
- Lines 177–180: `LicenseSettingsPage` registration comment
- Lines 1051–1056: `Routes` override injecting `LicenseManager` and premium controllers
- Lines 1064–1101: `premiumControllers()` method — full list of premium-only controllers
- Lines 1102–1130: `onPremiumStatusTransition()` — premium transition handler

---

### 3. `src/License/LicenseManager.php` — License Manager (SOURCE CODE gating → delete)

The entire file implements the license-key activation/deactivation/validation cycle against `https://veloom.co/api/licenses`. With no premium tier there is no license to manage.

Key references:
- Line 30: `final class LicenseManager`
- Lines 32–36: `OPTION_KEY`, `STATUS_OPTION_KEY`, `CRON_HOOK`, `RECHECK_NOW_HOOK` constants
- Line 39: `API_BASE = 'https://veloom.co/api/licenses'`
- Line 79: `isPremiumActive()` — the primary runtime gate
- Lines 119–165: `activate()` — calls veloom.co licensing API
- Lines 167–192: `deactivate()`
- Lines 194–221: `revalidate()` — daily cron validation

**Delete the file and the entire `src/License/` directory.**

---

### 4. `src/Settings/LicenseSettingsPage.php` — License UI (SOURCE CODE gating → delete)

The admin License tab, instantiated only by `BootstrapPremium`. Contains the activate/deactivate form and status card UI.

Key references:
- Line 7: `use Veloom\License\LicenseManager;`
- Line 10: class docblock: "Premium edition only"
- Line 27: `final class LicenseSettingsPage`
- Lines 40–41: `admin_post_veloom_activate_license` / `admin_post_veloom_deactivate_license` action hooks
- Lines 68, 74, 76, 84, 90, 98, 102, 114: license activation/deactivation UI copy mentioning "veloom Premium License", "Get a license key at veloom.co"

**Delete the file.**

---

### 5. `src/API/Routes.php` — License Gate (SOURCE CODE gating → simplify)

| Line | Content | Classification |
|------|---------|----------------|
| 10 | `use Veloom\License\LicenseManager;` | SOURCE CODE gating — remove |
| 25 | `@param LicenseManager|null $licenseManager Null in Free edition.` | SOURCE CODE gating — remove parameter |
| 41 | `private readonly ?LicenseManager $licenseManager = null,` | SOURCE CODE gating — remove parameter |
| 23 | `@param array<int, object>|null $freeControllers` (docblock about license-gating) | SOURCE CODE gating — simplify docblock |
| 28 | Parameter: `$freeControllers … routes that must NOT be license-gated` | SOURCE CODE gating — remove parameter |
| 74–97 | Entire `if ($this->licenseManager !== null && $this->freeControllers !== null)` branch with `wrapPremiumEndpoints` | SOURCE CODE gating — delete branch; always use the simple all-controllers path |
| 125–126 | `if ($this->licenseManager !== null && method_exists($controller, 'setLicenseManager'))` | SOURCE CODE gating — remove |
| 140–196 | Entire `wrapPremiumEndpoints()` method | SOURCE CODE gating — delete |

**After simplification:** `Routes` should take only `$controllers` and `$authenticator` (plus `$scopeValidator` and `$multiTenant` if those are still needed for JWT / multisite). The `register()` method becomes a simple `$this->registerControllers($this->controllers, $ns)`.

---

### 6. `src/API/Controllers/BaseController.php` — License Manager Reference (DEAD CODE → clean up)

| Line | Content | Classification |
|------|---------|----------------|
| 11 | `use Veloom\License\LicenseManager;` | DEAD CODE — remove |
| 21 | `protected ?LicenseManager $licenseManager = null;` | DEAD CODE — remove |
| 50–53 | `setLicenseManager()` setter method | DEAD CODE — remove |
| 76–82 | Comment block: "Premium license gate" / "Routes::wrapPremiumEndpoints()" | DEAD CODE — remove comment |

---

### 7. `src/Settings/SettingsPage.php` — License Tab Wiring (DEAD CODE → clean up)

| Line | Content | Classification |
|------|---------|----------------|
| 30 | `private ?LicenseSettingsPage $licenseTab = null;` | DEAD CODE — remove |
| 62–64 | `setLicenseTab()` setter | DEAD CODE — remove |

Also: the `render()` method presumably dispatches to `$this->licenseTab->renderTab()` for `$tab === 'license'` — that branch should be removed (verify in `SettingsFormRenderer`).

---

### 8. `src/Settings/SettingsRepository.php` — Premium Comment Labels (minor cleanup)

| Lines | Content | Classification |
|-------|---------|----------------|
| 159, 165, 171, 185, 190, 201, 223 | `// Premium — JWT Auth`, `// Premium — Scoped tokens`, etc. | DEAD CODE / orphan — these comments mark settings as "Premium"; since everything ships, remove the labels or rename them |

The settings themselves (JWT auth, scoped tokens, IP ACL, multisite, deployment, syndication) are still valid; only the `// Premium` label is misleading.

---

### 9. `src/Settings/DashboardPage.php` — Premium-Only Service Guards (SOURCE CODE gating → update)

| Line | Content | Classification |
|------|---------|----------------|
| 18–19 | Docblock: "Premium-only services. BootstrapPremium overrides…" | DOCUMENTATION needing update |
| 53 | `echo esc_html__('The Audit Log requires veloom Premium.', 'veloom');` | SOURCE CODE gating — if `AuditLog` ships unconditionally, remove gate message |
| 157 | `echo esc_html__('API Metrics require veloom Premium.', 'veloom');` | SOURCE CODE gating — if `MetricsCollector` ships unconditionally, remove gate message |

If the decision is to ship all services unconditionally (no Free/Premium split), `AuditLog` and `MetricsCollector` will be injected as non-null and these `null`-guard branches will never be reached; they can be removed.

---

### 10. `src/API/Controllers/*.php` — Controller Docblock Comments (minor DEAD CODE)

Several controller docblocks contain "Premium-only" / "license-gated" copy:

| File | Line | Content | Classification |
|------|------|---------|----------------|
| `CollaborationController.php` | 17–18 | `Premium-only (license-gated centrally by Routes::wrapPremiumEndpoints())` | DEAD CODE — remove sentence |
| `ComposableContentController.php` | 18–19 | Same pattern | DEAD CODE — remove sentence |
| `ContractsController.php` | 273 | `BootstrapPremium whenever ACF / CMB2 / Meta Box / Pods saves a field` | DEAD CODE — replace with `BootstrapFree` |
| `HealthController.php` | 123, 128 | `// FIX B5-3: AuditLog is Premium-only (null in Free)` etc. | DEAD CODE — remove Premium annotation from comments |
| `PostsController.php` | 19, 21, 30–31, 67, 130, 183 | Multiple "premium", "Free build", "Free edition" comments | DEAD CODE — remove all premium/free framing comments |

---

### 11. `src/API/Middleware/BearerTokenAuthenticator.php` — Premium Comment Labels (minor DEAD CODE)

| Lines | Content | Classification |
|-------|---------|----------------|
| 23 | `// Premium auth services — nullable so Free tier works without them.` | DEAD CODE — remove comment |
| 51 | `// 1. Checks the IP allowlist / blocklist (Premium)` | DEAD CODE — remove "(Premium)" annotation |
| 60 | `// --- IP Access Control (Premium) ---` | DEAD CODE — remove "(Premium)" annotation |
| 83 | `// --- Scope enforcement (Premium) —` | DEAD CODE — remove "(Premium)" annotation |
| 115 | `// --- JWT path (Premium) ---` | DEAD CODE — remove "(Premium)" annotation |

---

### 12. `src/Cache/CacheManager.php` — Premium Comment Labels

| Line | Content | Classification |
|------|---------|----------------|
| 29 | `// Injected in Premium (where Redis is available…)` | DEAD CODE — remove "(Premium)" annotation |
| 50 | `// injected via the constructor (BootstrapPremium passes it explicitly).` | DEAD CODE — update to BootstrapFree |
| 102 | `// When a RequestCoalescer is injected (Premium), concurrent requests…` | DEAD CODE — remove "(Premium)" annotation |

---

### 13. `src/Bootstrap.php` — Deprecated Monolith Reference to BootstrapPremium

| Lines | Content | Classification |
|-------|---------|----------------|
| 121, 126, 130, 133 | `@deprecated … use BootstrapFree or BootstrapPremium instead.` | DEAD CODE — remove BootstrapPremium from deprecation message |
| 385 | `// just as it is in BootstrapFree / BootstrapPremium.` | DEAD CODE — remove BootstrapPremium mention |

---

### 14. `src/BootstrapFree.php` — BootstrapPremium Cross-References (minor cleanup)

| Lines | Content | Classification |
|-------|---------|----------------|
| 82–83 | Docblock: "Registers only Free-tier services and hooks. BootstrapPremium extends this class…" | DEAD CODE — update docblock |
| 428 | "Each sub-method is overridable by BootstrapPremium without copy-pasting" | DEAD CODE — remove reference |
| 487 | "Free tier: transient backend only. Premium overrides SseBackendInterface." | DEAD CODE — remove "(Premium)" framing |
| 515 | "Free tier: ACF + Yoast only. Premium overrides field/SEO provider registries." | DEAD CODE — remove framing |
| 628–629 | `null, // AuditLog — Premium only; null in Free edition.` / `null, // MetricsCollector — Premium only; null in Free edition.` | SOURCE CODE gating — if services are merged, inject real instances instead of null |
| 721 | `null, // No license manager in Free edition.` | SOURCE CODE gating — remove (no LicenseManager at all) |
| 730 | "Overridden in BootstrapPremium to append premium controllers." | DEAD CODE — update |
| 762 | "Private helpers (shared with BootstrapPremium via inheritance)" | DEAD CODE — update |

---

### 15. `src/CLI/Commands.php` — Premium-Required Error Messages (SOURCE CODE gating → remove)

| Lines | Content | Classification |
|-------|---------|----------------|
| 232 | `$this->logError('Audit log requires veloom Premium.');` | SOURCE CODE gating — remove guard; inject real service |
| 268 | `$this->logError('Metrics require veloom Premium.');` | SOURCE CODE gating — remove guard |
| 309 | `$this->logError('Embeddings require veloom Premium.');` | SOURCE CODE gating — remove guard |
| 371 | `$this->logError('Auto-tagging requires veloom Premium.');` | SOURCE CODE gating — remove guard |
| 436 | `$this->logError('Scheduled content commands require veloom Premium.');` | SOURCE CODE gating — remove guard |
| 499 | `$this->logError('Editorial workflow commands require veloom Premium.');` | SOURCE CODE gating — remove guard |
| 591 | `$this->logError('Deployment commands require veloom Premium.');` | SOURCE CODE gating — remove guard |
| 695 | `$this->logError('Syndication commands require veloom Premium.');` | SOURCE CODE gating — remove guard |
| 859 | `$this->logError('Content contracts require veloom Premium.');` | SOURCE CODE gating — remove guard |

These guards check `if ($this->someService === null)`. Once `BootstrapFree` injects real instances unconditionally, the `null` checks become unreachable and the error messages are dead. Remove them or convert to actual error handling.

---

### 16. `src/Deployment/Providers/DeploymentProviderInterface.php` — Docblock

| Line | Content | Classification |
|------|---------|----------------|
| 11 | `* Four built-in providers ship with veloom Premium:` | DOCUMENTATION needing update — remove "Premium" |

---

### 17. `src/Syndication/ContentMirrorScheduler.php` — Premium Endpoint Logic

| Lines | Content | Classification |
|-------|---------|----------------|
| 40 | `* Called from BootstrapPremium after service registration.` | DEAD CODE — update to BootstrapFree |
| 127–128 | `// P1 #19: try the Premium AI endpoint first; fall back to the standard /posts endpoint … on 404 or 402.` | SOURCE CODE (runtime behavior) — the 402/404 fallback logic can be retained but comment should be updated; "Premium AI endpoint" label is misleading once everything is open |
| 153 | `// On 404 / 402 from the Premium endpoint, retry once via the Free endpoint.` | DEAD CODE — update comment |

---

### 18. `src/Extensions/CapabilityAdvertisement.php`

| Line | Content | Classification |
|------|---------|----------------|
| 110 | `* Called once from BootstrapPremium::boot() after all WP plugins are loaded.` | DEAD CODE — update to BootstrapFree |

---

### 19. `src/Editorial/AnnotationEngine.php`

| Line | Content | Classification |
|------|---------|----------------|
| 83 | `* BootstrapPremium) emails the post author.` | DEAD CODE — update |

---

### 20. `src/Support/WpDebugLogger.php`

| Line | Content | Classification |
|------|---------|----------------|
| 13 | `* ### Registration example (BootstrapFree / BootstrapPremium):` | DEAD CODE — remove BootstrapPremium |

---

### 21. `src/Support/Container.php`

| Line | Content | Classification |
|------|---------|----------------|
| 71 | `// (e.g. Premium overriding Free services) takes effect.` | DEAD CODE — update comment |

---

### 22. `phpstan-bootstrap.php` — Edition Constants (CONFIG needing update)

| Lines | Content | Classification |
|-------|---------|----------------|
| 27–29 | `// Edition detection — PHPStan analyses the full premium source tree. … define('VELOOM_PREMIUM_LOADED', true);` | CONFIG needing update — remove or set to `false`; with no premium the constant is meaningless |
| 52–53 | `define('VELOOM_EDITION', 'premium');` | CONFIG needing update — change to `'open'` or remove |

---

### 23. `build/build.php` — Build Pipeline (CONFIG needing update → simplify or delete)

The entire `PREMIUM_PATHS` constant and free-vs-premium edition split exist for the premium distribution model. Relevant lines:

| Lines | Content | Classification |
|-------|---------|----------------|
| 11, 23, 25, 26, 32, 37–91 | Docblock and edition parameter: `free` vs `premium` editions | CONFIG — simplify to single-edition build |
| 91–92 | `if (! in_array($edition, ['free', 'premium'], true))` | CONFIG — update or simplify |
| 96–97 | `$isFullSource = ($edition === 'premium');` | CONFIG — remove premium branch |
| 110 | `$slugSuffix = $edition === 'free' ? '' : '-premium';` | CONFIG — remove |
| 119–231 | Entire `PREMIUM_PATHS` constant and all path lists | CONFIG — delete |
| 238, 258 | Comments about premium internals and release process | CONFIG — update |
| 340–357 | Free strip logic using `PREMIUM_PATHS` | CONFIG — delete |
| 395–405 | Edition-specific `composer.json` with `veloom/veloom-premium` | CONFIG — delete premium branch |
| 424–432 | `$slug = $edition === 'premium' ? 'veloom-premium' : 'veloom'` | CONFIG — remove |

---

### 24. `build/build-premium.sh` — Premium Build Script (CONFIG → delete)

The entire file exists only to build the premium edition. **Delete the file.**

Lines 3–74: All content references "veloom Premium Edition Build", `builds/veloom-premium/`, premium ZIP path.

---

### 25. `build/package-premium.sh` — Premium Packager (CONFIG → delete)

The entire file packages the premium plugin for distribution. **Delete the file.**

Lines 3–206: All content references premium packaging, `builds/veloom-premium-${VERSION}.zip`, `src/BootstrapPremium.php` required-file checks.

---

### 26. `build/build-free.sh` — Free Build Script (CONFIG needing update)

| Lines | Content | Classification |
|-------|---------|----------------|
| 12–13 | `# veloom.php — GPL-licensed plugin entry point` / `# src/ — Free-only PHP source (Premium classes stripped)` | CONFIG / DOCUMENTATION — update to reflect single open-source build |

The script will become the only build script; rename it to `build/build.sh` or simplify it.

---

### 27. `composer.json` — Build Scripts and Notes (CONFIG needing update)

| Lines | Content | Classification |
|-------|---------|----------------|
| 37, 39, 42 | `"build:premium"`, `"zip:premium"`, `"zip:all"` scripts | CONFIG — remove premium scripts |
| 57 | `"notes"`: "One codebase … free (WordPress.org, premium paths stripped) and premium (full source) packages" | CONFIG — update to describe single open-source distribution |

---

### 28. `package.json` — npm/pnpm Scripts (CONFIG needing update)

| Lines | Content | Classification |
|-------|---------|----------------|
| 4 | `"description": "… Build scripts for Free and Premium editions."` | CONFIG — update description |
| 9, 10, 12, 13, 17, 18 | `build:premium`, `build:all`, `package:premium`, `package:premium:version`, `release:premium`, `release:all` | CONFIG — remove all premium scripts |

---

### 29. `.github/workflows/ci.yml` — `LICENSE-PREMIUM` Reference (CONFIG needing update)

| Line | Content | Classification |
|------|---------|----------------|
| 44 | `- 'LICENSE-PREMIUM'` in `paths-ignore` | CONFIG — remove (file does not exist in tree; likely a stale reference) |

---

### 30. `.gitignore` — Freemius Comment (minor DOCUMENTATION)

| Lines | Content | Classification |
|-------|---------|----------------|
| 21 | `# Root-staged distributable ZIPs (Freemius deploy action requires the file at` | DOCUMENTATION — update comment to remove Freemius reference |

The rule itself (`/veloom-*.zip`) is still correct.

---

### 31. `tests/smoke-free-build.php` — Smoke Test (CONFIG → replace or delete)

The entire smoke test exists to validate that the premium-stripped free build boots cleanly and that the full-source premium build also boots. With a single open-source codebase both concepts disappear.

| Lines | Content | Classification |
|-------|---------|----------------|
| 9, 12–13, 16 | "stripped-free build smoke test", "premium paths", "premium class" | CONFIG — the entire file becomes irrelevant or needs replacement with a simple boot smoke test |
| 34–66 | `--premium` subprocess phase | CONFIG — delete |
| 71–89 | `PREMIUM_PATHS` parsing from `build/build.php` | CONFIG — delete |
| 121, 145–147, 165, 176–184, 201–216, 272–283 | Premium strip verification, edition assertions | CONFIG — delete |

**Replace** with a minimal smoke test that boots `BootstrapFree` from the full source and asserts no fatal.

---

### 32. `tests/Unit/License/LicenseManagerTest.php` — License Test File (DEAD CODE → delete)

The entire test file covers `LicenseManager` functionality — activation, deactivation, `isPremiumActive()`, plan allowlist, cron hooks — which no longer exists. **Delete the file.**

---

### 33. `tests/Unit/API/RoutesGateTest.php` — License Gate Test (DEAD CODE → delete or rewrite)

Tests `Routes::wrapPremiumEndpoints()` which will be deleted. References `LicenseManager` and `veloom_license_required` error codes.

| Line | Content | Classification |
|------|---------|----------------|
| 14 | `use Veloom\License\LicenseManager;` | DEAD CODE |
| 21–25, 36, 39–55 | All test methods covering the license gate | DEAD CODE |

**Delete the file** (or repurpose to test `Routes::register()` with the simplified signature if that test is valuable).

---

### 34. `tests/Unit/Auth/MultiTenantManagerTest.php` — License Key Option Name Test (minor DEAD CODE)

| Lines | Content | Classification |
|-------|---------|----------------|
| 66, 85, 101 | `$this->assertSame('veloom_license', $m->namespaceKey('veloom_license'));` | DEAD CODE — these test that the multisite namespace function handles `veloom_license` as an option key; once `LicenseManager` is gone, this specific assertion is dead |

The surrounding `MultiTenantManager` tests are valid; only remove the `veloom_license` assertions.

---

### 35. `readme.txt` — WordPress.org Listing (DOCUMENTATION needing update)

| Lines | Content | Classification |
|-------|---------|----------------|
| 49 | "ready for multilingual setups when used with veloom Premium" | DOCUMENTATION — remove "with veloom Premium" |
| 78–113 | Entire `= veloom Premium =` section | DOCUMENTATION — delete section |
| 151 | "Webhook Platform v2 … is a Premium feature." | DOCUMENTATION — remove; it ships unconditionally |
| 181–182 | "New 'wporg' build edition … strips the Freemius SDK" / "FreemiusManager instantiation guarded with class_exists()" | HISTORICAL changelog entry — retain as history |
| 188 | "@fs_premium_only and PREMIUM_PATHS" | HISTORICAL changelog entry — retain |
| 223 | "Freemius deployment workflow updated" | HISTORICAL changelog entry — retain |
| 267–277 | `New (Premium):` / `Improved (Premium):` changelog entries | HISTORICAL changelog entry — retain (they describe what was added; not consumer-facing state) |

---

### 36. `README.md` — GitHub README (DOCUMENTATION needing update)

| Lines | Content | Classification |
|-------|---------|----------------|
| 48–80 | `## Free vs Premium` section and comparison table | DOCUMENTATION — delete section or rewrite as "All features included" |
| 248–251 | `### 🌍 Edge-Native Delivery Layer — Premium` / `> veloom Premium. Not included in the Free edition.` | DOCUMENTATION — remove "(Premium)" callout |
| 288–291 | `### 📡 Omnichannel Content Distribution — Premium` | DOCUMENTATION — remove "(Premium)" callout |
| 595 | `/audit-log … — Premium admin` | DOCUMENTATION — remove "(Premium)" label |
| 1271 | `veloom Premium is a paid distribution of the same AGPL-licensed code, sold and supported at veloom.co.` | DOCUMENTATION — delete line |

---

### 37. `CHANGELOG.md` — Changelog (HISTORICAL / DOCUMENTATION)

| Lines | Content | Classification |
|-------|---------|----------------|
| 7 | "in code, plugin headers, and Freemius" | HISTORICAL changelog entry — update sentence going forward; leave old entry as history |
| 19–40 | Freemius SDK, wporg build edition | HISTORICAL changelog entry — retain |
| 166, 184, 186 | "Freemius deploy workflow" | HISTORICAL changelog entry — retain |
| 195 | "free + premium generated composer.json" | HISTORICAL changelog entry — retain |
| 277 | "FreemiusManager is_object() guard" | HISTORICAL changelog entry — retain |
| 431, 477, 490–543 | "Premium", "BootstrapPremium" in feature descriptions | HISTORICAL changelog entry — retain (describing what was introduced) |
| 605–619 | "Free/Premium split", "Phase 1 (Inventory)" | HISTORICAL changelog entry — retain |
| 674–708 | "Bootstrap integration (src/BootstrapPremium.php)" | HISTORICAL changelog entry — retain |
| 796–817 | "Free / Premium split", "BootstrapPremium", "LicenseManager", "PremiumFeature", "RequiresPremiumTrait" | HISTORICAL changelog entry — retain (documents what was built; describes history) |

**New changelog entry** should be added at the top of `CHANGELOG.md` describing the removal of the premium tier.

---

### 38. `docs/guides/RELEASING.md` — Release Guide (DOCUMENTATION needing update)

The entire document describes a Free/Premium dual-distribution model. With a single open-source release:

- Remove "veloom Premium" distribution track  
- Remove `PREMIUM_PATHS` / strip verification section  
- Remove `composer zip:premium` commands  
- Remove premium package distribution steps (step 7)  
- Pre-release checklist: remove `PREMIUM_PATHS` check and `composer smoke` premium phase  
- Branch model table: remove Premium column  

---

### 39. `docs/guides/WP_CONFIG_GUIDE.md` — Config Guide (DOCUMENTATION needing update)

| Lines | Content | Classification |
|-------|---------|----------------|
| 66–87 | Entire `## Optional: License API Base Override (Premium)` section | DOCUMENTATION — delete section |

---

### 40. `docs/architecture/ARCHITECTURE.md` — Architecture Doc (DOCUMENTATION needing update)

| Lines | Content | Classification |
|-------|---------|----------------|
| 16 | "Free / Premium split is enforced by service composition…" | DOCUMENTATION — update |
| 35–51 | "Route Registration" section describing the Free/Premium split in `Routes::register()` | DOCUMENTATION — update to reflect simplified `Routes` |
| 67 | "### JWT Authentication (Premium)" heading | DOCUMENTATION — remove "(Premium)" |
| 81 | "(Premium) mode" in IpAccessControl | DOCUMENTATION — remove "(Premium)" |
| 138 | "`ContentMirrorScheduler` tries the Premium /ai/sitemap-embeddings endpoint first. On 402 or 404…" | DOCUMENTATION — update |
| 162–176 | Entire "## License Gate" section | DOCUMENTATION — delete section |
| 250 | "Free-tier features and the core Premium services" | DOCUMENTATION — update |
| 264 | "per-controller premiumGate() helper" / "premium routes are gated centrally" | DOCUMENTATION — update |
| 288 | "$licenseManager === null guard in the license-gate closure" | DOCUMENTATION — update |

---

### 41. `docs/README.md` — Docs Index (DOCUMENTATION needing update)

| Lines | Content | Classification |
|-------|---------|----------------|
| 16 | `└── premium/        Commercial: Premium backlog & license manager plan` | DOCUMENTATION — remove |
| 23–24 | `VELOOM_LICENSE_API_BASE` reference in WP_CONFIG_GUIDE description | DOCUMENTATION — remove |
| 24 | "how the Free edition reaches main/WordPress.org without Premium code" in RELEASING description | DOCUMENTATION — update |
| 29–30 | `### premium/` section and `PREMIUM_BACKLOG.md` link | DOCUMENTATION — remove |
| 54 | `premium/PREMIUM_BACKLOG.md` table row | DOCUMENTATION — remove |

---

### 42. `docs/premium/PREMIUM_BACKLOG.md` — Premium Backlog (DEAD CODE → delete)

The entire file documents the premium release backlog. With no premium tier it has no purpose. **Delete the file and the `docs/premium/` directory.**

---

### 43. `docs/product/ROADMAP.md` — Product Roadmap (DOCUMENTATION needing update)

| Lines | Content | Classification |
|-------|---------|----------------|
| 100 | `1.0.4 … strips Freemius SDK for scanner compliance` | HISTORICAL — retain |
| 142–143 | `✅ Premium` in competitive comparison table for Edge delivery / Omnichannel | DOCUMENTATION — change to `✅` (no longer premium-only) |

---

### 44. `SECURITY.md` — Security Policy (DOCUMENTATION needing update)

| Line | Content | Classification |
|------|---------|----------------|
| 62 | "License keys are XOR-obfuscated in the database (real validation is server-side)" | DOCUMENTATION — delete line (no license keys) |

---

## Files / Directories to Delete Entirely

| Path | Reason |
|------|--------|
| `src/BootstrapPremium.php` | Premium bootstrap — no longer needed |
| `src/License/` (directory) | `LicenseManager.php` — entire licensing system |
| `src/Settings/LicenseSettingsPage.php` | License admin UI |
| `build/build-premium.sh` | Premium build script |
| `build/package-premium.sh` | Premium packager |
| `docs/premium/` (directory) | `PREMIUM_BACKLOG.md` — premium planning doc |
| `tests/Unit/License/LicenseManagerTest.php` | Tests for the now-deleted LicenseManager |

---

## Files to Modify (Summary by File)

| File | Nature of change |
|------|-----------------|
| `veloom.php` | Remove edition detection, all VELOOM_PREMIUM_LOADED guards, premium boot block, update checker function |
| `src/API/Routes.php` | Remove LicenseManager parameter, `wrapPremiumEndpoints()` method, free/premium branching in `register()` |
| `src/API/Controllers/BaseController.php` | Remove `setLicenseManager()`, `$licenseManager` property, premium comment |
| `src/Settings/SettingsPage.php` | Remove `$licenseTab` property and `setLicenseTab()` setter; remove license tab dispatch |
| `src/Settings/SettingsRepository.php` | Remove `// Premium —` comment labels |
| `src/Settings/DashboardPage.php` | Remove "requires veloom Premium" messages; update docblock |
| `src/BootstrapFree.php` | Update docblock, inject real instances for AuditLog/MetricsCollector (or remove null params depending on feature-merge decision), remove BootstrapPremium cross-references |
| `src/Bootstrap.php` | Remove BootstrapPremium mentions from deprecation notice |
| `src/CLI/Commands.php` | Remove all "requires veloom Premium" error branches |
| `src/Cache/CacheManager.php` | Remove "Premium" annotation comments |
| `src/API/Middleware/BearerTokenAuthenticator.php` | Remove "(Premium)" annotations from comments |
| `src/Deployment/Providers/DeploymentProviderInterface.php` | Remove "Premium" from docblock |
| `src/Syndication/ContentMirrorScheduler.php` | Update "BootstrapPremium" and "Premium endpoint" comments |
| `src/Extensions/CapabilityAdvertisement.php` | Update "BootstrapPremium" in docblock |
| `src/Editorial/AnnotationEngine.php` | Update "BootstrapPremium" comment |
| `src/Support/WpDebugLogger.php` | Remove BootstrapPremium from example |
| `src/Support/Container.php` | Update "Premium overriding Free services" comment |
| `phpstan-bootstrap.php` | Remove/update `VELOOM_PREMIUM_LOADED` and `VELOOM_EDITION` = `'premium'` |
| `build/build.php` | Remove `premium` edition support, `PREMIUM_PATHS` constant, all free-vs-premium branching |
| `build/build-free.sh` | Rename to `build/build.sh`; remove "Free-only" / "Premium classes stripped" copy |
| `composer.json` | Remove `build:premium`, `zip:premium`, `zip:all` scripts; update `extra.veloom.notes` |
| `package.json` | Remove all premium scripts and update description |
| `.github/workflows/ci.yml` | Remove `LICENSE-PREMIUM` from `paths-ignore` |
| `.gitignore` | Update Freemius comment on the `/veloom-*.zip` rule |
| `tests/smoke-free-build.php` | Delete or rewrite as simple single-edition boot smoke test |
| `tests/Unit/API/RoutesGateTest.php` | Delete (tests now-deleted wrapPremiumEndpoints) |
| `tests/Unit/Auth/MultiTenantManagerTest.php` | Remove `veloom_license` key assertions |
| `readme.txt` | Delete `= veloom Premium =` section; remove "Premium" feature labels |
| `README.md` | Delete `## Free vs Premium` table; remove "(Premium)" callouts |
| `CHANGELOG.md` | Add new entry describing removal; keep historical entries unchanged |
| `docs/guides/RELEASING.md` | Rewrite for single open-source distribution |
| `docs/guides/WP_CONFIG_GUIDE.md` | Remove "License API Base Override (Premium)" section |
| `docs/architecture/ARCHITECTURE.md` | Remove "License Gate" section; update route registration docs |
| `docs/README.md` | Remove premium/ references |
| `docs/product/ROADMAP.md` | Remove "Premium" labels from competitive table |
| `SECURITY.md` | Remove "License keys are XOR-obfuscated" line |

---

## Conclusions and Recommendations

### What the codebase actually is today (pre-removal)

The plugin already has **no Freemius SDK** in source. What exists is a hand-rolled premium tier: a license manager calling a `veloom.co` server that does not exist yet (as documented in `docs/premium/PREMIUM_BACKLOG.md`), a service-composition split (`BootstrapFree` / `BootstrapPremium`) that keeps premium classes out of the free build, and a `Routes::wrapPremiumEndpoints()` license gate that returns HTTP 402. The PREMIUM_BACKLOG itself notes premium was never release-ready because the backend licensing server was never built.

### Key architectural decision the coder must make

The Premium services (JWT auth, Redis/Memcached, CDN, edge delivery, multisite, audit log, etc.) are all fully implemented PHP classes in `src/`. The question is: **does "fully open-source" mean (a) ship everything unconditionally from `BootstrapFree`, or (b) ship everything but keep the classes optional / activated only when configured?**

Option (a) is simpler: wire all services into `BootstrapFree`, remove all null guards, remove all "requires Premium" messages. This is the cleaner outcome and matches the user's intent.

Option (b) leaves the nullable injection pattern in place, which keeps the code defensive but preserves confusing "requires Premium" messaging.

**Recommendation: use option (a).** Delete `BootstrapPremium`, update `BootstrapFree` to register all services unconditionally, remove all license gates and Premium copy, and delete the license system entirely.

### Open question: `veloom-premium.php`

The file `veloom-premium.php` is referenced extensively in `build/build.php`, `build/package-premium.sh`, `CHANGELOG.md`, and `docs/premium/PREMIUM_BACKLOG.md` — but **the file does not exist in the current working tree** (confirmed with `git ls-files`). It was already removed in a prior commit on this branch. No action needed beyond removing the stale references to it.

### Open question: `AuditLog` and `MetricsCollector` in `BootstrapFree`

`BootstrapFree` currently passes `null` for `AuditLog` and `MetricsCollector` to `HealthController` and `DashboardPage`. Fully merging means injecting real instances unconditionally. This requires that `AuditLog::createTable()` is called on activation for all users (not just premium), which is a one-time DB table creation — acceptable.

### Impact on the test suite

The test suite currently runs against the full source (PHPUnit never sees the stripped free build). After removal:
- `tests/Unit/License/LicenseManagerTest.php` — delete entirely
- `tests/Unit/API/RoutesGateTest.php` — delete entirely (or repurpose)
- `tests/smoke-free-build.php` — rewrite as single-edition smoke test

The remaining ~600+ tests cover real functionality and should pass unchanged.
