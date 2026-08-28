# Phase 5 — Composer & Build-Finalisierung: Abschlussbericht

**Branch:** `audit/phase-5-build`
**Datum:** 2026-08-28
**Basis:** Phase-4-Hooks-Report (`docs/audit/PHASE4_HOOKS_REPORT.md`)
**Geänderte Dateien:** 2 (`build/build.php`, `src/API/Controllers/HealthController.php`)
**Toolchain:** PHP 8.5.10 + Composer 2.10.3 — **beide Builds tatsächlich ausgeführt und verifiziert**

---

## Zusammenfassung

Diese Phase deckte **drei kritische Build-Befunde** auf, die alle dazu geführt hätten,
dass die **Free-Edition beim Boot mit einem Fatal Error abstürzt**. Alle drei wurden
behoben und durch echte Ausführung (Build + Instanziierung) verifiziert — nicht nur
statisch geprüft.

| Befund | Schweregrad | Status | Datei(en) |
|---|---|---|---|
| B5-1 | 🔴 KRITISCH | ✅ Behoben | `build/build.php` |
| B5-2 | 🔴 KRITISCH | ✅ Behoben | `build/build.php` |
| B5-3 | 🔴 KRITISCH | ✅ Behoben | `src/API/Controllers/HealthController.php` |

**Kernursache B5-1/B5-2:** Das `PREMIUM_PATHS`-Stripping in `build/build.php` entfernte
zwei komplette Verzeichnisse (`src/CDN`, `src/Multilingual`), obwohl beide **Free-genutzte
Infrastruktur** enthalten.

**Kernursache B5-3:** `HealthController` hatte — analog zum in Phase 2 behobenen F-3
(`DashboardPage`) — non-nullable Premium-Typehints, wurde aber vom Free-Bootstrap mit
`null` konstruiert.

---

## Warum das statisch nicht auffiel

In den Phasen 1–4 wurde das Build-Stripping nur gelesen, nicht ausgeführt. Erst das
**tatsächliche Ausführen** von `php build/build.php free` + Instanziierungs-Tests gegen
das erzeugte Artefakt (jetzt möglich, da PHP/Composer in Phase 3 installiert wurden)
brachte die Fatal Errors ans Licht. Das unterstreicht den Wert von echter Verifikation
gegenüber rein statischer Analyse.

---

## B5-1 — Free-Build crasht: `CdnHeaderMiddleware` fehlt (KRITISCH)

**Reproduktion:**
```
FAIL: RestPerformanceManager (Fallback new CdnHeaderMiddleware)
      Error — Class "Veloom\CDN\CdnHeaderMiddleware" not found
```

**Problem:** `RestPerformanceManager` (Free-Klasse, beim Boot immer via
`registerMiddlewareServices()` instanziiert) hat einen Konstruktor-Fallback:
```php
$this->cdnHeaderMiddleware = $cdnHeaderMiddleware ?? new CdnHeaderMiddleware($settings);
```
`CdnHeaderMiddleware` liegt in `src/CDN/`, das durch `PREMIUM_PATHS` **komplett** aus dem
Free-Build entfernt wurde. → Garantierter Fatal Error beim Free-Boot, da der Fallback
immer greift (der Free-Bootstrap übergibt kein `$cdnHeaderMiddleware`).

**Analyse:** `CdnHeaderMiddleware` ist **keine** Premium-Klasse. Es setzt nur
`Surrogate-Key`/`Cache-Tag`-HTTP-Header (Feature `enable_cdn_headers`) und hängt
ausschließlich von `SettingsRepository` ab — keine proprietären Provider-HTTP-Clients.
Es gehört zur Free-Edge-Delivery-Schicht.

**Fix:** In `build/build.php` das grobe `'src/CDN'`-Verzeichnis-Stripping durch selektives
Datei-Stripping ersetzt:
```php
// vorher:  'src/CDN'   (ganzes Verzeichnis)
// nachher:
'src/CDN/CdnPurgeManager.php',      // Premium (Provider-Orchestrierung)
'src/CDN/CdnProviderInterface.php', // Premium (Provider-Contract)
'src/CDN/Providers',                // Premium (Cloudflare/Fastly/Bunny/Vercel)
// → src/CDN/CdnHeaderMiddleware.php bleibt im Free-Build
```

**Verifikation nach Fix:** `OK: RestPerformanceManager (Fallback new CdnHeaderMiddleware)`

---

## B5-2 — Free-Build crasht: `MultilingualProviderRegistry` fehlt (KRITISCH)

**Problem:** `BootstrapFree::registerTransformerServices()` instanziiert:
```php
$c->singleton(MultilingualProviderRegistry::class, static fn () => new MultilingualProviderRegistry([]));
```
und `PostTransformer`/`PageTransformer` (Free-Klassen) type-hinten `MultilingualProviderRegistry`.
`src/Multilingual/` war jedoch komplett in `PREMIUM_PATHS` → die Registry existiert im
Free-Build nicht → Fatal Error beim Boot, sobald ein Transformer aufgelöst wird.

**Analyse:** `src/Multilingual/` enthält:
- `MultilingualProviderRegistry.php` — **Free** (wird mit leerem Array betrieben)
- `Contracts/MultilingualProviderInterface.php` — **Free** (Registry-Abhängigkeit)
- `Providers/WpmlProvider.php`, `Providers/PolylangProvider.php`,
  `Providers/AbstractMultilingualProvider.php` — **Premium**

**Fix:** In `build/build.php` nur die Provider strippen:
```php
// vorher:  'src/Multilingual'  (ganzes Verzeichnis)
// nachher:
'src/Multilingual/Providers',   // nur WPML/Polylang/Abstract
// → Registry + Contract bleiben im Free-Build
```

**Verifikation nach Fix:** `src/Multilingual/MultilingualProviderRegistry.php` +
`Contracts/` im Free-Build vorhanden, `Providers/` entfernt.

---

## B5-3 — `HealthController` non-nullable Premium-Typehints (KRITISCH)

**Problem:** `HealthController::__construct()` deklarierte:
```php
private readonly AuditLog $auditLog,           // non-nullable, Premium-only
private readonly MetricsCollector $metrics     // non-nullable, Premium-only
```
`BootstrapFree` konstruiert ihn jedoch mit `null, null`:
```php
new HealthController(..., null, null)
```
Zwei Probleme gleichzeitig: (1) `null` an einen non-nullable Parameter → `TypeError`;
(2) die Typehint-Klassen fehlen im Free-Build. → Fatal Error beim Auflösen von
`HealthController`.

Dies ist exakt dasselbe Muster wie das in Phase 2 behobene F-3 (`DashboardPage`) — bei
`HealthController` damals übersehen.

**Fix (`src/API/Controllers/HealthController.php`):**
```php
private readonly ?AuditLog $auditLog = null,
private readonly ?MetricsCollector $metrics = null
```
Plus null-Guards in `getHealth()`:
```php
'recentEntries' => $this->auditLog !== null ? count($this->auditLog->recent(5)) : 0,
...
'snapshot' => $this->metrics !== null ? $this->metrics->snapshot() : [],
```
Der Premium-Bootstrap überschreibt `HealthController` bereits mit echten Instanzen
(seit Phase 1 verifiziert), sodass die volle Funktionalität dort erhalten bleibt.

**Verifikation nach Fix:**
```
auditLog: nullable=ja optional=ja
metrics:  nullable=ja optional=ja
OK: HealthController auditLog/metrics sind nullable+optional — boot-sicher
```

---

## Schritt 5.4 — Metadaten-Konsistenz (keine Befunde)

| Prüfpunkt | Free | Premium | Konsistent? |
|---|---|---|---|
| `VELOOM_VERSION` | `2.0.0-phase29` | `2.0.0-phase29` | ✅ |
| Plugin-Header `Version:` | `2.0.0-phase29` | `2.0.0-phase29` | ✅ |
| `VELOOM_EDITION` | `free` | `premium` | ✅ |
| `Requires PHP:` (Header) | `8.2` | `8.2` | ✅ |
| `composer.json` `php` | `^8.2` | `^8.2` | ✅ |
| PSR-4 Namespace (Phase 2) | `Veloom\` | `Veloom\` | ✅ |
| `psr/container` (Phase 3) | `^2.0` | `^2.0` | ✅ |

---

## Vollständige Verifikation

| Prüfung | Ergebnis |
|---|---|
| `php build/build.php free` | ✅ Läuft durch, `--no-dev --optimize-autoloader` |
| `php build/build.php premium` | ✅ Läuft durch |
| Free-Entry umbenannt zu `veloom.php` | ✅ |
| Free-Build: Premium-Verzeichnisse entfernt | ✅ (GraphQL, License, Observability, Deployment, Developer, Editorial, Extensions, Studio, Syndication, AI, CDN-Provider, Multilingual-Provider) |
| Free-Build: Free-Infra vorhanden | ✅ `CdnHeaderMiddleware`, `MultilingualProviderRegistry`, `Contracts/` |
| Premium-Build: alle Provider vorhanden | ✅ WPML, Polylang, 4 CDN-Provider, `CdnPurgeManager` |
| Boot-Sicherheit Free (Reflection-Scan) | ✅ Alle verbleibenden Premium-Typehints sind nullable+optional und bekommen `null` |
| Instanziierungs-Tests (`RestPerformanceManager`, `BearerTokenAuthenticator`, `DashboardPage`, `Commands`, `HealthController`) | ✅ Alle boot-sicher |
| `php -l` auf geänderten Dateien | ✅ 0 Syntaxfehler |

**Verbleibende nullable+optional Premium-Typehints im Free-Build (sicher):**
`DashboardPage::$auditLog/$metrics`, `Commands::$auditLog/$metrics`,
`BearerTokenAuthenticator::$jwt/$ip/$scope`, `Routes::$licenseManager/$scopeValidator`,
`CacheManager::$cdnPurgeManager`. Alle erhalten im Free-Bootstrap explizit `null` —
verifiziert boot-sicher.

---

## Geänderte Dateien

| Datei | Befunde |
|---|---|
| `build/build.php` | B5-1 (CDN selektiv), B5-2 (Multilingual selektiv) |
| `src/API/Controllers/HealthController.php` | B5-3 (nullable AuditLog/MetricsCollector + null-Guards) |

---

## Nächste Schritte

| Phase | Scope |
|---|---|
| Phase 6 | PSR-1/PSR-12-Codestil + Testinfrastruktur (u. a. das `SettingsRepository`-Mock-Problem aus Phase 3: 43 Testfehler durch `final`-Klasse) |

---

*Erstellt von: Kiro — Phase 5 Composer & Build-Finalisierung*
