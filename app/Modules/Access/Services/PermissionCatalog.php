<?php

namespace App\Modules\Access\Services;

class PermissionCatalog
{
    public const ALL = [
        'forms.manage', 'forms.review', 'incidents.manage', 'approvals.supervise',
        'campaigns.approve', 'campaigns.cancel',
        'entitlements.close',
        'assignments.reassign', 'assignments.reassign_after_approval',
        'distribution.deliver',
        'users.manage',
        'beneficiaries.view', 'beneficiaries.manage', 'households.manage', 'geo.manage',
        'campaigns.view', 'campaigns.manage',
        'inventory.view', 'inventory.manage', 'approvals.decide', 'approvals.self_approve', 'imports.manage', 'lists.manage', 'reports.view',
        'center.manage', 'inventory.all_warehouses', 'documents.manage', 'backups.manage', 'backups.restore', 'portal.review',
    ];

    /** Arabic labels for every permission code (codes stay the stored values). */
    public const LABELS = [
        'campaigns.approve' => 'اعتماد الحملات',
        'campaigns.cancel' => 'إلغاء الحملات',
        'entitlements.close' => 'إغلاق الاستحقاقات',
        'assignments.reassign' => 'إعادة تعيين التوزيع',
        'assignments.reassign_after_approval' => 'إعادة التعيين بعد الاعتماد',
        'forms.manage' => 'إدارة النماذج', 'forms.review' => 'مراجعة إجابات النماذج', 'incidents.manage' => 'إدارة البلاغات التشغيلية',
        'distribution.deliver' => 'تسليم المساعدات',
        'users.manage' => 'إدارة المستخدمين',
        'beneficiaries.view' => 'عرض المستفيدين',
        'beneficiaries.manage' => 'إدارة المستفيدين',
        'households.manage' => 'إدارة الأسر',
        'geo.manage' => 'إدارة المناطق والمراكز',
        'campaigns.view' => 'عرض الحملات',
        'campaigns.manage' => 'إدارة الحملات',
        'inventory.view' => 'عرض المخزون',
        'inventory.manage' => 'إدارة المخزون',
        'approvals.supervise' => 'اعتماد المشرف',
        'approvals.decide' => 'اتخاذ قرار الموافقة',
        'approvals.self_approve' => 'الموافقة على طلباته بنفسه',
        'imports.manage' => 'استيراد وتصدير البيانات',
        'lists.manage' => 'إدارة قوائم التوزيع',
        'reports.view' => 'عرض التقارير',
        'inventory.all_warehouses' => 'رؤية كل مستودعات المنظمة',
        'center.manage' => 'إدارة مركز توزيع واحد (موظفوه ومستفيدوه ومخزونه)',
        'documents.manage' => 'إصدار وإلغاء الوثائق الرسمية',
        'backups.manage' => 'النسخ الاحتياطي (إنشاء وتنزيل وفحص)',
        'backups.restore' => 'استعادة نسخة احتياطية',
        'portal.review' => 'مراجعة طلبات بوابة المستفيدين',
    ];

    public static function label(string $code): string
    {
        return \App\Support\LocalizedText::display(self::LABELS[$code] ?? $code);
    }
}
