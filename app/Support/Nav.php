<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Access\Services\AccessService;

/**
 * One place that says what the sidebar shows. Links are hidden when the user lacks every listed
 * permission. This only tidies the screen: the server still checks permission on every request.
 */
class Nav
{
    /** [group title, [[route, label, [any-of permissions] or null, route pattern for "active"]]] */
    private const ADMIN = [
        ['التوزيع', [['pos.select', 'نقطة التوزيع', ['distribution.deliver'], 'pos.*']]],
        ['المستفيدون', [
            ['admin.beneficiaries.index', 'المستفيدون', ['beneficiaries.view', 'beneficiaries.manage'], 'admin.beneficiaries.*'],
            ['admin.households.index', 'الأسر', ['households.manage', 'beneficiaries.view'], 'admin.households.*'],
        ]],
        ['الحملات', [
            ['admin.aid-types.index', 'أنواع المساعدة', ['campaigns.manage'], 'admin.aid-types.*'],
            ['admin.campaigns.index', 'الحملات', ['campaigns.view', 'campaigns.manage'], 'admin.campaigns.*'],
            ['admin.lists.index', 'القوائم المحفوظة', ['lists.manage'], 'admin.lists.*'],
            ['admin.approvals.index', 'الموافقات', null, 'admin.approvals.*'],
        ]],
        ['المخزون', [
            ['admin.inventory.index', 'المخزون', ['inventory.view', 'inventory.manage'], 'admin.inventory.index'],
            ['admin.inventory.movements', 'سجل الحركات', ['inventory.view'], 'admin.inventory.movements'],
        ]],
        ['البيانات', [
            ['admin.intake.edit', 'متطلبات البيانات', ['users.manage'], 'admin.intake.*'],
            ['admin.forms.index', 'النماذج', ['forms.manage'], 'admin.forms.*'],
            ['forms.index', 'النماذج المنشورة', null, 'forms.*'], ['incidents.index', 'البلاغات التشغيلية', null, 'incidents.*'],
            ['admin.imports.index', 'الاستيراد والتصدير', ['imports.manage'], 'admin.imports.*'],
            ['admin.exports.index', 'ملفات التصدير', ['beneficiaries.view', 'campaigns.view'], 'admin.exports.*'],
            ['admin.reports.index', 'التقارير', ['reports.view'], 'admin.reports.*'],
            ['admin.documents.index', 'الوثائق الرسمية', ['documents.manage'], 'admin.documents.*'],
        ]],
        ['الإدارة', [
            ['admin.organization.show', 'إعدادات المنظمة', ['users.manage'], 'admin.organization.*'],
            ['admin.geo.index', 'المراكز والمناطق', ['geo.manage'], 'admin.geo.*|admin.centers.*'],
            ['admin.users.index', 'الموظفون', ['users.manage'], 'admin.users.*'],
            ['admin.portal.index', 'طلبات البوابة', ['portal.review'], 'admin.portal.*'],
            ['admin.backups.index', 'النسخ الاحتياطي', ['backups.manage'], 'admin.backups.*'],
        ]],
    ];

    private const CENTER = [
        ['مركزي', [
            ['center.home', 'الرئيسية', null, 'center.home'],
            ['center.beneficiaries', 'المستفيدون', null, 'center.beneficiaries'],
            ['center.campaigns.index', 'حملات المركز', null, 'center.campaigns.*'],
            ['center.staff', 'الموظفون', null, 'center.staff'],
            ['center.stock', 'المخزون', null, 'center.stock'],
            ['admin.approvals.index', 'الموافقات', null, 'admin.approvals.*'],
            ['center.activity', 'سجل النشاط', null, 'center.activity'],
            ['center.settings', 'إعدادات المركز', null, 'center.settings'],
            ['center.exports.index', 'ملفات التصدير', null, 'center.exports.*'],
            ['forms.index', 'النماذج المنشورة', null, 'forms.*'], ['incidents.index', 'البلاغات التشغيلية', null, 'incidents.*'],
        ]],
        ['التوزيع', [['pos.select', 'نقطة التوزيع', null, 'pos.*']]],
    ];

    private const POS = [['التوزيع', [['pos.select', 'نقطة التوزيع', null, 'pos.*'], ['forms.index', 'النماذج المنشورة', null, 'forms.*'], ['incidents.index', 'البلاغات التشغيلية', null, 'incidents.*']]]];

    /** 'admin' | 'center' | 'pos' */
    public static function kind(User $u): string
    {
        if (Home::isOrgWide($u)) {
            return 'admin';
        }

        return Home::centerMembership($u) ? 'center' : 'pos';
    }

    public static function currentOrgId(User $u): ?string
    {
        return app(\App\Modules\Core\Services\CanonicalOrganization::class)->get()?->id;
    }

    public static function groups(User $u): array
    {
        $kind = self::kind($u);
        $defs = match ($kind) { 'admin' => self::ADMIN, 'center' => self::CENTER, default => self::POS };
        $org = self::currentOrgId($u);
        $acc = app(AccessService::class);
        $out = [];
        foreach ($defs as [$title, $links]) {
            $keep = [];
            foreach ($links as $l) {
                $ok = $l[2] === null || ($kind === 'admin' && $org && collect($l[2])->contains(fn ($p) => $acc->can($u, $org, $p)));
                // POS link for org-wide users needs the permission; center/pos kinds always show their own links.
                if ($kind !== 'admin') {
                    $ok = true;
                }
                if ($l[0] === 'admin.organization.show') {
                    $ok = $org && $acc->isOrganizationAdmin($u, $org);
                }
                if ($ok) {
                    $keep[] = ['route' => $l[0], 'label' => $l[1], 'match' => explode('|', $l[3])];
                }
            }
            if ($keep) {
                $out[] = ['title' => $title, 'links' => $keep];
            }
        }

        return $out;
    }

    public static function home(User $u): string
    {
        return match (self::kind($u)) { 'admin' => route('admin.dashboard'), 'center' => route('center.home'), default => route('pos.select') };
    }

    /** Breadcrumb trail for the current route: Home > group > page. */
    public static function crumbs(User $u, ?string $routeName): array
    {
        $trail = [['label' => 'الرئيسية', 'url' => self::home($u)]];
        if (! $routeName) {
            return $trail;
        }
        foreach (self::groups($u) as $g) {
            foreach ($g['links'] as $l) {
                foreach ($l['match'] as $pattern) {
                    if (\Illuminate\Support\Str::is($pattern, $routeName) && $l['route'] !== 'admin.dashboard' && $l['route'] !== 'center.home') {
                        if ($g['title'] !== $l['label']) {
                            $trail[] = ['label' => $g['title'], 'url' => null];
                        }
                        $trail[] = ['label' => $l['label'], 'url' => $l['route'] ? route($l['route']) : null];

                        return $trail;
                    }
                }
            }
        }

        return $trail;
    }
}
