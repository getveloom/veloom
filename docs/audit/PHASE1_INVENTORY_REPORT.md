# Phase 1 — Codebase-Inventur: Befundbericht

**Branch:** `audit/phase-1-inventory`
**Datum:** 2026-08-28
**Scope:** `build/build.php`, `src/BootstrapFree.php`, `src/BootstrapPremium.php`, `src/Settings/DashboardPage.php`, `composer.json`
**Analysierte Dateien:** 203 PHP-Dateien in `src/`

---

## Zusammenfassung

| # | Schweregrad | Bereich | Kurzbeschreibung |
|---|---|---|---|
| F-1 | 🔴 **KRITISCH** | Build / Separation of Concerns | Dead-Imports in `BootstrapFree.php` auf nicht-existente Free-Build-Klassen |
| F-2 | 🔴 **KRITISCH** | Build / Composer | Namespace-Casing-Bug in `build/build.php` → Autoloader kaputt |
| F-3 | 🟠 **HOCH** | DI-Graph | `DashboardPage` erhält `null` für non-nullable `AuditLog` + `MetricsCollector` in Premium |
| F-4 | 🟡 **MITTEL** | Hook-Lifecycle | `update_option_veloom_settings` hat 3 separate Handler → potenzielle Dreifach-Ausführung |
| F-5 | 🟡 **MITTEL** | Hook-Lifecycle | `save_post` hat in Premium 7 separate Closures auf 4 verschiedenen Prioritäten |
| F-6 | 🟢 **INFO** | Codestil | `phpunit.xml.dist` deklariert keine PHP-Mindestversion |
| F-7 | 🟢 **INFO** | PSR-12 | `BootstrapFree.php` importiert `WpmlProvider` + `PolylangProvider` als Dead Code |

**Positiv:** Alle 203 PHP-Dateien enthalten `declare(strict_types=1)`. Build-Script führt korrekt `--no-dev --optimize-autoloader` aus. `src/Bootstrap.php` (deprecated) wird korrekt aus dem Free-Build ausgeschlossen.

---

## Schritt 1.1 — Build-Script-Analyse (`build/build.php`)

### Funktionsweise (verifiziert)

```
php build/build.php free    → builds/veloom/
php build/build.php premium → builds/veloom-premium/
```

**Free-Build-Pipeline:**
1. Kopiert alle Plugin-Dateien nach `builds/veloom/`
2. Entfernt `PREMIUM_PATHS` (35 Einträge) und `ALWAYS_EXCLUDE`
3. Benennt `veloom-free.php` → `veloom.php` um
4. Führt `composer install --no-dev --optimize-autoloader` aus
5. Entfernt `composer.lock` und Dev-Artefakte

**Premium-Build-Pipeline:**
1. Kopiert alle Dateien, behält alles
2. Benennt `veloom-premium.php` → `veloom.php` um, entfernt `veloom-free.php`
3. Führt `composer install --no-dev --optimize-autoloader` aus

### Free-Build-Whitelist (aus `PREMIUM_PATHS` abgeleitet)

Die folgenden `src/`-Verzeichnisse/-Dateien verbleiben im Free-Build:

```
src/AI/                         ← VOLLSTÄNDIG (alle 3 Dateien)
src/API/Controllers/            ← OHNE Premium-Controller (ContentModeling, GraphQL,
                                   MediaOptimization, Observability, Realtime,
                                   SdkEcosystem, SemanticSearch, AiContent,
                                   CollaborativeComment, ContentApproval, Contracts,
                                   Deployment, DeveloperPortal, Editorial,
                                   ExtensionRegistry, Scheduled, Studio, Syndication)
src/API/Middleware/             ← VOLLSTÄNDIG
src/API/Routes.php              ← VOLLSTÄNDIG
src/Auth/                       ← OHNE AuditLog, IpAccessControl, JwtAuthenticator,
                                   MultiTenantManager, TokenScopeValidator
                                   (JwtRevocationList, RoutePermissionPolicy,
                                   TokenManager, TokenScope bleiben)
src/Bootstrap.php               ← AUSGESCHLOSSEN (deprecated, explizit in excludes[])
src/BootstrapFree.php           ← VOLLSTÄNDIG
src/BootstrapPremium.php        ← AUSGESCHLOSSEN
src/Cache/                      ← OHNE RedisCacheAdapter, MemcachedCacheAdapter
src/CDN/                        ← VOLLSTÄNDIG ENTFERNT
src/CLI/Commands.php            ← VOLLSTÄNDIG
src/Content/                    ← OHNE BlockPatternLibrary, ContentRelationshipGraph,
                                   ContentDiffEngine, SchemaDriftDetector, PostTypeRegistrar
src/Contracts/                  ← VOLLSTÄNDIG (CustomFieldProviderInterface, ContentContract,
                                   ContentContractEngine, ContractViolation, TypedContentRouter)
src/Deployment/                 ← VOLLSTÄNDIG (nicht in PREMIUM_PATHS!)  ⚠ siehe F-8
src/Developer/                  ← VOLLSTÄNDIG (nicht in PREMIUM_PATHS!)  ⚠ siehe F-8
src/Edge/                       ← VOLLSTÄNDIG
src/Editorial/                  ← VOLLSTÄNDIG (nicht in PREMIUM_PATHS!)  ⚠ siehe F-8
src/Extensions/                 ← VOLLSTÄNDIG (nicht in PREMIUM_PATHS!)  ⚠ siehe F-8
src/Fields/                     ← OHNE MetaBoxProvider, Cmb2Provider, CarbonFieldsProvider,
                                   PodsFieldProvider, FieldmanagerFieldProvider
src/GraphQL/                    ← VOLLSTÄNDIG ENTFERNT
src/Helpers/                    ← VOLLSTÄNDIG
src/License/                    ← VOLLSTÄNDIG ENTFERNT
src/Media/                      ← OHNE ImageTransformer, BlurhashGenerator, SrcsetGenerator,
                                   VideoMetadataExtractor, SvgSanitizer, CdnUrlRewriter,
                                   MediaTransformRequest (MediaTransformer bleibt)
src/Multilingual/               ← VOLLSTÄNDIG ENTFERNT  ⚠ siehe F-1
src/Observability/              ← VOLLSTÄNDIG ENTFERNT
src/Omnichannel/                ← VOLLSTÄNDIG
src/OpenAPI/                    ← VOLLSTÄNDIG
src/Preview/                    ← VOLLSTÄNDIG
src/Realtime/                   ← OHNE RedisPubSubBackend
src/SDK/                        ← OHNE ZodSchemaGenerator, ReactHooksGenerator,
                                   NextjsIntegrationGenerator, NuxtModuleGenerator,
                                   AstroIntegrationGenerator, NpmSdkPublisher,
                                   BlockPreviewRenderer
src/SEO/                        ← OHNE RankMathSeoProvider, AioSeoProvider, SeoPressSeoProvider
src/Settings/                   ← OHNE LicenseSettingsPage (nicht in PREMIUM_PATHS!)  ⚠ F-8
src/Studio/                     ← VOLLSTÄNDIG (nicht in PREMIUM_PATHS!)  ⚠ F-8
src/Support/                    ← VOLLSTÄNDIG
src/Syndication/                ← VOLLSTÄNDIG (nicht in PREMIUM_PATHS!)  ⚠ F-8
src/Transformers/               ← VOLLSTÄNDIG
src/Webhooks/                   ← VOLLSTÄNDIG
```

> ⚠ **F-8 (Folgebefund, MITTEL):** Die Verzeichnisse `src/Deployment/`, `src/Developer/`,
> `src/Editorial/`, `src/Extensions/`, `src/Studio/`, `src/Syndication/`,
> `src/Contracts/ContentContractEngine.php`, `src/Settings/LicenseSettingsPage.php`
> sind **nicht** in `PREMIUM_PATHS` gelistet und landen damit vollständig im Free-Build.
> Diese Klassen sind rein Premium-funktional, enthalten jedoch keine Laufzeitreferenzen
> die im Free-Betrieb aufgerufen werden (keine Hooks, keine Controller-Registrierung).
> Risikoklasse: **Code-Leak** (proprietäre Logik im GPLv2-Artefakt), kein Laufzeitfehler.

---

## Befund F-1 🔴 KRITISCH — Dead-Imports in `BootstrapFree.php`

**Datei:** `src/BootstrapFree.php`, Zeilen 48–50

```php
use Veloom\Multilingual\MultilingualProviderRegistry;
use Veloom\Multilingual\Providers\PolylangProvider;   // ← DEAD CODE
use Veloom\Multilingual\Providers\WpmlProvider;       // ← DEAD CODE
```

**Problem:** `src/Multilingual/` ist in `PREMIUM_PATHS` und wird komplett aus dem
Free-Build entfernt. Die Klassen `PolylangProvider` und `WpmlProvider` existieren im
Free-Build-Artefakt nicht. Die `use`-Statements zeigen jedoch auf diese Klassen.

**Tatsächliche Nutzung in BootstrapFree:**
```php
// Zeile 460 — korrekt, leere Registry, kein PolylangProvider/WpmlProvider instanziiert:
$c->singleton(MultilingualProviderRegistry::class, static fn () => new MultilingualProviderRegistry([]));
```

`PolylangProvider` und `WpmlProvider` werden in `BootstrapFree` **nie instanziiert**.
Die `use`-Statements sind reiner Dead Code.

**Auswirkung:** Mit `optimize-autoloader` (classmap) löst PHP den Import zur Ladezeit auf.
Sind die Klassen nicht in der Classmap, wird ein `E_WARNING` oder `Fatal Error` ausgelöst,
abhängig davon, ob der Autoloader lazy oder eager arbeitet. Mit `--classmap-authoritative`
wäre es ein sofortiger Fatal Error beim Plugin-Load.

**Fix:** Zeilen 49–50 aus `BootstrapFree.php` entfernen.

---

## Befund F-2 🔴 KRITISCH — Namespace-Casing-Bug in `build/build.php`

**Datei:** `build/build.php`, Funktion `writeComposerJson()`, beide Editionen

```php
// FEHLERHAFT (aktuell):
'autoload' => ['psr-4' => ['veloom\\' => 'src/']],

// KORREKT (sollte sein):
'autoload' => ['psr-4' => ['Veloom\\' => 'src/']],
```

**Problem:** PHP-Namespaces sind case-sensitive. Der gesamte Quellcode deklariert
`namespace Veloom\...` (Großbuchstabe). Der generierte `composer.json` im Build-Artefakt
verwendet `veloom\\` (Kleinbuchstabe). Nach `composer install --optimize-autoloader`
wird eine Classmap generiert, die alle Klassen unter `Veloom\` erwartet — aber der
PSR-4-Fallback würde `veloom\` suchen. Auf case-sensitiven Dateisystemen (Linux,
Produktionsserver) bricht der Autoloader vollständig zusammen.

**Fix:** In `writeComposerJson()` beide `'veloom\\'` durch `'Veloom\\'` ersetzen.

---

## Befund F-3 🟠 HOCH — `DashboardPage` mit `null` in Premium

**Datei:** `src/BootstrapFree.php`, `registerAdminServices()`

```php
$c->singleton(DashboardPage::class, fn ($c) => new DashboardPage(
    null, // AuditLog    — Premium only; null in Free edition.
    null, // MetricsCollector — Premium only; null in Free edition.
    $c->get(CacheManager::class),
    $c->get(SettingsRepository::class),
));
```

**Problem:** `DashboardPage::__construct()` deklariert:
```php
public function __construct(
    private readonly AuditLog         $auditLog,       // NON-NULLABLE
    private readonly MetricsCollector $metrics,        // NON-NULLABLE
    ...
)
```

`BootstrapPremium` überschreibt `DashboardPage::class` **nicht** im Container.
Im Premium-Betrieb wird also ebenfalls die Free-Registrierung mit `null, null` verwendet.
Der erste Aufruf von `$this->auditLog->recent(50)` in `DashboardPage::renderAuditTab()`
verursacht einen **Fatal Error** (`Call to a member function recent() on null`).

**Betroffene Methoden:** `renderAuditTab()`, `renderMetricsTab()` in `DashboardPage`.

**Fix-Optionen:**
- A) `BootstrapPremium` überschreibt `DashboardPage::class` mit echten Instanzen.
- B) `DashboardPage` macht `AuditLog` und `MetricsCollector` nullable (`?AuditLog`, `?MetricsCollector`)
  und prüft intern mit `null`-Guards.
- **Empfehlung:** Option A (explizite Premium-Registrierung) — entspricht dem bestehenden
  Override-Pattern für `HealthController` und hält DashboardPage typsicher.

---

## Befund F-4 🟡 MITTEL — `update_option_veloom_settings` dreifach registriert

**Hook:** `update_option_veloom_settings`

| Registrierung | Datei | Zeile | Priorität | Callback |
|---|---|---|---|---|
| 1 | `BootstrapFree.php` | 168 | 10 | `handleSettingsUpdate` (Webhook-Dispatch) |
| 2 | `BootstrapFree.php` | 169 | 10 | `flushAllCache` |
| 3 | `BootstrapPremium.php` | 602 | 10 | `invalidateTags(['studio:collection'])` |
| 4 | `BootstrapPremium.php` | 628 | 10 | `invalidateTags(['contracts:collection'])` |

**Problem:** In Premium feuern 4 Callbacks auf `update_option_veloom_settings`.
Callback 2 (`flushAllCache`) ruft bereits `flushAll()` auf — ein vollständiger Cache-Flush.
Callbacks 3 und 4 rufen danach `invalidateTags()` auf einem bereits vollständig
geleerten Cache auf, was zwar nicht schadet, aber redundant ist.

**Fix:** Callbacks 3 und 4 in `BootstrapPremium` entfernen; `flushAllCache()` (Free)
schließt alle Tags ein.

---

## Befund F-5 🟡 MITTEL — `save_post` sieben separate Closures in Premium

**Hook:** `save_post`

| # | Datei | Zeile | Prio | Callback |
|---|---|---|---|---|
| 1 | `BootstrapFree.php` | 149 | 10 | `handleContentUpdate` (Webhook) |
| 2 | `BootstrapFree.php` | 151 | 10 | `flushContentCache` |
| 3 | `BootstrapPremium.php` | 366 | 10 | Embedding scheduleEmbedding |
| 4 | `BootstrapPremium.php` | 384 | 20 | Cache-Batch: ai/editorial/developer/syndication/studio/contracts |
| 5 | `BootstrapPremium.php` | 482* | 10 | `ScheduledContentManager::onPostScheduled` (via transition) |
| 6 | `BootstrapPremium.php` | 603 | 25 | `invalidateTags(['studio:collection'])` |
| 7 | `BootstrapPremium.php` | 627 | 25 | `invalidateTags(['contracts:collection'])` |

\* Zeile 482 ist `transition_post_status`, nicht `save_post` — hier zur Vollständigkeit.

**Problem:** Callbacks 6 und 7 invalidieren `studio:collection` und `contracts:collection`
— diese sind bereits in Callback 4 (Prio 20) enthalten. Dreifache Cache-Invalidierung
für dieselben Tags.

**Fix:** Callbacks 6 und 7 (`save_post` prio 25) aus `BootstrapPremium` entfernen;
der konsolidierte Batch-Hook (Prio 20) übernimmt beide Tags bereits.

---

## Befund F-6 🟢 INFO — `phpunit.xml.dist` ohne PHP-Mindestversion

**Datei:** `phpunit.xml.dist`

Die PHPUnit-Konfiguration deklariert keine `<php><ini name="..."/>` oder
`minPHPVersion`-Angabe. Für wordpress.org-Submissions wird eine explizite
PHP-Versionsanforderung in der CI-Konfiguration empfohlen.

**Fix:** Ergänzung eines `<php>` Blocks oder Dokumentation in `.github/workflows/`.
Kein funktionaler Impact.

---

## Befund F-7 🟢 INFO — Dead-Code-Imports in `BootstrapFree.php`

Identisch mit F-1 beschrieben. Separat aufgeführt zur Priorisierung:
Die Imports `WpmlProvider` und `PolylangProvider` sind Dead Code im Free-Kontext
(werden nie instanziiert), sind aber auch harmlos wenn der Free-Build `src/Multilingual/`
**nicht** entfernen würde. Das Risiko entsteht ausschließlich durch die Build-Strip-Logik.

---

## Schritt 1.3 — DI-Graph-Übersicht

### Free-Edition (`BootstrapFree`)

**Registrierte Singletons (69):**

| Gruppe | Services |
|---|---|
| Core | `SettingsRepository`, `CacheManager`, `TokenManager`, `JwtRevocationList`, `RoutePermissionPolicy`, `LoggerInterface` |
| Webhooks | `WebhookPayloadFactory`, `WebhookDeliveryLog`, `WebhookSubscriptionRegistry`, `SubscriptionFilter`, `ConditionalDeliveryEvaluator`, `EventDeduplicator`, `WebhookEndpointHealthMonitor`, `WebhookDispatcher` |
| Realtime | `PreviewTokenCodec`, `PreviewManager`, `SseEmitter`, `SseBackendInterface`, `ChannelRegistry`, `RealtimeManager`, `RealtimeEventDispatcher` |
| Transformers | `CustomBlockMappingRegistry`, `BlockTransformer`, `FieldValueNormalizer`, `AcfFieldProvider`, `FieldProviderRegistry`, `SeoProviderRegistry`, `SEOTransformer`, `MultilingualProviderRegistry`, `UserTransformer`, `TermTransformer`, `MediaTransformer`, `MenuTransformer`, `PostTransformer`, `PageTransformer` |
| OpenAPI | `SchemaBuilder`, `Generator`, `TypeScriptSdkGenerator` |
| Edge | `EdgeCacheManifest`, `EdgeWorkerRuntime`, `StreamingResponseEngine` |
| Omnichannel | `OmnichannelChannelRegistry`, `AdaptiveContentEngine`, `StructuredDataPublisher` |
| Middleware | `RateLimiter`, `CorsPolicy`, `RestPerformanceManager`, `BearerTokenAuthenticator` |
| Admin | `SettingsPage`, `DashboardPage` |
| Controllers | 22 Free-Controller + `Commands` |
| Routes | `Routes` |

**Direkte `$container->get()` in `boot()` (9):**

| Service | Verwendung |
|---|---|
| `SettingsPage` | Admin-Menü + Settings-Hooks |
| `DashboardPage` | Verknüpfung mit SettingsPage |
| `Routes` | `rest_api_init` |
| `RestPerformanceManager` | `rest_pre/post_dispatch` |
| `WebhookDispatcher` | Async-Cron-Hooks |
| `SettingsRepository` | Realtime-Feature-Flag |
| `RealtimeEventDispatcher` | Realtime-Hooks (conditional) |
| `Commands` | WP-CLI |
| `CacheManager` | `handleFlushCache` |

**DI-Konsistenz Free:** ✅ Alle 9 `get()`-Aufrufe haben passende `singleton()`-Registrierungen.

### Premium-Edition (`BootstrapPremium`)

**Zusätzliche / überschriebene Singletons (89):**

Überschreibungen (invalidieren Free-Instanz): `CacheManager`, `BearerTokenAuthenticator`,
`FieldProviderRegistry`, `SeoProviderRegistry`, `SEOTransformer`, `PostTransformer`,
`PageTransformer`, `SseBackendInterface`, `HealthController::class`, `Commands`,
`Routes`, `AcfFieldProvider`, `FieldValueNormalizer`

**DI-Konsistenz Premium:** ⚠ Befund F-3 (DashboardPage nicht überschrieben, non-nullable).
Alle anderen `get()`-Aufrufe haben passende Registrierungen.

---

## Schritt 1.4 — Hook-Register-Inventar

### `BootstrapFree::boot()` — 41 Hooks

| Hook-Name | Typ | Prio | Callback |
|---|---|---|---|
| `admin_menu` | action | 10 | `SettingsPage::registerMenu` |
| `admin_init` | action | 10 | `SettingsPage::registerSettings` |
| `admin_post_veloom_create_token` | action | 10 | `SettingsPage::handleCreateToken` |
| `admin_post_veloom_regenerate_preview_secret` | action | 10 | `SettingsPage::handleRegeneratePreviewSecret` |
| `admin_post_veloom_revoke_token` | action | 10 | `SettingsPage::handleRevokeToken` |
| `admin_post_veloom_send_test_webhook` | action | 10 | `SettingsPage::handleSendTestWebhook` |
| `admin_post_veloom_clear_webhook_log` | action | 10 | `SettingsPage::handleClearWebhookLog` |
| `admin_post_veloom_flush_cache` | action | 10 | `BootstrapFree::handleFlushCache` |
| `rest_api_init` | action | 10 | `Routes::register` |
| `rest_pre_dispatch` | filter | 10 | `RestPerformanceManager::maybeInterceptRequest` |
| `rest_post_dispatch` | filter | 10 | `RestPerformanceManager::filterResponse` |
| `transition_post_status` | action | 10 | `handleStatusTransition` (Webhook) |
| `save_post` | action | 10 | `handleContentUpdate` (Webhook) |
| `save_post` | action | 10 | `flushContentCache` |
| `before_delete_post` | action | 10 | `handleContentDeletion` (Webhook) |
| `deleted_post` | action | 10 | `flushContentCache` |
| `trashed_post` | action | 10 | `flushContentCache` |
| `untrashed_post` | action | 10 | `flushContentCache` |
| `updated_post_meta` | action | 10 | `handleSeoMetaUpdate` |
| `added_post_meta` | action | 10 | `handleSeoMetaUpdate` |
| `deleted_post_meta` | action | 10 | `handleSeoMetaDelete` |
| `created_term` | action | 10 | `flushTermCaches` |
| `edited_terms` | action | 10 | `flushTermCaches` |
| `delete_term` | action | 10 | `flushTermCaches` |
| `wp_update_nav_menu` | action | 10 | `handleMenuUpdate` |
| `wp_delete_nav_menu` | action | 10 | `handleMenuDelete` |
| `wp_update_nav_menu` | action | 10 | `flushMenuCache` |
| `wp_delete_nav_menu` | action | 10 | `flushMenuCache` |
| `switch_theme` | action | 10 | `flushAllCache` |
| `update_option_veloom_settings` | action | 10 | `handleSettingsUpdate` |
| `update_option_veloom_settings` | action | 10 | `flushAllCache` |
| `update_option_blogname` | action | 10 | `flushSiteCache` |
| `update_option_blogdescription` | action | 10 | `flushSiteCache` |
| `update_option_site_icon` | action | 10 | `flushSiteCache` |
| `profile_update` | action | 10 | `flushUserCache` |
| `user_register` | action | 10 | `flushUserCache` |
| `deleted_user` | action | 10 | `flushUserCache` |
| `set_user_role` | action | 10 | `flushUserCache` |
| `add_attachment` | action | 10 | `flushMediaCache` |
| `edit_attachment` | action | 10 | `flushMediaCache` |
| `delete_attachment` | action | 10 | `flushMediaCache` |
| `save_post` *(conditional)* | action | 20 | `RealtimeEventDispatcher::onSavePost` |
| `before_delete_post` *(conditional)* | action | 20 | `RealtimeEventDispatcher::onDeletePost` |
| `transition_post_status` *(conditional)* | action | 20 | `RealtimeEventDispatcher::onTransitionStatus` |
| `veloom_webhook_deliver` | action | 10 | Async-Cron Deliver |
| `veloom_webhook_retry` | action | 10 | Async-Cron Retry |

### `BootstrapPremium::registerServices()` — 21 zusätzliche Hooks

| Hook-Name | Typ | Prio | Callback / Bemerkung |
|---|---|---|---|
| `LicenseManager::CRON_HOOK` | action | 10 | License-Revalidierung täglich |
| `veloom_license_recheck_now` | action | 10 | Einzel-Revalidierung |
| `veloom_send_unhealthy_endpoint_email` | action | 10 | E-Mail bei deaktiviertem Webhook-Endpoint |
| `admin_init` | action | 10 | License-Tab-Registrierung (**+1 zu Free**) |
| `ContentEmbeddingManager::HOOK_EMBED_POST` | action | 10 | Cron-Embedding |
| `save_post` | action | 10 | Embedding `scheduleEmbedding` |
| `before_delete_post` | action | 10 | Embedding `deleteEmbedding` |
| `save_post` | action | 20 | Cache-Batch (ai/editorial/developer/syndication/studio/contracts) |
| `before_delete_post` | action | 20 | Cache-Batch |
| `transition_post_status` | action | 10 | Auto-Deployment |
| `transition_post_status` | action | 10 | `ScheduledContentManager::onPostScheduled` |
| `transition_post_status` | action | 10 | Contract-Drift-Check |
| `veloom/deployment_triggered` | action | 10 | Deploy-Timestamp aktualisieren |
| `plugins_loaded` | action | 99 | `CapabilityAdvertisement::dispatch` |
| `admin_init` | action | 10 | `VeloomCompatibilityStandard::auditAndNotify` (**+2 zu Free**) |
| `admin_notices` | action | 10 | Inkompatibilitäts-Notices |
| `update_option_veloom_settings` | action | 10 | `invalidateTags(['studio:collection'])` (**redundant**, F-4) |
| `save_post` | action | 25 | `invalidateTags(['studio:collection'])` (**redundant**, F-5) |
| `save_post` | action | 25 | `invalidateTags(['contracts:collection'])` (**redundant**, F-5) |
| `update_option_veloom_settings` | action | 10 | `invalidateTags(['contracts:collection'])` (**redundant**, F-4) |
| `transition_post_status` | action | 10 | Contract-Violation-Check bei `publish` |

---

## Schritt 1.5 — Composer-Build-Audit

| Prüfpunkt | Ergebnis |
|---|---|
| `--no-dev` in Build-Script | ✅ Korrekt |
| `--optimize-autoloader` in Build-Script | ✅ Korrekt |
| `composer.lock` aus Build entfernt | ✅ Korrekt |
| `tests/` aus Build ausgeschlossen | ✅ Korrekt |
| `build/` aus Build ausgeschlossen | ✅ Korrekt |
| PSR-4 Namespace Casing in `writeComposerJson()` | 🔴 `'veloom\\'` statt `'Veloom\\'` (F-2) |
| Separate `composer.json` je Edition | ✅ Korrekt (wird zur Build-Zeit generiert) |
| `phpunit.xml.dist` aus Build ausgeschlossen | ✅ Korrekt |
| PHP-Version `^8.2` in `composer.json` | ✅ Konsistent mit Plugin-Headern |
| `extra.veloom.editions` Metadaten | ✅ Vollständig (`entry`, `slug`, `license`, `wporg`, `update_uri`) |
| `phpunit.xml.dist` PHP-Mindestversion | ⚠ Nicht deklariert (F-6, INFO) |

---

## Priorisierte Fix-Liste für Phase 2

| Prio | Befund | Aktion | Datei(en) |
|---|---|---|---|
| P0 | F-2 | `'veloom\\'` → `'Veloom\\'` in `writeComposerJson()` | `build/build.php` |
| P0 | F-1 | `use WpmlProvider` + `use PolylangProvider` aus BootstrapFree entfernen | `src/BootstrapFree.php` |
| P1 | F-3 | `DashboardPage` in `BootstrapPremium` mit echten Instanzen überschreiben | `src/BootstrapPremium.php` |
| P2 | F-4 | Redundante `update_option_veloom_settings`-Callbacks in Premium entfernen | `src/BootstrapPremium.php` |
| P2 | F-5 | Redundante `save_post` prio-25-Callbacks in Premium entfernen | `src/BootstrapPremium.php` |
| P3 | F-8 | Premium-only-Verzeichnisse zu `PREMIUM_PATHS` ergänzen | `build/build.php` |
| P4 | F-6 | PHP-Mindestversion in `phpunit.xml.dist` ergänzen | `phpunit.xml.dist` |

---

*Erstellt von: Kiro — Phase 1 Architektur-Audit*
*Nächster Schritt: Phase 2 — Separation of Concerns Fixes (Befunde F-1, F-2, F-3, F-4, F-5, F-8)*
