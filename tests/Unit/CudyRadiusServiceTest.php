<?php

namespace Tests\Unit;

use App\Models\AccessGrant;
use App\Models\CaptiveSession;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPlan;
use App\Models\NetworkDevice;
use App\Models\User;
use App\Services\Cudy\CudyRadiusService;
use App\Services\RouterService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Tests\TestCase;

class CudyRadiusServiceTest extends TestCase
{
    public function test_access_request_with_valid_credentials_is_accepted(): void
    {
        $owner = $this->createUser();
        $company = $this->createCompanyFor($owner, 'owner', ['subdomain' => 'rad-cafe']);
        $router = app(RouterService::class)->create($company, [
            'gateway_type' => NetworkDevice::GATEWAY_CUDY,
            'name' => 'Cudy RADIUS',
            'lan_ip' => '192.168.1.10',
            'gateway_id' => 'cudy-rad-1',
        ], $owner);

        $secret = Crypt::decryptString((string) $router->callback_secret);

        $customer = Customer::query()->create([
            'company_id' => $company->id,
            'phone' => '075'.fake()->unique()->numerify('#######'),
            'name' => 'Rad Guest',
        ]);
        $plan = InternetPlan::query()->create([
            'company_id' => $company->id,
            'name' => 'Hour',
            'slug' => 'hour-'.Str::lower(Str::random(4)),
            'duration' => 1,
            'duration_unit' => 'HOURS',
            'price' => 1000,
            'status' => 'active',
        ]);
        $grant = AccessGrant::query()->create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'internet_plan_id' => $plan->id,
            'source' => 'payment',
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        $token = str_repeat('a', 32);
        $session = CaptiveSession::query()->create([
            'company_id' => $company->id,
            'network_device_id' => $router->id,
            'network_station_id' => $router->network_station_id,
            'token' => $token,
            'gateway_id' => $router->gateway_id,
            'client_mac' => 'AA:BB:CC:11:22:33',
            'client_ip' => '192.168.1.137',
            'status' => CaptiveSession::STATUS_AUTHENTICATED,
            'access_grant_id' => $grant->id,
            'mikrotik_username' => 'wfuser1',
            'mikrotik_password' => Crypt::encryptString('pass1234'),
            'expires_at' => now()->addHour(),
            'authenticated_at' => now(),
        ]);

        $packet = $this->buildAccessRequest(
            username: 'wfuser1',
            password: 'pass1234',
            secret: $secret,
            nasId: 'cudy-rad-1',
            callingStation: 'AA-BB-CC-11-22-33',
        );

        $response = app(CudyRadiusService::class)->handlePacket($packet, '192.168.1.10');

        $this->assertNotNull($response);
        $this->assertSame(CudyRadiusService::CODE_ACCESS_ACCEPT, ord($response[0]));
        $this->assertNotNull($session->fresh()->router_authorized_at);
        $this->assertNotNull($router->fresh()->last_seen_at);
    }

    public function test_unknown_credentials_are_rejected(): void
    {
        $owner = $this->createUser();
        $company = $this->createCompanyFor($owner, 'owner', ['subdomain' => 'rad-cafe-2']);
        $router = app(RouterService::class)->create($company, [
            'gateway_type' => NetworkDevice::GATEWAY_CUDY,
            'name' => 'Cudy RADIUS 2',
            'lan_ip' => '192.168.1.11',
            'gateway_id' => 'cudy-rad-2',
        ], $owner);

        $secret = Crypt::decryptString((string) $router->callback_secret);
        $packet = $this->buildAccessRequest(
            username: 'nobody',
            password: 'wrong',
            secret: $secret,
            nasId: 'cudy-rad-2',
            callingStation: '11-22-33-44-55-66',
        );

        $response = app(CudyRadiusService::class)->handlePacket($packet, '192.168.1.11');

        $this->assertNotNull($response);
        $this->assertSame(CudyRadiusService::CODE_ACCESS_REJECT, ord($response[0]));
        $this->assertNotNull($router->fresh()->last_seen_at);
    }

    private function buildAccessRequest(
        string $username,
        string $password,
        string $secret,
        string $nasId,
        string $callingStation,
    ): string {
        $identifier = 7;
        $requestAuth = random_bytes(16);

        $attrs = $this->attr(CudyRadiusService::ATTR_USER_NAME, $username)
            .$this->attr(CudyRadiusService::ATTR_NAS_IDENTIFIER, $nasId)
            .$this->attr(CudyRadiusService::ATTR_CALLING_STATION_ID, $callingStation)
            .$this->attr(CudyRadiusService::ATTR_USER_PASSWORD, $this->encodePassword($password, $secret, $requestAuth));

        $length = 20 + strlen($attrs);
        $header = chr(CudyRadiusService::CODE_ACCESS_REQUEST).chr($identifier).pack('n', $length);

        return $header.$requestAuth.$attrs;
    }

    private function encodePassword(string $password, string $secret, string $authenticator): string
    {
        $password = str_pad($password, (int) (ceil(strlen($password) / 16) * 16), "\0");
        $encoded = '';
        $hash = $authenticator;

        foreach (str_split($password, 16) as $block) {
            $b = md5($secret.$hash, true);
            $cipher = $block ^ $b;
            $encoded .= $cipher;
            $hash = $cipher;
        }

        return $encoded;
    }

    private function attr(int $type, string $value): string
    {
        return chr($type).chr(2 + strlen($value)).$value;
    }
}
