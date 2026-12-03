<?php

namespace App\Modules\Backup\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

/**
 * Encrypted database backups (AES-256-GCM) with a SHA-256 of the stored file, retention and a guarded restore.
 * PostgreSQL: pg_dump / pg_restore. SQLite (development): file copy. Backups contain ALL organizations' data.
 */
class BackupService
{
    private const MAGIC = 'OHONBAK1';

    /** Tests replace these to avoid running pg_dump. fn(string $outFile): void */
    public static ?Closure $dumper = null;
    public static ?Closure $restorer = null;

    public function __construct(private AccessService $access = new AccessService()) {}

    private function disk()
    {
        return Storage::disk(config('ohon.backup.disk', 'local'));
    }

    private function secret(): string
    {
        return (string) (config('ohon.backup.key') ?: config('app.key'));
    }

    /** @return object backup row */
    public function run(string $kind, ?User $actor = null): object
    {
        $id = (string) Str::uuid();
        $driver = DB::connection()->getDriverName();
        DB::table('backups')->insert(['id' => $id, 'kind' => $kind, 'status' => 'running', 'driver' => $driver, 'created_by' => $actor?->id, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ohon-' . $id . '.dump';
        try {
            $this->dump($tmp, $driver);
            $name = now()->format('Y-m-d_His') . '_' . $kind . '_' . substr($id, 0, 8) . '.ohonbak';
            $path = config('ohon.backup.dir', 'backups') . '/' . $name;
            $enc = $this->encrypt((string) file_get_contents($tmp));
            $this->disk()->put($path, $enc);
            DB::table('backups')->where('id', $id)->update(['status' => 'ok', 'file_name' => $name, 'size_bytes' => strlen($enc), 'sha256' => hash('sha256', $enc), 'finished_at' => now(), 'updated_at' => now()]);
            $this->access->audit($actor, null, 'backup.created', 'Backup', $id, null, ['kind' => $kind, 'file' => $name]);
        } catch (\Throwable $e) {
            Log::error('OHON backup failed: ' . $e->getMessage());
            DB::table('backups')->where('id', $id)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now(), 'updated_at' => now()]);
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
        if ($kind === 'daily') {
            $this->applyRetention();
        }

        return DB::table('backups')->where('id', $id)->first();
    }

    private function dump(string $out, string $driver): void
    {
        if (self::$dumper) {
            (self::$dumper)($out);

            return;
        }
        $c = config('database.connections.' . config('database.default'));
        if ($driver === 'pgsql') {
            $p = new Process([config('ohon.backup.pg_dump'), '-Fc', '-h', (string) $c['host'], '-p', (string) $c['port'], '-U', (string) $c['username'], '-f', $out, (string) $c['database']],
                null, ['PGPASSWORD' => (string) $c['password']], null, 600);
            $p->run();
            if (! $p->isSuccessful()) {
                throw new \RuntimeException('pg_dump failed: ' . trim($p->getErrorOutput()) . ' (check OHON_PG_DUMP in .env)');
            }

            return;
        }
        if ($driver === 'sqlite' && ($c['database'] ?? ':memory:') !== ':memory:' && is_file($c['database'])) {
            copy($c['database'], $out);

            return;
        }
        throw new \RuntimeException('Backups are supported for PostgreSQL (and file based SQLite).');
    }

    public function encrypt(string $plain): string
    {
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $key = hash_pbkdf2('sha256', $this->secret(), $salt, 20000, 32, true);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed.');
        }

        return self::MAGIC . $salt . $iv . $tag . $cipher;
    }

    /** Returns the plain bytes or null when the file is not an OHON backup, was tampered with, or the key is wrong. */
    public function decrypt(string $blob): ?string
    {
        if (strlen($blob) < 8 + 16 + 12 + 16 || ! str_starts_with($blob, self::MAGIC)) {
            return null;
        }
        $salt = substr($blob, 8, 16);
        $iv = substr($blob, 24, 12);
        $tag = substr($blob, 36, 16);
        $key = hash_pbkdf2('sha256', $this->secret(), $salt, 20000, 32, true);
        $plain = openssl_decrypt(substr($blob, 52), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        return $plain === false ? null : $plain;
    }

    public function path(object $b): string
    {
        return config('ohon.backup.dir', 'backups') . '/' . $b->file_name;
    }

    /** @return array{ok:bool,message:string} */
    public function verify(string $id): array
    {
        $b = DB::table('backups')->where('id', $id)->first();
        if (! $b || $b->status !== 'ok' || ! $b->file_name) {
            return ['ok' => false, 'message' => 'النسخة غير موجودة أو لم تكتمل.'];
        }
        if (! $this->disk()->exists($this->path($b))) {
            return ['ok' => false, 'message' => 'ملف النسخة مفقود من القرص.'];
        }
        $blob = $this->disk()->get($this->path($b));
        if (! hash_equals((string) $b->sha256, hash('sha256', $blob))) {
            return ['ok' => false, 'message' => 'بصمة SHA-256 لا تطابق: الملف تغيّر أو تضرر.'];
        }
        if ($this->decrypt($blob) === null) {
            return ['ok' => false, 'message' => 'تعذّر فك التشفير: مفتاح النسخ الاحتياطي غير صحيح أو الملف تالف.'];
        }
        DB::table('backups')->where('id', $id)->update(['verified_at' => now(), 'updated_at' => now()]);

        return ['ok' => true, 'message' => 'النسخة سليمة (البصمة صحيحة وفك التشفير ناجح).'];
    }

    /** Register a backup file that was downloaded earlier (for example from a USB drive). */
    public function importFile(string $localPath, ?User $actor): object
    {
        $blob = (string) file_get_contents($localPath);
        if ($this->decrypt($blob) === null) {
            throw ValidationException::withMessages(['file' => 'الملف ليس نسخة OHON صالحة أو أن مفتاح التشفير مختلف.']);
        }
        $id = (string) Str::uuid();
        $name = now()->format('Y-m-d_His') . '_imported_' . substr($id, 0, 8) . '.ohonbak';
        $this->disk()->put(config('ohon.backup.dir', 'backups') . '/' . $name, $blob);
        DB::table('backups')->insert(['id' => $id, 'kind' => 'imported', 'status' => 'ok', 'file_name' => $name, 'size_bytes' => strlen($blob), 'sha256' => hash('sha256', $blob),
            'driver' => DB::connection()->getDriverName(), 'created_by' => $actor?->id, 'started_at' => now(), 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->access->audit($actor, null, 'backup.imported', 'Backup', $id, null, ['file' => $name]);

        return DB::table('backups')->where('id', $id)->first();
    }

    /**
     * Restore. Safety: the backup must verify, a fresh "pre_restore" backup of the current data must succeed first,
     * and the caller must already have checked permission, password and the typed confirmation.
     */
    public function restore(string $id, ?User $actor): void
    {
        $check = $this->verify($id);
        if (! $check['ok']) {
            throw ValidationException::withMessages(['backup' => $check['message']]);
        }
        $b = DB::table('backups')->where('id', $id)->first();
        $safety = $this->run('pre_restore', $actor);
        if ($safety->status !== 'ok') {
            throw ValidationException::withMessages(['backup' => 'لم تُنفَّذ الاستعادة: فشلت نسخة الأمان قبل الاستعادة. ' . $safety->error]);
        }
        $this->access->audit($actor, null, 'backup.restore_started', 'Backup', $id, null, ['safety_backup' => $safety->id]);
        $plain = $this->decrypt($this->disk()->get($this->path($b)));
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ohon-restore-' . Str::uuid() . '.dump';
        file_put_contents($tmp, $plain);
        try {
            if (self::$restorer) {
                (self::$restorer)($tmp);
            } else {
                $this->doRestore($tmp);
            }
        } finally {
            @unlink($tmp);
        }
        // Log after the restore: the restored data may predate the earlier audit rows.
        try {
            $this->access->audit($actor, null, 'backup.restored', 'Backup', $id, null, ['safety_backup' => $safety->id]);
        } catch (\Throwable $e) {
            Log::warning('OHON: could not write audit row after restore: ' . $e->getMessage());
        }
    }

    private function doRestore(string $file): void
    {
        $driver = DB::connection()->getDriverName();
        $c = config('database.connections.' . config('database.default'));
        if ($driver === 'pgsql') {
            $p = new Process([config('ohon.backup.pg_restore'), '--clean', '--if-exists', '--no-owner', '--single-transaction', '-h', (string) $c['host'], '-p', (string) $c['port'], '-U', (string) $c['username'], '-d', (string) $c['database'], $file],
                null, ['PGPASSWORD' => (string) $c['password']], null, 1200);
            $p->run();
            if (! $p->isSuccessful()) {
                throw new \RuntimeException('pg_restore failed (nothing was changed because it runs in one transaction): ' . trim($p->getErrorOutput()));
            }

            return;
        }
        if ($driver === 'sqlite' && ($c['database'] ?? ':memory:') !== ':memory:') {
            copy($file, $c['database']);

            return;
        }
        throw new \RuntimeException('Restore is supported for PostgreSQL only.');
    }

    /** Keep the newest ok daily backup of the last 7 days, of the last 4 weeks and of the last 3 months. Manual / safety / imported backups are never deleted automatically. */
    public function applyRetention(): int
    {
        $rows = DB::table('backups')->where('status', 'ok')->where('kind', 'daily')->orderByDesc('finished_at')->get();
        $keep = self::keepIds($rows->map(fn ($r) => ['id' => $r->id, 'at' => (string) $r->finished_at])->all(),
            (int) config('ohon.backup.keep_daily', 7), (int) config('ohon.backup.keep_weekly', 4), (int) config('ohon.backup.keep_monthly', 3));
        $n = 0;
        foreach ($rows as $r) {
            if (! in_array($r->id, $keep, true)) {
                if ($r->file_name) {
                    $this->disk()->delete($this->path($r));
                }
                DB::table('backups')->where('id', $r->id)->delete();
                $n++;
            }
        }

        return $n;
    }

    /** @param array<int,array{id:string,at:string}> $items newest first */
    public static function keepIds(array $items, int $daily, int $weekly, int $monthly): array
    {
        $keep = [];
        $buckets = ['d' => [], 'w' => [], 'm' => []];
        foreach ($items as $it) {
            $t = \Carbon\Carbon::parse($it['at']);
            foreach (['d' => [$t->format('Y-m-d'), $daily], 'w' => [$t->format('o-W'), $weekly], 'm' => [$t->format('Y-m'), $monthly]] as $k => [$key, $limit]) {
                if (! isset($buckets[$k][$key]) && count($buckets[$k]) < $limit) {
                    $buckets[$k][$key] = true;
                    $keep[$it['id']] = true; // newest of each day / week / month
                }
            }
        }

        return array_keys($keep);
    }
}
