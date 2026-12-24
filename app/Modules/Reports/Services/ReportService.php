<?php

namespace App\Modules\Reports\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Distribution\Services\AssistanceHistory;
use App\Modules\Inventory\Services\InventoryService;
use App\Support\Labels;
use App\Support\OperationalDate;
use Illuminate\Support\Facades\DB;

class ReportService
{
    public const REPORTS = [
        'campaigns' => ['title' => 'أداء الحملات', 'perm' => 'reports.view'],
        'delivery' => ['title' => 'المساعدات المسلّمة وغير المسلّمة', 'perm' => 'reports.view'],
        'centers' => ['title' => 'أداء المراكز', 'perm' => 'reports.view'],
        'assistance' => ['title' => 'سجل مساعدات مستفيد', 'perm' => 'reports.view'],
        'stock' => ['title' => 'المخزون الحالي', 'perm' => 'inventory.view'],
        'movements' => ['title' => 'حركات المخزون', 'perm' => 'inventory.view'],
        'imports' => ['title' => 'تقرير الاستيراد', 'perm' => 'imports.manage'],
        'audit' => ['title' => 'سجل التدقيق', 'perm' => 'reports.view'],
    ];

    /** @return array{title:string,columns:string[],rows:array} */
    public function run(string $key, string $org, array $f = [], bool $export = false): array
    {
        return match ($key) {
            'campaigns' => $this->campaigns($org),
            'delivery' => $this->delivery($org),
            'centers' => $this->centers($org, $f['campaign_id'] ?? null, $f['area_id'] ?? null),
            'assistance' => $this->assistance($org, (string) ($f['national_id'] ?? '')),
            'stock' => $this->stock($org, $f['_warehouses'] ?? null),
            'movements' => $this->movements($org, $f['from'] ?? null, $f['to'] ?? null, $f['_warehouses'] ?? null, $export),
            'imports' => $this->imports($org, $export),
            'audit' => $this->audit($org, $f['action'] ?? null, $export),
        };
    }

    private function campaigns(string $org): array
    {
        $rows = [];
        foreach (DB::table('campaigns')->where('organization_id', $org)->whereNull('deleted_at')->orderBy('created_at', 'desc')->get() as $c) {
            $s = DB::table('entitlements')->where('campaign_id', $c->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $total = $s->sum();
            $done = (int) ($s['complete'] ?? 0);
            $rows[] = [$c->code, $c->name, Labels::get(Labels::CAMPAIGN, $c->status), $total, $done, (int) ($s['partial'] ?? 0), (int) ($s['open'] ?? 0), (int) ($s['closed'] ?? 0), $total ? round($done * 100 / $total).'%' : '-'];
        }

        return ['title' => 'أداء الحملات', 'columns' => ['الرمز', 'الحملة', 'الحالة', 'الاستحقاقات', 'مكتمل', 'جزئي', 'مفتوح', 'مغلق', 'نسبة الإنجاز'], 'rows' => $rows];
    }

    private function delivery(string $org): array
    {
        $rows = DB::table('entitlement_items')->join('entitlements', 'entitlements.id', '=', 'entitlement_items.entitlement_id')
            ->join('campaigns', 'campaigns.id', '=', 'entitlements.campaign_id')
            ->join('aid_types', 'aid_types.id', '=', 'entitlement_items.aid_type_id')
            ->where('entitlements.organization_id', $org)
            ->selectRaw('campaigns.name as campaign, aid_types.name as aid, aid_types.name_en as aid_en, aid_types.unit, sum(entitlement_items.entitled_quantity) as entitled, sum(entitlement_items.delivered_quantity) as delivered')
            ->groupBy('campaigns.id', 'campaigns.name', 'aid_types.id', 'aid_types.name', 'aid_types.name_en', 'aid_types.unit')->orderBy('campaigns.name')->orderBy('aid_types.name')->get()
            ->map(function ($row) {
                $entitled = InventoryService::c($row->entitled);
                $delivered = InventoryService::c($row->delivered);

                return [$row->campaign, app()->isLocale('en') ? ($row->aid_en ?: $row->aid) : $row->aid, $row->unit, InventoryService::d($entitled),
                    InventoryService::d($delivered), InventoryService::d($entitled - $delivered)];
            })->all();

        return ['title' => 'المساعدات المسلّمة وغير المسلّمة', 'columns' => ['الحملة', 'نوع المساعدة', 'الوحدة', 'المستحق', 'المسلّم', 'المتبقي'], 'rows' => $rows];
    }

    private function centers(string $org, ?string $campaignId, ?string $areaId): array
    {
        $q = DB::table('distribution_receipts')->join('centers', 'centers.id', '=', 'distribution_receipts.center_id')
            ->leftJoin('areas', 'areas.id', '=', 'centers.area_id')
            ->where('distribution_receipts.organization_id', $org)->whereNull('distribution_receipts.cancelled_at')
            ->when($areaId, fn ($query) => $query->where('centers.area_id', $areaId));
        if ($campaignId) {
            $q->where('distribution_receipts.campaign_id', $campaignId);
        }
        $rows = $q->selectRaw('centers.name as name, areas.name as area, areas.name_en as area_en, count(*) as n, sum(case when distribution_receipts.is_proxy then 1 else 0 end) as proxies')
            ->groupBy('centers.id', 'centers.name', 'areas.name', 'areas.name_en')->orderBy('centers.name')->get()
            ->map(fn ($r) => [$r->name, (int) $r->n, (int) $r->proxies, (app()->isLocale('en') ? ($r->area_en ?: $r->area) : $r->area) ?? '—'])->all();

        return ['title' => 'أداء المراكز', 'columns' => ['المركز', 'عدد عمليات التسليم', 'منها استلام بالوكالة', 'موقع المركز'], 'rows' => $rows];
    }

    private function assistance(string $org, string $nid): array
    {
        $rows = [];
        $b = $nid === '' ? null : DB::table('beneficiaries')->where('organization_id', $org)->where('national_id', preg_replace('/\s+/', '', $nid))->first();
        if ($b) {
            $rows = (new AssistanceHistory)->forPerson($org, $b->id)
                ->join('aid_types as aid', 'aid.id', '=', 'item.aid_type_id')
                ->join('campaigns as campaign', 'campaign.id', '=', 'e.campaign_id')
                ->orderBy('d.created_at')->orderBy('d.id')
                ->get(['d.created_at as at', 'campaign.name as c', 'aid.name as a', 'aid.name_en as a_en', 'd.quantity as q'])
                ->map(fn ($r) => [substr((string) $r->at, 0, 16), $r->c, app()->isLocale('en') ? ($r->a_en ?: $r->a) : $r->a, $r->q])->all();
        }

        return ['title' => 'سجل مساعدات مستفيد', 'columns' => ['التاريخ', 'الحملة', 'المساعدة', 'الكمية'], 'rows' => $rows];
    }

    private function stock(string $org, ?array $wids = null): array
    {
        $rows = DB::table('stock_batches')->join('stock_items', 'stock_items.id', '=', 'stock_batches.stock_item_id')->join('warehouses', 'warehouses.id', '=', 'stock_batches.warehouse_id')
            ->where('stock_batches.organization_id', $org)->where('stock_batches.quantity', '>', 0)->when($wids !== null, fn ($q) => $q->whereIn('stock_batches.warehouse_id', $wids))->orderBy('warehouses.name')->orderBy('stock_items.name')->orderBy('stock_batches.expires_on')
            ->get(['warehouses.name as w', 'stock_items.name as i', 'stock_batches.batch_no as b', 'stock_batches.expires_on as e', 'stock_batches.quantity as q', 'stock_batches.status as s'])
            ->map(fn ($r) => [$r->w, $r->i, $r->b, $r->e ? substr((string) $r->e, 0, 10) : '-', Labels::qty($r->q), Labels::get(Labels::BATCH, $r->s)])->all();

        return ['title' => 'المخزون الحالي', 'columns' => ['المستودع', 'الصنف', 'الدفعة', 'الانتهاء', 'الكمية', 'الحالة'], 'rows' => $rows];
    }

    private function movements(string $org, ?string $from, ?string $to, ?array $wids, bool $export): array
    {
        $q = DB::table('stock_movements')->join('stock_items', 'stock_items.id', '=', 'stock_movements.stock_item_id')->join('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')
            ->join('stock_batches', 'stock_batches.id', '=', 'stock_movements.batch_id')->where('stock_movements.organization_id', $org)->when($wids !== null, fn ($q) => $q->whereIn('stock_movements.warehouse_id', $wids));
        if ($from) {
            $q->where('stock_movements.created_at', '>=', OperationalDate::utcBoundary($from));
        }
        if ($to) {
            $q->where('stock_movements.created_at', '<', OperationalDate::utcBoundary($to, nextDay: true));
        }
        $rows = $q->orderByDesc('stock_movements.created_at')->orderByDesc('stock_movements.id')
            ->select(['stock_movements.created_at as at', 'warehouses.name as w', 'stock_items.name as i', 'stock_batches.batch_no as b', 'stock_movements.type as t', 'stock_movements.quantity as q', 'stock_movements.reason as r', 'stock_movements.public_reference as ref', 'stock_movements.received_on as received'])->lazy(500)
            ->map(fn ($r) => [substr((string) $r->at, 0, 16), $r->w, $r->i, $r->b, Labels::get(Labels::MOVEMENT, $r->t), Labels::qty($r->q), $r->r, $r->ref, $r->received]);

        return ['title' => 'حركات المخزون', 'columns' => ['التاريخ', 'المستودع', 'الصنف', 'الدفعة', 'النوع', 'الكمية', 'السبب', 'مرجع الحركة', 'تاريخ الاستلام'], 'rows' => $export ? $rows : $rows->take(1000)->all()];
    }

    private function imports(string $org, bool $export): array
    {
        $rows = DB::table('import_batches')->where('organization_id', $org)->orderByDesc('created_at')->orderByDesc('id')->lazy(500)
            ->map(fn ($r) => [substr((string) $r->created_at, 0, 16), $r->file_name, Labels::get(Labels::IMPORT_TYPE, $r->type), Labels::get(Labels::IMPORT_STATUS, $r->status), $r->created_by, $r->counts]);

        return ['title' => 'تقرير الاستيراد', 'columns' => ['التاريخ', 'الملف', 'النوع', 'الحالة', 'المستخدم', 'النتائج'], 'rows' => $export ? $rows : $rows->take(500)->all()];
    }

    private function audit(string $org, ?string $action, bool $export): array
    {
        $q = DB::table('audit_logs')->where('organization_id', $org);
        if ($action) {
            $q->where('action', 'like', $action.'%');
        }
        $rows = $q->orderByDesc('created_at')->orderByDesc('id')->lazy(500)
            ->map(fn ($r) => [substr((string) $r->created_at, 0, 16), $r->user_id, $r->action, $r->subject_type, $r->subject_id]);

        return ['title' => 'سجل التدقيق', 'columns' => ['التاريخ', 'المستخدم', 'الإجراء', 'النوع', 'المعرّف'], 'rows' => $export ? $rows : $rows->take(500)->all()];
    }

    /** Dashboard widgets the user may see. Each: title + data. */
    public function dashboard(string $org, User $u): array
    {
        $can = fn (string $p) => app(AccessService::class)->can($u, $org, $p);
        $w = [];

        if ($can('beneficiaries.view')) {
            $w['beneficiaries'] = ['title' => 'المستفيدون', 'data' => [
                'المستفيدون' => DB::table('beneficiaries')->where('organization_id', $org)->whereNull('deleted_at')->count(),
                'النشطون' => DB::table('beneficiaries')->where('organization_id', $org)->whereNull('deleted_at')->where('is_active', true)->count(),
                'الأسر' => DB::table('households')->where('organization_id', $org)->whereNull('deleted_at')->count(),
            ]];
        }
        if ($can('campaigns.view')) {
            $w['campaigns'] = ['title' => 'الحملات', 'data' => DB::table('campaigns')->where('organization_id', $org)->whereNull('deleted_at')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->mapWithKeys(fn ($n, $s) => [Labels::get(Labels::CAMPAIGN, $s) => $n])->all()];
            $w['progress'] = ['title' => 'تقدّم التوزيع (الحملات النشطة)', 'rows' => DB::table('campaigns')->where('organization_id', $org)->where('status', 'active')->get()->map(function ($c) {
                $s = DB::table('entitlements')->where('campaign_id', $c->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

                return [$c->name, (int) ($s['complete'] ?? 0).' / '.$s->sum()];
            })->all()];
        }
        if ($can('reports.view')) {
            $w['centers'] = ['title' => 'أداء المراكز (آخر 30 يوماً)', 'rows' => DB::table('distribution_receipts')->join('centers', 'centers.id', '=', 'distribution_receipts.center_id')
                ->where('distribution_receipts.organization_id', $org)->whereNull('distribution_receipts.cancelled_at')->where('distribution_receipts.created_at', '>=', now()->subDays(30))
                ->selectRaw('centers.name as name, count(*) as n')->groupBy('centers.name')->orderByDesc('n')->limit(8)->get()->map(fn ($r) => [$r->name, (int) $r->n])->all()];
            $w['recent'] = ['title' => 'آخر عمليات التسليم', 'rows' => DB::table('distribution_receipts')->where('organization_id', $org)->whereNull('cancelled_at')->orderByDesc('created_at')->limit(8)->get()
                ->map(fn ($r) => [substr((string) $r->created_at, 0, 16), $r->recipient_name])->all()];
            $w['activity'] = ['title' => 'آخر الأنشطة', 'rows' => DB::table('audit_logs')->where('organization_id', $org)
                ->orderByDesc('created_at')->orderByDesc('id')->limit(6)->get(['action', 'created_at'])
                ->map(fn ($r) => [Labels::action($r->action), substr((string) $r->created_at, 0, 16)])->all()];
        }
        if ($can('inventory.view')) {
            $inv = app(InventoryService::class);
            $w['inventory'] = ['title' => 'المخزون', 'data' => [
                'أصناف منخفضة' => count($inv->lowStock($org)),
                'دفعات تقترب من الانتهاء' => $inv->expiring($org)->count(),
                'المستودعات' => DB::table('warehouses')->where('organization_id', $org)->count(),
            ]];
        }
        if ($can('approvals.decide')) {
            $w['approvals'] = ['title' => 'موافقات بانتظارك', 'data' => ['قيد الانتظار' => DB::table('approval_requests')->where('organization_id', $org)->where('status', 'pending')->count()]];
        }
        $w['notifications'] = ['title' => 'الإشعارات', 'data' => ['غير مقروءة' => DB::table('ohon_notifications')->where('user_id', $u->id)->where('organization_id', $org)->whereNull('read_at')->count()]];

        return $w;
    }

    public function hiddenWidgets(User $u): array
    {
        $v = DB::table('user_preferences')->where('user_id', $u->id)->where('key', 'hidden_widgets')->value('value');

        return $v ? (json_decode($v, true) ?: []) : [];
    }

    public function setHiddenWidgets(User $u, array $hidden): void
    {
        DB::table('user_preferences')->updateOrInsert(['user_id' => $u->id, 'key' => 'hidden_widgets'], ['value' => json_encode(array_values($hidden))]);
    }
}
