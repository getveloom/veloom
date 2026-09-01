# veloom — wp-config.php Configuration Guide

Certain veloom security settings **must not** be stored in the database.  
Secrets in the database are exposed by SQL injection attacks, database backups,
and any tool with read access to `wp_options` (phpMyAdmin, WP-CLI, etc.).

Place the following constants in `wp-config.php`, **above** the line that reads
`/* That's all, stop editing! */`.

---

## Required: JWT Signing Secret

```php
// wp-config.php

/**
 * veloom JWT signing secret.
 *
 * REQUIRED when JWT authentication is enabled (Settings → veloom → Enable JWT Auth).
 *
 * Rules:
 *  - Minimum 32 characters (256-bit entropy equivalent)
 *  - Must be random; do NOT use a passphrase or predictable string
 *  - Rotate this value to invalidate ALL currently issued JWTs immediately
 *
 * Generate a strong secret (run once in your terminal):
 *   php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
 *   openssl rand -hex 32
 */
define('VELOOM_JWT_SECRET', 'replace-this-with-a-random-64-char-hex-string-minimum-32-chars');
```

> **Without this constant**, veloom falls back to the `jwt_secret` database
> setting and logs a `[SECURITY WARNING]` to the PHP error log. The fallback
> works but is less secure. Define the constant to silence the warning.

---

## Optional: Cache Driver Override

```php
/**
 * Force a specific cache driver regardless of the admin setting.
 * Useful for staging/production parity in CI environments.
 *
 * Accepted values: 'transient' | 'object_cache' | 'redis' | 'memcached'
 */
define('VELOOM_CACHE_DRIVER', 'redis');
```

---

## Optional: Development Mode

```php
/**
 * Disable all caching and log verbose debug information.
 * NEVER set this to true on production.
 */
define('VELOOM_DEV_MODE', false);
```

---

## Optional: License API Base Override (Premium)

```php
/**
 * Point the Premium license client at an alternate licensing server.
 *
 * Defaults to the production endpoint (https://veloom.co/api/licenses) when
 * this constant is absent. Use it to validate against a staging licensing
 * server without touching the plugin code.
 *
 *  - Must be the base URL WITHOUT a trailing slash and WITHOUT the
 *    /activate|/deactivate|/validate suffix (the client appends those).
 *  - HTTPS is strongly recommended; the client verifies the TLS certificate.
 *
 * Example (staging):
 */
define('VELOOM_LICENSE_API_BASE', 'https://staging.veloom.co/api/licenses');
```

> Only affects the Premium edition. Has no effect in the Free build, which
> ships no license client. Leave this undefined in production to use the
> default `https://veloom.co/api/licenses` endpoint.

---

## Optional: Freemius Credentials (Premium)

veloom Premium uses **Freemius** as its Merchant of Record + licensing/update
backend. **No configuration is required in normal use** — the live veloom
product ID and public key are built into the Premium build (`FreemiusManager`),
and the Freemius SDK is vendored under `freemius/`.

**These constants are OPTIONAL overrides**, only needed to point a build at a
different Freemius product (e.g. a staging sandbox):

```php
/**
 * Freemius overrides for veloom Premium (optional).
 *
 *  - VELOOM_FS_ID          Overrides the built-in Freemius product ID.
 *  - VELOOM_FS_PUBLIC_KEY  Overrides the built-in Freemius public key.
 *
 * The public key is public BY DESIGN — it ships inside the distributed plugin
 * and only permits client-side/read operations (license check, activation,
 * updates). Hard-coding it is expected; overriding it is only for sandboxes.
 */
define('VELOOM_FS_ID',         '38183');
define('VELOOM_FS_PUBLIC_KEY', 'pk_your_sandbox_public_key');
```

### About the Freemius **secret** key (`sk_…`)

**Do NOT put the secret key in wp-config.php, the plugin, or git.** The plugin
(the Freemius SDK client) never needs it — client-side licensing works with the
public key alone.

The secret key is only for **server-side administrative** Freemius REST API
calls (issuing/revoking licenses programmatically, reading revenue/customers,
uploading new plugin versions via API). If you build such server-side tooling,
inject the secret key there as an **environment variable** (e.g. in your CI or
a separate backend), never in the distributed plugin. Rotate it in the Freemius
dashboard if it is ever exposed.

> The Freemius SDK now ships in **both** editions. In Free it runs in freemium
> mode (opt-in analytics + upgrade prompts, no paid features unlocked), which is
> WordPress.org-compliant because tracking is strictly opt-in. See
> `docs/premium/LICENSE_MANAGER_PLAN.md` and `freemius/README.md`.

---

## Complete Example Block

```php
// wp-config.php — veloom security constants
// Place ABOVE the "/* That's all, stop editing! */" line

define('VELOOM_JWT_SECRET', getenv('VELOOM_JWT_SECRET') ?: 'fallback-only-for-local-dev-not-prod');
define('VELOOM_CACHE_DRIVER', getenv('VELOOM_CACHE_DRIVER') ?: 'transient');
```

Using `getenv()` lets you inject secrets from environment variables (Docker,
Kubernetes secrets, CI pipelines) without hardcoding them in the file.

---

## Environment Variable Injection (recommended for production)

For production deployments, never hardcode secrets in files tracked by git.
Inject them via environment variables instead:

**Docker / docker-compose:**
```yaml
environment:
  VELOOM_JWT_SECRET: "your-production-secret-here"
```

**Kubernetes secret:**
```yaml
env:
  - name: VELOOM_JWT_SECRET
    valueFrom:
      secretKeyRef:
        name: veloom-secrets
        key: jwt-secret
```

**Heroku / Render / Railway:**
```bash
# Set via platform dashboard or CLI
heroku config:set VELOOM_JWT_SECRET="your-production-secret-here"
```

Then in `wp-config.php`:
```php
define('VELOOM_JWT_SECRET', getenv('VELOOM_JWT_SECRET') ?: '');
```

---

## Secret Rotation

Rotating the JWT secret **immediately invalidates all currently issued JWTs**.
All clients must re-authenticate.

**Steps:**
1. Generate a new secret: `openssl rand -hex 32`
2. Update `VELOOM_JWT_SECRET` in `wp-config.php` (or environment variable)
3. Deploy / reload PHP-FPM
4. Notify clients that they must re-authenticate

There is no grace period — the old secret is rejected immediately upon rotation.
Plan maintenance windows accordingly for API consumers.

---

## Security Checklist

- [ ] `VELOOM_JWT_SECRET` defined in `wp-config.php` (not in database)
- [ ] Secret is ≥ 32 characters of random data
- [ ] `wp-config.php` is NOT tracked in git (verify with `git check-ignore -v wp-config.php`)
- [ ] Production secret differs from staging/local secrets
- [ ] Secret rotation procedure documented for your ops team

---

**Last Updated:** August 26, 2026  
**veloom Version:** 2.0.0+
