# veloom Pre-Launch Audit Report

**Version:** 1.6.5  
**Datum:** 2026-08-25  
**Scope:** Gesamte Codebase — 181 PHP-Quelldateien, 1 TypeScript-Datei, 40 Test-Dateien, Build-Scripts, Entry-Points, Dokumentation  
**Methodik:** Statische Code-Analyse, Namespace-Konsistenzprüfung, Sicherheits-Review, Performance-Analyse, Versionskonsistenz, Branding-Scan

---

## Übersicht

| Schwere | Anzahl |
|---------|--------|
| 🔴 Kritisch | 3 |
| 🟠 Mittel | 7 |
| 🟡 Minor | 8 |
| ℹ️ Info | 4 |
| **Gesamt** | **22** |

---

## 🔴 Kritisch

---

### K-1 — Namespace-Inkonsistenz: `\veloom\` vs. `Veloom\`

**Dateien:**
- `veloom-free.php:68` — `new \veloom\BootstrapFree`
- `veloom-premium.php:58` — `new \veloom\License\LicenseManager`
- `veloom-premium.php:77` — `new \veloom\BootstrapPremium`
- `src/BootstrapPremium.php` — 15+ Stellen: `\veloom\API\...`, `\veloom\Auth\...`, `\veloom\Realtime\...` etc.
- `src/Bootstrap.php:654` — `new \veloom\Settings\DashboardPage`
- `veloom.php:54` — `new Veloom\BootstrapFree` (mit großem V)

**Problem:**  
Die Codebase verwendet zwei verschiedene Namespace-Schreibweisen:
- `\veloom\...` (lowercase) — in Entry-Points und BootstrapPremium
- `Veloom\...` (PascalCase) — deklariert in allen `namespace Veloom;`-Dateien

PHP-Namespaces sind **case-insensitive auf Windows**, aber **case-sensitive auf Linux/macOS** (je nach Dateisystem). Alle `src/`-Dateien deklarieren `namespace Veloom;` (PascalCase). Die Entry-Points rufen jedoch `\veloom\` (lowercase) auf. Auf Produktionsservern mit case-sensitiven Dateisystemen (ext4/btrfs auf Linux) kann dies zu `Class not found`-Fehlern führen.

PSR-4 in `composer.json` mappt `"Veloom\\"` → `src/`. Der Autoloader findet Klassen via `Veloom\...`, nicht via `veloom\...`.

**Empfehlung:** Alle `\veloom\` → `\Veloom\` in Entry-Points und BootstrapPremium vereinheitlichen.

---

### K-2 — `enable_realtime`, `enable_telemetry`, `enable_prometheus_metrics`, `enable_audit_log` fehlen in `defaults()`

**Datei:** `src/Settings/SettingsRepository.php`

**Problem:**  
Die Methode `flagDefinitions()` (Zeile 471 ff.) definiert diese vier Flags mit Labels und Beschreibungen. Sie werden aktiv im Code gelesen:
- `isEnabled('enable_realtime')` — in `src/Bootstrap.php:185`, `src/BootstrapFree.php:173`, `src/Realtime/RealtimeEventDispatcher.php:160`, `src/API/Controllers/RealtimeController.php:77`
- `isEnabled('enable_telemetry')` — in `src/Observability/Tracer.php:46`, `src/API/Controllers/ObservabilityController.php:85`
- `isEnabled('enable_prometheus_metrics')` — in `src/API/Controllers/ObservabilityController.php:67`, `src/API/Controllers/HealthController.php:126`
- `isEnabled('enable_audit_log')` — in `src/Auth/AuditLog.php:28`

Keines dieser vier Flags erscheint in `defaults()`. Bei Neuinstallationen gibt `isEnabled()` deshalb `false` zurück, was Realtime-SSE, Telemetrie, Prometheus-Metriken und Audit-Log ohne erkennbaren Fehler stillschweigend deaktiviert.

Ebenfalls fehlt `enable_audit_log` im `sanitize()`-Array — Einstellungsänderungen würden dieses Flag nicht persistieren.

**Empfehlung:** Alle vier Flags zu `defaults()` hinzufügen (Defaultwert jeweils `0`). `enable_audit_log` auch in `sanitize()` aufnehmen.

---

### K-3 — `audit_log_secret` fehlt in `defaults()` und `sanitize()`

**Datei:** `src/Auth/AuditLog.php:205`

```php
$secret = (string) $this->settings->get('audit_log_secret', wp_salt('auth'));
```

**Problem:**  
Das Audit-Log berechnet HMAC-SHA256-Integritäts-Tags pro Log-Eintrag mit diesem Secret. Es fällt auf `wp_salt('auth')` zurück, wenn kein eigener Wert gesetzt ist — was korrekt ist. Jedoch:
1. `audit_log_secret` ist weder in `defaults()` noch in `sanitize()` definiert, d.h. es kann nicht über das Settings-UI gesetzt werden
2. Wenn `wp_salt('auth')` sich ändert (z.B. nach `wp-config.php`-Regeneration), werden alle bestehenden Audit-Log-Einträge als manipuliert markiert — was `verifyIntegrity()` durchgängig `false` zurückgeben lässt
3. Kein Hinweis im UI oder in der Dokumentation auf dieses Verhalten

**Empfehlung:** `audit_log_secret` in `defaults()` (leer) und `sanitize()` aufnehmen, im Settings-UI ein Feld dafür anbieten, und in der Dokumentation klarstellen, dass eine Änderung dieses Secrets alle historischen Log-Einträge invalidiert.

---

## 🟠 Mittel

---

### M-1 — Namespace-Case in `veloom-free.php` bootstrapped als `\veloom\` statt `\Veloom\`

**Datei:** `veloom-free.php:68`

```php
(new \veloom\BootstrapFree(VELOOM_FILE))->boot();
```

Direktes Derivat von K-1 — bei case-sensitiven Dateisystemen wird auf Produktions-Linux-Servern `Class 'veloom\BootstrapFree' not found` geworfen. Kritisch bei WordPress.org-Plugin-Submission.

---

### M-2 — `veloom.php` bootstrapped als `Veloom\BootstrapFree`, aber nutzt Bootstrap (deprecated), nicht BootstrapFree

**Datei:** `veloom.php:51–54`

```php
// Bootstrap.php is a legacy entry point retained for third-party plugins
// that may have instantiated it directly. New installations use BootstrapFree
// or BootstrapPremium exclusively. This class will be removed in v2.0.
(new Veloom\BootstrapFree(__FILE__))->boot();
```

**Problem:**  
Der Kommentar beschreibt `Bootstrap.php` als deprecated, ruft aber direkt `BootstrapFree` auf. Das ist korrekt. Allerdings fehlt in `veloom.php` die Konfliktschutzlogik (`VELOOM_PREMIUM_LOADED`-Check), die in `veloom-free.php` implementiert ist. Wenn `veloom.php` und `veloom-premium.php` gleichzeitig aktiv sind, werden beide Bootstraps ausgeführt, ohne dass eine Warnung erscheint.

**Empfehlung:** `veloom.php` entweder ganz entfernen (es gibt `veloom-free.php`) oder denselben Konflikt-Guard wie in `veloom-free.php` hinzufügen.

---

### M-3 — `LicenseManager::getCachedStatus()` gibt stale Daten zurück und schedulet dabei Events im HTTP-Request-Kontext

**Datei:** `src/License/LicenseManager.php:242–253`

```php
if ((time() - $cachedAt) > self::CACHE_TTL) {
    wp_schedule_single_event(time() + 5, 'veloom_license_recheck_now');
    return $raw; // stale status zurückgegeben
}
```

**Probleme:**
1. `wp_schedule_single_event()` mitten in einem Permission-Callback-Check (jedem REST-Request) zu rufen erzeugt bei jedem abgelaufenen Cache-Eintrag einen neuen Cron-Event, auch wenn bereits einer ausstehend ist. Bei hohem Traffic entstehen hunderte Duplikate.
2. Kein `wp_next_scheduled()`-Check vor der Scheduleung — es gibt keine Deduplizierung.
3. Das Event `veloom_license_recheck_now` wird im Code nirgends als Cron-Hook registriert (kein `add_action('veloom_license_recheck_now', ...)`).

**Empfehlung:** `wp_next_scheduled()` vor `wp_schedule_single_event()` prüfen. Das Hook `veloom_license_recheck_now` in `veloom-premium.php` oder `BootstrapPremium` registrieren.

---

### M-4 — `MemcachedCacheAdapter::invalidateTags()` setzt neuen Wert mit TTL=0

**Datei:** `src/Cache/Adapters/MemcachedCacheAdapter.php:177`

```php
$res = $this->client->increment($verKey, 1);
if ($res === false) {
    $this->client->set($verKey, 2, 0); // TTL=0
}
```

**Problem:**  
Memcached behandelt `TTL=0` implementierungsabhängig. In libmemcached bedeutet `0` "nie ablaufen", in einigen anderen Clients oder Versionen bedeutet es "sofort ablaufen". Der Kommentar im `set()`-Aufruf in der `set()`-Methode desselben Adapters (Zeile ~145) weist explizit darauf hin: *"Use an explicit long TTL — TTL=0 behaviour is implementation-dependent"* — wendet diese Korrektur aber nur in `set()` an, nicht im `invalidateTags()`-Fallback.

**Empfehlung:** `0` ersetzen durch `YEAR_IN_SECONDS` (konsistent mit der `set()`-Methode).

---

### M-5 — Doppelte `BootstrapFree`-Instanz möglich bei gleichzeitiger Aktivierung von `veloom.php` und `veloom-free.php`

**Dateien:** `veloom.php`, `veloom-free.php`

Beide Entry-Points rufen `BootstrapFree::boot()` auf. Wenn beide Plugins im WordPress-Plugin-Verzeichnis liegen und eines davon `veloom.php` ist (möglich in Multi-Plugin-Setups oder bei falschem Deployment), werden REST-Routes doppelt registriert. Das führt zu PHP-Notices und möglicherweise zu doppelten `rest_api_init`-Actions.

**Empfehlung:** `veloom.php` (der Legacy-Entry-Point) sollte eine eigene `VELOOM_BOOTSTRAPPED`-Konstante setzen, die von `veloom-free.php` geprüft wird — oder `veloom.php` ganz entfernen, da `veloom-free.php` die kanonische Free-Edition-Datei ist.

---

### M-6 — `RateLimiter`: Rate-Limiting setzt auf `set_transient()`/`get_transient()` ohne Atomizität

**Datei:** `src/API/Middleware/RateLimiter.php`

```php
$bucket = get_transient($bucketKey);
// ...
$count = (int) ($bucket['count'] ?? 0) + 1;
// ...
if ($allowed) {
    $bucket['count'] = $count;
    set_transient($bucketKey, $bucket, $window);
}
```

**Problem:**  
Das Lesen-Inkrementieren-Schreiben-Muster ist nicht atomar. Unter gleichzeitigen Requests (z.B. bei HTTP/2 Multiplexing oder parallelen AJAX-Requests) können mehrere Prozesse denselben alten Count lesen, inkrementieren und zurückschreiben — wodurch das Limit effektiv umgangen werden kann. Für eine Transient-basierte Implementierung ist dieses Problem inhärent, sollte aber dokumentiert sein.

**Empfehlung:** Im Docblock einen Hinweis hinzufügen, dass das Transient-Backend keinen atomaren Zähler garantiert. Für produktionskritische Rate-Limiting-Anforderungen sollte Redis mit `INCR` + `EXPIRE` verwendet werden (das Redis-Backend würde dies korrekt implementieren).

---

### M-7 — `veloom-Simulator` im User-Agent-Header (Großschreibung)

**Datei:** `src/Developer/WebhookSimulator.php:97`

```php
'User-Agent' => 'veloom-Simulator/' . ...
```

**Problem:**  
Das Produkt heißt überall `veloom` (lowercase). `veloom-Simulator` mit großem `S` ist inkonsistent. Nicht kritisch für Funktionalität, aber das ist ein öffentlich sichtbarer HTTP-Header.

**Empfehlung:** `veloom-Simulator` → `veloom-simulator`

---

## 🟡 Minor

---

### N-1 — `enable_realtime`, `enable_telemetry`, `enable_prometheus_metrics`, `enable_audit_log` fehlen in `sanitize()`

**Datei:** `src/Settings/SettingsRepository.php`

Ergänzend zu K-2: selbst wenn diese Flags in `defaults()` hinzugefügt werden, fehlen sie in `sanitize()`. Das bedeutet, dass sie beim Speichern der Settings über das Admin-UI nicht persistiert werden, da `sanitize()` nur die explizit aufgelisteten Felder zurückgibt.

---

### N-2 — `LicenseManager::encrypt()` / `decrypt()` dokumentiert als "lightweight obfuscation", XOR-Schlüssel ist 32 Bytes aus SHA-256 des `wp_salt`

**Datei:** `src/License/LicenseManager.php:265–292`

Das Code-Kommentar ist ehrlich: "Lightweight obfuscation — not a security mechanism." XOR mit einem festen Schlüssel ist bekannt unsicher. Die Frage ist: reicht das für die Anforderungen? Die rohe Lizenzkey-Länge ist typischerweise 32–40 Zeichen, der XOR-Schlüssel ist 32 Bytes — das Schlüsselmaterial wiederholt sich für Keys > 32 Bytes. Da der Kommentar dies explizit als nicht-sicherheitskritisch markiert und die echte Validierung serverseitig stattfindet, ist dies ein dokumentiertes Design-Entscheidung, aber erwähnenswert für externe Reviewer.

---

### N-3 — `phpunit.xml.dist`: kein `stopOnFailure`, kein `failOnWarning`, kein `failOnRisky`

**Datei:** `phpunit.xml.dist`

```xml
<phpunit bootstrap="tests/bootstrap.php" colors="true">
```

Die PHPUnit-Konfiguration ist minimal. Für Pre-Launch empfehlen sich:
- `failOnWarning="true"` — verhindert dass PHP-Warnings stillschweigend ignoriert werden
- `failOnRisky="true"` — markiert Tests ohne Assertions als Fehler
- `processIsolation="false"` ist Standard, aber `displayDetailsOnIncompleteTests="true"` wäre hilfreich

---

### N-4 — `WebhookDispatcherV2::notifyAdminOfUnhealthyEndpoint()` schedulet `veloom_send_unhealthy_endpoint_email`-Cron ohne registrierten Handler

**Datei:** `src/Webhooks/WebhookDispatcherV2.php:120–135`

```php
wp_schedule_single_event(time(), 'veloom_send_unhealthy_endpoint_email', [$adminEmail, $url]);
```

Dieser Cron-Event wird schedulet, aber nirgends in der Codebase gibt es ein `add_action('veloom_send_unhealthy_endpoint_email', ...)`. Der Event wird schedulet, feuert nie und bleibt in der WP-Cron-Queue hängen.

**Empfehlung:** Handler in `BootstrapPremium` oder `WebhookDispatcherV2` selbst registrieren.

---

### N-5 — `SettingsRepository::sanitize()` — `deploy_auto_target` und `webhook_previous_secret` nicht vollständig bereinigt

**Datei:** `src/Settings/SettingsRepository.php:180, 181`

```php
'deploy_auto_target' => sanitize_key(...),
```

`sanitize_key()` konvertiert in Lowercase und entfernt Sonderzeichen — korrekt. Allerdings fehlt `webhook_previous_secret` vollständig im `sanitize()`-Array, obwohl es in `resolvedWebhookEndpoints()` und `rotateEndpointSecret()` gelesen wird. Es wird nur per `defaults()`-Fallback (Leerstring) bereitgestellt.

---

### N-6 — `CacheManager::remember()` — TOCTOU-Race zwischen `has()` und `get()`

**Datei:** `src/Cache/CacheManager.php:100–112`

```php
if ($this->adapter->has($key)) {
    $cached = $this->adapter->get($key);
    if ($cached !== false) {
        return $cached;
    }
}
```

Ein eigener Kommentar im Code weist bereits darauf hin: "Guard against TOCTOU: key may expire between has() and get()". In diesem Fall wird der Callback erneut ausgeführt und der Wert neu in den Cache geschrieben — was korrekt ist. Das Verhalten ist dokumentiert und der Fallback ist korrekt. Dennoch: bei Redis-Backends mit sehr kurzen TTLs unter Last kann dies zu Cache-Stampede führen. Für eine zukünftige Version sollte ein Mutex/Lock-Pattern in Betracht gezogen werden.

---

### N-7 — `veloom.php`: `Plugin URI` unterscheidet sich von `veloom-free.php`/`veloom-premium.php` (bereits behoben, aber `Author`-Feld divergiert)

**Dateien:**
- `veloom.php`: `Author: Simon Mayrhofer`
- `veloom-free.php`: `Author: veloom`
- `veloom-premium.php`: `Author: veloom`

`veloom.php` nennt den Autor mit Klarnamen, die anderen beiden mit der Brand. Für WordPress.org-Submissions und Konsistenz sollte dies einheitlich sein.

---

### N-8 — `BootstrapFree` und `Bootstrap` registrieren beide `admin_post_veloom_flush_cache` auf `handleFlushCache()`

**Dateien:** `src/Bootstrap.php:166`, `src/BootstrapFree.php`

Wenn versehentlich beide geladen werden (was durch das Fehlen des Konflikt-Guards in `veloom.php` passieren kann — siehe M-2/M-5), werden zwei Handler für dieselbe Admin-Action registriert. WordPress ruft dann beide aus, was zu doppelten Redirects führt.

---

## ℹ️ Info / Dokumentation

---

### I-1 — `veloom.dev` vs. `veloom.io` — zwei kanonische Domains existieren

Die Codebase verwendet beide:
- `veloom.io` — Plugin-Header, License-API, Update-Checker, Pricing-Links
- `veloom.dev` — Marketplace-API (`ExtensionRegistry`), SDK-`homepage`-Felder, DeveloperPortalController, Docs-Links

Das ist keine Inkonsistenz wenn beide Domains zu unterschiedlichen Zwecken betrieben werden (`.io` = Sales/License, `.dev` = Developers/Docs). Sollte aber in der Dokumentation explizit klargestellt werden.

---

### I-2 — `SettingsRepository::defaults()` enthält `exposed_post_types: ['post']` (nicht `['post', 'page']`)

**Datei:** `src/Settings/SettingsRepository.php:270`

`sanitize()` (Zeile ~115) fällt auf `['post', 'page']` zurück für nicht-gesetzte Werte, aber `defaults()` gibt `['post']` zurück. Diese Diskrepanz bedeutet dass Neuinstallationen nur `post` exponieren, während Upgrades von ungesetzten Settings `post` und `page` erhalten. Sollte dokumentiert oder vereinheitlicht werden.

---

### I-3 — `Bootstrap.php` (legacy) enthält volle Service-Registration, aber ist als deprecated markiert

`Bootstrap.php` ist identisch mit `BootstrapFree.php` in Funktionalität — beide registrieren dieselben Services. Wenn `Bootstrap.php` wirklich entfernt werden soll in v2.0, sollte ein deprecation-Warning (`trigger_error(E_USER_DEPRECATED)`) beim Instantiieren ausgegeben werden, damit Third-Party-Entwickler informiert werden.

---

### I-4 — Keine `SECURITY.md` oder Vulnerability Disclosure Policy

Für ein Security-relevantes Plugin (Auth, Token-Management, JWT) empfiehlt sich eine `SECURITY.md`-Datei mit einem Vulnerability-Disclosure-Prozess vor dem Go-Live.

---

## Zusammenfassung nach Priorität

### Vor Go-Live zu beheben (Kritisch + Mittel)

| ID | Datei(en) | Problem | Aufwand |
|----|-----------|---------|---------|
| K-1 | `veloom-free.php`, `veloom-premium.php`, `src/BootstrapPremium.php`, `src/Bootstrap.php` | Namespace `\veloom\` → `\Veloom\` (case-sensitive Linux-Produktionsserver) | Mittel |
| K-2 | `src/Settings/SettingsRepository.php` | `enable_realtime`, `enable_telemetry`, `enable_prometheus_metrics`, `enable_audit_log` fehlen in `defaults()` und `sanitize()` | Klein |
| K-3 | `src/Settings/SettingsRepository.php`, `src/Auth/AuditLog.php` | `audit_log_secret` nicht in `defaults()`/`sanitize()`, Integrity-Tags bei `wp_salt`-Änderung invalidiert | Klein |
| M-1 | `veloom-free.php:68` | Namespace-Case-Bug (Direktderivat K-1) | Klein |
| M-2 | `veloom.php` | Fehlender `VELOOM_PREMIUM_LOADED`-Konflikt-Guard | Klein |
| M-3 | `src/License/LicenseManager.php` | `veloom_license_recheck_now` nicht registriert, Cron-Duplikate | Klein |
| M-4 | `src/Cache/Adapters/MemcachedCacheAdapter.php:177` | `TTL=0` im `invalidateTags()`-Fallback | Klein |
| M-5 | `veloom.php`, `veloom-free.php` | Doppelter Bootstrap möglich | Klein |
| M-6 | `src/API/Middleware/RateLimiter.php` | Nicht-atomares Read-Increment-Write (dokumentieren oder Redis-Hinweis) | Klein |
| M-7 | `src/Developer/WebhookSimulator.php:97` | `veloom-Simulator` → `veloom-simulator` | Trivial |

### Nach Go-Live (Minor / Info)

| ID | Problem |
|----|---------|
| N-1 | `enable_realtime` etc. fehlen in `sanitize()` |
| N-2 | XOR-Lizenzschlüssel-Obfuskation dokumentieren |
| N-3 | PHPUnit-Konfiguration für CI stärken |
| N-4 | `veloom_send_unhealthy_endpoint_email`-Handler fehlt |
| N-5 | `webhook_previous_secret` fehlt in `sanitize()` |
| N-6 | TOCTOU in `CacheManager::remember()` dokumentieren |
| N-7 | `Author`-Feld in `veloom.php` vereinheitlichen |
| N-8 | Doppelter `handleFlushCache`-Handler bei Dual-Boot |
| I-1 | `veloom.dev` vs. `veloom.io` Zweck dokumentieren |
| I-2 | `defaults()` vs. `sanitize()` Diskrepanz bei `exposed_post_types` |
| I-3 | `Bootstrap.php`: `trigger_error(E_USER_DEPRECATED)` hinzufügen |
| I-4 | `SECURITY.md` erstellen |

---

*Erstellt am 2026-08-25 — vollständiger Tiefenscan der Codebase (181 PHP, 1 TS, 40 Tests)*
