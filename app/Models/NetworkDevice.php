<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class NetworkDevice extends Model
{
    use SoftDeletes;

    /** A router is considered online when it checked in within this window. */
    public const ONLINE_WINDOW_MINUTES = 10;

    /** Cudy APs have no periodic heartbeat; treat them online until this window. */
    public const CUDY_ONLINE_WINDOW_MINUTES = 1440;

    public const GATEWAY_MIKROTIK = 'mikrotik';

    public const GATEWAY_RUIJIE = 'ruijie';

    public const GATEWAY_WAVLINK = 'wavlink';

    public const GATEWAY_OMADA = 'omada';

    public const GATEWAY_CUDY = 'cudy';

    public const GATEWAY_TYPES = [
        self::GATEWAY_MIKROTIK,
        self::GATEWAY_RUIJIE,
        self::GATEWAY_WAVLINK,
        self::GATEWAY_OMADA,
        self::GATEWAY_CUDY,
    ];

    protected $fillable = [
        'company_id',
        'network_station_id',
        'type',
        'gateway_type',
        'name',
        'model',
        'lan_ip',
        'api_host',
        'api_port',
        'api_username',
        'api_password',
        'gateway_id',
        'serial_number',
        'firmware',
        'mac_address',
        'wifidog_port',
        'portal_key',
        'hotspot_port',
        'callback_secret',
        'api_verify_tls',
        'connection_mode',
        'router_identity',
        'source',
        'installation_request_id',
        'status',
        'last_seen_at',
        'last_synced_at',
        'offline_notified_at',
    ];

    protected $hidden = [
        'api_password',
        'callback_secret',
        'portal_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_port' => 'integer',
            'wifidog_port' => 'integer',
            'hotspot_port' => 'integer',
            'api_verify_tls' => 'boolean',
            'last_seen_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'offline_notified_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public static function cudyOnlineWindowMinutes(): int
    {
        return max(1, (int) config('cudy.offline_after_minutes', self::CUDY_ONLINE_WINDOW_MINUTES));
    }

    public function onlineWindowMinutes(): int
    {
        return $this->gateway_type === self::GATEWAY_CUDY
            ? self::cudyOnlineWindowMinutes()
            : self::ONLINE_WINDOW_MINUTES;
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null
            && $this->last_seen_at->gt(now()->subMinutes($this->onlineWindowMinutes()));
    }

    public function networkStation(): BelongsTo
    {
        return $this->belongsTo(NetworkStation::class);
    }

    public function routerPlans(): HasMany
    {
        return $this->hasMany(RouterPlan::class);
    }

    public function internetPlans(): BelongsToMany
    {
        return $this->belongsToMany(InternetPlan::class, 'router_plans')
            ->withPivot(['company_id', 'status'])
            ->withTimestamps();
    }

    public function connectionMappings(): HasMany
    {
        return $this->hasMany(NetworkConnectionDevice::class);
    }

    public function networkSsids(): HasMany
    {
        return $this->hasMany(NetworkSsid::class);
    }

    public function networkSessions(): HasMany
    {
        return $this->hasMany(NetworkSession::class);
    }

    public function captiveSessions(): HasMany
    {
        return $this->hasMany(CaptiveSession::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'router_id');
    }
}
