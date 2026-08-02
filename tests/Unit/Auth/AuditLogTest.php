<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\Auth;

use TypeBlock\Auth\AuditLog;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Tests\Unit\TypeBlockTestCase;

final class AuditLogTest extends TypeBlockTestCase
{
    public function testCreateTableRegistersAuditTableSql(): void
    {
        global $wpdb;
        $wpdb = new \wpdb();

        AuditLog::createTable();

        $this->assertNotEmpty($wpdb->queries);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS', $wpdb->queries[0]);
        $this->assertStringContainsString('typeblock_audit_log', $wpdb->queries[0]);
    }
}
