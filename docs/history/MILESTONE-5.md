# Milestone 5 (NOT RUN: written without PHP or Node)
Login/logout, throttling, login_attempts log, forced password change, deactivate/reactivate (ends sessions),
terminate sessions, `php artisan ohon:setup`, POS screen (Arabic, RTL, Tailwind) with QR + manual ID.
Steps (PowerShell, in the project folder):
  php artisan migrate
  php artisan test
  npm install ; npm run build
  php artisan ohon:setup you@example.com --org="My Org"
  php artisan serve    (open http://localhost:8000/login)
Camera QR needs HTTPS or localhost; on a phone over plain http://LAN-IP the camera is blocked, use the national ID box.
