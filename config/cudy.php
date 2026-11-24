<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cudy AP1300 Outdoor / Manual portal integration
    |--------------------------------------------------------------------------
    |
    | Official product pages confirm Captive Portal with "External Portal
    | Server" and (on Manual profiles) UAM Server + RADIUS + CoA Port fields.
    | Exact redirect query-parameter names and authorize/CoA wire formats are
    | NOT published by Cudy for AP1300 Outdoor 2.4.4. Values below are
    | provisional CoovaChilli-compatible aliases used by other Manual-profile
    | deployments, and must be verified on the physical device.
    |
    | See docs/integrations/cudy-ap1300-outdoor.md → PENDING HARDWARE VERIFICATION.
    */

    'enabled' => filter_var(env('CUDY_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | Firmware generations that operators should target. Not enforced in code.
    */
    'recommended_firmware' => env('CUDY_RECOMMENDED_FIRMWARE', '2.4.4'),

    'protocol_version' => env('CUDY_PROTOCOL_VERSION', 'manual-uam-provisional'),

    /*
    | How WaiFai tells the device a customer is allowed online after payment.
    |
    | radius  — device authenticates clients via RADIUS Access-Accept (Manual
    |           profile). WaiFai records the paid session; a RADIUS AAA path
    |           must be verified before claiming live authorization.
    | http    — browser is redirected to a device authorize URL built from
    |           authorize_url_template (only after hardware confirms the path).
    | none    — portal marks the session authenticated in WaiFai only; the
    |           device is not instructed. Safe default until verification.
    */
    'authorization_mode' => env('CUDY_AUTHORIZATION_MODE', 'none'),

    /*
    | Seconds the captive session stays pending before expiry while unpaid.
    | Falls back to config('captive.session_ttl_minutes') when null.
    */
    'authentication_timeout_seconds' => env('CUDY_AUTH_TIMEOUT_SECONDS') !== null
        ? (int) env('CUDY_AUTH_TIMEOUT_SECONDS')
        : null,

    /*
    | Default session lease hint shown in setup instructions (device-side).
    | Actual package duration still comes from AccessGrant / InternetPlan.
    */
    'session_lease_seconds' => (int) env('CUDY_SESSION_LEASE_SECONDS', 3600),

    /*
    | Default CoA / UAM ports shown in setup docs. Sending CoA is disabled
    | until hardware verification proves the AP accepts it.
    */
    'coa_port' => (int) env('CUDY_COA_PORT', 3799),

    'coa_enabled' => filter_var(env('CUDY_COA_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'uam_port' => (int) env('CUDY_UAM_PORT', 3990),

    /*
    | Portal key length (stored on network_devices.portal_key).
    */
    'portal_key_length' => (int) env('CUDY_PORTAL_KEY_LENGTH', 48),

    /*
    | RADIUS / UAM shared secret length when auto-generated into callback_secret.
    */
    'radius_secret_length' => (int) env('CUDY_RADIUS_SECRET_LENGTH', 32),

    /*
    | Logging channel / level override (see config/logging.php channel "cudy").
    */
    'log_level' => env('CUDY_LOG_LEVEL', 'debug'),

    /*
    | Provisional mapping from incoming query keys → canonical client fields.
    | First matching non-empty alias wins. Override via env JSON if firmware
    | uses different names after hardware capture.
    |
    | Example override:
    | CUDY_QUERY_ALIASES={"client_mac":["mac","client_mac"],"client_ip":["ip"]}
    */
    'query_aliases' => json_decode((string) env('CUDY_QUERY_ALIASES', ''), true) ?: [
        'client_mac' => ['mac', 'client_mac', 'clientMac', 'user_mac', 'usermac', 'Calling-Station-Id'],
        'client_ip' => ['ip', 'client_ip', 'clientIp', 'user_ip', 'userip', 'Framed-IP-Address'],
        'ap_mac' => ['ap_mac', 'apMac', 'called', 'Called-Station-Id', 'bssid'],
        'nas_id' => ['nasid', 'nas_id', 'NAS-Identifier', 'gw_id', 'gateway_id'],
        'session_id' => ['sessionid', 'session_id', 'chal', 'challenge'],
        'uam_ip' => ['uamip', 'uam_ip', 'gw_address', 'gateway_ip'],
        'uam_port' => ['uamport', 'uam_port', 'gw_port'],
        'ssid' => ['ssid', 'ssidName', 'wlan'],
        'orig_url' => ['userurl', 'orig_url', 'url', 'redirect', 'redirectUrl', 'link-orig'],
        'login_url' => ['login_url', 'loginUrl', 'link-login'],
    ],

    /*
    | Only used when authorization_mode=http. Placeholders:
    | {uam_ip} {uam_port} {mac} {ip} {token} {username} {password} {orig_url}
    |
    | Leave empty until the device authorize path is confirmed.
    */
    'authorize_url_template' => env('CUDY_AUTHORIZE_URL_TEMPLATE', ''),

    /*
    | Replay protection window for optional signed portal requests (seconds).
    | Unsigned Manual redirects remain accepted when require_signed_requests
    | is false (default), because Cudy has not documented a signing scheme.
    */
    'replay_window_seconds' => (int) env('CUDY_REPLAY_WINDOW_SECONDS', 300),

    'require_signed_requests' => filter_var(
        env('CUDY_REQUIRE_SIGNED_REQUESTS', false),
        FILTER_VALIDATE_BOOLEAN
    ),
];
