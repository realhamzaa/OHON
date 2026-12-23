<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\AccessService;
use App\Modules\Campaigns\Models\AidType;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Core\Models\Center;
use App\Modules\Distribution\Services\DistributionService;
use App\Modules\Distribution\Services\PreviousAssistanceRequired;
use App\Support\LocalizedText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PosController extends Controller
{
    public function __construct(private AccessService $access, private DistributionService $distribution) {}

    /** Active campaigns x centers the user may deliver at. */
    public function select(Request $request)
    {
        $user = $request->user();
        $options = [];
        $org = app(\App\Modules\Core\Services\CanonicalOrganization::class)->get()?->id;
        $memberships = Membership::where('user_id', $user->id)->where('organization_id', $org)->where('is_active', true)->get();

        foreach ($memberships->pluck('organization_id')->unique() as $orgId) {
            $campaigns = Campaign::where('organization_id', $orgId)->where('status', 'active')->get();
            $centers = Center::where('organization_id', $orgId)->where('is_active', true)->get();
            foreach ($campaigns as $campaign) {
                foreach ($centers as $center) {
                    if ($this->access->can($user, $orgId, 'distribution.deliver', $center->id)) {
                        $options[] = ['campaign' => $campaign, 'center' => $center];
                    }
                }
            }
        }

        return view('pos.select', ['options' => $options]);
    }

    public function screen(Request $request, Campaign $campaign, Center $center)
    {
        $this->authorizePos($request, $campaign, $center);

        return view('pos.index', [
            'campaign' => $campaign, 'center' => $center,
            'lookupUrl' => route('pos.lookup', [$campaign, $center]),
            'deliverUrl' => route('pos.deliver', [$campaign, $center]),
            'canApproveException' => $this->access->isOrganizationAdmin($request->user(), $campaign->organization_id),
        ]);
    }

    public function lookup(Request $request, Campaign $campaign, Center $center): JsonResponse
    {
        $this->authorizePos($request, $campaign, $center);
        $data = $request->validate(['national_id' => ['required', 'string', 'max:60']], [
            'national_id.required' => 'أدخل رقم الهوية.',
            'national_id.max' => 'رقم الهوية طويل جداً.',
        ]);

        $r = $this->distribution->lookup($campaign->organization_id, $campaign, $data['national_id'], $center->id);
        if (! $r) {
            return response()->json(['message' => 'رقم الهوية غير موجود في السجل.'], 404);
        }

        $types = AidType::whereIn('id', collect($r['entitlements'])->flatMap(fn ($e) => array_keys($e['remaining']))->unique())->get()->keyBy('id');
        $r['entitlements'] = array_map(function ($e) use ($types) {
            $e['items'] = collect($e['remaining'])->map(fn ($rem, $typeId) => [
                'aid_type_id' => $typeId, 'name' => $types[$typeId]->name ?? '', 'unit' => $types[$typeId]->unit ?? '', 'remaining' => $rem,
            ])->values()->all();
            unset($e['remaining']);

            return $e;
        }, $r['entitlements']);

        return response()->json($r);
    }

    public function deliver(Request $request, Campaign $campaign, Center $center): JsonResponse
    {
        $this->authorizePos($request, $campaign, $center);
        $data = $request->validate([
            'entitlement_id' => ['required', 'uuid'],
            'request_key' => ['required', 'string', 'max:100'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'min:0'],
            'recipient' => ['nullable', 'array'],
            'recipient.name' => ['nullable', 'string', 'max:200'],
            'recipient.national_id' => ['nullable', 'string', 'max:30'],
            'exception_reason' => ['nullable', 'string', 'max:500'],
            'reviewed_history' => ['nullable', 'array'],
            'reviewed_history.*' => ['string', 'size:64'],
        ], [
            'entitlement_id.*' => 'الاستحقاق غير صالح.',
            'request_key.*' => 'مفتاح الطلب غير صالح.',
            'quantities.required' => 'أدخل الكميات.',
            'quantities.array' => 'الكميات غير صالحة.',
            'quantities.*.numeric' => 'الكمية يجب أن تكون رقماً.',
            'quantities.*.min' => 'الكمية لا يمكن أن تكون سالبة.',
            'recipient.name.max' => 'اسم المستلم طويل جداً.',
            'recipient.national_id.max' => 'رقم هوية المستلم طويل جداً.',
        ]);

        $entitlement = Entitlement::where('organization_id', $campaign->organization_id)
            ->where('campaign_id', $campaign->id)->findOrFail($data['entitlement_id']);

        $quantities = array_filter($data['quantities'], fn ($q) => $q !== null && (float) $q > 0);
        $recipient = $data['recipient'] ?? null;
        if ($recipient !== null && trim((string) ($recipient['name'] ?? '')) === '' && trim((string) ($recipient['national_id'] ?? '')) === '') {
            $recipient = null; // proxy box left empty = the head/beneficiary collected
        }

        try {
            $receipt = $this->distribution->deliver(
                $campaign, $entitlement, $center->id, $quantities, $data['request_key'], $recipient, $request->user(),
                $data['exception_reason'] ?? null, $data['reviewed_history'] ?? [],
            );
        } catch (PreviousAssistanceRequired $required) {
            $message = $this->access->isOrganizationAdmin($request->user(), $campaign->organization_id)
                ? 'راجع سجل المساعدة السابقة وأدخل سبب الاستثناء قبل الاعتماد.'
                : 'تتطلب هذه المساعدة اعتماد مدير المنظمة. يمكنك تصفير كميتها للمتابعة ببقية البنود.';

            return response()->json(['message' => LocalizedText::display($message), 'previous_assistance' => $required->history], 409);
        }

        return response()->json([
            'ok' => true,
            'receipt_id' => $receipt->id, 'receipt_reference' => $receipt->public_reference,
            'recipient' => $receipt->recipient_name,
            'remaining' => $this->distribution->lookupRemaining($entitlement),
        ]);
    }

    private function authorizePos(Request $request, Campaign $campaign, Center $center): void
    {
        abort_unless($campaign->organization_id === app(\App\Modules\Core\Services\CanonicalOrganization::class)->get()?->id, 404);
        abort_unless($center->organization_id === $campaign->organization_id && $center->is_active, 404);
        abort_unless($this->access->can($request->user(), $campaign->organization_id, 'distribution.deliver', $center->id), 403);
    }
}
