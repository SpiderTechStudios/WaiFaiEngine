<?php

namespace App\Http\Controllers\Api\Cudy;

use App\Http\Controllers\Controller;
use App\Models\CaptiveSession;
use App\Models\NetworkDevice;
use App\Services\Cudy\CudyAuthenticationService;
use App\Services\Cudy\CudyIntegrationLogger;
use App\Services\Cudy\CudyProtocolAdapter;
use App\Services\Cudy\CudyRequestValidator;
use App\Services\Cudy\CudyRouterDriver;
use App\Services\Cudy\CudySessionService;
use App\Services\GatewayResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CudyPortalController extends Controller
{
    public function __construct(
        private GatewayResolver $gatewayResolver,
        private CudyProtocolAdapter $protocol,
        private CudyRequestValidator $validator,
        private CudySessionService $sessions,
        private CudyAuthenticationService $authentication,
        private CudyRouterDriver $driver,
        private CudyIntegrationLogger $logger,
    ) {}

    /**
     * Primary Manual / External Portal Server entry.
     *
     * Configure the Cudy UAM Server / External Portal URL to:
     *   {APP_URL}/api/cudy/portal/{portal_key}
     *
     * The device appends client identity query parameters. Alias mapping is
     * provisional until hardware verification (see config/cudy.php).
     */
    public function portal(Request $request, string $key): RedirectResponse
    {
        $this->assertEnabled();

        $router = $this->gatewayResolver->resolveCudyByPortalKey($key);
        $router->forceFill(['last_seen_at' => now()])->save();

        $parsed = $this->protocol->parsePortalRequest($request->query());
        $client = $this->validator->validatePortalPayload($parsed);

        $session = $this->sessions->openPortalSession($router, $client);

        $this->logger->info('CUDY PORTAL', [
            'router_id' => $router->id,
            'captive_session_id' => $session->id,
            'client_mac' => $session->client_mac,
            'client_ip' => $session->client_ip,
        ]);

        return redirect()->away($this->sessions->portalRedirectUrl($session));
    }

    /**
     * Alternate entry that mirrors MikroTik-style router+key query params.
     * Useful for lab redirects before the device UAM URL is finalized.
     */
    public function login(Request $request): RedirectResponse
    {
        $this->assertEnabled();

        $data = $request->validate([
            'router' => ['required', 'integer'],
            'key' => ['required', 'string', 'max:128'],
            'mac' => ['nullable', 'string', 'max:64'],
            'ip' => ['nullable', 'string', 'max:64'],
            'ssid' => ['nullable', 'string', 'max:255'],
            'url' => ['nullable', 'string', 'max:2048'],
            'nasid' => ['nullable', 'string', 'max:100'],
            'uamip' => ['nullable', 'string', 'max:255'],
            'uamport' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'sessionid' => ['nullable', 'string', 'max:128'],
        ]);

        $router = $this->gatewayResolver->resolveCudy((int) $data['router'], (string) $data['key']);
        $router->forceFill(['last_seen_at' => now()])->save();

        $merged = array_merge($request->query(), [
            'mac' => $data['mac'] ?? $request->query('mac'),
            'ip' => $data['ip'] ?? $request->query('ip'),
            'ssid' => $data['ssid'] ?? null,
            'url' => $data['url'] ?? null,
            'nasid' => $data['nasid'] ?? null,
            'uamip' => $data['uamip'] ?? null,
            'uamport' => $data['uamport'] ?? null,
            'sessionid' => $data['sessionid'] ?? null,
        ]);

        $parsed = $this->protocol->parsePortalRequest($merged);
        $client = $this->validator->validatePortalPayload($parsed);
        $session = $this->sessions->openPortalSession($router, $client);

        return redirect()->away($this->sessions->portalRedirectUrl($session));
    }

    /**
     * Public session status for the connect UI / diagnostics.
     */
    public function sessionStatus(string $token): JsonResponse
    {
        $this->assertEnabled();

        $session = $this->findSession($token);

        return $this->success(
            $this->sessions->publicStatus($session),
            'Cudy session status',
        );
    }

    /**
     * Idempotent auth completion after the shared portal marks the session paid.
     */
    public function complete(Request $request, string $token): JsonResponse
    {
        $this->assertEnabled();

        $session = $this->findSession($token);
        $result = $this->authentication->complete($session);

        return $this->success($result, 'Cudy authentication checked');
    }

    /**
     * Device / operator heartbeat. Requires the portal key as `key`.
     */
    public function ping(Request $request): Response
    {
        $this->assertEnabled();

        $data = $request->validate([
            'router' => ['nullable', 'integer'],
            'key' => ['required', 'string', 'max:128'],
        ]);

        $router = filled($data['router'] ?? null)
            ? $this->gatewayResolver->resolveCudy((int) $data['router'], (string) $data['key'])
            : $this->gatewayResolver->resolveCudyByPortalKey((string) $data['key']);

        $router->forceFill(['last_seen_at' => now()])->save();

        return response('Pong', 200)->header('Content-Type', 'text/plain');
    }

    /**
     * Diagnostics for a registered Cudy router (authenticated staff path uses
     * RouterService::test; this public-key path is for field checks only).
     */
    public function diagnostics(Request $request): JsonResponse
    {
        $this->assertEnabled();

        $data = $request->validate([
            'router' => ['nullable', 'integer'],
            'key' => ['required', 'string', 'max:128'],
        ]);

        $router = filled($data['router'] ?? null)
            ? $this->gatewayResolver->resolveCudy((int) $data['router'], (string) $data['key'])
            : $this->gatewayResolver->resolveCudyByPortalKey((string) $data['key']);

        return $this->success([
            'router' => [
                'id' => $router->id,
                'name' => $router->name,
                'gateway_type' => $router->gateway_type,
                'model' => $router->model,
                'firmware' => $router->firmware,
                'status' => $router->status,
                'last_seen_at' => $router->last_seen_at?->toIso8601String(),
            ],
            'health' => $this->driver->health($router),
            'capabilities' => $this->driver->capabilities(),
            'pending_hardware_verification' => true,
        ], 'Cudy diagnostics');
    }

    private function findSession(string $token): CaptiveSession
    {
        if (! preg_match('/^[A-Fa-f0-9]{32}$/', $token)) {
            throw new HttpException(404, 'Unknown Cudy session.');
        }

        $session = CaptiveSession::query()
            ->with(['networkDevice', 'accessGrant', 'company'])
            ->where('token', strtolower($token))
            ->first();

        if (! $session || $session->networkDevice?->gateway_type !== NetworkDevice::GATEWAY_CUDY) {
            throw new HttpException(404, 'Unknown Cudy session.');
        }

        return $session;
    }

    private function assertEnabled(): void
    {
        if (! (bool) config('cudy.enabled', true)) {
            throw new HttpException(503, 'Cudy integration is disabled.');
        }
    }
}
