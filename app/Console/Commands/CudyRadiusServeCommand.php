<?php

namespace App\Console\Commands;

use App\Services\Cudy\CudyRadiusService;
use Illuminate\Console\Command;

/**
 * Long-running UDP RADIUS auth listener for Cudy Manual profile.
 *
 * This is required because CoovaChilli-style Manual auth sends Access-Request
 * after /logon. Without Access-Accept, the customer stays blocked.
 *
 * HARDWARE STATUS: run only in lab/staging until AP1300 Outdoor Access-Request
 * attributes are captured and confirmed.
 */
class CudyRadiusServeCommand extends Command
{
    protected $signature = 'cudy:radius-serve
        {--host= : Bind address (default config cudy.radius_bind_host)}
        {--port= : UDP port (default config cudy.radius_auth_port)}';

    protected $description = 'Serve RADIUS Access-Accept for Cudy Manual (CoovaChilli) clients';

    public function handle(CudyRadiusService $radius): int
    {
        if (! (bool) config('cudy.enabled', true)) {
            $this->error('Cudy integration is disabled.');

            return self::FAILURE;
        }

        if (! (bool) config('cudy.radius_server_enabled', false)) {
            $this->error('Set CUDY_RADIUS_SERVER_ENABLED=true before starting the RADIUS listener.');

            return self::FAILURE;
        }

        $host = (string) ($this->option('host') ?: config('cudy.radius_bind_host', '0.0.0.0'));
        $port = (int) ($this->option('port') ?: config('cudy.radius_auth_port', 1812));

        $socket = @stream_socket_server('udp://'.$host.':'.$port, $errno, $errstr, STREAM_SERVER_BIND);

        if ($socket === false) {
            $this->error("Unable to bind UDP {$host}:{$port} — {$errstr} ({$errno})");

            return self::FAILURE;
        }

        stream_set_blocking($socket, true);

        $this->info("Cudy RADIUS listening on udp://{$host}:{$port}");
        $this->warn('Protocol pending AP1300 Outdoor hardware capture — use lab only until verified.');

        while (true) {
            $peer = '';
            $packet = stream_socket_recvfrom($socket, 4096, 0, $peer);

            if ($packet === false || $packet === '') {
                continue;
            }

            $peerIp = $peer;
            if (str_contains($peer, ':')) {
                // udp://ip:port or [ipv6]:port
                $peerIp = trim(explode(':', str_replace('udp://', '', $peer))[0], '[]');
            }

            $response = $radius->handlePacket($packet, $peerIp);

            if ($response !== null) {
                stream_socket_sendto($socket, $response, 0, $peer);
            }
        }
    }
}
