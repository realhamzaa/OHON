<?php

namespace App\Modules\Imports\Services;

final class WorkbookFormulaIssue
{
    public const REPAIR = 'استبدل المعادلة في هذه الخلية بقيمة ثابتة ثم أعد رفع الملف.';

    public static function column(array $issue): string
    {
        $label = FamilyWorkbook::LABELS[$issue['field']][app()->isLocale('en') ? 0 : 1] ?? null;

        return $label ?? ($issue['label'] ?: $issue['column']);
    }

    public static function describe(array $issue): string
    {
        return __('ورقة «:sheet»، صف Excel :row، العمود «:column»، الخلية :cell. توجد معادلة في حقل بيانات.', [
            'sheet' => $issue['sheet'],
            'row' => $issue['row'],
            'column' => self::column($issue),
            'cell' => $issue['cell'],
        ]);
    }
}
