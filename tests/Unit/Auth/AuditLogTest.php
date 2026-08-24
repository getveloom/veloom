<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Auth;

use Veloom\Auth\AuditLog;
use Veloom\Settings\SettingsRepository;
use Veloom\Tests\Unit\VeloomTestCase;

final class AuditLogTest extends VeloomTestCase
{
    public function testCreateTableRegistersAuditTableSql(): void
    {
        global $wpdb;
        $wpdb = new \wpdb();

        AuditLog::createTable();

        $this->assertNotEmpty($wpdb->queries);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS', $wpdb->queries[0]);
        $this->assertStringContainsString('veloom_audit_log', $wpdb->queries[0]);
    }
}
