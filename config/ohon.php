<?php

return [
    'timezone' => env('OHON_TIMEZONE', 'Asia/Hebron'),
    'organization_id' => env('OHON_ORGANIZATION_ID'),
    // Name of this server in a future central/center sync setup. See docs/SYNC-DESIGN.md.
    'node_id' => env('OHON_NODE_ID', 'central'),

    'documents' => [
        'prefix' => env('OHON_DOC_PREFIX', 'OH'),
        'pad' => 6,
        // type code => Arabic name. The number looks like OH-REP-2026-000125.
        'types' => ['REP' => 'تقرير', 'DLV' => 'إيصال تسليم', 'LST' => 'قائمة مستفيدين', 'EVT' => 'حدث / محضر'],
        // Used for the HMAC-SHA256 signature. Falls back to APP_KEY. Keep it secret and never change it after issuing documents.
        'signing_key' => env('OHON_SIGNING_KEY'),
    ],

    'backup' => [
        'disk' => 'local',
        'dir' => 'backups',
        // Encryption password for backup files. Falls back to APP_KEY. Without it a backup cannot be opened: keep a copy somewhere safe.
        'key' => env('OHON_BACKUP_KEY'),
        'pg_dump' => env('OHON_PG_DUMP', 'pg_dump'),
        'pg_restore' => env('OHON_PG_RESTORE', 'pg_restore'),
        'keep_daily' => 7,
        'keep_weekly' => 4,
        'keep_monthly' => 3,
        'time' => env('OHON_BACKUP_TIME', '02:00'),
    ],

    // off = no portal, online = public portal, lan = same portal but only for devices on the local network.
    'portal' => [
        'mode' => env('OHON_PORTAL_MODE', 'off'),
        'org_slug' => env('OHON_PORTAL_ORG'),
    ],
];
