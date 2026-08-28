# Phase 4 — Hook-Lifecycle-Finalisierung: Abschlussbericht

**Branch:** `audit/phase-4-hooks`
**Datum:** 2026-08-28
**Basis:** Phase-3-Container-Report (`docs/audit/PHASE3_CONTAINER_REPORT.md`)
**Geänderte Dateien:** 1 (`src/BootstrapPremium.php`)
**Toolchain:** PHP 8.5.10 + Composer 2.10.3

---

## Zusammenfassung

Der einzige echte Konsolidierungs-Befund (H4-1) wurde behoben. Zwei weitere Beobachtungen
(H4-2, H4-3) wurden geprüft und bewusst **nicht** geändert, da die scheinbare
Doppelregistrierung dort funktional korrekt und beabsichtigt ist.

| Befund | Schweregrad | Status | Begründung |
|---|---|---|---|
| H4-1 | 🟡 MITTEL | ✅ Behoben | 3 `transition_post_status`-Registrierungen → 1 Dispatcher |
| H4-2 | 🟢 GERING | ⏸️ Bewusst belassen | `save_post` Prio 10 vs 20 — Reihenfolge absichtlich |
| H4-3 | 🟢 GERING | ⏸️ Bewusst belassen | `before_delete_post` Prio 10 vs 20 — Reihenfolge absichtlich |

---

## Vollständiges Hook-Inventar (nach Phase 2)

### Free-Edition (`BootstrapFree::boot()`) — 41 Hooks

Alle auf Priorität 10 (Standard), ausser dem konditionalen Realtime-Dispatcher (Prio 20).
Keine Doppelregistrierung mit identischem Callback. Mehrfach genutzte Events
(`save_post`, `transition_post_status`, `before_delete_post`) haben jeweils **thematisch
getrennte** Handler (Webhook-Dispatch vs. Cache-Flush) — das ist korrekt und wird nicht
zusammengeführt.

### Premium-Edition (`BootstrapPremium::registerServices()`) — 21 zusätzliche Hooks

Vor Phase 4 gab es drei separate `add_action('transition_post_status')`-Registrierungen,
verteilt über drei thematische Blöcke (Deployment, Editorial, Contracts).

---

## H4-1 — `transition_post_status` dreifach registriert (behoben)

**Problem:** Drei separate `add_action('transition_post_status', ..., 10, 3)`-Aufrufe:

| Vorher (Zeile) | Zweck | Guard |
|---|---|---|
| ~436 | Deployment Auto-Trigger | `$new === 'publish'` + Setting `deploy_auto_trigger` |
| ~489 | Scheduled-Content SSE (`onPostScheduled`) | keiner (delegiert an Manager) |
| ~640 | Content-Contract-Drift-Check | `$new === 'publish' && $old !== 'publish'` + Setting |

Jede Closure hatte dieselbe Signatur `(string $new, string $old, \WP_Post $post)` und
lief auf derselben Priorität. WordPress ruft alle drei bei jedem Status-Übergang
nacheinander auf — funktional korrekt, aber drei Hook-Registrierungen und drei
Closure-Objekte für dasselbe Event.

**Fix:** Eine einzige Registrierung, die an eine neue private Methode
`onPremiumStatusTransition()` delegiert:

```php
add_action('transition_post_status', function (string $new, string $old, \WP_Post $post) use ($c): void {
    $this->onPremiumStatusTransition($c, $new, $old, $post);
}, 10, 3);
```

```php
private function onPremiumStatusTransition(Container $c, string $new, string $old, \WP_Post $post): void
{
    // 1. Deployment auto-trigger on publish
    if ($new === 'publish' && (bool) $c->get(SettingsRepository::class)->get('deploy_auto_trigger', false)) {
        $target = (string) $c->get(SettingsRepository::class)->get('deploy_auto_target', 'all');
        $c->get(DeploymentManager::class)->trigger($target, [], $post);
    }

    // 2. Scheduled-content SSE dispatch
    $c->get(ScheduledContentManager::class)->onPostScheduled($new, $old, $post);

    // 3. Content-contract drift check on first publish
    if ($new === 'publish' && $old !== 'publish'
        && $c->get(SettingsRepository::class)->isEnabled('enable_content_contracts')) {
        try {
            $doc = $c->get(\Veloom\OpenAPI\Generator::class)->generate();
            $c->get(ContentContractEngine::class)->checkDriftAndFire($doc);
        } catch (\Throwable $e) {
            $c->get(\Veloom\Support\LoggerInterface::class)->warning(
                '[veloom] Contract drift check failed: {message}',
                ['message' => $e->getMessage(), 'exception' => $e],
            );
        }
    }
}
```

**Verhalten identisch:** Jede der drei Verantwortlichkeiten behält ihre Guard-Klauseln.
Die Reihenfolge (Deployment → Scheduled → Contracts) entspricht der ursprünglichen
Registrierungsreihenfolge. Der `try/catch` um den Contract-Check bleibt isoliert, sodass
ein Fehler dort die anderen Concerns nicht beeinträchtigt.

**Vorteil:** Eine Hook-Registrierung statt drei; die Concern-Logik bleibt in einer klar
benannten, testbaren Methode gekapselt statt in drei anonymen Closures verteilt.

---

## H4-2 / H4-3 — bewusst belassen

**`save_post` (Premium, 2 Registrierungen):**

| Zeile | Zweck | Priorität |
|---|---|---|
| ~373 | Embedding `scheduleEmbedding` | 10 (Standard) |
| ~391 | Cache-Batch `invalidateTags([...])` | 20 |

**`before_delete_post` (Premium, 2 Registrierungen):**

| Zeile | Zweck | Priorität |
|---|---|---|
| ~385 | Embedding `deleteEmbedding` | 10 (Standard) |
| ~399 | Cache-Batch `invalidateTags([...])` | 20 |

**Warum nicht zusammengeführt:** Die beiden Callbacks laufen auf **unterschiedlichen
Prioritäten** (10 vs. 20). Diese Trennung ist beabsichtigt: Das Embedding-Scheduling (10)
soll vor der Cache-Invalidierung (20) laufen. Ein Zusammenführen in einen einzelnen
Prio-10- oder Prio-20-Callback würde diese explizite Reihenfolge-Garantie aufheben.
Die zwei Registrierungen sind semantisch verschiedene Concerns mit definierter Ordnung —
kein Bug, keine Änderung.

**`admin_init` (Premium, 2 Registrierungen):** License-Tab-Wiring (Zeile ~168) und
Compatibility-Audit (Zeile ~581). Thematisch unabhängig, harmlos — keine Änderung.

---

## Verifikation

| Prüfung | Ergebnis |
|---|---|
| `php -l src/BootstrapPremium.php` | ✅ 0 Syntaxfehler |
| `grep add_action('transition_post_status'` | ✅ nur 1 Registrierung (Zeile 441) |
| Test-Suite (Regressions-Check) | ✅ 347 Tests, 43 Errors — identisch zu Phase 3, keine Regression |
| Bootstrap-Hook-Tests im Projekt | keine vorhanden (Bootstrap wird nicht unit-getestet) |

Die 43 Testfehler sind die aus Phase 3 dokumentierten, vorbestehenden
`SettingsRepository`-Mock-Fehler (final class + PHPUnit 11) — nicht durch Phase 4
verursacht und für Phase 6 vorgemerkt.

---

## Geänderte Dateien

| Datei | Änderung |
|---|---|
| `src/BootstrapPremium.php` | H4-1: 3 `transition_post_status`-Closures → 1 Registrierung + neue private Methode `onPremiumStatusTransition()` |

---

## Nächste Schritte

| Phase | Scope |
|---|---|
| Phase 5 | Composer & Build-Finalisierung (Classmap-Verifikation, Edition-Build-Test) |
| Phase 6 | PSR-1/PSR-12-Codestil + Testinfrastruktur (u. a. `SettingsRepository`-Mock-Problem) |

---

*Erstellt von: Kiro — Phase 4 Hook-Lifecycle-Finalisierung*
