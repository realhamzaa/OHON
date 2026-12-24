# Sync foundations (central server <-> center servers)

Goal: later, independent center servers can work offline and exchange data with a central server. Nothing in normal local operation depends on this.

What exists now
- `config('ohon.node_id')` (`OHON_NODE_ID`): name of this server (default `central`).
- UUID primary keys for organizations, centers, beneficiaries, documents, requests: ids can be created on any node without clashes.
- Table `sync_outbox` (id, node_id, entity_type, entity_id, operation, payload, created_at, synced_at) filled by `App\Modules\Sync\SyncOutbox::record()`. Today it is written for issued/cancelled documents and approved portal requests. Nothing reads it yet.
- Document numbers are per organization/type/year sequences: on center servers each node must get its own prefix (`OHON_DOC_PREFIX`) so numbers never collide.
- Append-only histories (audit logs, stock movements, deliveries, address history) merge by union without conflicts.

Planned path (not built)
1. Each node pushes unsynced `sync_outbox` rows to the central server over HTTPS with a node token; central marks `synced_at`.
2. Central pulls reference data (campaigns, approved lists, assignments) per center with a version number.
3. Conflicts: append-only data merges; master data (beneficiaries) uses "newer version wins plus history", flagged for review if both changed.
4. Every node keeps its own encrypted backups.
