<?php

declare(strict_types=1);

namespace Veloom\Content;

use Veloom\Settings\SettingsRepository;

/**
 * Detects schema drift — structural changes to the OpenAPI spec between
 * deployments that could break frontend applications.
 *
 * The detector takes a snapshot of the current OpenAPI spec's component
 * schemas and compares it to the previously stored snapshot. When drift
 * is detected it fires the `veloom/schema_drift_detected` action so
 * teams can alert via email, Slack webhook, or any other channel.
 *
 * Snapshots are stored as a WordPress transient keyed by a deterministic
 * hash of the site URL + snapshot label.
 *
 * Drift categories:
 *   - REMOVED: a schema that existed before is gone
 *   - ADDED:   a new schema appeared
 *   - CHANGED: property types, required fields, or enum values changed
 */
final class SchemaDriftDetector
{
    private const SNAPSHOT_OPTION = 'veloom_schema_snapshot';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * Compare the current OpenAPI document against the stored snapshot.
     *
     * @param  array<string, mixed> $openApiDocument
     * @return array<string, mixed>  { hasDrift: bool, added: [], removed: [], changed: [] }
     */
    public function detect(array $openApiDocument): array
    {
        $current  = $this->extractSchemaFingerprints($openApiDocument);
        $previous = $this->loadSnapshot();

        if ($previous === []) {
            // First run — store and return no drift.
            $this->saveSnapshot($current);
            return ['hasDrift' => false, 'added' => [], 'removed' => [], 'changed' => []];
        }

        $added   = array_keys(array_diff_key($current, $previous));
        $removed = array_keys(array_diff_key($previous, $current));
        $changed = [];

        foreach ($current as $name => $fingerprint) {
            if (isset($previous[$name]) && $previous[$name] !== $fingerprint) {
                $changed[] = $name;
            }
        }

        $hasDrift = $added !== [] || $removed !== [] || $changed !== [];

        if ($hasDrift) {
            do_action('veloom/schema_drift_detected', compact('added', 'removed', 'changed'));

            if ($this->settings->isEnabled('schema_drift_email_alert')) {
                $this->sendAlert($added, $removed, $changed);
            }
        }

        return compact('hasDrift', 'added', 'removed', 'changed');
    }

    /** Persist the current snapshot so future runs can compare against it. */
    public function saveCurrentSnapshot(array $openApiDocument): void
    {
        $fingerprints = $this->extractSchemaFingerprints($openApiDocument);
        $this->saveSnapshot($fingerprints);
    }

    /** @return array<string, string> */
    private function extractSchemaFingerprints(array $document): array
    {
        $schemas      = is_array($document['components']['schemas'] ?? null)
            ? $document['components']['schemas']
            : [];
        $fingerprints = [];

        foreach ($schemas as $name => $schema) {
            if (is_string($name) && is_array($schema)) {
                $fingerprints[$name] = hash('sha256', serialize($schema));
            }
        }

        ksort($fingerprints);
        return $fingerprints;
    }

    /** @return array<string, string> */
    private function loadSnapshot(): array
    {
        $raw = get_option(self::SNAPSHOT_OPTION, []);
        return is_array($raw) ? $raw : [];
    }

    /** @param array<string, string> $fingerprints */
    private function saveSnapshot(array $fingerprints): void
    {
        update_option(self::SNAPSHOT_OPTION, $fingerprints, false);
    }

    /** @param array<int,string> $added @param array<int,string> $removed @param array<int,string> $changed */
    private function sendAlert(array $added, array $removed, array $changed): void
    {
        $adminEmail = (string) get_option('admin_email', '');
        if ($adminEmail === '' || ! is_email($adminEmail)) {
            return;
        }

        $siteName = function_exists('get_bloginfo') ? get_bloginfo('name') : 'veloom';
        $subject  = "[{$siteName}] veloom API schema drift detected";
        $lines    = ["Schema drift has been detected in your veloom OpenAPI spec:\n"];

        if ($added !== []) {
            $lines[] = 'Added schemas:   ' . implode(', ', $added);
        }
        if ($removed !== []) {
            $lines[] = 'Removed schemas: ' . implode(', ', $removed);
        }
        if ($changed !== []) {
            $lines[] = 'Changed schemas: ' . implode(', ', $changed);
        }

        $lines[] = "\nUpdate your frontend type definitions to prevent runtime errors.";
        wp_mail($adminEmail, $subject, implode("\n", $lines));
    }
}
