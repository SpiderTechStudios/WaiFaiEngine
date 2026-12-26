<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cudy AP1300 Outdoor — Manual / External Portal Server
    |--------------------------------------------------------------------------
    |
    | Physical target (operator-reported):
    |   HW: AP1300 Outdoor V1.0
    |   FW: 2.4.4-20250808-09
    |   Auth: External Portal Server / Profile Manual
    |
    | Protocol family (evidence-based, pending AP1300 packet capture):
    |   CoovaChilli-compatible UAM + RADIUS
    |   Sources: Cudy coovachilli LuCI emulator, CoovaChilli hotspotlogin.cgi,
    |   Powerlynx + WiFi SYSTEM Manual profile guides.
    |
    | See docs/integrations/cudy-ap1300-outdoor.md
    */

    'enabled' => filter_var(env('CUDY_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | Cudy APs send no periodic heartbeat (only on client auth/portal hits),
    | so treat them offline only after this many minutes without activity.
    */
    'offline_after_minutes' => (int) env('CUDY_OFFLINE_AFTER_MINUTES', 1440),

    'recommended_firmware' => env('CUDY_RECOMMENDED_FIRMWARE', '2.4.4'),

    'protocol_version' => env('CUDY_PROTOCOL_VERSION', 'coovachilli-manual'),

    /*
    | Flip to true only after a successful end-to-end capture on the physical AP.
    */
    'protocol_verified' => filter_var(env('CUDY_PROTOCOL_VERIFIED', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | uam_logon — after payment, redirect browser to http://{uamip}:{uamport}/logon
    |             (CoovaChilli). Requires RADIUS Access-Accept (cudy:radius-serve).
    | radius    — no browser logon; wait for RADIUS only
    | http      — custom CUDY_AUTHORIZE_URL_TEMPLATE
    | none      — record paid session only
    */
    'authorization_mode' => env('CUDY_AUTHORIZATION_MODE', 'uam_logon'),

    'uam_logon_method' => env('CUDY_UAM_LOGON_METHOD', 'chap'), // chap|pap

    'authentication_timeout_seconds' => env('CUDY_AUTH_TIMEOUT_SECONDS') !== null
        ? (int) env('CUDY_AUTH_TIMEOUT_SECONDS')
        : null,

    'session_lease_seconds' => (int) env('CUDY_SESSION_LEASE_SECONDS', 3600),

    'coa_port' => (int) env('CUDY_COA_PORT', 3799),

    'coa_enabled' => filter_var(env('CUDY_COA_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'uam_port' => (int) env('CUDY_UAM_PORT', 3990),

    'portal_key_length' => (int) env('CUDY_PORTAL_KEY_LENGTH', 48),

    'radius_secret_length' => (int) env('CUDY_RADIUS_SECRET_LENGTH', 32),

    'log_level' => env('CUDY_LOG_LEVEL', 'debug'),

    /*
    | Built-in UDP RADIUS auth listener (php artisan cudy:radius-serve).
    | Disabled by default — enable only when the Cudy RADIUS Server 1 points here.
    */
    'radius_server_enabled' => filter_var(env('CUDY_RADIUS_SERVER_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'radius_bind_host' => env('CUDY_RADIUS_BIND_HOST', '0.0.0.0'),

    'radius_auth_port' => (int) env('CUDY_RADIUS_AUTH_PORT', 1812),

    'radius_acct_port' => (int) env('CUDY_RADIUS_ACCT_PORT', 1813),

    /*
    | CoovaChilli redirect query aliases (first match wins).
    */
    'query_aliases' => json_decode((string) env('CUDY_QUERY_ALIASES', ''), true) ?: [
        'res' => ['res'],
        'client_mac' => ['mac', 'client_mac', 'clientMac', 'user_mac', 'usermac'],
        'client_ip' => ['ip', 'client_ip', 'clientIp', 'user_ip', 'userip'],
        'ap_mac' => ['called', 'ap_mac', 'apMac', 'bssid'],
        'nas_id' => ['nasid', 'nas_id', 'NAS-Identifier'],
        'session_id' => ['sessionid', 'session_id'],
        'challenge' => ['challenge'],
        'md' => ['md'],
        'uam_ip' => ['uamip', 'uam_ip'],
        'uam_port' => ['uamport', 'uam_port'],
        'ssid' => ['ssid', 'ssidName', 'wlan'],
        'orig_url' => ['userurl', 'orig_url', 'url', 'redirect'],
        'login_url' => ['login_url', 'loginUrl'],
    ],

    'authorize_url_template' => env('CUDY_AUTHORIZE_URL_TEMPLATE', ''),

    'replay_window_seconds' => (int) env('CUDY_REPLAY_WINDOW_SECONDS', 300),

    'require_signed_requests' => filter_var(
        env('CUDY_REQUIRE_SIGNED_REQUESTS', false),
        FILTER_VALIDATE_BOOLEAN
    ),

    /*
    | Domains operators should put in UAM Allowed / UAM Domain on the Cudy.
    */
    'uam_allowed_domains' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CUDY_UAM_ALLOWED_DOMAINS', 'api.waifai.co.tz,waifai.co.tz'))
    ))),
];
