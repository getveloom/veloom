<?php

declare(strict_types=1);

namespace TypeBlock\License;

use TypeBlock\Helpers\ApiResponse;
use WP_REST_Response;

/**
 * Trait for REST controllers and services that require an active Premium license.
 *
 * Usage in a controller method:
 *
 *   public function someEndpoint(WP_REST_Request $request): WP_REST_Response|WP_Error
 *   {
 *       if ($gate = $this->requirePremium()) {
 *           return $gate;
 *       }
 *       // ... premium logic
 *   }
 *
 * The trait expects the consuming class to expose a $licenseManager property
 * of type LicenseManager, which is injected via the DI container.
 */
trait RequiresPremiumTrait
{
    /**
     * Returns a WP_Error 402 response if the Premium license is not active,
     * or null if Premium is active and the feature may proceed.
     */
    protected function requirePremium(): ?\WP_Error
    {
        /** @var LicenseManager $licenseManager */
        $licenseManager = $this->licenseManager ?? null;

        if ($licenseManager instanceof LicenseManager && $licenseManager->isPremiumActive()) {
            return null;
        }

        return new \WP_Error(
            'typeblock_premium_required',
            __(
                'This feature requires an active TypeBlock Premium license. Visit https://typeblock.io to upgrade.',
                'typeblock'
            ),
            [
                'status'     => 402,
                'upgrade_url' => 'https://typeblock.io/#pricing',
            ]
        );
    }

    /**
     * Simple boolean check — use when you need a conditional rather than early return.
     */
    protected function isPremiumActive(): bool
    {
        /** @var LicenseManager $licenseManager */
        $licenseManager = $this->licenseManager ?? null;

        return $licenseManager instanceof LicenseManager
            && $licenseManager->isPremiumActive();
    }
}
