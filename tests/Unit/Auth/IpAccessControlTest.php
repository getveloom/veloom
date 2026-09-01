<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Auth;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Auth\IpAccessControl;
use Veloom\Tests\Unit\veloomTestCase;
use WP_REST_Request;

/**
 * Security tests for IP allowlist / blocklist enforcement.
 *
 * Covers: disabled pass-through, blocklist priority, allowlist gating,
 * IPv4 + IPv6 CIDR matching, proxy-header trust, and fail-open on unknown IP.
 */
final class IpAccessControlTest extends veloomTestCase
{
    protected function tearDown(): void
    {
        unset(
            $_SERVER['REMOTE_ADDR'],
            $_SERVER['HTTP_X_FORWARDED_FOR'],
            $_SERVER['HTTP_X_REAL_IP'],
            $_SERVER['HTTP_CF_CONNECTING_IP'],
        );
        parent::tearDown();
    }

    private function control(array $settings): IpAccessControl
    {
        return new IpAccessControl($this->settings($settings));
    }

    private function request(): WP_REST_Request
    {
        return new WP_REST_Request('GET', '/veloom/v1/posts');
    }

    private function isAllowed(mixed $result): bool
    {
        return $result === true;
    }

    // ------------------------------------------------------------------
    // Disabled / fail-open
    // ------------------------------------------------------------------

    #[Test]
    public function allowsEverythingWhenDisabled(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $ctl = $this->control(['enable_ip_access_control' => 0, 'ip_blocklist' => ['203.0.113.9']]);

        $this->assertTrue($this->isAllowed($ctl->check($this->request())));
    }

    #[Test]
    public function failsOpenWhenIpCannotBeDetermined(): void
    {
        // No REMOTE_ADDR set → cannot determine IP → allow (don't block legit traffic).
        $ctl = $this->control(['enable_ip_access_control' => 1, 'ip_allowlist' => ['10.0.0.0/8']]);

        $this->assertTrue($this->isAllowed($ctl->check($this->request())));
    }

    // ------------------------------------------------------------------
    // Blocklist
    // ------------------------------------------------------------------

    #[Test]
    public function blocksExactIpOnBlocklist(): void
    {
        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
        $ctl = $this->control(['enable_ip_access_control' => 1, 'ip_blocklist' => ['198.51.100.7']]);

        $result = $ctl->check($this->request());
        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('veloom_ip_blocked', $result->get_error_code());
        $this->assertSame(403, $result->get_error_data()['status']);
    }

    #[Test]
    public function blocksIpWithinBlockedCidrRange(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.168.5.42';
        $ctl = $this->control(['enable_ip_access_control' => 1, 'ip_blocklist' => ['192.168.0.0/16']]);

        $this->assertInstanceOf(\WP_Error::class, $ctl->check($this->request()));
    }

    #[Test]
    public function blocklistTakesPriorityOverAllowlist(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.5';
        $ctl = $this->control([
            'enable_ip_access_control' => 1,
            'ip_allowlist' => ['203.0.113.0/24'],
            'ip_blocklist' => ['203.0.113.5'],
        ]);

        $this->assertInstanceOf(\WP_Error::class, $ctl->check($this->request()));
    }

    // ------------------------------------------------------------------
    // Allowlist
    // ------------------------------------------------------------------

    #[Test]
    public function allowsAllNonBlockedWhenNoAllowlistConfigured(): void
    {
        $_SERVER['REMOTE_ADDR'] = '8.8.8.8';
        $ctl = $this->control(['enable_ip_access_control' => 1, 'ip_blocklist' => ['1.2.3.4']]);

        $this->assertTrue($this->isAllowed($ctl->check($this->request())));
    }

    #[Test]
    public function allowsIpOnAllowlist(): void
    {
        $_SERVER['REMOTE_ADDR'] = '10.1.2.3';
        $ctl = $this->control(['enable_ip_access_control' => 1, 'ip_allowlist' => ['10.0.0.0/8']]);

        $this->assertTrue($this->isAllowed($ctl->check($this->request())));
    }

    #[Test]
    public function rejectsIpNotOnAllowlist(): void
    {
        $_SERVER['REMOTE_ADDR'] = '172.16.0.9';
        $ctl = $this->control(['enable_ip_access_control' => 1, 'ip_allowlist' => ['10.0.0.0/8']]);

        $result = $ctl->check($this->request());
        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('veloom_ip_not_allowed', $result->get_error_code());
    }

    // ------------------------------------------------------------------
    // IPv6
    // ------------------------------------------------------------------

    #[Test]
    public function matchesIpv6CidrRange(): void
    {
        $_SERVER['REMOTE_ADDR'] = '2001:db8::1';
        $ctl = $this->control(['enable_ip_access_control' => 1, 'ip_allowlist' => ['2001:db8::/32']]);

        $this->assertTrue($this->isAllowed($ctl->check($this->request())));
    }

    #[Test]
    public function rejectsIpv6OutsideAllowedRange(): void
    {
        $_SERVER['REMOTE_ADDR'] = '2001:dead::1';
        $ctl = $this->control(['enable_ip_access_control' => 1, 'ip_allowlist' => ['2001:db8::/32']]);

        $this->assertInstanceOf(\WP_Error::class, $ctl->check($this->request()));
    }

    // ------------------------------------------------------------------
    // Proxy headers
    // ------------------------------------------------------------------

    #[Test]
    public function ignoresProxyHeaderWhenTrustDisabled(): void
    {
        // Real connection is blocked; spoofed forwarded header must be ignored.
        $_SERVER['REMOTE_ADDR'] = '198.51.100.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.0.0.5';
        $ctl = $this->control([
            'enable_ip_access_control' => 1,
            'trust_proxy_headers' => 0,
            'ip_blocklist' => ['198.51.100.1'],
        ]);

        // REMOTE_ADDR (blocked) is used, not the header → blocked.
        $this->assertInstanceOf(\WP_Error::class, $ctl->check($this->request()));
    }

    #[Test]
    public function usesProxyHeaderWhenTrustEnabled(): void
    {
        $_SERVER['REMOTE_ADDR'] = '10.9.9.9';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.50, 70.41.3.18';
        $ctl = $this->control([
            'enable_ip_access_control' => 1,
            'trust_proxy_headers' => 1,
            'ip_blocklist' => ['203.0.113.50'],
        ]);

        // First hop from the forwarded header (203.0.113.50) is blocked.
        $this->assertInstanceOf(\WP_Error::class, $ctl->check($this->request()));
    }
}
