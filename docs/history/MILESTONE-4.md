# Milestone 4 (NOT RUN: written without PHP)
Center assignments (auto by area default center, manual reassign with reason/permission/log, blocked after delivery),
POS back end (lookup by national ID, deliver with proxy recipient, idempotent request key, row locks). No UI yet.
Permissions: assignments.reassign, assignments.reassign_after_approval.
Run (PowerShell): php artisan migrate ; php artisan test
