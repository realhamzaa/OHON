# Milestone 1 (NOT RUN: written without PHP available)
Adds: Organization/Center models, roles, permissions, memberships (multi-org, optional center), audit_logs,
AccessService (can + audit), tests/Feature/AccessTest.php, Postgres defaults in .env.example.
Run:
  composer install && cp .env.example .env && php artisan key:generate
  (create DB "ohon") php artisan migrate && php artisan test
Note: phpunit.xml may default to sqlite; for PG tests set DB_CONNECTION=pgsql/DB_DATABASE in it.
