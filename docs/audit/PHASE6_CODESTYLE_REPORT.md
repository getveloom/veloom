# Phase 6 — PSR-Codestil & Testinfrastruktur: Abschlussbericht

**Branch:** `audit/phase-6-codestyle`
**Datum:** 2026-08-28
**Basis:** Phase-5-Build-Report (`docs/audit/PHASE5_BUILD_REPORT.md`)
**Geänderte Dateien:** 6
**Toolchain:** PHP 8.5.10 + Composer 2.10.3 + PHPUnit 11.5

---

## Zusammenfassung

Der Kern dieser Phase war das in Phase 3 vorgemerkte Testinfrastruktur-Problem: **43 Testfehler**.
Nach dem Fix läuft die **komplette Suite grün: 347/347 Tests, 0 Fehler**. Dabei kamen zwei
echte Bugs (ein Produktions-Namespace-Bug, zwei Test-Assertion-Bugs) und mehrere fehlende
Test-Stubs ans Licht. Der PSR-12-Massenscan wurde durchgeführt und bewusst als eigener
Folge-PR ausgegliedert.

| Befund | Kategorie | Status |
|---|---|---|
| P6-1 | 🟠 Testinfrastruktur (43 Fehler) | ✅ Behoben |
| P6-2 | 🔴 Produktions-Namespace-Bug | ✅ Behoben |
| P6-3 | 🟡 Test-Assertion-Bugs (Multibyte) | ✅ Behoben |
| P6-4 | 🟢 Fehlende Test-Stubs | ✅ Behoben |
| P6-5 | 🟢 PSR-12-Massenverstöße | ⏸️ Für Folge-PR dokumentiert |

**Testergebnis:** vorher `347 Tests, 43 Errors` → nachher `347 Tests, 0 Errors, 0 Failures`
(4 vorbestehende PHPUnit-Deprecations verbleiben, siehe unten).

---

## P6-1 — 43 Testfehler durch Mocking finaler Klassen (behoben)

**Root-Ursache (präziser als in Phase 3 vermutet):** Vier Testklassen erweiterten direkt
`PHPUnit\Framework\TestCase` und versuchten, mit `createMock()` **finale** Produktionsklassen
zu doubeln. PHPUnit 11 wirft dafür `ClassIsFinalException`. Betroffen waren nicht nur
`SettingsRepository`, sondern auch `CacheManager`, `EdgeCacheManifest`, `EdgeWorkerRuntime`,
`StreamingResponseEngine` und der finale Stub `WP_REST_Request`.

| Testklasse | Gemockte finale Klassen |
|---|---|
| `tests/Omnichannel/StructuredDataPublisherTest.php` | `SettingsRepository` |
| `tests/Omnichannel/AdaptiveContentEngineTest.php` | `SettingsRepository` |
| `tests/Edge/EdgeCacheManifestTest.php` | `SettingsRepository`, `CacheManager` |
| `tests/API/Controllers/EdgeControllerTest.php` | `SettingsRepository`, `CacheManager`, `EdgeCacheManifest`, `EdgeWorkerRuntime`, `StreamingResponseEngine`, `WP_REST_Request` |

### Lösungsstrategie (Schritt 6.2)

Drei Optionen abgewogen:

1. ❌ **`final` von den Produktionsklassen entfernen** — würde ein bewusstes Design-Prinzip
   (keine Vererbung, klare API-Grenzen) nur wegen eines Test-Workarounds schwächen.
2. ❌ **Interfaces extrahieren** — großer Umbau, betrifft 23 Testdateien und alle Konsumenten.
3. ✅ **Tests an die bestehende Projekt-Konvention angleichen** — die 19 grünen Unit-Tests
   nutzen bereits die Basisklasse `veloomTestCase` mit dem `settings()`-Helper, der eine
   **echte** `SettingsRepository` über den `WordPressState`-Stub erzeugt. Minimal, konsistent,
   kein Eingriff in Produktionscode.

**Umsetzung:** Alle vier Tests von `TestCase` auf `veloomTestCase` umgestellt, `createMock()`
durch echte Instanzen ersetzt (Settings über `$this->settings([...])`, die Edge-Services
und `CacheManager` direkt konstruiert — sie sind leichtgewichtig und ohne externe
Abhängigkeiten baubar). `WP_REST_Request` wird als echte Stub-Instanz verwendet
(`new WP_REST_Request()` + `set_params()`), da der Stub voll funktionsfähig ist.

---

## P6-2 — Produktions-Namespace-Bug in `EdgeController` (behoben)

Beim Umstellen der Tests auf echte Ausführung trat ein latenter Bug zutage:

```
TypeError: EdgeController::getWorkerCode(): Return value must be of type
WP_REST_Response|Veloom\API\Controllers\WP_Error, Veloom\Stubs\WP_Error returned
```

**Problem:** `EdgeController` importierte `WP_REST_Request` und `WP_REST_Response` per `use`,
aber **nicht** `WP_Error`. Im Rückgabetyp von `getWorkerCode()` (`WP_REST_Response|WP_Error`)
löste PHP das unqualifizierte `WP_Error` daher als `Veloom\API\Controllers\WP_Error`
(lokaler Namespace) auf — nicht als die globale WP-Klasse. Andere Methoden derselben Datei
nutzten korrekt `\WP_Error` mit führendem Backslash; nur `getWorkerCode()` war betroffen.

**Fix:** `use WP_Error;` ergänzt (konsistent zum bestehenden Import von `WP_REST_Response`).
Damit lösen alle `WP_Error`-Verwendungen der Datei auf dieselbe globale Klasse auf.

Dies war ein realer, wenn auch bisher unentdeckter Bug in Produktionscode — er wäre bei
jedem `getWorkerCode()`-Aufruf mit ungültigem Provider aufgetreten.

---

## P6-3 — Test-Assertion-Bugs bei Multibyte-Truncation (behoben)

Nach dem Umstieg auf echte Instanzen schlugen zwei Assertions fehl:
```
Failed asserting that 203 is equal to 201 or is less than 201.
Failed asserting that 112 is equal to 111 or is less than 111.
```

**Problem:** Die Produktions-Truncation schneidet auf N Zeichen und hängt das
Ellipsis-Zeichen `…` an. `…` ist **ein** Zeichen, aber **3 Bytes** in UTF-8. Die Tests
prüften mit `strlen()` (zählt Bytes) statt `mb_strlen()` (zählt Zeichen), sodass die
erwartete Länge um 2 Bytes überschritten wurde.

**Fix:** Assertions von `strlen()` auf `mb_strlen()` umgestellt. Die Produktions-Truncation
ist korrekt — nur die Tests maßen falsch.

Zusätzlich: Der `EdgeControllerTest`-Fall für einen ungültigen Provider prüfte
`$response->get_status()`, obwohl der Controller in diesem Fall ein `WP_Error` (kein
`WP_REST_Response`) zurückgibt. Umgestellt auf die Projekt-Konvention:
`assertInstanceOf(\WP_Error::class, ...)` + `get_error_code()` + `get_error_data()['status']`.

---

## P6-4 — Fehlende Test-Stubs (behoben)

Die echte Ausführung deckte fehlende WordPress-Funktions- und Methoden-Stubs auf, die
vorher nie erreicht wurden (weil die Tests am Mock-Fehler scheiterten):

**`tests/Stubs/wordpress.php` ergänzt:**
- `esc_url()`
- `add_query_arg(array $args, string $url)`
- `get_site_icon_url(int $size)`
- `get_home_url(?int $blogId, string $path)`
- `WP_REST_Response::set_headers(array $headers)` — der Stub hatte nur `header()`/`get_headers()`

---

## P6-5 — PSR-12-Massenverstöße (für Folge-PR dokumentiert)

Für einen objektiven Codestil-Befund wurde `squizlabs/php_codesniffer` temporär installiert
und `phpcs --standard=PSR12 src/` ausgeführt:

```
A TOTAL OF 805 SNIFF VIOLATIONS WERE FOUND IN 105 FILES
(424 ERRORS, 381 WARNINGS)
PHPCBF CAN FIX 357 OF THESE AUTOMATICALLY
```

**Aufschlüsselung der dominanten Verstöße:**

| Anzahl | Verstoß | Bewertung |
|---|---|---|
| 67 | `Method name not camel caps` (PSR-1) | **False Positive** — `register_routes()`, `get_item()` etc. sind von `WP_REST_Controller` vorgegebene Pflichtmethoden (snake_case erzwungen) |
| ~357 | Whitespace / Brace-Platzierung / Einrückung | Auto-fixbar via `phpcbf`, aber über 22 Dateien verteilt |
| Rest | Multiline-Signaturen, Operator-Spacing u. a. | Gemischt |

**Scope-Entscheidung: NICHT in diesem PR behoben.** Begründung:
1. Ein Auto-Reformat von 357 Stellen über 22 Dateien wäre ein massiver, themenfremder Diff,
   der den Testinfrastruktur-Kern dieses PRs überdeckt und das Review erschwert.
2. 67 der „Errors" sind unvermeidbare WordPress-API-Methodennamen — ein blindes phpcbf würde
   sie nicht anfassen, aber der Report bliebe rot, was einen falschen Eindruck erweckt.
3. Das Risiko-Prinzip: so viele unabhängige Dateien gehören nicht in einen Audit-Fix-PR.

**Empfehlung für einen dedizierten Folge-PR:**
- `phpcs.xml.dist` mit PSR-12-Standard anlegen, `WP_REST_Controller`-Pflichtmethoden per
  `<exclude>` für `PSR1.Methods.CamelCapsMethodName` ausnehmen.
- `phpcbf` einmalig laufen lassen (357 Auto-Fixes) in einem isolierten „style: apply PSR-12"-PR.
- `phpcs` als CI-Gate ergänzen, damit künftige Verstöße verhindert werden.

`phpcs` wurde nach der Diagnose wieder entfernt; `composer.json`/`composer.lock` sind
unverändert zum `development`-Stand.

---

## Verbleibende PHPUnit-Deprecations (vorbestehend, außerhalb Scope)

Die Suite meldet 4 Deprecations: Metadaten in Doc-Comments (`@covers` o. Ä.) statt
PHPUnit-Attributen in `JwtAuthenticatorTest`, `TokenScopeValidatorTest`,
`DeploymentManagerTest`, `ContentApprovalWorkflowTest`. Diese existierten bereits vor Phase 6,
sind reine Deprecation-Hinweise (keine Fehler) und für PHPUnit 12 relevant. Sinnvoll im
selben Folge-PR wie P6-5 zu adressieren.

---

## Verifikation

| Prüfung | Ergebnis |
|---|---|
| `composer test` (vollständige Suite) | ✅ 347 Tests, 1184 Assertions, **0 Errors, 0 Failures** |
| Ausgangszustand (development) | 347 Tests, **43 Errors** |
| `php -l` auf allen 6 geänderten Dateien | ✅ 0 Syntaxfehler |
| `composer.json` / `composer.lock` | ✅ unverändert (phpcs sauber entfernt) |
| `declare(strict_types=1)` in `src/` + `tests/` | ✅ vollständig vorhanden |

---

## Geänderte Dateien

| Datei | Befunde |
|---|---|
| `src/API/Controllers/EdgeController.php` | P6-2 (`use WP_Error`) |
| `tests/API/Controllers/EdgeControllerTest.php` | P6-1, P6-3 (echte Instanzen, WP_Error-Assertion) |
| `tests/Edge/EdgeCacheManifestTest.php` | P6-1 (echte Instanzen) |
| `tests/Omnichannel/AdaptiveContentEngineTest.php` | P6-1, P6-3 (echte Instanz, mb_strlen) |
| `tests/Omnichannel/StructuredDataPublisherTest.php` | P6-1, P6-3 (echte Instanz, mb_strlen) |
| `tests/Stubs/wordpress.php` | P6-4 (5 fehlende Stubs) |

---

## Audit-Abschluss

Phase 6 ist die letzte Phase des in der Blueprint definierten Audits. Mit grüner Test-Suite,
verifizierten Edition-Builds (Phase 5), gehärtetem Container (Phase 3) und bereinigtem
Hook-Lifecycle (Phase 4) ist die Freemium-Split-Architektur release-bereit. Offene, bewusst
ausgegliederte Punkte für Folge-PRs: PSR-12-Reformat (P6-5) und PHPUnit-11-Attribute-Migration.

---

*Erstellt von: Kiro — Phase 6 PSR-Codestil & Testinfrastruktur*
