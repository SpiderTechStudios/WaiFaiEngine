<?php

namespace App\Services\Cudy;

use App\Models\CaptiveSession;
use App\Services\CaptiveSessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Completes Cudy authorization only after shared payment / voucher flows have
 * already produced an authenticated CaptiveSession + AccessGrant.
 *
 * Payment and voucher validation stay in PortalController / PaymentService /
 * VoucherService — this class never re-implements them.
 */
class CudyAuthenticationService
{
    public function __construct(
        private CaptiveSessionService $captiveSessions,
        private CudySessionService $cudySessions,
        private CudyIntegrationLogger $logger,
    ) {}

    /**
     * Idempotent post-payment step: confirm the captive session is paid and
     * return the next browser action for the Cudy client.
     *
     * @return array{
     *     status: string,
     *     next_action: string,
     *     gateway_auth_url: ?string,
     *     authorization_mode: string,
     *     message: string,
     *     session: array<string, mixed>
     * }
     */
    public function complete(CaptiveSession $session): array
    {
        return DB::transaction(function () use ($session) {
            $session = CaptiveSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $session->loadMissing(['accessGrant', 'networkDevice', 'networkSession']);

            if ($session->markExpiredIfNeeded()) {
                throw ValidationException::withMessages([
                    'session' => ['Captive session has expired.'],
                ]);
            }

            if ($session->status === CaptiveSession::STATUS_REJECTED) {
                throw ValidationException::withMessages([
                    'session' => ['Captive session was rejected.'],
                ]);
            }

            if ($session->status !== CaptiveSession::STATUS_AUTHENTICATED) {
                $this->logger->info('cudy.auth.pending_payment', [
                    'captive_session_id' => $session->id,
                    'status' => $session->status,
                ]);

                return $this->response(
                    session: $session,
                    status: 'payment_pending',
                    nextAction: 'wait_for_payment',
                    message: 'Payment or voucher authentication is still required.',
                );
            }

            $grant = $session->accessGrant;

            // Only sessions that shared services already authenticated (paid /
            // voucher / offer) reach STATUS_AUTHENTICATED with a usable grant.
            if (! $grant || ! $grant->isUsable()) {
                throw ValidationException::withMessages([
                    'session' => ['No usable access grant is attached to this session.'],
                ]);
            }

            $mode = (string) config('cudy.authorization_mode', 'none');
            $gatewayUrl = $this->captiveSessions->gatewayAuthRedirectUrl($session);

            if ($mode === 'http' && filled($gatewayUrl)) {
                $this->logger->info('cudy.auth.http_redirect', [
                    'captive_session_id' => $session->id,
                ]);

                return $this->response(
                    session: $session,
                    status: 'authorization_pending',
                    nextAction: 'redirect_gateway',
                    message: 'Redirect the client to the device authorize URL.',
                    gatewayAuthUrl: $gatewayUrl,
                );
            }

            if ($mode === 'radius') {
                $this->logger->info('cudy.auth.radius_recorded', [
                    'captive_session_id' => $session->id,
                ]);

                return $this->response(
                    session: $session,
                    status: 'authorization_pending',
                    nextAction: 'await_radius',
                    message: 'Session is recorded as paid. Device internet access depends on a verified RADIUS Access-Accept path (pending hardware verification).',
                );
            }

            $this->logger->info('cudy.auth.recorded_only', [
                'captive_session_id' => $session->id,
                'mode' => $mode,
            ]);

            return $this->response(
                session: $session,
                status: 'authenticated_recorded',
                nextAction: 'show_success',
                message: 'WaiFai recorded the authenticated session. Device-side authorization is not enabled until Cudy protocol verification sets CUDY_AUTHORIZATION_MODE.',
                gatewayAuthUrl: $gatewayUrl,
            );
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function response(
        CaptiveSession $session,
        string $status,
        string $nextAction,
        string $message,
        ?string $gatewayAuthUrl = null,
    ): array {
        return [
            'status' => $status,
            'next_action' => $nextAction,
            'gateway_auth_url' => $gatewayAuthUrl,
            'authorization_mode' => (string) config('cudy.authorization_mode'),
            'message' => $message,
            'session' => $this->cudySessions->publicStatus($session),
        ];
    }
}
