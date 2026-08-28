# Phase 3 — PSR-11 & Container-Härtung: Abschlussbericht

**Branch:** `audit/phase-3-container`
**Datum:** 2026-08-28
**Basis:** Phase-2-Fixes-Report (`docs/audit/PHASE2_FIXES_REPORT.md`)
**Geänderte Dateien:** 12
**Toolchain:** PHP 8.5.10 + Composer 2.10.3 (via Homebrew installiert)

---

## Zusammenfassung

Alle 8 Befunde aus der Phase-3-Analyse wurden behoben.

| Befund | Schweregrad | Status | Datei(en) |
|---|---|---|---|
| F3-1 | 🔴 KRITISCH | ✅ Behoben | `veloom-premium.php` |
| F3-2 | 🟠 HOCH | ✅ Behoben | `src/Cache/CacheManager.php` |
| F3-3 | 🟠 HOCH | ✅ Behoben | `src/Cache/CacheManager.php`, `src/Settings/SettingsRepository.php` |
| F3-4 | 🟠 HOCH | ✅ Behoben | `src/CDN/CdnPurgeManager.php` |
| F3-5 | 🟡 MITTEL | ✅ Behoben | `src/BootstrapPremium.php` |
| F3-6 | 🟡 MITTEL | ✅ Behoben | `composer.json`, `build/build.php`, `src/Support/ContainerInterface.php` |
| F3-7 | 🟡 MITTEL | ✅ Behoben | `veloom-premium.php` |
| F3-8 | 🟢 GERING | ✅ Behoben | `src/License/LicenseManager.php`, `src/Webhooks/WebhookDispatcher.php`, `src/Webhooks/WebhookDispatcherV2.php`, `src/BootstrapPremium.php` |

**Positiv (aus Analyse):** `rest_api_init`-Timing ist korrekt — `Routes` wird vollständig
zur Boot-Zeit aufgelöst, `Routes::register()` und `wrapPremiumEndpoints()` führen keine
Container-Lookups zur Request-Zeit aus. Kein Handlungsbedarf.

---

## F3-1 — `veloom_mirror_sync` Cron nicht abgemeldet (KRITISCH)

**Problem:** `ContentMirrorScheduler::registerCron()` registriert einen **recurring**
Cron (`veloom_mirror_sync`, alle 5 Minuten). Der `register_deactivation_hook` in
`veloom-premium.php` meldete nur `LicenseManager::CRON_HOOK` ab. Nach Plugin-Deaktivierung
lief `veloom_mirror_sync` weiter → Fatal Errors, da die Klasse nicht mehr geladen wird.

**Fix:** Deactivation-Hook um alle Cron-Hooks erweitert (siehe auch F3-7):
```php
register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook(\Veloom\License\LicenseManager::CRON_HOOK);
    wp_clear_scheduled_hook(\Veloom\Syndication\ContentMirrorScheduler::CRON_HOOK);
    wp_clear_scheduled_hook(\Veloom\AI\ContentEmbeddingManager::HOOK_EMBED_POST);
    wp_clear_scheduled_hook(\Veloom\License\LicenseManager::RECHECK_NOW_HOOK);
    wp_clear_scheduled_hook(\Veloom\Webhooks\WebhookDispatcher::HOOK_UNHEALTHY_EMAIL);
    flush_rewrite_rules();
});
```

---

## F3-2 — `new CdnPurgeManager()` in `CacheManager` (HOCH)

**Problem:** Der Lazy-Getter `CacheManager::cdnPurgeManager()` rief `new CdnPurgeManager(null, $this->settings)`
direkt auf und umging damit den Container. Bei Premium wird `CacheManager` bereits mit einer
explizit gebauten `CdnPurgeManager`-Instanz konstruiert — der Lazy-Fallback konnte eine
zweite, unkontrollierte Instanz erzeugen.

**Fix:** Der Lazy-Getter erzeugt keine eigene Instanz mehr. `CdnPurgeManager` wird
ausschließlich per Konstruktor injiziert (Premium tut das bereits). In der Free-Edition
bleibt `$cdnPurgeManager` `null` — es wird nie eine CDN-Instanz erzeugt.

```php
private function cdnPurgeManager(): ?CdnPurgeManager
{
    return $this->cdnPurgeManager;
}
```

Das nicht mehr gelesene `$settings`-Property wurde als `@deprecated` markiert (es wird
nur noch im Konstruktor gesetzt, aber nirgends mehr ausgewertet).

---

## F3-3 — `new SettingsRepository()` in `CacheManager::resolveAdapter()` (HOCH)

**Problem:** Der Fallback-Pfad in `resolveAdapter()` instanziierte bei fehlendem
`$settingsRepository` eine zweite `SettingsRepository`-Instanz → zusätzlicher
`get_option()`-Aufruf.

**Fix:** Neue statische Methode `SettingsRepository::defaultValues()` eingeführt und
im Fallback verwendet:
```php
$settings = $settingsRepository !== null
    ? $settingsRepository->all()
    : SettingsRepository::defaultValues();
```

---

## F3-4 — `new SettingsRepository()` in `CdnPurgeManager::resolveProvider()` (HOCH)

**Problem:** Identisch zu F3-3 — `resolveProvider()` erzeugte bei fehlendem Argument
eine zweite `SettingsRepository`-Instanz.

**Fix:** Gleiche Lösung wie F3-3 — Fallback auf `SettingsRepository::defaultValues()`.

---

## F3-5 — `LicenseSettingsPage` ausserhalb Container (MITTEL)

**Problem:** `new \Veloom\Settings\LicenseSettingsPage(...)` wurde bei jedem `admin_init`
inline erzeugt — kein Container-Singleton, kein einheitliches Lifecycle.

**Fix:** `LicenseSettingsPage` als Container-Singleton registriert und im `admin_init`-Hook
via `$c->get(...)` aufgelöst:
```php
$c->singleton(\Veloom\Settings\LicenseSettingsPage::class, fn ($c) => new \Veloom\Settings\LicenseSettingsPage(
    $c->get(LicenseManager::class)
));

add_action('admin_init', function () use ($c): void {
    $licenseTab = $c->get(\Veloom\Settings\LicenseSettingsPage::class);
    $licenseTab->registerActions();
    $c->get(\Veloom\Settings\SettingsPage::class)->setLicenseTab($licenseTab);
});
```

---

## F3-6 — `psr/container` fehlte in `composer.json` (MITTEL)

**Problem:** Die lokale `Veloom\Support\ContainerInterface` spiegelte PSR-11 nur
strukturell. `Container` implementierte nicht `Psr\Container\ContainerInterface` — PHP prüft
Interfaces nominal, nicht strukturell. `Container` war damit **kein** Drop-in für Code,
der das PSR-Interface als Typ erwartet.

**Fix (dreiteilig):**
1. `composer.json` — `"psr/container": "^2.0"` als Require-Abhängigkeit ergänzt.
2. `build/build.php` — `psr/container` in beide generierten Edition-`composer.json` aufgenommen.
3. `src/Support/ContainerInterface.php` — die lokale Schnittstelle `extends \Psr\Container\ContainerInterface`.
   Dadurch erfüllt `Container::class` jetzt beide Verträge gleichzeitig.

**Verifiziert:** `composer update psr/container` → `psr/container 2.0.2` installiert,
Autoloader neu generiert, keine Konflikte.

---

## F3-7 — `veloom_embed_post` + `veloom_license_recheck_now` nicht abgemeldet (MITTEL)

**Problem:** Beide Single-Event-Crons wurden im Deaktivierungs-Hook nicht abgemeldet.

**Fix:** In den erweiterten Deactivation-Hook aufgenommen (siehe F3-1).

---

## F3-8 — String-Literal-Hooks ohne Konstante (GERING)

**Problem:** Die Hook-Namen `veloom_license_recheck_now` und
`veloom_send_unhealthy_endpoint_email` waren als String-Literale über mehrere Dateien
verteilt — fehleranfällig bei Umbenennung, schwer nachverfolgbar.

**Fix:** Als Klassenkonstanten zentralisiert:
- `LicenseManager::RECHECK_NOW_HOOK = 'veloom_license_recheck_now'`
- `WebhookDispatcher::HOOK_UNHEALTHY_EMAIL = 'veloom_send_unhealthy_endpoint_email'`

Alle Verwendungen (Registrierung in `BootstrapPremium`, Scheduling in `LicenseManager` /
`WebhookDispatcherV2`, Deregistrierung in `veloom-premium.php`) nutzen jetzt die Konstanten.

---

## rest_api_init Timing-Analyse (kein Befund)

`BootstrapFree::boot()` löst `Routes` vollständig auf, bevor `add_action('rest_api_init', [$routes, 'register'])`
registriert wird. Alle Controller werden zur Boot-Zeit als Singletons instanziiert und im
Container gecacht. `Routes::register()` und `Routes::wrapPremiumEndpoints()` führen zur
Request-Zeit **keine** Container-Lookups aus — sie arbeiten nur mit den zur Boot-Zeit
injizierten Objekten. **Kein Timing-Problem, keine Änderung nötig.**

---

## Verifikation

| Prüfung | Ergebnis |
|---|---|
| `php -l` auf allen 11 geänderten PHP-Dateien | ✅ 0 Syntaxfehler |
| `composer update psr/container` | ✅ psr/container 2.0.2 installiert, Autoloader regeneriert |
| JSON-Validität `composer.json` | ✅ gültig |
| Regressions-Check (Test-Suite vor/nach Änderung) | ✅ identisch: 347 Tests, 43 Errors — keine Regression |

### Hinweis zur Test-Suite

Die Suite meldet **347 Tests, 43 Errors**. Diese 43 Fehler existieren **bereits vor
Phase 3** (per `git stash` verifiziert: exakt identische Zahlen vorher und nachher) und
sind **nicht** durch die Phase-3-Änderungen verursacht.

**Ursache:** `SettingsRepository` ist als `final` deklariert und kann von PHPUnit 11 nicht
gemockt werden (`ClassIsFinalException`). Betroffen:
- `tests/API/Controllers/EdgeControllerTest.php`
- `tests/Edge/EdgeCacheManifestTest.php`
- `tests/Omnichannel/AdaptiveContentEngineTest.php`
- `tests/Omnichannel/StructuredDataPublisherTest.php`

Dies ist ein vorbestehender Test-Infrastruktur-Befund und wird für **Phase 6**
(Codestil / Testinfrastruktur) vorgemerkt. Er liegt ausserhalb des Scopes von Phase 3
(Container-Härtung) und wurde hier bewusst nicht behoben, um den Scope sauber zu halten.

---

## Geänderte Dateien — Übersicht

| Datei | Befunde |
|---|---|
| `veloom-premium.php` | F3-1, F3-7, F3-8 (Deactivation-Hook) |
| `src/Cache/CacheManager.php` | F3-2, F3-3 |
| `src/CDN/CdnPurgeManager.php` | F3-4 |
| `src/Settings/SettingsRepository.php` | F3-3/F3-4 (`defaultValues()`) |
| `src/BootstrapPremium.php` | F3-5, F3-8 |
| `src/License/LicenseManager.php` | F3-8 (`RECHECK_NOW_HOOK`) |
| `src/Webhooks/WebhookDispatcher.php` | F3-8 (`HOOK_UNHEALTHY_EMAIL`) |
| `src/Webhooks/WebhookDispatcherV2.php` | F3-8 |
| `composer.json` | F3-6 (`psr/container`) |
| `composer.lock` | F3-6 (Lockfile-Update) |
| `build/build.php` | F3-6 (`psr/container` in Edition-Builds) |
| `src/Support/ContainerInterface.php` | F3-6 (PSR-11 `extends`) |

---

## Nächste Schritte

| Phase | Scope |
|---|---|
| Phase 4 | Hook-Lifecycle-Finalisierung (verbleibende Doppelregistrierungen, Prioritäten) |
| Phase 5 | Composer & Build-Finalisierung (Classmap-Verifikation, Edition-Build-Test) |
| Phase 6 | PSR-1/PSR-12-Codestil + Testinfrastruktur (u. a. `SettingsRepository`-Mock-Problem) |

---

*Erstellt von: Kiro — Phase 3 PSR-11 & Container-Härtung*
