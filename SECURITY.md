# Security Policy

## Supported Versions

| Version         | Supported |
|-----------------|-----------|
| 1.0.4           | ✅ Yes     |
| 1.0.3           | ✅ Yes     |
| 1.0.2           | ✅ Yes     |
| 1.0.1           | ✅ Yes     |
| 1.0.0           | ✅ Yes     |
| 1.0.0-rc.3      | ✅ Yes     |
| 1.0.0-rc.2      | ✅ Yes     |
| 1.0.0-rc.1      | ✅ Yes     |
| 1.0.0-beta.4    | ✅ Yes     |
| 1.0.0-beta.3    | ❌ No      |
| 1.0.0-beta.2    | ❌ No      |
| 1.0.0-beta.1    | ❌ No      |
| < 1.0.0-beta.1  | ❌ No      |

## Reporting a Vulnerability

**Please do not report security vulnerabilities through public GitHub issues.**

If you discover a security vulnerability in veloom, please report it responsibly:

1. **Email:** security@veloom.co
2. **Subject:** `[SECURITY] Brief description of the issue`
3. **Include:**
   - A description of the vulnerability
   - Steps to reproduce
   - Potential impact
   - Your suggested fix (if any)

We will acknowledge receipt within **48 hours** and aim to provide a fix within **14 days** for critical issues.

## Scope

The following are in scope for responsible disclosure:

- Authentication and authorization bypasses
- Token leakage or forgery
- Remote code execution
- SQL injection
- Cross-site scripting (XSS) in the WordPress admin
- Privilege escalation via the REST API
- SSRF via webhook or CDN configuration

## Out of Scope

- Vulnerabilities in WordPress core or third-party plugins
- Denial of service attacks
- Issues requiring physical access to the server
- Issues in deprecated versions (< 1.0.0-beta.1)

## Security Design Notes

- Bearer tokens are stored hashed (bcrypt via `wp_hash_password`) and sharded across 256 wp_options keys
- JWT signatures use HMAC-SHA256 with a user-configured secret
- Webhook signatures use HMAC-SHA256 with `x-veloom-signature` headers
- Audit log entries include HMAC-SHA256 integrity tags
- License keys are XOR-obfuscated in the database (real validation is server-side)
- All API inputs are sanitized via WordPress core sanitization functions
- All admin actions require nonce verification via `check_admin_referer()`

### Edge Caching Security

- **Cache invalidation webhooks** (`POST /edge/invalidation-webhook`) require either bearer token authentication or HMAC-SHA256 signature verification via `x-veloom-signature` header
- **Edge worker runtime code** (`GET /edge/worker/*`) requires authentication or explicit IP allowlist via `edge_worker_ips` setting
- **Surrogate-key headers** are automatically propagated on all REST responses but only when CDN integration is explicitly enabled
- **Stale-while-revalidate** and **stale-if-error** directives allow graceful fallback to cached content when the origin is unavailable, preventing user-facing errors during origin outages
- **Streaming responses** maintain the same authentication and permission checks as standard responses — no security bypass via chunked delivery

## Disclosure Policy

veloom follows a coordinated disclosure policy. We ask that you give us reasonable time to address the issue before public disclosure. We will credit researchers who report valid vulnerabilities (with their permission).
