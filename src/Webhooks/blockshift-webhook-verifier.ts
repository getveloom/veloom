/**
 * Blockshift Signed Webhook Verifier
 * ------------------------------------
 * TypeScript/JavaScript helper for verifying Blockshift webhook signatures
 * in Node.js servers, Next.js API routes, Vercel Edge Functions, and
 * Cloudflare Workers.
 *
 * Blockshift signs every outgoing webhook with a SHA-256 HMAC of the raw
 * request body. The digest is sent in the `X-Blockshift-Signature` header
 * as `sha256=<hex>`. During secret rotation a second header
 * `X-Blockshift-Signature-Previous` carries the digest for the old secret.
 *
 * Usage — Node.js / Next.js API route (Pages Router):
 * ----------------------------------------------------
 * import { verifyBlockshiftWebhook } from './blockshift-webhook-verifier';
 *
 * export default async function handler(req, res) {
 *   const rawBody = await getRawBody(req);
 *   const valid = await verifyBlockshiftWebhook(rawBody, req.headers, process.env.WEBHOOK_SECRET);
 *   if (!valid) return res.status(401).end();
 *   // process event ...
 *   res.status(200).end();
 * }
 *
 * Usage — Next.js App Router (Edge):
 * ------------------------------------
 * export async function POST(request: Request) {
 *   const rawBody = await request.text();
 *   const valid = await verifyBlockshiftWebhook(rawBody, request.headers, process.env.WEBHOOK_SECRET!);
 *   if (!valid) return new Response('Unauthorized', { status: 401 });
 *   // process event ...
 *   return new Response('OK');
 * }
 */

export const HEADER_SIGNATURE          = 'x-blockshift-signature';
export const HEADER_SIGNATURE_PREVIOUS = 'x-blockshift-signature-previous';

/**
 * Compute an HMAC-SHA256 digest for a given payload and secret.
 * Works in Node.js (>=18) and Web Crypto environments (Edge, Browsers).
 */
async function hmacSha256(payload: string, secret: string): Promise<string> {
  const encoder = new TextEncoder();

  // Web Crypto API (Edge, Deno, Bun, modern Node.js).
  if (typeof crypto !== 'undefined' && crypto.subtle) {
    const keyMaterial = await crypto.subtle.importKey(
      'raw',
      encoder.encode(secret),
      { name: 'HMAC', hash: 'SHA-256' },
      false,
      ['sign'],
    );
    const signature = await crypto.subtle.sign('HMAC', keyMaterial, encoder.encode(payload));
    return 'sha256=' + Array.from(new Uint8Array(signature))
      .map((b) => b.toString(16).padStart(2, '0'))
      .join('');
  }

  // Node.js crypto module fallback.
  const { createHmac } = await import('node:crypto');
  return 'sha256=' + createHmac('sha256', secret).update(payload).digest('hex');
}

/**
 * Constant-time string comparison to prevent timing attacks.
 */
function timingSafeEqual(a: string, b: string): boolean {
  if (a.length !== b.length) return false;
  let result = 0;
  for (let i = 0; i < a.length; i++) {
    result |= a.charCodeAt(i) ^ b.charCodeAt(i);
  }
  return result === 0;
}

/**
 * Verify a Blockshift webhook request.
 *
 * @param rawBody      - Raw string body (before JSON.parse).
 * @param headers      - Request headers (Headers object, plain object, or
 *                       Next.js IncomingHttpHeaders).
 * @param secret       - Primary HMAC secret.
 * @param prevSecret   - Previous/transition secret for zero-downtime rotation.
 * @returns            true when the signature is valid.
 */
export async function verifyBlockshiftWebhook(
  rawBody: string,
  headers: Headers | Record<string, string | string[] | undefined>,
  secret: string,
  prevSecret?: string,
): Promise<boolean> {
  if (!rawBody || !secret) return false;

  const getHeader = (name: string): string | null => {
    if (headers instanceof Headers) return headers.get(name);
    const val = (headers as Record<string, string | string[] | undefined>)[name];
    if (Array.isArray(val)) return val[0] ?? null;
    return val ?? null;
  };

  const primarySig = getHeader(HEADER_SIGNATURE);

  if (primarySig) {
    const expected = await hmacSha256(rawBody, secret);
    if (timingSafeEqual(expected, primarySig)) return true;
  }

  if (prevSecret) {
    const prevSig = getHeader(HEADER_SIGNATURE_PREVIOUS);
    if (prevSig) {
      const expected = await hmacSha256(rawBody, prevSecret);
      if (timingSafeEqual(expected, prevSig)) return true;
    }
  }

  return false;
}

/**
 * Convenience: parse and verify in one step.
 * Returns the parsed payload when valid, null when the signature check fails.
 */
export async function parseBlockshiftWebhook<T = Record<string, unknown>>(
  rawBody: string,
  headers: Headers | Record<string, string | string[] | undefined>,
  secret: string,
  prevSecret?: string,
): Promise<T | null> {
  const valid = await verifyBlockshiftWebhook(rawBody, headers, secret, prevSecret);
  if (!valid) return null;
  try {
    return JSON.parse(rawBody) as T;
  } catch {
    return null;
  }
}
