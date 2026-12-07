<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Licence;

/**
 * Testing hook: lets duncrow-gmbh/licence-test point the licence check at a
 * different server (staging, a local install, or a deliberately unreachable
 * one) and accept a self-signed certificate there.
 *
 * Nothing in this bundle implements it - FlipbertLicenceService only uses it
 * when the licence-test bundle is installed and registers an implementation.
 * Without it, every check always goes to duncrow.com with full TLS
 * verification, so a real customer site has no switch to flip.
 */
interface LicenceEndpointOverrideInterface
{
    /**
     * Full URL of the /dc-ls-request endpoint to use instead of duncrow.com,
     * or null for the default.
     */
    public function getApiUrl(): string|null;

    /**
     * Skip TLS certificate verification - only ever for a local install
     * with a self-signed certificate.
     */
    public function isInsecureSsl(): bool;

    /**
     * Simulate an outage: the check fails as if the server couldn't be
     * reached, while the cache stays the one for the configured server -
     * that's what makes the 30-day grace period testable (a different URL
     * would start with an empty cache instead).
     */
    public function isServerUnreachable(): bool;
}
