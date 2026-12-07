<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Router',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'gateway_type', type: 'string', enum: ['mikrotik', 'ruijie', 'wavlink'], example: 'mikrotik'),
        new OA\Property(property: 'name', type: 'string', example: 'MikroTik-Hotspot'),
        new OA\Property(property: 'model', type: 'string', nullable: true, example: 'RB750Gr3', description: 'Filled from Ruijie Cloud sync when available'),
        new OA\Property(property: 'lan_ip', type: 'string', nullable: true, example: '192.168.88.1'),
        new OA\Property(property: 'api_host', type: 'string', nullable: true, example: '41.59.12.34'),
        new OA\Property(property: 'api_port', type: 'integer', nullable: true, example: 443),
        new OA\Property(property: 'api_username', type: 'string', nullable: true, example: 'admin'),
        new OA\Property(property: 'api_password_set', type: 'boolean', example: true),
        new OA\Property(property: 'gateway_id', type: 'string', nullable: true, example: 'G1UQCC8000976'),
        new OA\Property(property: 'serial_number', type: 'string', nullable: true),
        new OA\Property(property: 'firmware', type: 'string', nullable: true, example: '6.49.17', description: 'Filled from Ruijie Cloud sync when available'),
        new OA\Property(property: 'mac_address', type: 'string', nullable: true, description: 'Filled from Ruijie Cloud sync when available'),
        new OA\Property(property: 'wifidog_port', type: 'integer', nullable: true, example: 2060),
        new OA\Property(property: 'status', type: 'string', example: 'active'),
        new OA\Property(property: 'online', type: 'boolean', example: true, description: 'Last heartbeat within 10 minutes'),
        new OA\Property(property: 'last_seen_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'clients_now', type: 'integer', example: 8, nullable: true, description: 'Present on list rows and detail'),
        new OA\Property(property: 'revenue_today', type: 'number', example: 12000, nullable: true, description: 'Recognised revenue today (present on list rows and detail)'),
        new OA\Property(property: 'payments_today', type: 'integer', example: 6, nullable: true, description: 'Recognised sales count today'),
        new OA\Property(property: 'uptime_seconds', type: 'integer', nullable: true, description: 'Null until the router reports uptime'),
        new OA\Property(property: 'revenue', type: 'object', nullable: true, description: 'Present on the detail endpoint', properties: [
            new OA\Property(property: 'today', type: 'number', example: 12000),
            new OA\Property(property: 'week', type: 'number', example: 45000),
            new OA\Property(property: 'month', type: 'number', example: 180000),
            new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        ]),
        new OA\Property(property: 'branch', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'name', type: 'string', example: 'Main Branch'),
            new OA\Property(property: 'station_id', type: 'integer', example: 1),
        ]),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'AdminRouter',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/Router'),
        new OA\Schema(properties: [
            new OA\Property(property: 'company', ref: '#/components/schemas/Company'),
        ]),
    ]
)]
#[OA\Schema(
    schema: 'Package',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: '1 Hour'),
        new OA\Property(property: 'badge', type: 'string', nullable: true, example: 'Popular'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Fast hourly access'),
        new OA\Property(property: 'duration', type: 'integer', nullable: true, example: 1),
        new OA\Property(property: 'duration_unit', type: 'string', enum: ['HOURS', 'DAYS', 'WEEKS', 'MONTHS', 'UNLIMITED_DATA'], example: 'HOURS'),
        new OA\Property(property: 'price', type: 'number', format: 'float', example: 1000),
        new OA\Property(property: 'speed_download_mbps', type: 'integer', nullable: true, example: 10),
        new OA\Property(property: 'speed_upload_mbps', type: 'integer', nullable: true, example: 5),
        new OA\Property(property: 'data_cap_mb', type: 'integer', nullable: true, example: 2048, description: 'Null = unlimited'),
        new OA\Property(property: 'devices_allowed', type: 'integer', nullable: true, example: 2, description: 'Null = unlimited'),
        new OA\Property(property: 'status', type: 'string', enum: ['active', 'inactive', 'draft'], example: 'active'),
        new OA\Property(property: 'sort_order', type: 'integer', example: 1, description: 'Portal ordering (ascending)'),
        new OA\Property(property: 'visible_on_portal', type: 'boolean', example: true),
        new OA\Property(property: 'station_ids', type: 'array', items: new OA\Items(type: 'integer'), example: [3], description: 'Optional station scoping. Empty = company-wide.'),
        new OA\Property(property: 'router_ids', type: 'array', items: new OA\Items(type: 'integer'), example: [7], description: 'Optional router scoping. Empty = company-wide.'),
        new OA\Property(property: 'sold', type: 'integer', example: 42, nullable: true, description: 'Present on list rows: recognised sales, all time'),
        new OA\Property(property: 'revenue', type: 'number', example: 42000, nullable: true, description: 'Present on list rows: recognised revenue, all time'),
        new OA\Property(property: 'last_sold_at', type: 'string', format: 'date-time', nullable: true, description: 'Present on list rows'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'Voucher',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'code', type: 'string', example: '123456'),
        new OA\Property(property: 'status', type: 'string', enum: ['active', 'expired', 'revoked'], example: 'active'),
        new OA\Property(property: 'max_uses', type: 'integer', example: 1),
        new OA\Property(property: 'uses_count', type: 'integer', example: 0),
        new OA\Property(property: 'is_used', type: 'boolean', example: false),
        new OA\Property(property: 'remaining_uses', type: 'integer', example: 1),
        new OA\Property(property: 'fully_used', type: 'boolean', example: false),
        new OA\Property(property: 'last_used_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'used_by', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 9),
            new OA\Property(property: 'name', type: 'string', example: 'Amina'),
            new OA\Property(property: 'phone', type: 'string', example: '0712345678'),
        ]),
        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'note', type: 'string', nullable: true, example: 'Front desk pack'),
        new OA\Property(property: 'revoked_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'router', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'name', type: 'string', example: 'MikroTik-Hotspot'),
            new OA\Property(property: 'gateway_type', type: 'string', example: 'mikrotik'),
        ]),
        new OA\Property(property: 'package', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'name', type: 'string', example: '1 Hour'),
            new OA\Property(property: 'price', type: 'number', example: 1000),
        ]),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'Customer',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', nullable: true, example: 'WiFi Customer'),
        new OA\Property(property: 'phone', type: 'string', nullable: true, example: '0686911251'),
        new OA\Property(property: 'email', type: 'string', nullable: true),
        new OA\Property(property: 'status', type: 'string', example: 'active'),
        new OA\Property(property: 'mac_address', type: 'string', nullable: true, example: '36:CF:B7:F1:B2:14'),
        new OA\Property(property: 'package', type: 'object', nullable: true, description: 'Current active package from access grant', properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'name', type: 'string', example: '24hour pass'),
            new OA\Property(property: 'badge', type: 'string', nullable: true),
            new OA\Property(property: 'duration', type: 'integer', nullable: true, example: 24),
            new OA\Property(property: 'duration_unit', type: 'string', example: 'HOURS'),
            new OA\Property(property: 'price', type: 'number', example: 5000),
            new OA\Property(property: 'status', type: 'string', example: 'active', description: 'Access grant status (e.g. active)'),
        ]),
        new OA\Property(property: 'access_grant', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'status', type: 'string', example: 'active'),
            new OA\Property(property: 'source', type: 'string', example: 'payment'),
            new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', nullable: true),
        ]),
        new OA\Property(property: 'time_left_seconds', type: 'integer', nullable: true, example: 74880),
        new OA\Property(property: 'time_left', type: 'string', nullable: true, example: '20h 48m'),
        new OA\Property(property: 'time_used_seconds', type: 'integer', nullable: true, example: 11460),
        new OA\Property(property: 'time_used', type: 'string', nullable: true, example: '3h 11m'),
        new OA\Property(property: 'total_spent', type: 'number', example: 14000, description: 'Sum of all paid payments for this customer'),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'total_spent_label', type: 'string', example: 'TZS 14,000'),
        new OA\Property(property: 'current_session', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'session_id', type: 'string', nullable: true, example: 'hs-portal-1'),
            new OA\Property(property: 'status', type: 'string', example: 'active'),
            new OA\Property(property: 'mac_address', type: 'string', nullable: true),
            new OA\Property(property: 'ip_address', type: 'string', nullable: true),
            new OA\Property(property: 'started_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'last_activity_at', type: 'string', format: 'date-time', nullable: true),
        ]),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'Payment',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'reference', type: 'string', example: 'PAY-ABC123XYZ'),
        new OA\Property(property: 'amount', type: 'number', example: 1000),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'payment_method', type: 'string', nullable: true, example: 'mpesa'),
        new OA\Property(property: 'status', type: 'string', example: 'paid'),
        new OA\Property(property: 'paid_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'customer', ref: '#/components/schemas/Customer'),
        new OA\Property(property: 'package', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'name', type: 'string', example: '1 Hour'),
        ]),
        new OA\Property(property: 'company', ref: '#/components/schemas/Company', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'Withdrawal',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'reference', type: 'string', example: 'WD-ABC123XYZ0'),
        new OA\Property(property: 'provider', type: 'string', example: 'mpesa'),
        new OA\Property(property: 'destination_phone', type: 'string', example: '0700111222'),
        new OA\Property(property: 'destination_name', type: 'string', nullable: true, example: 'Jane Doe'),
        new OA\Property(property: 'amount', type: 'number', example: 400),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'status', type: 'string', example: 'pending'),
        new OA\Property(property: 'requested_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'processed_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'failure_reason', type: 'string', nullable: true),
        new OA\Property(property: 'company', ref: '#/components/schemas/Company', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'Branch',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Main Branch'),
        new OA\Property(property: 'code', type: 'string', nullable: true, example: 'main-branch'),
        new OA\Property(property: 'description', type: 'string', nullable: true),
        new OA\Property(property: 'address', type: 'string', nullable: true, example: 'Dar es Salaam'),
        new OA\Property(property: 'status', type: 'string', example: 'active'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'HotspotSession',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'session_id', type: 'string', nullable: true, example: 'hs-abc123', description: 'External router/hotspot session id'),
        new OA\Property(property: 'access_grant_id', type: 'integer', example: 1),
        new OA\Property(property: 'internet_plan_id', type: 'integer', example: 1),
        new OA\Property(property: 'payment_transaction_id', type: 'integer', nullable: true, example: 1),
        new OA\Property(property: 'mac_address', type: 'string', nullable: true, example: 'AA:BB:CC:DD:EE:FF'),
        new OA\Property(property: 'ip_address', type: 'string', nullable: true, example: '192.168.88.50'),
        new OA\Property(property: 'status', type: 'string', example: 'active'),
        new OA\Property(property: 'started_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'ended_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'last_activity_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'upload_bytes', type: 'integer', nullable: true, example: 1024),
        new OA\Property(property: 'download_bytes', type: 'integer', nullable: true, example: 2048),
        new OA\Property(property: 'customer', ref: '#/components/schemas/Customer', nullable: true),
        new OA\Property(property: 'package', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'name', type: 'string', example: '1 Hour'),
            new OA\Property(property: 'badge', type: 'string', nullable: true, example: 'Popular'),
            new OA\Property(property: 'duration', type: 'integer', nullable: true, example: 1),
            new OA\Property(property: 'duration_unit', type: 'string', example: 'HOURS'),
            new OA\Property(property: 'price', type: 'number', example: 1000),
            new OA\Property(property: 'status', type: 'string', example: 'active'),
        ], description: 'Package this session was unlocked with'),
        new OA\Property(property: 'payment', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'reference', type: 'string', example: 'PAY-ABC123XYZ'),
            new OA\Property(property: 'amount', type: 'number', example: 1000),
            new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
            new OA\Property(property: 'payment_method', type: 'string', nullable: true, example: 'mpesa'),
            new OA\Property(property: 'status', type: 'string', example: 'paid'),
            new OA\Property(property: 'paid_at', type: 'string', format: 'date-time', nullable: true),
        ], description: 'Payment that unlocked this session (null for voucher grants)'),
        new OA\Property(property: 'router', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'name', type: 'string', example: 'MikroTik-Hotspot'),
        ]),
        new OA\Property(property: 'access_grant', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'status', type: 'string', example: 'active'),
            new OA\Property(property: 'source', type: 'string', example: 'payment'),
            new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', nullable: true),
        ]),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'DashboardRevenuePeriod',
    description: 'Recognized revenue for a period. Voucher revenue is counted once per voucher, at first redemption, at the package price (cash collected by the operator; never credited to the wallet).',
    properties: [
        new OA\Property(property: 'total', type: 'number', example: 4000),
        new OA\Property(property: 'mobile_money', type: 'number', example: 1000),
        new OA\Property(property: 'voucher', type: 'number', example: 3000),
        new OA\Property(property: 'mobile_money_count', type: 'integer', example: 1),
        new OA\Property(property: 'voucher_count', type: 'integer', example: 2),
    ]
)]
#[OA\Schema(
    schema: 'DashboardProfitPeriod',
    description: 'Income − recorded expenses for the period, in the platform currency.',
    properties: [
        new OA\Property(property: 'income', type: 'number', example: 4000),
        new OA\Property(property: 'expenses', type: 'number', example: 5000),
        new OA\Property(property: 'net', type: 'number', example: -1000),
        new OA\Property(property: 'margin', type: 'number', nullable: true, example: -25),
    ]
)]
#[OA\Schema(
    schema: 'DashboardData',
    properties: [
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'timezone', type: 'string', example: 'Africa/Dar_es_Salaam', description: 'Timezone used for today / this month boundaries'),
        new OA\Property(property: 'generated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'revenue', properties: [
            new OA\Property(property: 'today', ref: '#/components/schemas/DashboardRevenuePeriod'),
            new OA\Property(property: 'yesterday', ref: '#/components/schemas/DashboardRevenuePeriod'),
            new OA\Property(property: 'this_month', ref: '#/components/schemas/DashboardRevenuePeriod'),
            new OA\Property(property: 'last_month', ref: '#/components/schemas/DashboardRevenuePeriod'),
            new OA\Property(property: 'all_time', ref: '#/components/schemas/DashboardRevenuePeriod'),
        ], type: 'object'),
        new OA\Property(property: 'sales_today', properties: [
            new OA\Property(property: 'mobile_money_payments', type: 'integer', example: 1),
            new OA\Property(property: 'vouchers_sold', type: 'integer', example: 2),
            new OA\Property(property: 'offers_claimed', type: 'integer', example: 0),
        ], type: 'object'),
        new OA\Property(property: 'expenses', properties: [
            new OA\Property(property: 'today', type: 'number', example: 5000),
            new OA\Property(property: 'this_month', type: 'number', example: 45000),
        ], type: 'object'),
        new OA\Property(property: 'profit', properties: [
            new OA\Property(property: 'today', ref: '#/components/schemas/DashboardProfitPeriod'),
            new OA\Property(property: 'this_month', ref: '#/components/schemas/DashboardProfitPeriod'),
        ], type: 'object'),
        new OA\Property(property: 'sessions', properties: [
            new OA\Property(property: 'active', type: 'integer', example: 8),
            new OA\Property(property: 'customers_with_active_access', type: 'integer', example: 6),
            new OA\Property(property: 'expiring_within_hour', type: 'integer', example: 2),
        ], type: 'object'),
        new OA\Property(property: 'customers', properties: [
            new OA\Property(property: 'total', type: 'integer', example: 120),
            new OA\Property(property: 'new_today', type: 'integer', example: 3),
            new OA\Property(property: 'new_this_month', type: 'integer', example: 40),
        ], type: 'object'),
        new OA\Property(property: 'vouchers', properties: [
            new OA\Property(property: 'unused', type: 'integer', example: 25),
            new OA\Property(property: 'sold_this_month', type: 'integer', example: 30),
        ], type: 'object'),
        new OA\Property(property: 'wallet', properties: [
            new OA\Property(property: 'balance', type: 'number', example: 1000),
            new OA\Property(property: 'pending_withdrawals_count', type: 'integer', example: 0),
            new OA\Property(property: 'pending_withdrawals_amount', type: 'number', example: 0),
        ], type: 'object'),
        new OA\Property(
            property: 'top_packages_this_month',
            type: 'array',
            items: new OA\Items(properties: [
                new OA\Property(property: 'package_id', type: 'integer', example: 3),
                new OA\Property(property: 'name', type: 'string', example: 'Daily'),
                new OA\Property(property: 'sales', type: 'integer', example: 12),
                new OA\Property(property: 'revenue', type: 'number', example: 18000),
            ], type: 'object')
        ),
        new OA\Property(
            property: 'recent_sessions',
            type: 'array',
            items: new OA\Items(properties: [
                new OA\Property(property: 'id', type: 'integer', example: 1),
                new OA\Property(property: 'mac_address', type: 'string', example: 'AA:BB:CC:DD:EE:FF'),
                new OA\Property(property: 'status', type: 'string', example: 'active'),
                new OA\Property(property: 'customer', type: 'string', nullable: true, example: 'Mteja'),
                new OA\Property(property: 'package', type: 'string', nullable: true, example: 'Daily'),
                new OA\Property(property: 'started_at', type: 'string', format: 'date-time', nullable: true),
                new OA\Property(property: 'description', type: 'string', example: 'Walk in - ABC Internet'),
            ], type: 'object')
        ),
        new OA\Property(property: 'today_revenue', type: 'number', example: 4000, description: 'Legacy: same as revenue.today.total'),
        new OA\Property(property: 'today_payments', type: 'integer', example: 1, description: 'Legacy: same as revenue.today.mobile_money_count'),
        new OA\Property(property: 'total_revenue', type: 'number', example: 250000, description: 'Legacy: same as revenue.all_time.total'),
        new OA\Property(property: 'active_sessions', type: 'integer', example: 8, description: 'Legacy: same as sessions.active'),
    ]
)]
#[OA\Schema(
    schema: 'AdminDashboardData',
    description: 'Platform management dashboard: WaiFai revenue and client subscriptions. Client-level data (their plans, sessions, hotspot revenue) is not included.',
    properties: [
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'generated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'platform', type: 'object', description: 'Platform revenue and subscription health', properties: [
            new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
            new OA\Property(property: 'monthly_fee', type: 'number', example: 20000),
            new OA\Property(property: 'mrr', type: 'number', example: 40000),
            new OA\Property(property: 'collected_today', type: 'number', example: 20000),
            new OA\Property(property: 'collected_this_month', type: 'number', example: 80000),
            new OA\Property(property: 'collected_previous_month', type: 'number', example: 60000),
            new OA\Property(property: 'uncollected_this_month', type: 'number', example: 20000, description: 'MRR minus collected this month'),
            new OA\Property(property: 'by_purpose', type: 'object', example: ['platform_subscription' => ['count' => 2, 'total' => 40000]]),
            new OA\Property(property: 'clients', type: 'object', properties: [
                new OA\Property(property: 'total', type: 'integer', example: 4),
                new OA\Property(property: 'active', type: 'integer', example: 3),
                new OA\Property(property: 'past_due', type: 'integer', example: 0),
                new OA\Property(property: 'expired', type: 'integer', example: 1),
                new OA\Property(property: 'suspended', type: 'integer', example: 0),
                new OA\Property(property: 'cancelled', type: 'integer', example: 0),
                new OA\Property(property: 'new_this_month', type: 'integer', example: 1),
            ]),
            new OA\Property(property: 'due_soon', type: 'object', properties: [
                new OA\Property(property: 'days', type: 'integer', example: 7),
                new OA\Property(property: 'count', type: 'integer', example: 2),
                new OA\Property(property: 'amount', type: 'number', example: 40000),
            ]),
            new OA\Property(property: 'overdue', type: 'object', properties: [
                new OA\Property(property: 'count', type: 'integer', example: 1),
                new OA\Property(property: 'amount', type: 'number', example: 20000),
            ]),
            new OA\Property(
                property: 'upcoming_renewals',
                type: 'array',
                items: new OA\Items(properties: [
                    new OA\Property(property: 'id', type: 'integer', example: 3),
                    new OA\Property(property: 'name', type: 'string', example: 'Niawifi'),
                    new OA\Property(property: 'subscription_status', type: 'string', example: 'active'),
                    new OA\Property(property: 'subscription_period_ends_at', type: 'string', format: 'date-time', nullable: true),
                    new OA\Property(property: 'days_remaining', type: 'integer', nullable: true, example: 5),
                    new OA\Property(property: 'mrr', type: 'number', example: 20000),
                ], type: 'object')
            ),
            new OA\Property(property: 'series', type: 'array', items: new OA\Items(properties: [
                new OA\Property(property: 'date', type: 'string', format: 'date'),
                new OA\Property(property: 'total', type: 'number'),
                new OA\Property(property: 'count', type: 'integer'),
            ], type: 'object')),
        ]),
        new OA\Property(property: 'clients_activity', type: 'object', description: 'Aggregate of all clients\' own sales through the platform', properties: [
            new OA\Property(property: 'revenue_today', type: 'number', example: 15000),
            new OA\Property(property: 'revenue_total', type: 'number', example: 250000),
            new OA\Property(property: 'payments_today', type: 'integer', example: 12),
            new OA\Property(property: 'payments_total', type: 'integer', example: 340),
        ]),
        new OA\Property(
            property: 'revenue_statistics',
            type: 'object',
            description: 'Platform revenue trend for the dashboard chart',
            properties: [
                new OA\Property(property: 'period_days', type: 'integer', example: 14),
                new OA\Property(property: 'total', type: 'number', example: 80000),
                new OA\Property(
                    property: 'last_14_days',
                    type: 'array',
                    items: new OA\Items(properties: [
                        new OA\Property(property: 'date', type: 'string', example: '2026-09-01'),
                        new OA\Property(property: 'total', type: 'number', example: 20000),
                    ], type: 'object')
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    schema: 'IncomeData',
    description: 'Revenue rules match /dashboard: mobile money counts when paid, a voucher counts once at first redemption at its package price. Range fields use the company reporting timezone.',
    properties: [
        new OA\Property(property: 'range', type: 'object', properties: [
            new OA\Property(property: 'from', type: 'string', format: 'date', example: '2026-09-01'),
            new OA\Property(property: 'to', type: 'string', format: 'date', example: '2026-09-30'),
            new OA\Property(property: 'timezone', type: 'string', example: 'Africa/Dar_es_Salaam'),
            new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        ]),
        new OA\Property(property: 'generated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'totals', type: 'object', properties: [
            new OA\Property(property: 'gross', type: 'number', example: 100000),
            new OA\Property(property: 'fees', type: 'number', example: 0, description: 'Always 0: companies are credited the full amount paid'),
            new OA\Property(property: 'net', type: 'number', example: 100000),
            new OA\Property(property: 'mobile_money', type: 'number', example: 80000),
            new OA\Property(property: 'vouchers', type: 'number', example: 20000),
            new OA\Property(property: 'pending', type: 'number', example: 2000),
            new OA\Property(property: 'refunds', type: 'number', example: 0),
            new OA\Property(property: 'paid_out', type: 'number', example: 50000, description: 'Withdrawals completed in range (company-wide)'),
            new OA\Property(property: 'available_balance', type: 'number', example: 26500, description: 'Current wallet balance (company-wide)'),
            new OA\Property(property: 'pending_withdrawals', type: 'number', example: 5000, description: 'Current pending withdrawals (company-wide)'),
            new OA\Property(property: 'expenses', type: 'number', example: 35000, description: 'Recorded expenses in range (platform currency)'),
            new OA\Property(property: 'profit', type: 'number', example: 65000, description: 'gross − expenses'),
        ]),
        new OA\Property(property: 'counts', type: 'object', properties: [
            new OA\Property(property: 'paid', type: 'integer', example: 62),
            new OA\Property(property: 'mobile_money_paid', type: 'integer', example: 50),
            new OA\Property(property: 'vouchers_sold', type: 'integer', example: 12),
            new OA\Property(property: 'pending', type: 'integer', example: 3),
            new OA\Property(property: 'failed', type: 'integer', example: 9),
            new OA\Property(property: 'initiated', type: 'integer', example: 62),
            new OA\Property(property: 'avg_ticket', type: 'integer', example: 1613),
            new OA\Property(property: 'expenses', type: 'integer', example: 3),
        ]),
        new OA\Property(property: 'expenses', type: 'object', description: 'Costs in the range, in the report currency', properties: [
            new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
            new OA\Property(property: 'total', type: 'number', example: 35000),
            new OA\Property(property: 'platform', type: 'number', example: 10000),
            new OA\Property(property: 'operational', type: 'number', example: 25000),
            new OA\Property(property: 'count', type: 'integer', example: 3),
            new OA\Property(property: 'by_currency', type: 'array', items: new OA\Items(properties: [
                new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
                new OA\Property(property: 'total', type: 'number', example: 35000),
                new OA\Property(property: 'count', type: 'integer', example: 3),
            ], type: 'object'), description: 'Other currencies are listed here, never added to the total'),
        ]),
        new OA\Property(property: 'profit', type: 'object', properties: [
            new OA\Property(property: 'income', type: 'number', example: 100000),
            new OA\Property(property: 'expenses', type: 'number', example: 35000),
            new OA\Property(property: 'net', type: 'number', example: 65000),
            new OA\Property(property: 'margin', type: 'number', nullable: true, example: 65, description: 'net ÷ income × 100'),
            new OA\Property(property: 'net_excluding_platform', type: 'number', example: 75000, description: 'Income minus operational expenses only'),
        ]),
        new OA\Property(property: 'previous', type: 'object', nullable: true, description: 'Only when compare=1', properties: [
            new OA\Property(property: 'from', type: 'string', format: 'date'),
            new OA\Property(property: 'to', type: 'string', format: 'date'),
            new OA\Property(property: 'gross', type: 'number'),
            new OA\Property(property: 'net', type: 'number'),
            new OA\Property(property: 'mobile_money', type: 'number'),
            new OA\Property(property: 'vouchers', type: 'number'),
            new OA\Property(property: 'paid', type: 'integer'),
            new OA\Property(property: 'expenses', type: 'number', example: 30000),
            new OA\Property(property: 'profit', type: 'number', example: 45000),
            new OA\Property(property: 'daily', type: 'array', items: new OA\Items(properties: [
                new OA\Property(property: 'date', type: 'string', format: 'date'),
                new OA\Property(property: 'total', type: 'number'),
                new OA\Property(property: 'expenses', type: 'number'),
                new OA\Property(property: 'net', type: 'number'),
            ], type: 'object')),
        ]),
        new OA\Property(property: 'daily', type: 'array', description: 'One row per day in range, zero days included', items: new OA\Items(properties: [
            new OA\Property(property: 'date', type: 'string', format: 'date', example: '2026-09-01'),
            new OA\Property(property: 'mobile_money', type: 'number', example: 3000),
            new OA\Property(property: 'vouchers', type: 'number', example: 1000),
            new OA\Property(property: 'total', type: 'number', example: 4000),
            new OA\Property(property: 'count', type: 'integer', example: 5),
            new OA\Property(property: 'expenses', type: 'number', example: 1200),
            new OA\Property(property: 'net', type: 'number', example: 2800),
        ], type: 'object')),
        new OA\Property(property: 'by_provider', type: 'array', items: new OA\Items(properties: [
            new OA\Property(property: 'provider', type: 'string', enum: ['mpesa', 'mixx', 'tigo', 'airtel', 'halopesa', 'ttcl', 'other']),
            new OA\Property(property: 'amount', type: 'number', example: 52000),
            new OA\Property(property: 'count', type: 'integer', example: 30),
        ], type: 'object')),
        new OA\Property(property: 'by_package', type: 'array', items: new OA\Items(properties: [
            new OA\Property(property: 'package_id', type: 'integer', example: 3),
            new OA\Property(property: 'name', type: 'string', example: 'Daily'),
            new OA\Property(property: 'amount', type: 'number', example: 45000),
            new OA\Property(property: 'count', type: 'integer', example: 30),
            new OA\Property(property: 'mobile_money', type: 'number', example: 30000),
            new OA\Property(property: 'vouchers', type: 'number', example: 15000),
        ], type: 'object')),
        new OA\Property(property: 'by_router', type: 'array', items: new OA\Items(properties: [
            new OA\Property(property: 'router_id', type: 'integer', example: 4),
            new OA\Property(property: 'name', type: 'string', example: 'Kariakoo AP'),
            new OA\Property(property: 'branch_id', type: 'integer', nullable: true, example: 2),
            new OA\Property(property: 'branch', type: 'string', nullable: true, example: 'Kariakoo'),
            new OA\Property(property: 'amount', type: 'number', example: 40000),
            new OA\Property(property: 'count', type: 'integer', example: 25),
            new OA\Property(property: 'expenses', type: 'number', example: 15000),
            new OA\Property(property: 'net', type: 'number', example: 25000),
        ], type: 'object')),
        new OA\Property(property: 'by_expense_type', type: 'array', items: new OA\Items(properties: [
            new OA\Property(property: 'expense_type_id', type: 'integer', example: 2),
            new OA\Property(property: 'name', type: 'string', example: 'Internet'),
            new OA\Property(property: 'category', type: 'string', enum: ['platform', 'operational'], example: 'operational'),
            new OA\Property(property: 'total', type: 'number', example: 15000),
            new OA\Property(property: 'count', type: 'integer', example: 2),
        ], type: 'object')),
        new OA\Property(property: 'by_hour', type: 'array', description: '24 rows, hour 0-23 in the reporting timezone', items: new OA\Items(properties: [
            new OA\Property(property: 'hour', type: 'integer', example: 20),
            new OA\Property(property: 'amount', type: 'number', example: 9000),
            new OA\Property(property: 'count', type: 'integer', example: 7),
        ], type: 'object')),
        new OA\Property(property: 'customers', type: 'object', properties: [
            new OA\Property(property: 'new', type: 'integer', example: 12),
            new OA\Property(property: 'returning', type: 'integer', example: 30),
        ]),
        new OA\Property(property: 'vouchers', type: 'object', properties: [
            new OA\Property(property: 'used', type: 'integer', example: 12),
            new OA\Property(property: 'unused', type: 'integer', example: 25),
        ]),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS', description: 'Legacy'),
        new OA\Property(property: 'by_source', type: 'object', description: 'Legacy (all-time)', properties: [
            new OA\Property(property: 'mobile_money', type: 'number', example: 80000),
            new OA\Property(property: 'voucher', type: 'number', example: 20000),
        ]),
        new OA\Property(
            property: 'last_14_days',
            type: 'array',
            items: new OA\Items(properties: [
                new OA\Property(property: 'date', type: 'string', example: '2026-08-20'),
                new OA\Property(property: 'total', type: 'number', example: 5000),
            ], type: 'object')
        ),
        new OA\Property(property: 'total', type: 'number', example: 100000),
    ]
)]
#[OA\Schema(
    schema: 'SettingsData',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'ABC Internet'),
        new OA\Property(property: 'email', type: 'string', nullable: true),
        new OA\Property(property: 'phone', type: 'string', nullable: true),
        new OA\Property(property: 'address', type: 'string', nullable: true),
        new OA\Property(property: 'timezone', type: 'string', nullable: true, example: 'Africa/Dar_es_Salaam'),
        new OA\Property(property: 'subdomain', type: 'string', nullable: true, example: 'abc-internet'),
        new OA\Property(property: 'portal_url', type: 'string', nullable: true),
        new OA\Property(property: 'status', type: 'string', example: 'active'),
        new OA\Property(property: 'primary_color', type: 'string', nullable: true, example: '#0F4C81'),
        new OA\Property(property: 'logo_url', type: 'string', nullable: true),
        new OA\Property(property: 'voucher_code_digits', type: 'integer', example: 6),
        new OA\Property(property: 'payment_method', type: 'string', nullable: true, example: 'both'),
        new OA\Property(property: 'captive_portal_welcome_message', type: 'string', nullable: true),
        new OA\Property(property: 'ruijie_account_id', type: 'string', nullable: true),
        new OA\Property(property: 'ruijie_password_set', type: 'boolean', example: false),
    ]
)]
#[OA\Schema(
    schema: 'WithdrawalStatsData',
    properties: [
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'wallet_balance', type: 'number', example: 600),
        new OA\Property(property: 'pending_count', type: 'integer', example: 1),
        new OA\Property(property: 'pending_amount', type: 'number', example: 400),
        new OA\Property(property: 'completed_count', type: 'integer', example: 5),
        new OA\Property(property: 'completed_amount', type: 'number', example: 20000),
        new OA\Property(property: 'failed_count', type: 'integer', example: 0),
        new OA\Property(property: 'failed_amount', type: 'number', example: 0),
        new OA\Property(property: 'total_count', type: 'integer', example: 6),
        new OA\Property(property: 'total_amount', type: 'number', example: 20400),
    ]
)]
#[OA\Schema(
    schema: 'VoucherConsumeData',
    properties: [
        new OA\Property(property: 'voucher', ref: '#/components/schemas/Voucher'),
        new OA\Property(property: 'customer', ref: '#/components/schemas/Customer'),
        new OA\Property(property: 'access_grant', type: 'object', properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'status', type: 'string', example: 'active'),
            new OA\Property(property: 'starts_at', type: 'string', format: 'date-time'),
            new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'source', type: 'string', example: 'voucher'),
        ]),
    ]
)]
#[OA\Schema(
    schema: 'VouchersCreatedData',
    properties: [
        new OA\Property(property: 'quantity', type: 'integer', example: 2),
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/Voucher')),
    ]
)]
#[OA\Schema(
    schema: 'AdminRouterDetailData',
    properties: [
        new OA\Property(property: 'router', ref: '#/components/schemas/AdminRouter'),
        new OA\Property(property: 'company', ref: '#/components/schemas/Company'),
    ]
)]
#[OA\Schema(
    schema: 'EnrollmentPaymentSummary',
    properties: [
        new OA\Property(property: 'status', type: 'string', example: 'pending', enum: ['pending', 'paid', 'failed', 'cancelled', 'expired']),
        new OA\Property(property: 'amount', type: 'string', example: '10000.00'),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'reference', type: 'string', example: 'PAY-ABC123XYZ0'),
        new OA\Property(property: 'purpose', type: 'string', example: 'platform_subscription'),
        new OA\Property(property: 'provider', type: 'string', example: 'flutterwave'),
        new OA\Property(property: 'checkout_url', type: 'string', nullable: true, example: 'https://checkout.palmpay.com/...'),
        new OA\Property(property: 'payment_instructions', type: 'object', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'EnrollmentStatus',
    properties: [
        new OA\Property(property: 'enrollment_reference', type: 'string', example: 'ENR-ABC123XYZ'),
        new OA\Property(property: 'enrollment_status', type: 'string', enum: ['pending_payment', 'payment_failed', 'processing_payment', 'completed', 'expired', 'cancelled'], example: 'pending_payment'),
        new OA\Property(property: 'payment_status', type: 'string', nullable: true, enum: ['pending', 'paid', 'failed', 'cancelled'], example: 'pending'),
        new OA\Property(property: 'amount', type: 'string', example: '10000.00'),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', example: '2026-09-01T12:04:00+00:00'),
        new OA\Property(property: 'remaining_attempts', type: 'integer', example: 3),
        new OA\Property(property: 'payment_phone', type: 'string', example: '0686911251'),
        new OA\Property(property: 'can_retry_payment', type: 'boolean', example: true, description: 'True when the customer can resend a USSD/STK push for this enrollment'),
        new OA\Property(property: 'account_created', type: 'boolean', nullable: true, example: true),
        new OA\Property(property: 'next_action', type: 'string', nullable: true, example: 'retry_payment', description: 'retry_payment | login'),
        new OA\Property(property: 'redirect_to', type: 'string', nullable: true, example: '/login'),
        new OA\Property(property: 'payment', ref: '#/components/schemas/EnrollmentPaymentSummary', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'PlatformPayment',
    properties: [
        new OA\Property(property: 'payment_id', type: 'integer', example: 1),
        new OA\Property(property: 'reference', type: 'string', example: 'PAY-ABC123XYZ0'),
        new OA\Property(property: 'purpose', type: 'string', example: 'platform_subscription', description: 'platform_subscription | subscription_renewal | installation_request | device_purchase | marketplace_order'),
        new OA\Property(property: 'provider', type: 'string', example: 'flutterwave'),
        new OA\Property(property: 'direction', type: 'string', example: 'collection', enum: ['collection', 'payout']),
        new OA\Property(property: 'amount', type: 'string', example: '10000.00'),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'payment_method', type: 'string', example: 'mobile_money'),
        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'paid', 'failed', 'cancelled', 'expired'], example: 'pending'),
        new OA\Property(property: 'line_items', type: 'array', items: new OA\Items(type: 'object'), nullable: true),
        new OA\Property(property: 'paid_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'initiated_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'checkout_url', type: 'string', nullable: true, example: 'https://checkout.palmpay.com/...'),
        new OA\Property(property: 'payment_instructions', type: 'object', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'PaymentProviderPublicCredentials',
    description: 'Safe credential view. Secret values are never returned.',
    properties: [
        new OA\Property(property: 'public_key', type: 'string', nullable: true, example: 'FLWPUBK-xxxxxxxx'),
        new OA\Property(property: 'app_id', type: 'string', nullable: true, example: 'palmpay-app-id'),
        new OA\Property(property: 'api_base_url', type: 'string', nullable: true, example: 'https://api.flutterwave.com'),
        new OA\Property(property: 'has_secret_key', type: 'boolean', example: true),
        new OA\Property(property: 'has_encryption_key', type: 'boolean', example: false),
        new OA\Property(property: 'has_webhook_secret', type: 'boolean', example: true),
        new OA\Property(property: 'has_private_key', type: 'boolean', example: false),
        new OA\Property(property: 'has_app_id', type: 'boolean', example: false),
    ]
)]
#[OA\Schema(
    schema: 'PaymentProvider',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Flutterwave'),
        new OA\Property(property: 'slug', type: 'string', example: 'flutterwave'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Flutterwave V3 collections and transfers.'),
        new OA\Property(property: 'supports_payments', type: 'boolean', example: true),
        new OA\Property(property: 'supports_payouts', type: 'boolean', example: true),
        new OA\Property(property: 'is_active', type: 'boolean', example: true),
        new OA\Property(property: 'is_default_for_payments', type: 'boolean', example: true),
        new OA\Property(property: 'is_default_for_payouts', type: 'boolean', example: true),
        new OA\Property(property: 'credentials', ref: '#/components/schemas/PaymentProviderPublicCredentials'),
        new OA\Property(property: 'settings', type: 'object', nullable: true, example: ['mobile_money_charge_type' => 'mobile_money_tanzania']),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'StorePaymentProviderRequest',
    required: ['name'],
    properties: [
        new OA\Property(property: 'name', type: 'string', example: 'PalmPay'),
        new OA\Property(property: 'slug', type: 'string', example: 'palmpay'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'PalmPay merchant collections and payouts.'),
        new OA\Property(property: 'supports_payments', type: 'boolean', example: true),
        new OA\Property(property: 'supports_payouts', type: 'boolean', example: true),
        new OA\Property(property: 'is_active', type: 'boolean', example: true),
        new OA\Property(property: 'is_default_for_payments', type: 'boolean', example: true),
        new OA\Property(property: 'is_default_for_payouts', type: 'boolean', example: false),
        new OA\Property(property: 'credentials', properties: [
            new OA\Property(property: 'public_key', type: 'string', example: 'your-public-key'),
            new OA\Property(property: 'secret_key', type: 'string', format: 'password', example: 'your-secret-key'),
            new OA\Property(property: 'encryption_key', type: 'string', format: 'password', nullable: true),
            new OA\Property(property: 'webhook_secret', type: 'string', format: 'password', nullable: true),
            new OA\Property(property: 'api_base_url', type: 'string', example: 'https://open-gw-prod.palmpay-inc.com'),
            new OA\Property(property: 'app_id', type: 'string', example: 'your-palmpay-app-id'),
            new OA\Property(property: 'private_key', type: 'string', format: 'password', example: 'PEM or base64 RSA private key'),
        ], type: 'object'),
        new OA\Property(property: 'settings', type: 'object', nullable: true, example: ['country_code' => 'NG', 'product_type' => 'bank_transfer']),
    ]
)]
#[OA\Schema(
    schema: 'UpdatePaymentProviderRequest',
    properties: [
        new OA\Property(property: 'name', type: 'string', example: 'PalmPay'),
        new OA\Property(property: 'description', type: 'string', nullable: true),
        new OA\Property(property: 'supports_payments', type: 'boolean'),
        new OA\Property(property: 'supports_payouts', type: 'boolean'),
        new OA\Property(property: 'is_active', type: 'boolean'),
        new OA\Property(property: 'is_default_for_payments', type: 'boolean'),
        new OA\Property(property: 'is_default_for_payouts', type: 'boolean'),
        new OA\Property(property: 'credentials', properties: [
            new OA\Property(property: 'public_key', type: 'string', example: 'your-public-key'),
            new OA\Property(property: 'secret_key', type: 'string', format: 'password', example: 'your-secret-key'),
            new OA\Property(property: 'encryption_key', type: 'string', format: 'password', nullable: true),
            new OA\Property(property: 'webhook_secret', type: 'string', format: 'password', nullable: true),
            new OA\Property(property: 'api_base_url', type: 'string', example: 'https://open-gw-prod.palmpay-inc.com'),
            new OA\Property(property: 'app_id', type: 'string', example: 'your-palmpay-app-id'),
            new OA\Property(property: 'private_key', type: 'string', format: 'password', example: 'PEM or base64 RSA private key'),
        ], type: 'object'),
        new OA\Property(property: 'settings', type: 'object', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'SubscriptionSummary',
    properties: [
        new OA\Property(property: 'plan', type: 'string', example: 'monthly'),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'amount', type: 'number', example: 10000),
        new OA\Property(property: 'status', type: 'string', enum: ['active', 'past_due', 'expired', 'cancelled', 'suspended', 'pending'], nullable: true),
        new OA\Property(property: 'is_access_allowed', type: 'boolean'),
        new OA\Property(property: 'activated_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'period_ends_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'next_billing_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'grace_days', type: 'integer', example: 7),
    ]
)]
#[OA\Schema(
    schema: 'InstallationProgressStep',
    properties: [
        new OA\Property(property: 'key', type: 'string', enum: ['requested', 'processing', 'on_site', 'delivered', 'active']),
        new OA\Property(property: 'label', type: 'string', example: 'Requested'),
        new OA\Property(property: 'completed', type: 'boolean'),
        new OA\Property(property: 'current', type: 'boolean'),
    ]
)]
#[OA\Schema(
    schema: 'InstallationRequestItem',
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'position', type: 'integer', example: 1),
        new OA\Property(property: 'label', type: 'string', nullable: true, example: 'Router 1'),
        new OA\Property(property: 'status', type: 'string', example: 'pending'),
        new OA\Property(property: 'network_device_id', type: 'integer', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'InstallationStatusHistory',
    properties: [
        new OA\Property(property: 'field', type: 'string', example: 'fulfillment_status'),
        new OA\Property(property: 'from_status', type: 'string', nullable: true),
        new OA\Property(property: 'to_status', type: 'string'),
        new OA\Property(property: 'note', type: 'string', nullable: true),
        new OA\Property(property: 'actor', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'name', type: 'string'),
        ]),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'InstallationUpdate',
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'visibility', type: 'string', enum: ['customer', 'internal']),
        new OA\Property(property: 'body', type: 'string'),
        new OA\Property(property: 'actor', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'name', type: 'string'),
        ]),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'InstallationRequest',
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'reference', type: 'string', example: 'INS-ABC12345'),
        new OA\Property(property: 'service_type', type: 'string', enum: ['installation_only', 'router_and_installation']),
        new OA\Property(property: 'quantity', type: 'integer', example: 2),
        new OA\Property(property: 'unit_price', type: 'number', example: 100000),
        new OA\Property(property: 'total_amount', type: 'number', example: 200000),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'payment_status', type: 'string', enum: ['pending', 'paid', 'failed', 'cancelled']),
        new OA\Property(property: 'fulfillment_status', type: 'string', enum: ['requested', 'processing', 'on_site', 'delivered', 'active', 'cancelled']),
        new OA\Property(property: 'paid_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'scheduled_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'customer_notes', type: 'string', nullable: true),
        new OA\Property(property: 'progress', type: 'array', items: new OA\Items(ref: '#/components/schemas/InstallationProgressStep')),
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/InstallationRequestItem')),
        new OA\Property(property: 'status_history', type: 'array', items: new OA\Items(ref: '#/components/schemas/InstallationStatusHistory')),
        new OA\Property(property: 'updates', type: 'array', items: new OA\Items(ref: '#/components/schemas/InstallationUpdate')),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ]
)]
#[OA\Schema(
    schema: 'AdminEnrollmentPayment',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 12),
        new OA\Property(property: 'reference', type: 'string', example: 'PAY-ABC123XYZ0'),
        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'paid', 'failed', 'cancelled', 'expired'], example: 'pending'),
        new OA\Property(property: 'purpose', type: 'string', example: 'platform_subscription'),
        new OA\Property(property: 'provider', type: 'string', nullable: true, example: 'palmpesa'),
        new OA\Property(property: 'amount', type: 'string', example: '10000.00'),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'external_reference', type: 'string', nullable: true, example: 'PALMPESA17682869972044'),
        new OA\Property(property: 'phone', type: 'string', nullable: true, example: '0711987654'),
        new OA\Property(property: 'initiated_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'paid_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'failed_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'failure_reason', type: 'string', nullable: true, example: 'declined'),
        new OA\Property(property: 'provider_message', type: 'string', nullable: true),
        new OA\Property(property: 'requires_manual_review', type: 'boolean', example: false),
    ]
)]
#[OA\Schema(
    schema: 'AdminEnrollment',
    description: 'An enrollment that registered but has not completed payment.',
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'reference', type: 'string', example: 'ENR-ABC123XYZ'),
        new OA\Property(property: 'status', type: 'string', enum: ['pending_payment', 'payment_failed', 'processing_payment', 'expired', 'cancelled'], example: 'pending_payment'),
        new OA\Property(property: 'business_name', type: 'string', example: 'ABC Internet'),
        new OA\Property(property: 'first_name', type: 'string', example: 'Jane'),
        new OA\Property(property: 'last_name', type: 'string', example: 'Doe'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'jane@example.com'),
        new OA\Property(property: 'phone', type: 'string', nullable: true, example: '0700123456'),
        new OA\Property(property: 'payment_phone', type: 'string', nullable: true, example: '0711987654'),
        new OA\Property(property: 'portal_subdomain', type: 'string', nullable: true, example: 'abc-internet'),
        new OA\Property(property: 'amount', type: 'string', example: '10000.00'),
        new OA\Property(property: 'currency', type: 'string', example: 'TZS'),
        new OA\Property(property: 'failed_payment_attempts', type: 'integer', example: 0),
        new OA\Property(property: 'remaining_attempts', type: 'integer', example: 3),
        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'is_expired', type: 'boolean', example: false),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'payment_status', type: 'string', nullable: true, enum: ['pending', 'paid', 'failed', 'cancelled', 'expired'], example: 'pending'),
        new OA\Property(property: 'latest_payment', ref: '#/components/schemas/AdminEnrollmentPayment', nullable: true),
        new OA\Property(property: 'payments', type: 'array', items: new OA\Items(ref: '#/components/schemas/AdminEnrollmentPayment')),
    ]
)]
class DomainSchemas {}
