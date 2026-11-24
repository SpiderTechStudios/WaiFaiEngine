<?php

namespace App\Services\Cudy;

use App\Models\CaptiveSession;
use App\Models\NetworkDevice;
use App\Services\CaptiveSessionService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Completes Cudy authorization only after shared payment / voucher flows have
 * already produced an authenticated CaptiveSession + AccessGrant.
 *
 * Authorization modes (config cudy.authorization_mode):
 * - uam_logon: redirect browser to CoovaChilli /logon (requires RADIUS Accept)
 * - http: custom authorize_url_template
 * - radius: wait for device-driven RADIUS only (no browser logon)
 * - none: record only
 */
class CudyAuthenticationService
{
    public function __construct(
        private CaptiveSessionService $captiveSessions,
        private CudySessionService $cudySessions,
        private CudyResponseBuilder $responses,
        private CudyIntegrationLogger $logger,
    ) {}

    /**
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

            if (! $grant || ! $grant->isUsable()) {
                throw ValidationException::withMessages([
                    'session' => ['No usable access grant is attached to this session.'],
                ]);
            }

            $mode = (string) config('cudy.authorization_mode', 'uam_logon');

            if ($mode === 'uam_logon') {
                return $this->completeUamLogon($session);
            }

            $gatewayUrl = $this->captiveSessions->gatewayAuthRedirectUrl($session);

            if ($mode === 'http' && filled($gatewayUrl)) {
                return $this->response(
                    session: $session,
                    status: 'authorization_pending',
                    nextAction: 'redirect_gateway',
                    message: 'Redirect the client to the device authorize URL.',
                    gatewayAuthUrl: $gatewayUrl,
                );
            }

            if ($mode === 'radius') {
                return $this->response(
                    session: $session,
                    status: 'authorization_pending',
                    nextAction: 'await_radius',
                    message: 'Session is paid. Waiting for RADIUS Access-Request/Accept from the Cudy (start cudy:radius-serve).',
                );
            }

            return $this->response(
                session: $session,
                status: 'authenticated_recorded',
                nextAction: 'show_success',
                message: 'WaiFai recorded the authenticated session. Device-side authorization is disabled (CUDY_AUTHORIZATION_MODE=none).',
                gatewayAuthUrl: $gatewayUrl,
            );
        });
    }

    private function completeUamLogon(CaptiveSession $session): array
    {
        $secret = $this->uamSecret($session->networkDevice);

        if ($secret === null) {
            return $this->response(
                session: $session,
                status: 'authorization_pending',
                nextAction: 'show_success',
                message: 'Paid, but UAM/RADIUS secret is missing on the Cudy router record. Open router setup and re-save.',
            );
        }

        $url = $this->responses->provisionAndBuildLogonUrl($session->fresh(), $secret);

        if (blank($url)) {
            return $this->response(
                session: $session,
                status: 'authorization_pending',
                nextAction: 'show_success',
                message: 'Paid, but the CoovaChilli /logon URL could not be built (missing uamip or challenge). Capture the first Cudy redirect query string.',
            );
        }

        $this->logger->info('cudy.auth.uam_logon', [
            'captive_session_id' => $session->id,
        ]);

        return $this->response(
            session: $session->fresh(),
            status: 'authorization_pending',
            nextAction: 'redirect_gateway',
            message: 'Redirect the client to the Cudy UAM /logon URL. RADIUS Access-Accept must succeed for internet access.',
            gatewayAuthUrl: $url,
        );
    }

    private function uamSecret(?NetworkDevice $router): ?string
    {
        if (! $router || blank($router->callback_secret)) {
            return null;
        }

        try {
            return Crypt::decryptString((string) $router->callback_secret);
        } catch (\Throwable) {
            return null;
        }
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
