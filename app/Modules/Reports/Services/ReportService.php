<?php

namespace App\Modules\Reports\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Inventory\Services\InventoryService;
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
    public function run(string $key, string $org, array $f = []): array
    {
        return match ($key) {
            'campaigns' => $this->campaigns($org),
            'delivery' => $this->delivery($org),
            'centers' => $this->centers($org, $f['campaign_id'] ?? null),
            'assistance' => $this->assistance($org, (string) ($f['national_id'] ?? '')),
            'stock' => $this->stock($org),
            'movements' => $this->movements($org, $f['from'] ?? null, $f['to'] ?? null),
            'imports' => $this->imports($org),
            'audit' => $this->audit($org, $f['action'] ?? null),
        };
    }

    private function campaigns(string $org): array
    {
        $rows = [];
        foreach (DB::table('campaigns')->where('organization_id', $org)->whereNull('deleted_at')->orderBy('created_at', 'desc')->get() as $c) {
            $s = DB::table('entitlements')->where('campaign_id', $c->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $total = $s->sum();
            $done = (int) ($s['complete'] ?? 0);
            $rows[] = [$c->code, $c->name, \App\Support\Labels::get(\App\Support\Labels::CAMPAIGN, $c->status), $total, $done, (int) ($s['partial'] ?? 0), (int) ($s['open'] ?? 0), (int) ($s['closed'] ?? 0), $total ? round($done * 100 / $total) . '%' : '-'];
        }

        return ['title' => 'أداء الحملات', 'columns' => ['الرمز', 'الحملة', 'الحالة', 'الاستحقاقات', 'مكتمل', 'جزئي', 'مفتوح', 'مغلق', 'نسبة الإنجاز'], 'rows' => $rows];
    }

    private function delivery(string $org): array
    {
        $rows = [];
        $q = DB::table('entitlement_items')->join('entitlements', 'entitlements.id', '=', 'entitlement_items.entitlement_id')
            ->join('campaigns', 'campaigns.id', '=', 'entitlements.campaign_id')->join('aid_types', 'aid_types.id', '=', 'entitlement_items.aid_type_id')
            ->where('entitlements.organization_id', $org)->get(['campaigns.name as campaign', 'aid_types.name as aid', 'aid_types.unit', 'entitlement_items.entitled_quantity as e', 'entitlement_items.delivered_quantity as d']);
        $agg = [];
        foreach ($q as $r) {
            $k = $r->campaign . '|' . $r->aid . '|' . $r->unit;
            $agg[$k][0] = ($agg[$k][0] ?? 0) + InventoryService::c($r->e);
            $agg[$k][1] = ($agg[$k][1] ?? 0) + InventoryService::c($r->d);
        }
        foreach ($agg as $k => [$e, $d]) {
            [$c, $a, $u] = explode('|', $k);
            $rows[] = [$c, $a, $u, InventoryService::d($e), InventoryService::d($d), InventoryService::d($e - $d)];
        }

        return ['title' => 'المساعدات المسلّمة وغير المسلّمة', 'columns' => ['الحملة', 'نوع المساعدة', 'الوحدة', 'المستحق', 'المسلّم', 'المتبقي'], 'rows' => $rows];
    }

    private function centers(string $org, ?string $campaignId): array
    {
        $q = DB::table('distribution_receipts')->join('centers', 'centers.id', '=', 'distribution_receipts.center_id')->where('distribution_receipts.organization_id', $org);
        if ($campaignId) {
            $q->where('distribution_receipts.campaign_id', $campaignId);
        }
        $rows = $q->selectRaw('centers.name as name, count(*) as n, sum(case when distribution_receipts.is_proxy then 1 else 0 end) as proxies')->groupBy('centers.name')->orderBy('centers.name')->get()
            ->map(fn ($r) => [$r->name, (int) $r->n, (int) $r->proxies])->all();

        return ['title' => 'أداء المراكز', 'columns' => ['المركز', 'عدد عمليات التسليم', 'منها استلام بالوكالة'], 'rows' => $rows];
    }

    private function assistance(string $org, string $nid): array
    {
        $rows = [];
        $b = $nid === '' ? null : DB::table('beneficiaries')->where('organization_id', $org)->where('national_id', preg_replace('/\s+/', '', $nid))->first();
        if ($b) {
            $households = DB::table('household_members')->where('beneficiary_id', $b->id)->pluck('household_id')->all();
            $ents = DB::table('entitlements')->where('organization_id', $org)->where(function ($q) use ($b, $households) {
                $q->where('beneficiary_id', $b->id);
                if ($households) {
                    $q->orWhereIn('household_id', $households);
                }
            })->pluck('id')->all();
            $rows = DB::table('entitlement_deliveries')->join('entitlement_items', 'entitlement_items.id', '=', 'entitlement_deliveries.entitlement_item_id')
                ->join('aid_types', 'aid_types.id', '=', 'entitlement_items.aid_type_id')->join('entitlements', 'entitlements.id', '=', 'entitlement_deliveries.entitlement_id')
                ->join('campaigns', 'campaigns.id', '=', 'entitlements.campaign_id')->whereIn('entitlement_deliveries.entitlement_id', $ents)
                ->orderBy('entitlement_deliveries.created_at')->get(['entitlement_deliveries.created_at as at', 'campaigns.name as c', 'aid_types.name as a', 'entitlement_deliveries.quantity as q'])
                ->map(fn ($r) => [substr((string) $r->at, 0, 16), $r->c, $r->a, $r->q])->all();
        }

        return ['title' => 'سجل مساعدات مستفيد', 'columns' => ['التاريخ', 'الحملة', 'المساعدة', 'الكمية'], 'rows' => $rows];
    }

    private function stock(string $org): array
    {
        $rows = DB::table('stock_batches')->join('stock_items', 'stock_items.id', '=', 'stock_batches.stock_item_id')->join('warehouses', 'warehouses.id', '=', 'stock_batches.warehouse_id')
            ->where('stock_batches.organization_id', $org)->where('stock_batches.quantity', '>', 0)->orderBy('warehouses.name')->orderBy('stock_items.name')->orderBy('stock_batches.expires_on')
            ->get(['warehouses.name as w', 'stock_items.name as i', 'stock_batches.batch_no as b', 'stock_batches.expires_on as e', 'stock_batches.quantity as q', 'stock_batches.status as s'])
            ->map(fn ($r) => [$r->w, $r->i, $r->b, $r->e ? substr((string) $r->e, 0, 10) : '-', \App\Support\Labels::qty($r->q), \App\Support\Labels::get(\App\Support\Labels::BATCH, $r->s)])->all();

        return ['title' => 'المخزون الحالي', 'columns' => ['المستودع', 'الصنف', 'الدفعة', 'الانتهاء', 'الكمية', 'الحالة'], 'rows' => $rows];
    }

    private function movements(string $org, ?string $from, ?string $to): array
    {
        $q = DB::table('stock_movements')->join('stock_items', 'stock_items.id', '=', 'stock_movements.stock_item_id')->join('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')
            ->join('stock_batches', 'stock_batches.id', '=', 'stock_movements.batch_id')->where('stock_movements.organization_id', $org);
        if ($from) {
            $q->where('stock_movements.created_at', '>=', $from . ' 00:00:00');
        }
        if ($to) {
            $q->where('stock_movements.created_at', '<=', $to . ' 23:59:59');
        }
        $rows = $q->orderByDesc('stock_movements.created_at')->limit(1000)
            ->get(['stock_movements.created_at as at', 'warehouses.name as w', 'stock_items.name as i', 'stock_batches.batch_no as b', 'stock_movements.type as t', 'stock_movements.quantity as q', 'stock_movements.reason as r'])
            ->map(fn ($r) => [substr((string) $r->at, 0, 16), $r->w, $r->i, $r->b, \App\Support\Labels::get(\App\Support\Labels::MOVEMENT, $r->t), \App\Support\Labels::qty($r->q), $r->r])->all();

        return ['title' => 'حركات المخزون', 'columns' => ['التاريخ', 'المستودع', 'الصنف', 'الدفعة', 'النوع', 'الكمية', 'السبب'], 'rows' => $rows];
    }

    private function imports(string $org): array
    {
        $rows = DB::table('import_batches')->where('organization_id', $org)->orderByDesc('created_at')->limit(500)->get()
            ->map(fn ($r) => [substr((string) $r->created_at, 0, 16), $r->file_name, \App\Support\Labels::get(\App\Support\Labels::IMPORT_TYPE, $r->type), \App\Support\Labels::get(\App\Support\Labels::IMPORT_STATUS, $r->status), $r->created_by, $r->counts])->all();

        return ['title' => 'تقرير الاستيراد', 'columns' => ['التاريخ', 'الملف', 'النوع', 'الحالة', 'المستخدم', 'النتائج'], 'rows' => $rows];
    }

    private function audit(string $org, ?string $action): array
    {
        $q = DB::table('audit_logs')->where('organization_id', $org);
        if ($action) {
            $q->where('action', 'like', $action . '%');
        }
        $rows = $q->orderByDesc('created_at')->limit(500)->get()
            ->map(fn ($r) => [substr((string) $r->created_at, 0, 16), $r->user_id, $r->action, $r->subject_type, $r->subject_id])->all();

        return ['title' => 'سجل التدقيق', 'columns' => ['التاريخ', 'المستخدم', 'الإجراء', 'النوع', 'المعرّف'], 'rows' => $rows];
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
            $w['campaigns'] = ['title' => 'الحملات', 'data' => DB::table('campaigns')->where('organization_id', $org)->whereNull('deleted_at')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->mapWithKeys(fn ($n, $s) => [\App\Support\Labels::get(\App\Support\Labels::CAMPAIGN, $s) => $n])->all()];
            $w['progress'] = ['title' => 'تقدّم التوزيع (الحملات النشطة)', 'rows' => DB::table('campaigns')->where('organization_id', $org)->where('status', 'active')->get()->map(function ($c) {
                $s = DB::table('entitlements')->where('campaign_id', $c->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

                return [$c->name, (int) ($s['complete'] ?? 0) . ' / ' . $s->sum()];
            })->all()];
        }
        if ($can('reports.view')) {
            $w['centers'] = ['title' => 'أداء المراكز (آخر 30 يوماً)', 'rows' => DB::table('distribution_receipts')->join('centers', 'centers.id', '=', 'distribution_receipts.center_id')
                ->where('distribution_receipts.organization_id', $org)->where('distribution_receipts.created_at', '>=', now()->subDays(30))
                ->selectRaw('centers.name as name, count(*) as n')->groupBy('centers.name')->orderByDesc('n')->limit(8)->get()->map(fn ($r) => [$r->name, (int) $r->n])->all()];
            $w['recent'] = ['title' => 'آخر عمليات التسليم', 'rows' => DB::table('distribution_receipts')->where('organization_id', $org)->orderByDesc('created_at')->limit(8)->get()
                ->map(fn ($r) => [substr((string) $r->created_at, 0, 16), $r->recipient_name])->all()];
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
