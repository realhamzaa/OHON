<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/** Go-live health check. Read-only: it changes nothing. */
class OhonCheck extends Command
{
    protected $signature = 'ohon:check';

    protected $description = 'Check that this server is ready for real use (read-only)';

    /** @return array<int,array{0:string,1:string,2:string}> [level ok|warn|error, title, hint] */
    public function results(): array
    {
        $r = [];
        $add = function (bool $ok, string $level, string $title, string $hint) use (&$r) {
            $r[] = [$ok ? 'ok' : $level, $title, $ok ? '' : $hint];
        };

        $add((bool) config('app.key'), 'error', 'APP_KEY موجود', 'نفّذ: php artisan key:generate');
        $add(! config('app.debug'), 'error', 'APP_DEBUG مغلق', 'اجعل APP_DEBUG=false في ملف .env (التشغيل الحقيقي)');
        $add(config('app.env') === 'production', 'warn', 'APP_ENV=production', 'اجعل APP_ENV=production في ملف .env');
        $add(config('database.default') === 'pgsql', 'error', 'قاعدة البيانات PostgreSQL', 'اجعل DB_CONNECTION=pgsql');

        try {
            DB::connection()->getPdo();
            $add(true, 'error', 'الاتصال بقاعدة البيانات', '');
        } catch (\Throwable $e) {
            $add(false, 'error', 'الاتصال بقاعدة البيانات', 'تحقق من إعدادات DB_* في ملف .env');
        }

        $add(is_writable(storage_path()) && is_writable(storage_path('logs')), 'error', 'مجلد storage قابل للكتابة', 'أعطِ مجلد storage صلاحية الكتابة');
        $add((bool) config('ohon.backup.key'), 'warn', 'مفتاح النسخ الاحتياطي OHON_BACKUP_KEY محدد', 'حدّد OHON_BACKUP_KEY واحفظ نسخة منه في مكان آمن');
        $add((bool) config('ohon.documents.signing_key'), 'warn', 'مفتاح توقيع الوثائق OHON_SIGNING_KEY محدد', 'حدّد OHON_SIGNING_KEY ولا تغيّره بعد إصدار الوثائق');

        $dump = false;
        try {
            $p = new Process([(string) config('ohon.backup.pg_dump'), '--version']);
            $p->setTimeout(10);
            $p->run();
            $dump = $p->isSuccessful();
        } catch (\Throwable $e) {
        }
        $add($dump, 'warn', 'أداة pg_dump تعمل', 'ضع مسار pg_dump في OHON_PG_DUMP');

        $url = (string) config('app.url');
        $add($url !== '' && ! str_contains($url, 'localhost'), 'warn', 'APP_URL محدد', 'اجعل APP_URL عنوان الخادم الحقيقي');
        $add(str_starts_with($url, 'https://') ? (bool) config('session.secure') : true, 'warn', 'ملف الجلسة آمن (HTTPS)', 'اجعل SESSION_SECURE_COOKIE=true');
        $add(in_array(config('ohon.portal.mode'), ['off', 'online', 'lan'], true), 'error', 'وضع البوابة صحيح', 'OHON_PORTAL_MODE يجب أن يكون off أو online أو lan');
        if (config('ohon.portal.mode') !== 'off') {
            $add((bool) config('ohon.portal.org_slug'), 'error', 'OHON_PORTAL_ORG محدد', 'حدّد المنظمة التي تستقبل طلبات البوابة');
        }

        return $r;
    }

    public function handle(): int
    {
        $errors = 0;
        foreach ($this->results() as [$level, $title, $hint]) {
            if ($level === 'ok') {
                $this->line("[ موافق ] {$title}");
            } elseif ($level === 'warn') {
                $this->warn("[ تنبيه ] {$title} - {$hint}");
            } else {
                $errors++;
                $this->error("[ خطأ ] {$title} - {$hint}");
            }
        }
        $this->line($errors ? "عدد الأخطاء: {$errors}. أصلحها قبل التشغيل الحقيقي." : 'لا توجد أخطاء.');

        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
