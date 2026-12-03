<?php

namespace App\Modules\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Records important changes with the node id, so a central server can later pull them. Nothing reads this yet. */
class SyncOutbox
{
    public static function record(?string $org, string $entityType, string $entityId, string $operation, ?array $payload = null): void
    {
        DB::table('sync_outbox')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'node_id' => (string) config('ohon.node_id', 'central'),
            'entity_type' => $entityType, 'entity_id' => $entityId, 'operation' => $operation,
            'payload' => $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null, 'created_at' => now(),
        ]);
    }
}
