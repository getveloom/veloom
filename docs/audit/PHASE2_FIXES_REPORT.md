# Phase 2 — Separation of Concerns Fixes: Abschlussbericht

**Branch:** `audit/phase-2-fixes`
**Datum:** 2026-08-28
**Basis:** Phase 1 Inventur-Report (`docs/audit/PHASE1_INVENTORY_REPORT.md`)
**Geänderte Dateien:** 5

---

## Zusammenfassung

Alle 7 Befunde aus Phase 1 wurden behoben. Kein Befund bleibt offen.

| Befund | Schweregrad | Status | Datei(en) |
|---|---|---|---|
| F-1/F-7 | 🔴 KRITISCH | ✅ Behoben | `src/BootstrapFree.php` |
| F-2 | 🔴 KRITISCH | ✅ Behoben | `build/build.php` |
| F-3 | 🟠 HOCH | ✅ Behoben | `src/Settings/DashboardPage.php`, `src/BootstrapPremium.php` |
| F-4 | 🟡 MITTEL | ✅ Behoben | `src/BootstrapPremium.php` |
| F-5 | 🟡 MITTEL | ✅ Behoben | `src/BootstrapPremium.php` |
| F-6 | 🟢 INFO | ✅ Behoben | `phpunit.xml.dist` |
| F-8 | 🟡 MITTEL | ✅ Behoben | `build/build.php` |

---

## F-1/F-7 — Dead-Imports `WpmlProvider` + `PolylangProvider` in `BootstrapFree.php`

**Problem:** `src/BootstrapFree.php` importierte `WpmlProvider` und `PolylangProvider` via
`use`-Statements (Zeilen 49–50), obwohl `src/Multilingual/` in `PREMIUM_PATHS` gelistet ist
und vollständig aus dem Free-Build entfernt wird. Mit `--classmap-authoritative` → sofortiger
Fatal Error beim Plugin-Load im Free-Build.

**Fix:**
```diff
- use Veloom\Multilingual\Providers\PolylangProvider;
- use Veloom\Multilingual\Providers\WpmlProvider;
```

`MultilingualProviderRegistry` (aus `src/Multilingual/MultilingualProviderRegistry.php`)
bleibt ein Import, da diese Datei im Free-Build verbleibt und mit einem leeren Array
instanziiert wird — das ist korrekt.

**Verifikation:** `grep WpmlProvider\|PolylangProvider src/BootstrapFree.php` → 0 Treffer. ✅

---

## F-2 — Namespace-Casing-Bug in `build/build.php`

**Problem:** `writeComposerJson()` generierte für beide Editionen:
```php
'autoload' => ['psr-4' => ['veloom\\' => 'src/']],  // ← Kleinbuchstabe
```
PHP-Namespaces sind case-sensitive. Auf Linux-Produktionsservern (case-sensitive FS)
wäre der Autoloader nach `composer install --optimize-autoloader` komplett kaputt.

**Fix:**
```diff
- 'autoload' => ['psr-4' => ['veloom\\' => 'src/']],   // Free
+ 'autoload' => ['psr-4' => ['Veloom\\' => 'src/']],

- 'autoload' => ['psr-4' => ['veloom\\' => 'src/']],   // Premium
+ 'autoload' => ['psr-4' => ['Veloom\\' => 'src/']],
```

**Verifikation:** `grep "psr-4" build/build.php` → beide Vorkommen zeigen `'Veloom\\'`. ✅

---

## F-3 — `DashboardPage` Fatal Error in Premium

**Problem:** `DashboardPage::__construct()` deklarierte `AuditLog` und `MetricsCollector`
als non-nullable. `BootstrapFree` registrierte beides mit `null`. `BootstrapPremium`
überschrieb `DashboardPage` nie → Fatal Error beim ersten `$this->auditLog->recent(50)`
auch in der Premium-Edition.

**Fix — zwei komplementäre Änderungen:**

### 1. `src/Settings/DashboardPage.php` — Typen nullable gemacht + null-Guards

```diff
- private readonly AuditLog         $auditLog,
- private readonly MetricsCollector $metrics,
+ private readonly ?AuditLog         $auditLog,
+ private readonly ?MetricsCollector $metrics,
```

Docblock aktualisiert: erklärt, dass Free `null` übergibt und Premium mit echten
Instanzen überschreibt.

Null-Guards in `renderAuditTab()`:
```php
if ($this->auditLog === null) {
    echo '<div class="notice notice-info inline"><p>';
    echo esc_html__('The Audit Log requires veloom Premium.', 'veloom');
    echo '</p></div>';
    return;
}
```

Null-Guard in `renderMetricsTab()`:
```php
if ($this->metrics === null) {
    echo '<div class="notice notice-info inline"><p>';
    echo esc_html__('API Metrics require veloom Premium.', 'veloom');
    echo '</p></div>';
    return;
}
```

### 2. `src/BootstrapPremium.php` — Override direkt nach `HealthController`-Override

```php
// Upgraded Dashboard page (with audit log + metrics — both non-nullable in DashboardPage).
// FIX F-3: Free bootstrap passes null for AuditLog/MetricsCollector; override here with real instances.
$c->singleton(\Veloom\Settings\DashboardPage::class, fn ($c) => new \Veloom\Settings\DashboardPage(
    $c->get(AuditLog::class),
    $c->get(MetricsCollector::class),
    $c->get(CacheManager::class),
    $c->get(SettingsRepository::class),
));
```

**Designentscheid:** Beide Änderungen zusammen ergeben eine korrekte zwei-Schichten-Lösung:
- Free-Edition: `null`-Werte → null-Guards zeigen Premium-Upgrade-Hinweis im Admin
- Premium-Edition: Container-Override → echte Instanzen, volle Funktionalität

**Verifikation:**
- `grep "?AuditLog\|?MetricsCollector" src/Settings/DashboardPage.php` → 2 Treffer ✅
- `grep "auditLog === null\|metrics === null" src/Settings/DashboardPage.php` → 2 Treffer ✅
- `grep "DashboardPage" src/BootstrapPremium.php` → Override vorhanden ✅

---

## F-4 — Redundante `update_option_veloom_settings`-Callbacks in Premium

**Problem:** Der Hook `update_option_veloom_settings` hatte in Premium 4 Callbacks:
1. `handleSettingsUpdate` (Webhook-Dispatch, Free)
2. `flushAllCache` (vollständiger Cache-Flush, Free)
3. `invalidateTags(['studio:collection'])` (Premium, redundant)
4. `invalidateTags(['contracts:collection'])` (Premium, redundant)

`flushAllCache()` leert den kompletten Cache. Callbacks 3+4 danach sind überflüssig.

**Fix:** Callbacks 3+4 entfernt, durch erklärenden Kommentar ersetzt:

```php
// NOTE: save_post (prio 20) and update_option_veloom_settings cache-batch hooks (registered
// earlier in registerServices) already cover 'studio:collection' — no separate hooks needed.
// FIX F-4/F-5: removed redundant add_action calls here.
```

**Verifikation:** `grep "update_option_veloom_settings" src/BootstrapPremium.php` →
nur noch der Batch-Hook aus `registerServices()` (Zeilen 384ff.), keine Einzel-Tags. ✅

---

## F-5 — Redundante `save_post` prio-25-Callbacks in Premium

**Problem:** `save_post` hatte in Premium u. a.:
- Prio 20: konsolidierter Batch-Hook invalidiert bereits `studio:collection` und `contracts:collection`
- Prio 25: `invalidateTags(['studio:collection'])` (Studio-Block, redundant)
- Prio 25: `invalidateTags(['contracts:collection'])` (Contracts-Block, redundant)

**Fix:** Beide prio-25-`add_action`-Aufrufe entfernt, jeweils durch Kommentar ersetzt.

**Verifikation:** `grep "save_post.*25\|25.*save_post" src/BootstrapPremium.php` → 0 Treffer ✅

---

## F-8 — Premium-only-Verzeichnisse fehlten in `PREMIUM_PATHS`

**Problem:** Folgende Verzeichnisse/Dateien waren **nicht** in `PREMIUM_PATHS` gelistet
und landeten vollständig im Free-Build (Code-Leak — proprietäre Logik im GPLv2-Artefakt):

- `src/Deployment/` (4 Deployment-Adapter + Manager)
- `src/Developer/` (SdkCompatibilityChecker, WebhookSimulator)
- `src/Editorial/` (ContentApprovalWorkflow, ScheduledContentManager)
- `src/Extensions/` (ExtensionRegistry, CapabilityAdvertisement, VeloomCompatibilityStandard)
- `src/Studio/` (ContentStudio)
- `src/Syndication/` (FederationManager, SyndicationPusher, ContentMirrorScheduler, SyndicationLog)
- `src/AI/` (ContentEmbeddingManager, SemanticSearchProviderInterface, WordPressSearchProvider)
- 12 Premium-Controller (AiContent, CollaborativeComment, ContentApproval, Contracts, Deployment, DeveloperPortal, Editorial, ExtensionRegistry, Scheduled, SemanticSearch, Studio, Syndication)
- `src/Contracts/ContentContractEngine.php`, `ContentContract.php`, `ContractViolation.php`, `TypedContentRouter.php`
- `src/Settings/LicenseSettingsPage.php`

**Fix:** Alle 7 Verzeichnisse, 12 Controller und 5 Einzeldateien zu `PREMIUM_PATHS` ergänzt.

```php
// Premium-only directories not gated in earlier versions (FIX F-8)
'src/Deployment',
'src/Developer',
'src/Editorial',
'src/Extensions',
'src/Studio',
'src/Syndication',
'src/AI',
// Premium-only controllers for the above directories
'src/API/Controllers/AiContentController.php',
...
// Premium-only other files
'src/Contracts/ContentContractEngine.php',
'src/Contracts/ContentContract.php',
'src/Contracts/ContractViolation.php',
'src/Contracts/TypedContentRouter.php',
'src/Settings/LicenseSettingsPage.php',
```

**Verifikation:** `grep "src/Deployment\|src/Developer\|src/Editorial\|src/Extensions\|src/Studio\|src/Syndication" build/build.php` → alle 6 Treffer ✅

> **Hinweis:** `src/Contracts/CustomFieldProviderInterface.php` bleibt im Free-Build — es ist
> ein generisches Interface (GPLv2-kompatibel) ohne proprietäre Implementierung.

---

## F-6 — `phpunit.xml.dist` ohne PHP-Konfiguration

**Fix:**
```diff
+ <php>
+     <ini name="error_reporting" value="-1" />
+ </php>
```

Stellt sicher, dass alle PHP-Notices/Warnings im Test-Kontext sichtbar sind
(`-1` = alle Error-Level). Kein funktionaler Impact auf den Plugin-Betrieb.

---

## Geänderte Dateien — Diff-Übersicht

| Datei | Art der Änderung |
|---|---|
| `build/build.php` | F-2: Namespace-Casing-Fix in `writeComposerJson()` (2 Stellen); F-8: 24 neue `PREMIUM_PATHS`-Einträge |
| `src/BootstrapFree.php` | F-1/F-7: 2 `use`-Statements entfernt |
| `src/BootstrapPremium.php` | F-3: `DashboardPage`-Override ergänzt; F-4/F-5: 4 redundante `add_action`-Aufrufe entfernt |
| `src/Settings/DashboardPage.php` | F-3: Typen nullable (`?AuditLog`, `?MetricsCollector`), Docblock aktualisiert, 2 null-Guards ergänzt |
| `phpunit.xml.dist` | F-6: `<php><ini name="error_reporting" value="-1" /></php>` ergänzt |

---

## Nächste Schritte — Phase 3

Die verbleibenden Audit-Phasen aus dem Blueprint:

| Phase | Scope |
|---|---|
| Phase 3 | PSR-11 & Container-Härtung (zirkuläre Abhängigkeiten, Container-Leck-Scan) |
| Phase 4 | Hook-Lifecycle-Finalisierung (Cron-Deregistrierung, `rest_api_init`-Timing) |
| Phase 5 | Composer & Build-Finalisierung (Classmap-Verifikation, Metadaten-Konsistenz) |
| Phase 6 | PSR-1/PSR-12-Codestil-Finalisierung (Docblock-Vollständigkeit) |

---

*Erstellt von: Kiro — Phase 2 Separation of Concerns Fixes*
