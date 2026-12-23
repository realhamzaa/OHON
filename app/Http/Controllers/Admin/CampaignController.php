<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Approvals\Services\OperationPolicies;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Campaigns\Models\AidType;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Campaigns\Services\EligibilityRules;
use App\Modules\Campaigns\Services\EligibilityService;
use App\Modules\Campaigns\Services\EntitlementService;
use App\Modules\Core\Models\Center;
use App\Modules\Distribution\Models\DistributionAssignment;
use App\Modules\Distribution\Models\DistributionReceipt;
use App\Modules\Distribution\Services\AssignmentService;
use App\Modules\Distribution\Services\CancelDelivery;
use App\Modules\Geo\Models\Area;
use App\Support\Labels;
use App\Support\OperationalDate;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CampaignController extends AdminController
{
    public const STATUS_AR = ['draft' => 'مسودة', 'preparing' => 'قيد التحضير', 'approved' => 'معتمدة', 'active' => 'نشطة', 'closed' => 'مغلقة', 'cancelled' => 'ملغاة'];

    public const NEXT = ['draft' => ['preparing'], 'preparing' => ['approved', 'draft'], 'approved' => ['active'], 'active' => ['closed'], 'closed' => [], 'cancelled' => []];

    public function __construct(private CampaignService $svc) {}

    public function index(Request $r)
    {
        $org = $this->allow($r, 'campaigns.view');

        $filters = $r->validate(['status' => ['nullable', Rule::in(Campaign::STATUSES)]]);
        $list = Campaign::where('organization_id', $org)
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->orderByDesc('created_at')->orderBy('id')->simplePaginate(25)->withQueryString();

        return view('admin.campaigns.index', ['list' => $list, 'statusAr' => self::STATUS_AR]);
    }

    public function store(Request $r)
    {
        $org = $this->allow($r, 'campaigns.manage');
        $d = $this->validateAr($r, [
            'name' => ['required', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('campaigns', 'code')->where('organization_id', $org)],
            'starts_on' => 'nullable|date_format:Y-m-d',
            'ends_on' => ['nullable', 'date_format:Y-m-d', Rule::when($r->filled('starts_on'), 'after_or_equal:starts_on')],
        ], ['name' => 'اسم الحملة', 'code' => 'رمز الحملة']);
        $result = app(OperationPolicies::class)->execute($org, 'campaign_create', $d, $r->user());
        if ($result['pending']) {
            return back()->with('ok', 'أُرسل الطلب للموافقة.');
        }
        $c = $result['result'];

        return redirect()->route('admin.campaigns.show', $c)->with('ok', 'تم إنشاء الحملة (مسودة).');
    }

    public function show(Request $r, Campaign $campaign)
    {
        $org = $this->allow($r, 'campaigns.view');
        $this->own($r, $campaign);
        $byStatus = Entitlement::where('campaign_id', $campaign->id)->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');
        $assigned = DistributionAssignment::where('campaign_id', $campaign->id)->count();
        $perCenter = DistributionAssignment::where('campaign_id', $campaign->id)->select('center_id', DB::raw('count(*) as n'))->groupBy('center_id')->pluck('n', 'center_id');

        $reservedStock = DB::table('stock_reservations')->where('organization_id', $org)->where('campaign_id', $campaign->id)
            ->where('status', 'active')->selectRaw('stock_item_id, sum(quantity) as quantity')->groupBy('stock_item_id')->pluck('quantity', 'stock_item_id');
        $distributedStock = DB::table('stock_movements as movement')->join('distribution_receipts as receipt',
            fn ($join) => $join->on(DB::raw('cast(receipt.id as varchar)'), '=', 'movement.reference_id'))
            ->where('receipt.organization_id', $org)->where('receipt.campaign_id', $campaign->id)->whereNull('receipt.cancelled_at')
            ->where('movement.reference_type', 'delivery')->where('movement.type', 'issue')
            ->selectRaw('movement.stock_item_id, -sum(movement.quantity) as quantity')->groupBy('movement.stock_item_id')->pluck('quantity', 'stock_item_id');

        $stockPlans = DB::table('campaign_stock_plans as plan')->join('campaign_aid_items as item', 'item.id', '=', 'plan.campaign_aid_item_id')
            ->join('stock_items as stock', 'stock.id', '=', 'plan.stock_item_id')->where('item.campaign_id', $campaign->id)
            ->get(['plan.*', 'stock.name', 'stock.name_en', 'stock.unit']);
        $plannedStock = $stockPlans->groupBy('stock_item_id')->map(fn ($plans) => $plans->sum('planned_quantity'));
        $stockIds = $plannedStock->keys()->merge($reservedStock->keys())->merge($distributedStock->keys())->unique();
        $stockTotals = DB::table('stock_items')->where('organization_id', $org)->whereIn('id', $stockIds)->orderBy('name')->get()
            ->each(function ($stock) use ($plannedStock) {
                $stock->planned = $plannedStock[$stock->id] ?? 0;
            });

        return view('admin.campaigns.show', [
            'stockTotals' => $stockTotals,
            'reservedStock' => $reservedStock, 'distributedStock' => $distributedStock,
            'c' => $campaign, 'statusAr' => self::STATUS_AR, 'next' => self::NEXT[$campaign->status],
            'items' => $campaign->items()->get(),
            'aidTypes' => AidType::where('organization_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'stockCatalog' => DB::table('stock_items')->where('organization_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'stockPlans' => $stockPlans->groupBy('campaign_aid_item_id'),
            'allTypes' => AidType::where('organization_id', $org)->get()->keyBy('id'),
            'areas' => Area::where('organization_id', $org)->orderBy('name')->get(),
            'availableCampaigns' => Campaign::where('organization_id', $org)->orderBy('name')->get(),
            'ruleLabels' => $this->ruleLabels($org),
            'centers' => Center::where('organization_id', $org)->get()->keyBy('id'),
            'byStatus' => $byStatus, 'entitlementCount' => $byStatus->sum(), 'assigned' => $assigned, 'perCenter' => $perCenter,
        ]);
    }

    public function storeAidType(Request $r)
    {
        $org = $this->allow($r, 'campaigns.manage');
        $d = $this->validateAr($r, [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('aid_types', 'code')->where('organization_id', $org)],
            'unit' => ['required', 'string', 'max:30'],
        ], ['name' => 'اسم نوع المساعدة', 'code' => 'الرمز', 'unit' => 'الوحدة']);
        $this->svc->createAidType($org, $d['name'], $d['code'] ?? null, $d['unit']);

        return back()->with('ok', 'تمت إضافة نوع المساعدة.');
    }

    public function dates(Request $request, Campaign $campaign)
    {
        $this->allow($request, 'campaigns.manage');
        $this->own($request, $campaign);
        $data = $request->validate([
            'starts_on' => 'present|nullable|date_format:Y-m-d',
            'ends_on' => ['present', 'nullable', 'date_format:Y-m-d', Rule::when($request->filled('starts_on'), 'after_or_equal:starts_on')],
        ]);
        $result = app(OperationPolicies::class)->execute($campaign->organization_id, 'campaign_edit',
            ['campaign_id' => $campaign->id, 'dates' => $data], $request->user());

        return back()->with('ok', $result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم حفظ تواريخ الحملة.');
    }

    public function receipts(Request $r, Campaign $campaign, AccessService $access)
    {
        $this->own($r, $campaign);
        abort_unless($access->isOrganizationAdmin($r->user(), $campaign->organization_id), 403);
        $dates = $r->validate([
            'receipt_id' => 'nullable|string|max:50', 'from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($r->filled('from'), 'after_or_equal:from')],
        ]);
        $filter = $dates['receipt_id'] ?? null;
        $start = isset($dates['from']) ? OperationalDate::utcBoundary($dates['from']) : null;
        $end = isset($dates['to']) ? OperationalDate::utcBoundary($dates['to'], nextDay: true) : null;
        $rows = DB::table('distribution_receipts as receipt')
            ->join('centers as center', 'center.id', '=', 'receipt.center_id')
            ->leftJoin('users as employee', 'employee.id', '=', 'receipt.recorded_by')
            ->leftJoin('users as canceller', 'canceller.id', '=', 'receipt.cancelled_by')
            ->where('receipt.organization_id', $campaign->organization_id)->where('receipt.campaign_id', $campaign->id)
            ->when($filter, fn ($query) => Str::isUuid($filter) ? $query->where('receipt.id', $filter) : $query->where('receipt.public_reference', $filter))
            ->when($start, fn ($query) => $query->where('receipt.created_at', '>=', $start))
            ->when($end, fn ($query) => $query->where('receipt.created_at', '<', $end))
            ->select('receipt.id', 'receipt.public_reference', 'receipt.recipient_name', 'receipt.created_at', 'receipt.cancelled_at', 'receipt.cancel_reason',
                'center.name as center', 'employee.name as employee', 'canceller.name as canceller')
            ->orderByDesc('receipt.created_at')->orderByDesc('receipt.id')->simplePaginate(25)->withQueryString();

        return view('admin.campaigns.receipts', ['campaign' => $campaign, 'receipts' => $rows, 'filter' => $filter, 'dates' => $dates]);
    }

    public function cancelReceipt(Request $r, Campaign $campaign, DistributionReceipt $receipt, CancelDelivery $service)
    {
        $this->own($r, $campaign);
        abort_unless($receipt->organization_id === $campaign->organization_id && $receipt->campaign_id === $campaign->id, 404);
        abort_unless(app(AccessService::class)->isOrganizationAdmin($r->user(), $campaign->organization_id), 403);
        $data = $this->validateAr($r, ['reason' => 'required|string|max:500', 'return_to_stock' => 'sometimes|boolean'], ['reason' => 'سبب الإلغاء']);
        $service->cancel($receipt, $r->user(), $data['reason'], $r->boolean('return_to_stock'));

        return back()->with('ok', 'أُلغي التسليم وحُفظ الإيصال الأصلي.');
    }

    public function setItem(Request $r, Campaign $campaign)
    {
        $org = $this->allow($r, 'campaigns.manage');
        $this->own($r, $campaign);
        if (is_array($r->input('stock_plan'))) {
            $r->merge(['stock_plan' => array_values(array_filter($r->input('stock_plan'), fn ($row) => ! is_array($row) || ! empty($row['stock_item_id'])))]);
        }
        $d = $this->validateAr($r, [
            'aid_type_id' => ['required', 'uuid', Rule::exists('aid_types', 'id')->where('organization_id', $org)->where('is_active', true)],
            'mode' => ['required', 'in:individual,household'],
            'base_quantity' => ['required', 'numeric', 'min:0'],
            'per_member_quantity' => ['nullable', 'numeric', 'min:0'],
            'area_ids' => ['nullable', 'array'],
            'area_ids.*' => ['uuid', Rule::exists('areas', 'id')->where('organization_id', $org)],
            'min_household_size' => ['nullable', 'integer', 'min:1'],
            'max_household_size' => ['nullable', 'integer', 'min:1', Rule::when($r->filled('min_household_size'), 'gte:min_household_size')],
            'stock_plan' => 'nullable|array|max:30',
            'stock_plan.*.stock_item_id' => ['required', 'uuid', 'distinct', Rule::exists('stock_items', 'id')->where('organization_id', $org)->where('is_active', true)],
            'stock_plan.*.planned_quantity' => 'required|numeric|min:0.01|max:9999999999|decimal:0,2',
            'stock_plan.*.units_per_entitlement' => 'required|numeric|min:0.01|max:9999999999|decimal:0,2',
            'rule_tree' => 'nullable|string|max:20000',

        ], ['aid_type_id' => 'نوع المساعدة', 'mode' => 'النمط', 'base_quantity' => 'الكمية الأساسية', 'per_member_quantity' => 'الكمية لكل فرد']);

        $rules = array_filter([
            'area_ids' => $d['area_ids'] ?? null,
            'min_household_size' => isset($d['min_household_size']) ? (int) $d['min_household_size'] : null,
            'max_household_size' => isset($d['max_household_size']) ? (int) $d['max_household_size'] : null,
            'requires_household' => $r->boolean('requires_household') ?: null,
        ], fn ($v) => $v !== null && $v !== []);

        if (! empty($d['rule_tree'])) {
            $rules['tree'] = app(EligibilityRules::class)->fromJson($org, $d['rule_tree']);
        }
        if (empty($d['stock_plan'])) {
            unset($d['stock_plan']);
        }
        unset($d['rule_tree']);
        $result = app(OperationPolicies::class)->execute($org, 'campaign_edit', $d + ['campaign_id' => $campaign->id, 'rules' => $rules ?: null], $r->user());

        return back()->with('ok', $result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم حفظ بند المساعدة.');
    }

    public function eligibility(Request $request, Campaign $campaign)
    {
        $org = $this->allow($request, 'campaigns.manage');
        $this->allow($request, 'beneficiaries.view');
        $this->own($request, $campaign);
        $data = $request->validate(['rule_tree' => 'nullable|string|max:20000', 'area_ids' => 'nullable|array', 'explain_national_id' => 'nullable|string|max:30', 'mode' => 'nullable|in:individual,household',
            'area_ids.*' => ['uuid', Rule::exists('areas', 'id')->where('organization_id', $org)], 'min_household_size' => 'nullable|integer|min:1',
            'max_household_size' => ['nullable', 'integer', 'min:1', Rule::when($request->filled('min_household_size'), 'gte:min_household_size')]]);
        $tree = isset($data['rule_tree']) ? app(EligibilityRules::class)->fromJson($org, $data['rule_tree']) : null;
        $rules = Arr::except($data, ['rule_tree', 'explain_national_id', 'mode']) + ['tree' => $tree, 'requires_household' => $request->boolean('requires_household')];
        $eligibility = app(EligibilityService::class);
        $total = 0;
        $sample = [];
        $mode = $data['mode'] ?? null;
        $seenHouseholds = [];
        $candidates = Beneficiary::where('organization_id', $org)->where('is_active', true)
            ->when($mode === 'individual', fn ($q) => $q->whereDoesntHave('currentMembership'))
            ->when($mode === 'household', fn ($q) => $q->whereHas('currentMembership')->with('currentMembership'));
        foreach ($candidates->lazyById(500) as $person) {
            $household = $mode === 'household' ? $person->currentMembership?->household_id : null;
            if (! isset($seenHouseholds[$household]) && $eligibility->isEligible($person, $rules)) {
                if ($household) {
                    $seenHouseholds[$household] = true;
                }
                $total++;
                if (count($sample) < 25) {
                    $sample[] = $person;
                }
            }
        }
        $ruleLabels = $this->ruleLabels($org);
        $lookup = ! empty($data['explain_national_id']);
        $selected = $lookup ? Beneficiary::where('organization_id', $org)->where('national_id',
            BeneficiaryService::normalizeNationalId($data['explain_national_id']))->first() : null;
        $modeMatches = ! $mode || ($selected?->currentMembership()->exists() === ($mode === 'household'));
        $eligible = $selected && $selected->is_active && $modeMatches && $eligibility->isEligible($selected, $rules);
        $checks = $selected && $tree ? app(EligibilityRules::class)->evaluate($selected, $tree) : null;

        return view('admin.campaigns.eligibility', compact('campaign', 'tree', 'total', 'sample', 'ruleLabels', 'lookup', 'selected', 'eligible', 'checks', 'mode', 'modeMatches'));
    }

    private function ruleLabels(string $org): array
    {
        $bool = [0 => __('لا'), 1 => __('نعم')];

        return [
            'gender' => ['female' => __('أنثى'), 'male' => __('ذكر')],
            'marital' => array_map('__', Labels::MARITAL),
            'area' => Area::where('organization_id', $org)->get()->mapWithKeys(fn ($item) => [$item->id => $item->displayName()])->all(),
            'previous_type' => AidType::where('organization_id', $org)->get()->mapWithKeys(fn ($item) => [$item->id => $item->displayName()])->all(),
            'previous_campaign' => Campaign::where('organization_id', $org)->pluck('name', 'id')->all(),
            'active' => $bool, 'head' => $bool, 'has_household' => $bool,
        ];
    }

    public function transition(Request $r, Campaign $campaign)
    {
        $d = $r->validate(['to' => ['required', 'in:'.implode(',', Campaign::STATUSES)], 'reason' => ['nullable', 'string', 'max:500']]);
        // approve/cancel are checked precisely inside the service (campaigns.approve / campaigns.cancel)
        $this->allow($r, in_array($d['to'], ['approved', 'cancelled'], true) ? 'campaigns.view' : 'campaigns.manage');
        $this->own($r, $campaign);
        $needed = match ($d['to']) {
            'approved' => 'campaigns.approve','cancelled' => 'campaigns.cancel',default => 'campaigns.manage'
        };
        if (! app(AccessService::class)->can($r->user(), $campaign->organization_id, $needed)) {
            throw ValidationException::withMessages(['permission' => __('لا تملك الصلاحية المطلوبة.')]);
        }
        $result = app(OperationPolicies::class)->execute($campaign->organization_id, 'campaign_publish', $d + ['campaign_id' => $campaign->id], $r->user());

        return back()->with('ok', $result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم تغيير حالة الحملة.');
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
        $d = $r->validate([
            'early_delivery' => 'sometimes|required|in:warn,block',
            'dates' => 'required_with:daily_capacity|array|min:1|max:60',
            'dates.*' => 'required|date_format:Y-m-d|distinct|after_or_equal:'.OperationalDate::today(),
            'daily_capacity' => 'required_with:dates|integer|min:1|max:100000',
        ]);
        $result = app(OperationPolicies::class)->execute($campaign->organization_id, 'distribution_event',
            $d + ['campaign_id' => $campaign->id], $r->user());
        if ($result['pending']) {
            return back()->with('ok', 'أُرسل الطلب للموافقة.');
        }
        $res = $result['result'];
        if (isset($res['policy_updated'])) {
            return back()->with('ok', __('تم حفظ سياسة التسليم المبكر.'));
        }
        if (isset($res['scheduled'])) {
            return back()->with('ok', __('تمت جدولة :scheduled. بلا موعد: :unscheduled. بلا مركز: :unassigned.', [
                'scheduled' => $res['scheduled'], 'unscheduled' => $res['unscheduled'], 'unassigned' => count($res['unassigned']),
            ]));
        }

        return back()->with('ok', "تم توزيع {$res['assigned']} استحقاق على المراكز، وبقي ".count($res['unassigned']).' بدون مركز (لا عنوان أو لا مركز افتراضي).');
    }

    /** Fixed distribution lists with reassignment and entitlement closing. */
    public function assignments(Request $r, Campaign $campaign)
    {
        $org = $this->allow($r, 'campaigns.view');
        $this->own($r, $campaign);
        $filters = $r->validate(['center' => 'nullable|uuid', 'q' => 'nullable|string|max:150', 'date' => 'nullable|date_format:Y-m-d',
            'schedule' => 'nullable|in:unscheduled']);
        $centerId = $filters['center'] ?? null;
        $term = trim($filters['q'] ?? '');
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
        $rows = DistributionAssignment::query()->join('entitlements as target', 'target.id', '=', 'distribution_assignments.entitlement_id')
            ->leftJoin('beneficiaries as person', 'person.id', '=', 'target.beneficiary_id')
            ->leftJoin('households as family', 'family.id', '=', 'target.household_id')
            ->where('distribution_assignments.organization_id', $org)->where('distribution_assignments.campaign_id', $campaign->id)
            ->when($centerId, fn ($q) => $q->where('distribution_assignments.center_id', $centerId))
            ->when(isset($filters['date']), fn ($q) => $q->where('distribution_assignments.scheduled_on', $filters['date']))
            ->when(isset($filters['schedule']) && ! isset($filters['date']), fn ($q) => $q->whereNull('distribution_assignments.scheduled_on'))
            ->when($term !== '', fn ($q) => $q->where(fn ($match) => $match
                ->whereRaw("lower(person.full_name) like ? escape '!'", [$like])
                ->orWhereRaw("lower(person.full_name_ar) like ? escape '!'", [$like])
                ->orWhereRaw("lower(person.full_name_en) like ? escape '!'", [$like])
                ->orWhereRaw("lower(person.national_id) like ? escape '!'", [$like])
                ->orWhereRaw("lower(family.code) like ? escape '!'", [$like])))
            ->orderByRaw('distribution_assignments.scheduled_on is null')->orderBy('distribution_assignments.scheduled_on')
            ->orderByRaw("coalesce(person.full_name, family.code, '')")->orderBy('distribution_assignments.id')
            ->simplePaginate(25, ['distribution_assignments.*'])->withQueryString();
        $ents = Entitlement::whereIn('id', $rows->pluck('entitlement_id'))->get()->keyBy('id');
        $bens = Beneficiary::whereIn('id', $ents->pluck('beneficiary_id')->filter())->get()->keyBy('id');
        $hhs = Household::whereIn('id', $ents->pluck('household_id')->filter())->get()->keyBy('id');
        $heads = HouseholdMember::with('beneficiary')->whereIn('household_id', $hhs->keys())->whereNull('left_at')->where('is_head', true)->get()->keyBy('household_id');

        $list = $rows->through(function ($a) use ($ents, $bens, $hhs, $heads) {
            $e = $ents[$a->entitlement_id];
            $label = $e->beneficiary_id
                ? ($bens->get($e->beneficiary_id)?->displayName() ?? '?').' · '.__('فرد')
                : __('الأسرة').' '.($hhs[$e->household_id]->code ?? '?').' · '.($heads->get($e->household_id)?->beneficiary?->displayName() ?? __('بدون رب أسرة'));

            return ['a' => $a, 'e' => $e, 'label' => $label];
        });

        return view('admin.campaigns.assignments', [
            'c' => $campaign, 'list' => $list, 'centers' => Center::where('organization_id', $org)->get(), 'centerId' => $centerId, 'term' => $term, 'date' => $filters['date'] ?? null, 'schedule' => $filters['schedule'] ?? null,
            'statusAr' => ['open' => 'مفتوح', 'partial' => 'جزئي', 'complete' => 'مكتمل', 'closed' => 'مغلق'],
        ]);
    }

    public function reassign(Request $r, Campaign $campaign, DistributionAssignment $assignment, AssignmentService $svc)
    {
        $org = $this->allow($r, 'campaigns.view'); // fine-grained permissions are enforced by the service
        $this->own($r, $campaign);
        abort_unless($assignment->campaign_id === $campaign->id, 404);
        $d = $this->validateAr($r, [
            'scheduled_on' => ['nullable', 'date_format:Y-m-d'],
            'center_id' => ['required', 'uuid', Rule::exists('centers', 'id')->where('organization_id', $org)->where('is_active', true)],
            'reason' => ['required', 'string', 'max:500'],
        ], ['center_id' => 'المركز', 'reason' => 'السبب']);
        $this->allow($r, 'assignments.reassign');
        $result = app(OperationPolicies::class)->execute($org, 'distribution_event', $d + ['campaign_id' => $campaign->id, 'assignment_id' => $assignment->id],
            $r->user(), $assignment->center_id, $d['reason']);

        return back()->with('ok', $result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم تحديث الحجز وتسجيل السبب.');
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
