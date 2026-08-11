<?php

declare(strict_types=1);

namespace TypeBlock\License;

/**
 * Marker interface for all Premium-only service classes.
 *
 * Any class that implements this interface will be instantiated only when
 * a valid Premium license is active. The BootstrapPremium class checks
 * this interface during service registration to decide whether to wire
 * up the real implementation or a no-op stub.
 */
interface PremiumFeature
{
    /**
     * Returns a human-readable description of the premium feature.
     * Used in the admin UI to list available features.
     */
    public static function featureLabel(): string;
}
