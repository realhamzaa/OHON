<?php

namespace App\Modules\Documents\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Sync\SyncOutbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Official documents: unique never-reused numbers, an original stored copy, a SHA-256 hash of that copy
 * and an HMAC-SHA256 signature made with a server secret. The QR code only carries the verification link:
 * the real proof is the hash and the signature that the verification page checks again.
 */
class DocumentService
{
    public function __construct(private AccessService $access = new AccessService()) {}

    public static function typeName(string $type): string
    {
        return config('ohon.documents.types.' . $type, $type);
    }

    private function key(): string
    {
        return (string) (config('ohon.documents.signing_key') ?: config('app.key'));
    }

    public static function sign(string $number, string $sha256, string $issuedAt, string $key): string
    {
        return hash_hmac('sha256', $number . '|' . $sha256 . '|' . $issuedAt, $key);
    }

    private function nextNumber(string $org, string $type, int $year): array
    {
        DB::table('document_sequences')->insertOrIgnore(['organization_id' => $org, 'type' => $type, 'year' => $year, 'last_value' => 0]);
        $row = DB::table('document_sequences')->where('organization_id', $org)->where('type', $type)->where('year', $year)->lockForUpdate()->first();
        $seq = (int) $row->last_value + 1;
        DB::table('document_sequences')->where('id', $row->id)->update(['last_value' => $seq]);

        return [$seq, sprintf('%s-%s-%d-%s', config('ohon.documents.prefix', 'OH'), $type, $year, str_pad((string) $seq, (int) config('ohon.documents.pad', 6), '0', STR_PAD_LEFT))];
    }

    /**
     * @param array{title:string,columns?:array,rows?:array,lines?:array} $content
     */
    public function issue(string $org, string $type, array $content, array $meta, ?User $actor, ?string $replacesId = null): object
    {
        if (! array_key_exists($type, config('ohon.documents.types', []))) {
            throw ValidationException::withMessages(['type' => 'نوع الوثيقة غير معروف.']);
        }

        return DB::transaction(function () use ($org, $type, $content, $meta, $actor, $replacesId) {
            if (($meta['source'] ?? null) === 'delivery') {
                $receipt = DB::table('distribution_receipts')->where('organization_id', $org)
                    ->where('id', $meta['receipt_id'])->lockForUpdate()->first();
                abort_unless($receipt, 404);
                if ($receipt->cancelled_at) {
                    throw ValidationException::withMessages(['receipt' => \App\Support\LocalizedText::display('لا يمكن إصدار وثيقة لإيصال ملغى.')]);
                }
            }
            $issued = now();
            [$seq, $number] = $this->nextNumber($org, $type, (int) $issued->format('Y'));
            $iso = $issued->toIso8601String();
            $payload = json_encode([
                'number' => $number, 'type' => $type, 'issued_at' => $iso, 'title' => $content['title'],
                'columns' => $content['columns'] ?? [], 'rows' => array_map(fn ($r) => array_map('strval', array_values($r)), $content['rows'] ?? []),
                'lines' => $content['lines'] ?? [],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $id = (string) Str::uuid();
            $path = 'documents/' . $org . '/' . $number . '.json';
            Storage::disk('local')->put($path, $payload);
            $hash = hash('sha256', $payload);

            DB::table('documents')->insert([
                'id' => $id, 'organization_id' => $org, 'type' => $type, 'number' => $number, 'year' => (int) $issued->format('Y'), 'seq' => $seq,
                'title' => mb_substr($content['title'], 0, 250), 'status' => 'issued', 'issued_by' => $actor?->id, 'issued_at' => $issued,
                'content_path' => $path, 'sha256' => $hash, 'signature' => self::sign($number, $hash, $iso, $this->key()),
                'replaces_id' => $replacesId, 'meta' => json_encode($meta, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($replacesId) {
                DB::table('documents')->where('id', $replacesId)->update(['status' => 'replaced', 'replaced_by_id' => $id, 'updated_at' => now()]);
            }
            $this->access->audit($actor, $org, 'document.issued', 'Document', $id, null, ['number' => $number, 'sha256' => $hash, 'replaces' => $replacesId]);
            SyncOutbox::record($org, 'document', $id, 'issued', ['number' => $number, 'sha256' => $hash]);

            return DB::table('documents')->where('id', $id)->first();
        });
    }

    public function cancel(string $org, string $id, string $reason, ?User $actor): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'سبب الإلغاء مطلوب.']);
        }
        DB::transaction(function () use ($org, $id, $reason, $actor) {
            $d = DB::table('documents')->where('id', $id)->where('organization_id', $org)->lockForUpdate()->first();
            abort_unless($d, 404);
            if ($d->status !== 'issued') {
                throw ValidationException::withMessages(['document' => 'الوثيقة ليست بحالة «صادرة».']);
            }
            DB::table('documents')->where('id', $id)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $actor?->id, 'cancel_reason' => mb_substr($reason, 0, 500), 'updated_at' => now()]);
            $this->access->audit($actor, $org, 'document.cancelled', 'Document', $id, ['status' => 'issued'], ['status' => 'cancelled', 'reason' => $reason]);
            SyncOutbox::record($org, 'document', $id, 'cancelled');
        });
    }

    public function cancelForDelivery(string $org, string $receiptId, string $reason, User $actor): void
    {
        $documents = DB::table('documents')->where('organization_id', $org)
            ->where('type', 'DLV')->where('meta->receipt_id', $receiptId)->where('status', 'issued')
            ->orderBy('id')->lockForUpdate()->pluck('id');
        foreach ($documents as $id) {
            $this->cancel($org, $id, $reason, $actor);
        }
    }

    /** Issues a new document (new number) that replaces an issued one; the old one becomes "replaced". EVT needs new text. */
    public function replace(string $org, string $id, ?string $eventText, ?User $actor): object
    {
        $old = DB::table('documents')->where('id', $id)->where('organization_id', $org)->first();
        abort_unless($old, 404);
        if ($old->status !== 'issued') {
            throw ValidationException::withMessages(['document' => 'يمكن استبدال الوثائق الصادرة فقط.']);
        }
        $meta = json_decode((string) $old->meta, true) ?: [];
        $content = match ($meta['source'] ?? '') {
            'report' => $this->buildReport($org, $meta['key'], $meta['filters'] ?? []),
            'list' => $this->buildList($org, $meta['version_id']),
            'delivery' => $this->buildDelivery($org, $meta['receipt_id']),
            default => $this->buildEvent($old->title, (string) $eventText),
        };
        if (($meta['source'] ?? 'event') === 'event' && trim((string) $eventText) === '') {
            throw ValidationException::withMessages(['body' => 'اكتب النص الجديد للوثيقة البديلة.']);
        }

        return $this->issue($org, $old->type, $content, $meta, $actor, $old->id);
    }

    public function buildReport(string $org, string $key, array $filters = []): array
    {
        abort_unless(isset(ReportService::REPORTS[$key]), 404);
        $rep = app(ReportService::class)->run($key, $org, $filters);

        return ['title' => $rep['title'], 'columns' => $rep['columns'], 'rows' => $rep['rows'], 'lines' => ['تاريخ التوليد: ' . now()->format('Y-m-d H:i')]];
    }

    public function buildList(string $org, string $versionId): array
    {
        $v = DB::table('saved_list_versions')->where('id', $versionId)->where('organization_id', $org)->first();
        abort_unless($v, 404);
        $list = DB::table('saved_lists')->where('id', $v->saved_list_id)->first();
        $rows = DB::table('saved_list_members')->join('beneficiaries', 'beneficiaries.id', '=', 'saved_list_members.beneficiary_id')->where('version_id', $v->id)
            ->orderBy('beneficiaries.full_name')->get(['beneficiaries.full_name', 'beneficiaries.national_id'])->map(fn ($m) => [$m->full_name, $m->national_id])->all();

        return ['title' => 'قائمة: ' . ($list->name ?? '') . ' - نسخة ' . $v->version_no, 'columns' => ['الاسم', 'رقم الهوية'], 'rows' => $rows,
            'lines' => ['حالة النسخة: ' . $v->status, 'عدد المستفيدين: ' . count($rows)]];
    }

    public function buildDelivery(string $org, string $receiptId): array
    {
        $r = DB::table('distribution_receipts')->where('id', $receiptId)->where('organization_id', $org)->first();
        abort_unless($r, 404);
        $campaign = DB::table('campaigns')->where('id', $r->campaign_id)->value('name');
        $center = DB::table('centers')->where('id', $r->center_id)->value('name');
        $rows = DB::table('entitlement_deliveries')->join('entitlement_items', 'entitlement_items.id', '=', 'entitlement_deliveries.entitlement_item_id')
            ->join('aid_types', 'aid_types.id', '=', 'entitlement_items.aid_type_id')->where('entitlement_deliveries.receipt_id', $r->id)
            ->get(['aid_types.name', 'entitlement_deliveries.quantity', 'aid_types.unit'])->map(fn ($x) => [$x->name, number_format((float) $x->quantity, 2, '.', ''), $x->unit])->all();

        return ['title' => 'إيصال تسليم', 'columns' => ['الصنف', 'الكمية', 'الوحدة'], 'rows' => $rows,
            'lines' => ['الحملة: ' . $campaign, 'المركز: ' . $center, 'المستلم: ' . $r->recipient_name . ' (' . $r->recipient_national_id . ')',
                $r->is_proxy ? 'استلم نيابةً عن المستفيد' : 'استلم المستفيد بنفسه',
                'وقت التسليم: ' . substr((string) $r->created_at, 0, 16),
                ...($r->public_reference ? ['مرجع الإيصال: '.$r->public_reference] : [])]];
    }

    public function buildEvent(string $title, string $text): array
    {
        return ['title' => $title, 'lines' => array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), fn ($l) => $l !== ''))];
    }

    /** Public check used by the verification page. Returns no personal data. */
    public function verify(string $number, ?string $uploadedSha = null): ?array
    {
        $d = DB::table('documents')->where('number', $number)->first();
        if (! $d) {
            return null;
        }
        $raw = Storage::disk('local')->exists($d->content_path) ? Storage::disk('local')->get($d->content_path) : null;
        $hashOk = $raw !== null && hash_equals($d->sha256, hash('sha256', $raw));
        $iso = $raw !== null ? (json_decode($raw, true)['issued_at'] ?? '') : '';
        $sigOk = $hashOk && hash_equals($d->signature, self::sign($d->number, $d->sha256, (string) $iso, $this->key()));

        return [
            'number' => $d->number, 'type' => $d->type, 'type_name' => self::typeName($d->type), 'title' => $d->title, 'status' => $d->status,
            'issued_at' => substr((string) $d->issued_at, 0, 10), 'sha256' => $d->sha256, 'hash_ok' => $hashOk, 'signature_ok' => $sigOk,
            'replaced_by' => $d->replaced_by_id ? DB::table('documents')->where('id', $d->replaced_by_id)->value('number') : null,
            'replaces' => $d->replaces_id ? DB::table('documents')->where('id', $d->replaces_id)->value('number') : null,
            'cancelled_at' => $d->cancelled_at ? substr((string) $d->cancelled_at, 0, 10) : null,
            'upload_match' => $uploadedSha === null ? null : hash_equals($d->sha256, strtolower($uploadedSha)),
        ];
    }

    public function content(object $doc): array
    {
        $raw = Storage::disk('local')->exists($doc->content_path) ? Storage::disk('local')->get($doc->content_path) : '{}';

        return json_decode($raw, true) ?: [];
    }

    public function qrSvg(string $url): ?string
    {
        try {
            return \App\Support\QrCode::svg($url, size: 160);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
