<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Backup\Services\BackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BackupController extends AdminController
{
    public const CONFIRM_WORD = 'استعادة';

    public function __construct(private BackupService $svc) {}

    public function index(Request $r)
    {
        $org = $this->allow($r, 'backups.manage');

        return view('admin.backups.index', [
            'rows' => DB::table('backups')->orderByDesc('created_at')->limit(60)->get(),
            'canRestore' => app(AccessService::class)->can($r->user(), $org, 'backups.restore'),
            'driver' => DB::connection()->getDriverName(),
        ]);
    }

    public function run(Request $r)
    {
        $this->allow($r, 'backups.manage');
        $b = $this->svc->run('manual', $r->user());

        return $b->status === 'ok' ? back()->with('ok', 'تم إنشاء النسخة الاحتياطية: ' . $b->file_name) : back()->withErrors(['backup' => 'فشل النسخ الاحتياطي: ' . $b->error]);
    }

    public function verify(Request $r, string $backup)
    {
        $this->allow($r, 'backups.manage');
        $res = $this->svc->verify($backup);

        return $res['ok'] ? back()->with('ok', $res['message']) : back()->withErrors(['backup' => $res['message']]);
    }

    public function download(Request $r, string $backup)
    {
        $this->allow($r, 'backups.manage');
        $b = DB::table('backups')->where('id', $backup)->where('status', 'ok')->first();
        abort_unless($b && Storage::disk(config('ohon.backup.disk'))->exists($this->svc->path($b)), 404);
        app(AccessService::class)->audit($r->user(), null, 'backup.downloaded', 'Backup', $b->id);

        return Storage::disk(config('ohon.backup.disk'))->download($this->svc->path($b), $b->file_name);
    }

    public function upload(Request $r)
    {
        $this->allow($r, 'backups.manage');
        $r->validate(['file' => ['required', 'file', 'max:2097152']], ['file.required' => 'اختر ملف النسخة.']);
        $this->svc->importFile($r->file('file')->getRealPath(), $r->user());

        return back()->with('ok', 'تمت إضافة النسخة. تحقق منها قبل استخدامها.');
    }

    public function restoreForm(Request $r, string $backup)
    {
        $this->allow($r, 'backups.restore');
        $b = DB::table('backups')->where('id', $backup)->where('status', 'ok')->first();
        abort_unless($b, 404);

        return view('admin.backups.restore', ['b' => $b, 'word' => self::CONFIRM_WORD, 'driver' => DB::connection()->getDriverName()]);
    }

    public function restore(Request $r, string $backup)
    {
        $this->allow($r, 'backups.restore');
        $d = $this->validateAr($r, ['password' => 'required|string', 'confirm' => 'required|string', 'ack' => 'accepted'], ['password' => 'كلمة المرور', 'confirm' => 'كلمة التأكيد', 'ack' => 'الإقرار']);
        if (! Hash::check($d['password'], $r->user()->password)) {
            throw ValidationException::withMessages(['password' => 'كلمة المرور غير صحيحة.']);
        }
        if (trim($d['confirm']) !== self::CONFIRM_WORD) {
            throw ValidationException::withMessages(['confirm' => 'اكتب كلمة «' . self::CONFIRM_WORD . '» بالضبط للتأكيد.']);
        }
        abort_unless(DB::table('backups')->where('id', $backup)->where('status', 'ok')->exists(), 404);
        $this->svc->restore($backup, $r->user());

        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('login')->with('ok', 'تمت الاستعادة بنجاح. سجّل الدخول من جديد.');
    }
}
