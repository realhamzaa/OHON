<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Campaigns\Models\AidType;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Campaigns\Services\EntitlementService;
use App\Modules\Core\Models\Center;
use App\Modules\Distribution\Models\DistributionAssignment;
use App\Modules\Distribution\Services\AssignmentService;
use App\Modules\Geo\Models\Area;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CampaignController extends AdminController
{
    public const STATUS_AR = ['draft' => 'مسودة', 'preparing' => 'قيد التحضير', 'approved' => 'معتمدة', 'active' => 'نشطة', 'closed' => 'مغلقة', 'cancelled' => 'ملغاة'];
    public const NEXT = ['draft' => ['preparing'], 'preparing' => ['approved', 'draft'], 'approved' => ['active'], 'active' => ['closed'], 'closed' => [], 'cancelled' => []];

    public function __construct(private CampaignService $svc) {}

    public function index(Request $r)
    {
        $org = $this->allow($r, 'campaigns.view');

        return view('admin.campaigns.index', ['list' => Campaign::where('organization_id', $org)->orderByDesc('created_at')->get(), 'statusAr' => self::STATUS_AR]);
    }

    public function store(Request $r)
    {
        $org = $this->allow($r, 'campaigns.manage');
        $d = $this->validateAr($r, [
            'name' => ['required', 'string', 'max:200'],
            'code' => ['required', 'string', 'max:50', Rule::unique('campaigns', 'code')->where('organization_id', $org)],
        ], ['name' => 'اسم الحملة', 'code' => 'رمز الحملة']);
        $c = $this->svc->create($org, $d['name'], $d['code']);

        return redirect()->route('admin.campaigns.show', $c)->with('ok', 'تم إنشاء الحملة (مسودة).');
    }

    public function show(Request $r, Campaign $campaign)
    {
        $org = $this->allow($r, 'campaigns.view');
        $this->own($r, $campaign);
        $byStatus = Entitlement::where('campaign_id', $campaign->id)->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');
        $assigned = DistributionAssignment::where('campaign_id', $campaign->id)->count();
        $perCenter = DistributionAssignment::where('campaign_id', $campaign->id)->select('center_id', DB::raw('count(*) as n'))->groupBy('center_id')->pluck('n', 'center_id');

        return view('admin.campaigns.show', [
            'c' => $campaign, 'statusAr' => self::STATUS_AR, 'next' => self::NEXT[$campaign->status],
            'items' => $campaign->items()->get(),
            'aidTypes' => AidType::where('organization_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'allTypes' => AidType::where('organization_id', $org)->get()->keyBy('id'),
            'areas' => Area::where('organization_id', $org)->orderBy('name')->get(),
            'centers' => Center::where('organization_id', $org)->get()->keyBy('id'),
            'byStatus' => $byStatus, 'entitlementCount' => $byStatus->sum(), 'assigned' => $assigned, 'perCenter' => $perCenter,
        ]);
    }

    public function storeAidType(Request $r)
    {
        $org = $this->allow($r, 'campaigns.manage');
        $d = $this->validateAr($r, [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50', Rule::unique('aid_types', 'code')->where('organization_id', $org)],
            'unit' => ['required', 'string', 'max:30'],
        ], ['name' => 'اسم نوع المساعدة', 'code' => 'الرمز', 'unit' => 'الوحدة']);
        $this->svc->createAidType($org, $d['name'], $d['code'], $d['unit']);

        return back()->with('ok', 'تمت إضافة نوع المساعدة.');
    }

    public function setItem(Request $r, Campaign $campaign)
    {
        $org = $this->allow($r, 'campaigns.manage');
        $this->own($r, $campaign);
        $d = $this->validateAr($r, [
            'aid_type_id' => ['required', 'uuid', Rule::exists('aid_types', 'id')->where('organization_id', $org)],
            'mode' => ['required', 'in:individual,household'],
            'base_quantity' => ['required', 'numeric', 'min:0'],
            'per_member_quantity' => ['nullable', 'numeric', 'min:0'],
            'area_ids' => ['nullable', 'array'],
            'area_ids.*' => ['uuid', Rule::exists('areas', 'id')->where('organization_id', $org)],
            'min_household_size' => ['nullable', 'integer', 'min:1'],
            'max_household_size' => ['nullable', 'integer', 'min:1'],
        ], ['aid_type_id' => 'نوع المساعدة', 'mode' => 'النمط', 'base_quantity' => 'الكمية الأساسية', 'per_member_quantity' => 'الكمية لكل فرد']);

        $rules = array_filter([
            'area_ids' => $d['area_ids'] ?? null,
            'min_household_size' => isset($d['min_household_size']) ? (int) $d['min_household_size'] : null,
            'max_household_size' => isset($d['max_household_size']) ? (int) $d['max_household_size'] : null,
            'requires_household' => $r->boolean('requires_household') ?: null,
        ], fn ($v) => $v !== null && $v !== []);

        $this->svc->setAidItem($campaign, AidType::findOrFail($d['aid_type_id']), $d['mode'], (float) $d['base_quantity'], (float) ($d['per_member_quantity'] ?? 0), $rules ?: null);

        return back()->with('ok', 'تم حفظ بند المساعدة.');
    }

    public function transition(Request $r, Campaign $campaign)
    {
        $d = $r->validate(['to' => ['required', 'in:'.implode(',', Campaign::STATUSES)], 'reason' => ['nullable', 'string', 'max:500']]);
        // approve/cancel are checked precisely inside the service (campaigns.approve / campaigns.cancel)
        $this->allow($r, in_array($d['to'], ['approved', 'cancelled'], true) ? 'campaigns.view' : 'campaigns.manage');
        $this->own($r, $campaign);
        $this->svc->transition($campaign, $d['to'], $r->user(), $d['reason'] ?? null);

        return back()->with('ok', 'تم تغيير حالة الحملة.');
    }

    public function generateEntitlements(Request $r, Campaign $campaign, EntitlementService $svc)
    {
        $this->allow($r, 'campaigns.manage');
        $this->own($r, $campaign);
        $n = $svc->generate($campaign);

        return back()->with('ok', "تم توليد {$n} بند استحقاق جديد.");
    }

    public function generateAssignments(Request $r, Campaign $campaign, AssignmentService $svc)
    {
        $this->allow($r, 'campaigns.manage');
        $this->own($r, $campaign);
        $res = $svc->generate($campaign);

        return back()->with('ok', "تم توزيع {$res['assigned']} استحقاق على المراكز، وبقي ".count($res['unassigned']).' بدون مركز (لا عنوان أو لا مركز افتراضي).');
    }

    /** Fixed distribution lists with reassignment and entitlement closing. */
    public function assignments(Request $r, Campaign $campaign)
    {
        $org = $this->allow($r, 'campaigns.view');
        $this->own($r, $campaign);
        $centerId = $r->query('center');

        $rows = DistributionAssignment::where('campaign_id', $campaign->id)->when($centerId, fn ($q) => $q->where('center_id', $centerId))->get();
        $ents = Entitlement::whereIn('id', $rows->pluck('entitlement_id'))->get()->keyBy('id');
        $bens = Beneficiary::whereIn('id', $ents->pluck('beneficiary_id')->filter())->get()->keyBy('id');
        $hhs = Household::whereIn('id', $ents->pluck('household_id')->filter())->get()->keyBy('id');
        $heads = HouseholdMember::with('beneficiary')->whereIn('household_id', $hhs->keys())->whereNull('left_at')->where('is_head', true)->get()->keyBy('household_id');

        $list = $rows->map(function ($a) use ($ents, $bens, $hhs, $heads) {
            $e = $ents[$a->entitlement_id];
            $label = $e->beneficiary_id
                ? ($bens[$e->beneficiary_id]->full_name ?? '?').' (فرد)'
                : 'أسرة '.($hhs[$e->household_id]->code ?? '?').' - '.($heads[$e->household_id]->beneficiary->full_name ?? 'بدون رب أسرة');

            return ['a' => $a, 'e' => $e, 'label' => $label];
        })->sortBy('label')->values();

        return view('admin.campaigns.assignments', [
            'c' => $campaign, 'list' => $list, 'centers' => Center::where('organization_id', $org)->get(), 'centerId' => $centerId,
            'statusAr' => ['open' => 'مفتوح', 'partial' => 'جزئي', 'complete' => 'مكتمل', 'closed' => 'مغلق'],
        ]);
    }

    public function reassign(Request $r, Campaign $campaign, DistributionAssignment $assignment, AssignmentService $svc)
    {
        $org = $this->allow($r, 'campaigns.view'); // fine-grained permissions are enforced by the service
        $this->own($r, $campaign);
        abort_unless($assignment->campaign_id === $campaign->id, 404);
        $d = $this->validateAr($r, [
            'center_id' => ['required', 'uuid', Rule::exists('centers', 'id')->where('organization_id', $org)],
            'reason' => ['required', 'string', 'max:500'],
        ], ['center_id' => 'المركز', 'reason' => 'السبب']);
        $svc->reassign($assignment, Center::findOrFail($d['center_id']), $d['reason'], $r->user());

        return back()->with('ok', 'تم تغيير المركز وتسجيل السبب.');
    }

    public function closeEntitlement(Request $r, Campaign $campaign, Entitlement $entitlement, EntitlementService $svc)
    {
        $this->allow($r, 'campaigns.view');
        $this->own($r, $campaign);
        abort_unless($entitlement->campaign_id === $campaign->id, 404);
        $d = $this->validateAr($r, ['reason' => ['required', 'string', 'max:500']], ['reason' => 'السبب']);
        $svc->close($entitlement, $d['reason'], $r->user());

        return back()->with('ok', 'تم إغلاق الاستحقاق. الكمية غير المسلّمة لم تُحسب كمسلّمة.');
    }
}
