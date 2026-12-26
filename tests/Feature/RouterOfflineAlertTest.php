<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\NetworkDevice;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\RouterService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RouterOfflineAlertTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00:00', 'UTC'));

        Http::fake([
            'messaging-service.co.tz/*' => Http::response(['messages' => []], 200),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_sends_sms_to_owner_when_router_has_been_offline_for_15_minutes(): void
    {
        $owner = $this->createUser([
            'first_name' => 'Juma',
            'last_name' => 'Ally',
            'phone' => '0754000000',
        ]);
        $company = $this->createCompanyFor($owner, 'owner');
        $router = $this->router($company, $owner, 'Main Router');
        $router->forceFill(['last_seen_at' => now()->subMinutes(15)])->save();

        $this->artisan('routers:notify-offline')->assertExitCode(0);

        $this->assertSame(1, SmsMessage::query()->count());
        $sms = SmsMessage::query()->firstOrFail();
        $this->assertSame('255754000000', $sms->recipient);
        $this->assertSame(
            'Hello Juma Ally, your router Main Router has been offline for 15 minutes now. Please check',
            $sms->text,
        );
        $this->assertSame($owner->id, $sms->created_by);

        $router->refresh();
        $this->assertNotNull($router->offline_notified_at);
        $this->assertTrue($router->offline_notified_at->equalTo(now()));
    }

    public function test_does_not_send_before_15_minutes_of_offline_time(): void
    {
        $owner = $this->createUser(['phone' => '0754000000']);
        $company = $this->createCompanyFor($owner, 'owner');
        $router = $this->router($company, $owner);
        $router->forceFill(['last_seen_at' => now()->subMinutes(14)])->save();

        $this->artisan('routers:notify-offline')->assertExitCode(0);

        $this->assertSame(0, SmsMessage::query()->count());
        $this->assertNull($router->fresh()->offline_notified_at);
    }

    public function test_does_not_send_while_router_is_online(): void
    {
        $owner = $this->createUser(['phone' => '0754000000']);
        $company = $this->createCompanyFor($owner, 'owner');
        $router = $this->router($company, $owner);
        $router->forceFill(['last_seen_at' => now()->subMinutes(5)])->save();

        $this->artisan('routers:notify-offline')->assertExitCode(0);

        $this->assertSame(0, SmsMessage::query()->count());
        $this->assertNull($router->fresh()->offline_notified_at);
    }

    public function test_does_not_send_repeatedly_while_router_stays_offline(): void
    {
        $owner = $this->createUser(['phone' => '0754000000']);
        $company = $this->createCompanyFor($owner, 'owner');
        $router = $this->router($company, $owner);
        $router->forceFill(['last_seen_at' => now()->subMinutes(30)])->save();

        $this->artisan('routers:notify-offline')->assertExitCode(0);
        $this->assertSame(1, SmsMessage::query()->count());

        Carbon::setTestNow(now()->addMinutes(10));
        $this->artisan('routers:notify-offline')->assertExitCode(0);
        $this->assertSame(1, SmsMessage::query()->count());
    }

    public function test_sends_again_after_router_recovers_and_goes_offline_later(): void
    {
        $owner = $this->createUser(['phone' => '0754000000']);
        $company = $this->createCompanyFor($owner, 'owner');
        $router = $this->router($company, $owner);
        $router->forceFill(['last_seen_at' => now()->subMinutes(30)])->save();

        $this->artisan('routers:notify-offline')->assertExitCode(0);
        $this->assertSame(1, SmsMessage::query()->count());

        Carbon::setTestNow(now()->addMinutes(2));
        $router->forceFill(['last_seen_at' => now()])->save();

        $this->artisan('routers:notify-offline')->assertExitCode(0);
        $this->assertNull($router->fresh()->offline_notified_at);
        $this->assertSame(1, SmsMessage::query()->count());

        Carbon::setTestNow(now()->addMinutes(16));
        $this->artisan('routers:notify-offline')->assertExitCode(0);
        $this->assertSame(2, SmsMessage::query()->count());
        $this->assertNotNull($router->fresh()->offline_notified_at);
    }

    public function test_does_not_send_for_router_that_was_never_seen(): void
    {
        $owner = $this->createUser(['phone' => '0754000000']);
        $company = $this->createCompanyFor($owner, 'owner');
        $router = $this->router($company, $owner);
        $router->forceFill(['last_seen_at' => null])->save();

        $this->artisan('routers:notify-offline')->assertExitCode(0);

        $this->assertSame(0, SmsMessage::query()->count());
        $this->assertNull($router->fresh()->offline_notified_at);
    }

    public function test_cudy_router_is_not_flagged_offline_until_24_hours_without_activity(): void
    {
        $owner = $this->createUser([
            'first_name' => 'Juma',
            'last_name' => 'Ally',
            'phone' => '0754000000',
        ]);
        $company = $this->createCompanyFor($owner, 'owner');
        $router = app(RouterService::class)->create($company, [
            'gateway_type' => NetworkDevice::GATEWAY_CUDY,
            'name' => 'Cudy AP',
            'lan_ip' => '10.1.30.1',
            'gateway_id' => 'cudy-offline-test',
        ], $owner);

        $router->forceFill(['last_seen_at' => now()->subHour()])->save();

        $this->artisan('routers:notify-offline')->assertExitCode(0);

        $this->assertSame(0, SmsMessage::query()->count());
        $this->assertTrue($router->fresh()->isOnline());

        $router->forceFill(['last_seen_at' => now()->subMinutes(1441)])->save();

        $this->artisan('routers:notify-offline')->assertExitCode(0);

        $this->assertSame(1, SmsMessage::query()->count());
        $this->assertSame(
            'Hello Juma Ally, your router Cudy AP has been offline for 1440 minutes now. Please check',
            SmsMessage::query()->firstOrFail()->text,
        );
        $this->assertFalse($router->fresh()->isOnline());
    }

    private function router(Company $company, User $owner, string $name = 'Main Router'): NetworkDevice
    {
        return app(RouterService::class)->create($company, [
            'gateway_type' => NetworkDevice::GATEWAY_WAVLINK,
            'name' => $name,
            'lan_ip' => '192.168.10.1',
        ], $owner);
    }
}
