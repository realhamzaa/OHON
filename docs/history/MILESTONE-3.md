# Milestone 3 (NOT RUN: written without PHP)
Aid types, campaigns (draft > preparing > approved > active > closed, cancel), campaign aid items with eligibility rules,
entitlements (individual/household, member-count quantities), partial delivery ledger, remaining quantities, close with reason+permission.
Permissions used: campaigns.approve, campaigns.cancel, entitlements.close.
Run (PowerShell): php artisan migrate ; php artisan test
