<?php

namespace App\Contracts;

use App\Models\CaptiveSession;
use App\Models\NetworkDevice;

/**
 * Vendor-agnostic surface for hotspot gateway integrations.
 *
 * Existing MikroTik / WiFiDog / Omada paths keep their services; new vendors
 * (Cudy) implement this contract so shared captive, payment and session code
 * stay free of device-specific protocol details.
 */
interface RouterIntegrationInterface
{
    public function vendor(): string;

    /**
     * Capabilities this driver claims. Values that are not hardware-verified
     * must be listed as provisional in documentation, not treated as proven.
     *
     * @return list<string>
     */
    public function capabilities(): array;

    public function supports(NetworkDevice $router): bool;

    /**
     * Browser URL that completes device-side authorization after WaiFai has
     * recorded a paid / voucher session. Null when the vendor cannot be
     * instructed yet (for example RADIUS-only pending verification).
     */
    public function gatewayAuthRedirectUrl(CaptiveSession $session): ?string;

    /**
     * Attempt to remove live access on the device. Must not claim success when
     * the wire protocol is unverified.
     *
     * @return array{revoked: bool, reason?: string, gateway_type?: string, result?: mixed}
     */
    public function revoke(CaptiveSession $session): array;
}
