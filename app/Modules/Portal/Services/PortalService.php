<?php

namespace App\Modules\Portal\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Models\Area;
use App\Modules\Geo\Services\AddressService;
use App\Modules\Sync\SyncOutbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Beneficiary-facing requests. Nothing here changes an official beneficiary record: a request only becomes
 * real after staff approve it (approve() below), and every decision is audited.
 */
class PortalService
{
    public function __construct(private AccessService $access = new AccessService()) {}

    public static function mode(): string
    {
        $m = (string) config('ohon.portal.mode', 'off');

        return in_array($m, ['online', 'lan'], true) ? $m : 'off';
    }

    /** Which organization the public portal belongs to. */
    public function orgId(): ?string
    {
        return app(\App\Modules\Core\Services\CanonicalOrganization::class)->get()?->id;
    }

    public static function digits(?string $s): string
    {
        return preg_replace('/\D+/', '', (string) $s);
    }

    /** @return string tracking code */
    public function submit(string $org, array $d, string $source, ?string $ip, array $registration = []): string
    {
        return DB::transaction(function () use ($org,$d,$source,$ip,$registration) {
            Organization::whereKey($org)->lockForUpdate()->firstOrFail();

            return $this->persist($org,$d,$source,$ip,$registration);
        }, 3);
    }

    private function persist(string $org, array $d, string $source, ?string $ip, array $registration): string
    {
        $nid = BeneficiaryService::normalizeNationalId((string) $d['national_id']);
        if ($nid === '') {
            throw ValidationException::withMessages(['national_id' => 'رقم الهوية مطلوب.']);
        }
        if ($this->hasPending($org,$nid,!empty($registration['verified_at']))) {
            throw ValidationException::withMessages(['national_id' => 'يوجد طلب قيد المراجعة بنفس رقم الهوية. انتظر قرار الموظف.']);
        }
        $addresses = app(AddressService::class);
        $area = $addresses->resolvePath($org, $d['geo_path'] ?? []) ?? $addresses->resolveArea($org, $d['city_id'] ?? null, $d['neighborhood_id'] ?? null);
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = 'R-';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (DB::table('portal_requests')->where('tracking_code', $code)->exists());

        $id = (string) Str::uuid();
        DB::table('portal_requests')->insert([
            'id' => $id, 'organization_id' => $org, 'tracking_code' => $code, 'type' => $d['type'], 'national_id' => $nid,
            'full_name' => trim($d['full_name']), 'phone' => $d['phone'] ?? null, 'gender' => $d['gender'] ?? null, 'date_of_birth' => $d['date_of_birth'] ?? null,
            'city_id' => $area && $area->level !== 'city' && $area->parent_id ? $area->parent_id : $area?->id, 'neighborhood_id' => $area && $area->level !== 'city' && $area->parent_id ? $area->id : null,
            'address_line' => ($d['address_line'] ?? null) ? trim($d['address_line']) : null, 'note' => $d['note'] ?? null, 'source' => $source, 'ip' => $ip, 'created_at' => now(), 'updated_at' => now(),
        ] + $registration);
        $this->access->audit(null, $org, 'portal.request_submitted', 'PortalRequest', $id, null, ['type' => $d['type'], 'source' => $source]);

        return $code;
    }

    public function hasPending(string $org, string $identity, bool $verifiedUpdate = false): bool
    {
        return DB::table('portal_requests')->where('organization_id',$org)->where('national_id',$identity)->where('status','pending')
            ->when($verifiedUpdate, fn ($q) => $q->where('type','update')->whereNotNull('verified_at'))->exists();
    }

    public function track(string $code, string $nid): ?object
    {
        $row = DB::table('portal_requests')->where('tracking_code', strtoupper(trim($code)))->first();
        if (! $row || $row->national_id !== BeneficiaryService::normalizeNationalId($nid)) {
            return null;
        }

        return (object) ['code' => $row->tracking_code, 'type' => $row->type, 'status' => $row->status, 'created_at' => substr((string) $row->created_at, 0, 10),
            'note' => $row->status === 'rejected' ? $row->review_note : null];
    }

    /** Limited view after the same verification used by registration forms. */
    public function lookup(string $org, string $nid, string $phone, string $birth, string $ip): ?array
    {
        $b = app(\App\Modules\Forms\BeneficiaryRegistration::class)->verify($org,$nid,$birth,$phone,$ip);
        if (!$b) {
            return null;
        }
        $addr = app(HouseholdService::class)->effectiveAddress($b);
        $ents = DB::table('entitlements')->join('campaigns', 'campaigns.id', '=', 'entitlements.campaign_id')->where('entitlements.beneficiary_id', $b->id)
            ->orderByDesc('entitlements.created_at')->limit(5)->get(['campaigns.name', 'entitlements.status']);

        return ['name' => $b->full_name, 'number' => $b->beneficiary_number, 'active' => (bool) $b->is_active,
            'address' => app(AddressService::class)->label($addr['area_id'] ?? null, $addr['address_line'] ?? null), 'entitlements' => $ents->map(fn ($e) => [$e->name, $e->status])->all()];
    }

    public function approve(string $org, string $id, ?User $actor, ?string $reason = null, bool $manualReview = false): void
    {
        DB::transaction(function () use ($org, $id, $actor, $reason, $manualReview) {
            $r = DB::table('portal_requests')->where('id', $id)->where('organization_id', $org)->lockForUpdate()->first();
            abort_unless($r, 404);
            if ($r->status !== 'pending') {
                throw ValidationException::withMessages(['request' => 'تم البت في هذا الطلب مسبقاً.']);
            }
            if ($r->form_id) {
                $registration = app(\App\Modules\Forms\BeneficiaryRegistration::class);
                if ($manualReview) {
                    $r = $registration->attestManualReview($r,$actor,$reason);
                }
                $b = $registration->apply($r,$actor);
                $this->recordApproval($r,$b,$actor,$reason);

                return;
            }
            if ($r->type === 'update' && (!$manualReview || blank($reason))) {
                throw ValidationException::withMessages(['reason'=>__('اشرح طريقة التحقق اليدوي من الهوية.')]);
            }
            $svc = new BeneficiaryService();
            $data = array_filter(['full_name' => $r->full_name, 'phone' => $r->phone, 'gender' => $r->gender, 'date_of_birth' => $r->date_of_birth ? substr((string) $r->date_of_birth, 0, 10) : null], fn ($v) => $v !== null && $v !== '');
            $existing = Beneficiary::where('organization_id', $org)->where('national_id', $r->national_id)->first();
            if ($r->type === 'register') {
                if ($existing) {
                    throw ValidationException::withMessages(['request' => 'يوجد مستفيد بنفس رقم الهوية. ارفض الطلب أو اطلب من صاحبه إرسال «تحديث بيانات».']);
                }
                $b = $svc->create($org, $data + ['national_id' => $r->national_id], $actor);
            } else {
                if (! $existing) {
                    throw ValidationException::withMessages(['request' => 'لا يوجد مستفيد بهذا الرقم لتحديثه.']);
                }
                $b = $svc->update($existing, $data, $actor); // old values go to the beneficiary history
            }
            $areaId = $r->neighborhood_id ?: $r->city_id;
            if ($areaId || $r->address_line) {
                app(HouseholdService::class)->setOverride($b, $areaId ? Area::where('organization_id', $org)->find($areaId) : null, $r->address_line);
            }
            $this->recordApproval($r,$b,$actor,$reason);
        });
    }

    private function recordApproval(object $request, Beneficiary $person, ?User $actor, ?string $reason): void
    {
        DB::table('portal_requests')->where('id',$request->id)->update(['status'=>'approved','reviewed_by'=>$actor?->id,
            'reviewed_at'=>now(),'beneficiary_id'=>$person->id,'review_note'=>$reason,'updated_at'=>now()]);
        $this->access->audit($actor,$request->organization_id,'portal.request_approved','PortalRequest',$request->id,null,
            ['type'=>$request->type,'beneficiary_id'=>$person->id,'reason'=>$reason]);
        SyncOutbox::record($request->organization_id,'portal_request',$request->id,'approved',['beneficiary_id'=>$person->id]);
    }

    public function reject(string $org, string $id, string $reason, ?User $actor): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'سبب الرفض مطلوب.']);
        }
        DB::transaction(function () use ($org, $id, $reason, $actor) {
            $r = DB::table('portal_requests')->where('id', $id)->where('organization_id', $org)->lockForUpdate()->first();
            abort_unless($r, 404);
            if ($r->status !== 'pending') {
                throw ValidationException::withMessages(['request' => 'تم البت في هذا الطلب مسبقاً.']);
            }
            DB::table('portal_requests')->where('id', $id)->update(['status' => 'rejected', 'reviewed_by' => $actor?->id, 'reviewed_at' => now(), 'review_note' => mb_substr(trim($reason), 0, 500), 'updated_at' => now()]);
            $this->access->audit($actor, $org, 'portal.request_rejected', 'PortalRequest', $id, null, ['reason' => $reason]);
        });
    }
}
