<?php

namespace Tests\Feature;

use App\Jobs\RevokeGatewaySession;
use App\Models\AccessGrant;
use App\Models\CaptiveSession;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPlan;
use App\Models\NetworkDevice;
use App\Models\User;
use App\Services\AccessExpiryService;
use App\Services\CaptiveSessionService;
use App\Services\Cudy\CudyRequestValidator;
use App\Services\GatewayAccessRevoker;
use App\Services\RouterService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class CudyIntegrationTest extends TestCase
{
    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://waifai.test',
            'captive.force_backend_portal' => true,
            'captive.portal_connect_path' => '/connect',
            'cudy.enabled' => true,
            'cudy.authorization_mode' => 'uam_logon',
            'cudy.coa_enabled' => false,
            'cudy.radius_server_enabled' => false,
            'cudy.protocol_verified' => false,
        ]);

        $this->owner = $this->createUser();
        $this->company = $this->createCompanyFor($this->owner, 'owner', [
            'subdomain' => 'cudy-cafe',
            'payment_method' => 'both',
        ]);
    }

    public function test_owner_can_register_cudy_router(): void
    {
        $response = $this->withHeaders($this->authHeaders($this->owner))->postJson('/api/v1/routers', [
            'gateway_type' => 'cudy',
            'name' => 'Yard AP1300',
            'lan_ip' => '192.168.10.1',
            'model' => 'AP1300 Outdoor',
            'firmware' => '2.4.4',
        ])->assertCreated()
            ->assertJsonPath('data.gateway_type', 'cudy')
            ->assertJsonPath('data.name', 'Yard AP1300');

        $id = $response->json('data.id');
        $router = NetworkDevice::query()->findOrFail($id);

        $this->assertSame(NetworkDevice::GATEWAY_CUDY, $router->gateway_type);
        $this->assertNotBlank($router->portal_key);
        $this->assertNotBlank($router->callback_secret);
        $this->assertNotBlank($router->gateway_id);
        $this->assertSame('AP1300 Outdoor', $router->model);
    }

    public function test_portal_entry_creates_pending_session_and_redirects_to_connect(): void
    {
        $router = $this->cudyRouter();

        $response = $this->get('/api/cudy/portal/'.$router->portal_key.'?'.http_build_query([
            'mac' => 'AA-BB-CC-11-22-33',
            'ip' => '10.20.0.50',
            'ssid' => 'Cudy-Hotspot',
            'uamip' => '10.20.0.1',
            'uamport' => 3990,
            'userurl' => 'http://example.com/news',
            'nasid' => $router->gateway_id,
            'sessionid' => 'chal-abc',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://waifai.test/connect?', $location);
        $this->assertStringContainsString('subdomain=cudy-cafe', $location);
        $this->assertMatchesRegularExpression('/session=[a-f0-9]{32}/', $location);

        $this->assertDatabaseHas('captive_sessions', [
            'network_device_id' => $router->id,
            'client_mac' => 'AA:BB:CC:11:22:33',
            'client_ip' => '10.20.0.50',
            'gw_address' => '10.20.0.1',
            'gw_port' => 3990,
            'status' => CaptiveSession::STATUS_PENDING,
            'router_active_id' => 'chal-abc',
        ]);
    }

    public function test_portal_rejects_missing_mac(): void
    {
        $router = $this->cudyRouter();

        $this->getJson('/api/cudy/portal/'.$router->portal_key.'?ip=10.20.0.50')
            ->assertStatus(422)
            ->assertJsonPath('data.mac.0', 'A valid client MAC address is required.');
    }

    public function test_portal_rejects_invalid_mac(): void
    {
        $router = $this->cudyRouter();

        $this->getJson('/api/cudy/portal/'.$router->portal_key.'?mac=not-a-mac&ip=10.20.0.50')
            ->assertStatus(422);
    }

    public function test_portal_rejects_invalid_ip(): void
    {
        $router = $this->cudyRouter();

        $this->getJson('/api/cudy/portal/'.$router->portal_key.'?mac=aa:bb:cc:dd:ee:ff&ip=999.1.1.1')
            ->assertStatus(422);
    }

    public function test_portal_rejects_unknown_portal_key(): void
    {
        $this->get('/api/cudy/portal/'.str_repeat('a', 48).'?mac=aa:bb:cc:dd:ee:ff')
            ->assertNotFound();
    }

    public function test_login_entry_requires_matching_key(): void
    {
        $router = $this->cudyRouter();

        $this->get('/api/cudy/login?'.http_build_query([
            'router' => $router->id,
            'key' => 'wrong-key-value-wrong-key-value-wrong-key',
            'mac' => 'aa:bb:cc:dd:ee:ff',
        ]))->assertForbidden();
    }

    public function test_complete_waits_for_payment_then_records_authenticated_session(): void
    {
        $router = $this->cudyRouter();
        $pending = $this->openSession($router);

        $this->postJson('/api/cudy/session/'.$pending->token.'/complete')
            ->assertOk()
            ->assertJsonPath('data.status', 'payment_pending')
            ->assertJsonPath('data.next_action', 'wait_for_payment');

        $authenticated = $this->authenticateSession($pending);

        // Without a chilli challenge/uamip capture, logon URL cannot be built yet.
        $this->postJson('/api/cudy/session/'.$authenticated->token.'/complete')
            ->assertOk()
            ->assertJsonPath('data.status', 'authorization_pending')
            ->assertJsonPath('data.authorization_mode', 'uam_logon');

        // With challenge + uam context, complete returns chilli /logon redirect.
        $authenticated->forceFill([
            'gw_address' => '192.168.1.10',
            'gw_port' => 3990,
            'router_active_id' => '00112233445566778899aabbccddeeff',
        ])->save();
        app(\App\Services\Cudy\CudyResponseBuilder::class)
            ->rememberChallenge($authenticated->fresh(), '00112233445566778899aabbccddeeff');

        $done = $this->postJson('/api/cudy/session/'.$authenticated->token.'/complete')
            ->assertOk()
            ->assertJsonPath('data.next_action', 'redirect_gateway')
            ->json('data.gateway_auth_url');

        $this->assertStringStartsWith('http://192.168.1.10:3990/logon?', $done);
        $this->assertStringContainsString('response=', $done);

        // Duplicate completion stays idempotent (still redirect_gateway).
        $this->postJson('/api/cudy/session/'.$authenticated->token.'/complete')
            ->assertOk()
            ->assertJsonPath('data.next_action', 'redirect_gateway');
    }

    public function test_portal_entry_stores_chilli_challenge_for_later_logon(): void
    {
        $router = $this->cudyRouter();

        $response = $this->get('/api/cudy/portal/'.$router->portal_key.'?'.http_build_query([
            'res' => 'notyet',
            'mac' => 'AA:BB:CC:11:22:33',
            'ip' => '192.168.1.137',
            'uamip' => '192.168.1.10',
            'uamport' => 3990,
            'challenge' => '00112233445566778899aabbccddeeff',
            'nasid' => $router->gateway_id,
            'userurl' => 'http://example.com',
        ]))->assertRedirect();

        $location = (string) $response->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY) ?: '', $query);
        $token = $query['session'] ?? '';

        $this->assertNotSame('', $token);

        $challenge = app(\App\Services\Cudy\CudyResponseBuilder::class)
            ->challengeFor(\App\Models\CaptiveSession::query()->where('token', $token)->firstOrFail());

        $this->assertSame('00112233445566778899aabbccddeeff', $challenge);
    }

    public function test_session_status_endpoint(): void
    {
        $router = $this->cudyRouter();
        $session = $this->openSession($router);

        $this->getJson('/api/cudy/session/'.$session->token)
            ->assertOk()
            ->assertJsonPath('data.status', CaptiveSession::STATUS_PENDING)
            ->assertJsonPath('data.authenticated', false)
            ->assertJsonPath('data.protocol_verified', false);
    }

    public function test_ping_and_diagnostics_require_valid_key(): void
    {
        $router = $this->cudyRouter();

        $this->get('/api/cudy/ping?key='.$router->portal_key)
            ->assertOk()
            ->assertSee('Pong');

        $this->getJson('/api/cudy/diagnostics?key='.$router->portal_key)
            ->assertOk()
            ->assertJsonPath('data.router.id', $router->id)
            ->assertJsonPath('data.pending_hardware_verification', true)
            ->assertJsonPath('data.health.protocol_verified', false);

        $this->get('/api/cudy/ping?key='.str_repeat('b', 48))->assertNotFound();
    }

    public function test_setup_returns_cudy_uam_instructions(): void
    {
        $router = $this->cudyRouter();

        $setup = app(RouterService::class)->setup($router);

        $this->assertSame('cudy', $setup['type']);
        $this->assertStringContainsString('/api/cudy/portal/'.$router->portal_key, (string) $setup['uam_server_url']);
        $this->assertFalse($setup['protocol_verified']);
        $this->assertNotEmpty($setup['steps']);
    }

    public function test_revoke_does_not_claim_success_without_verified_coa(): void
    {
        $router = $this->cudyRouter();
        $session = $this->authenticateSession($this->openSession($router));

        $result = app(GatewayAccessRevoker::class)->revoke($session);

        $this->assertSame('cudy', $result['gateway_type']);
        $this->assertFalse($result['revoked']);
        $this->assertSame('coa_not_verified', $result['reason']);
    }

    public function test_access_expiry_marks_session_expired_without_false_disconnect(): void
    {
        Queue::fake();

        $router = $this->cudyRouter();
        $session = $this->authenticateSession($this->openSession($router));
        $grant = $session->accessGrant;
        $grant->forceFill(['expires_at' => now()->subMinute()])->save();

        app(AccessExpiryService::class)->expireGrant($grant->fresh());

        $this->assertSame(CaptiveSession::STATUS_EXPIRED, $session->fresh()->status);
        Queue::assertPushed(RevokeGatewaySession::class);
    }

    public function test_mac_validator_normalizes_formats(): void
    {
        $validator = app(CudyRequestValidator::class);

        $this->assertSame('aa:bb:cc:11:22:33', $validator->normalizeMac('AA-BB-CC-11-22-33'));
        $this->assertSame('aa:bb:cc:11:22:33', $validator->normalizeMac('aabbcc112233'));
        $this->assertNull($validator->normalizeMac('zz:zz:zz:zz:zz:zz'));
    }

    public function test_existing_mikrotik_login_still_works(): void
    {
        $router = app(RouterService::class)->create($this->company, [
            'gateway_type' => NetworkDevice::GATEWAY_MIKROTIK,
            'name' => 'MT Regression',
            'lan_ip' => '192.168.88.1',
            'api_host' => '203.0.113.10',
            'api_username' => 'admin',
            'api_password' => 'secret',
        ], $this->owner);

        $this->get('/api/mikrotik/login?'.http_build_query([
            'router' => $router->id,
            'key' => $router->portal_key,
            'mac' => '11:22:33:44:55:66',
            'ip' => '192.168.88.20',
        ]))->assertRedirect();

        $this->assertDatabaseHas('captive_sessions', [
            'network_device_id' => $router->id,
            'client_mac' => '11:22:33:44:55:66',
            'status' => CaptiveSession::STATUS_PENDING,
        ]);
    }

    public function test_existing_wifidog_login_still_works(): void
    {
        $router = app(RouterService::class)->create($this->company, [
            'gateway_type' => NetworkDevice::GATEWAY_RUIJIE,
            'name' => 'Ruijie Regression',
            'lan_ip' => '192.168.1.1',
            'gateway_id' => 'RG-REGRESSION-1',
            'wifidog_port' => 2060,
        ], $this->owner);

        $this->get('/api/wifidog/login?'.http_build_query([
            'gw_id' => 'RG-REGRESSION-1',
            'mac' => 'aa:bb:cc:00:11:22',
            'ip' => '192.168.1.50',
            'gw_address' => '192.168.1.1',
            'gw_port' => 2060,
        ]))->assertRedirect();

        $this->assertDatabaseHas('captive_sessions', [
            'network_device_id' => $router->id,
            'client_mac' => 'AA:BB:CC:00:11:22',
            'status' => CaptiveSession::STATUS_PENDING,
        ]);
    }

    private function cudyRouter(): NetworkDevice
    {
        return app(RouterService::class)->create($this->company, [
            'gateway_type' => NetworkDevice::GATEWAY_CUDY,
            'name' => 'Cudy Test AP',
            'lan_ip' => '10.20.0.1',
            'gateway_id' => 'cudy-test',
            'model' => 'AP1300 Outdoor',
            'firmware' => '2.4.4',
        ], $this->owner);
    }

    private function openSession(NetworkDevice $router): CaptiveSession
    {
        return app(CaptiveSessionService::class)->resolveOrCreate($router, [
            'mac' => 'aa:bb:cc:dd:ee:01',
            'ip' => '10.20.0.80',
            'gw_address' => $router->lan_ip,
            'gw_port' => (int) config('cudy.uam_port', 3990),
        ]);
    }

    private function authenticateSession(CaptiveSession $session): CaptiveSession
    {
        $customer = Customer::query()->create([
            'company_id' => $this->company->id,
            'phone' => '075'.fake()->unique()->numerify('#######'),
            'name' => 'Cudy Guest',
        ]);

        $plan = InternetPlan::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Hour',
            'slug' => 'hour-'.Str::lower(Str::random(6)),
            'duration' => 1,
            'duration_unit' => 'HOURS',
            'price' => 1000,
            'status' => 'active',
        ]);

        $grant = AccessGrant::query()->create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'internet_plan_id' => $plan->id,
            'source' => 'payment',
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        return app(CaptiveSessionService::class)->authenticate($session, [
            'access_grant_id' => $grant->id,
            'mac_address' => $session->client_mac,
            'ip_address' => $session->client_ip,
        ]);
    }

    private function assertNotBlank(mixed $value): void
    {
        $this->assertTrue(filled($value), 'Expected a non-blank value.');
    }
}
