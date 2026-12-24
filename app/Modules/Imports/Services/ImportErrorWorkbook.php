<?php

namespace App\Modules\Imports\Services;

use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

class ImportErrorWorkbook
{
    private const SECTIONS=[
        'invalid'=>'بيانات غير صالحة','duplicate'=>'هويات مكررة','existing'=>'تحديثات تحتاج موافقة',
        'missing'=>'قرابات ناقصة','ambiguous'=>'قرابات ملتبسة','geography'=>'مواقع غير مطابقة','other'=>'مراجعات أخرى',
    ];

    public function write(string $organization,string $batch,string $path): void
    {
        abort_unless(DB::table('import_batches')->where('organization_id',$organization)->where('id',$batch)->exists(),404);
        $writer=new Writer();
        $writer->openToFile($path);
        $sheets=[];
        $counts=array_fill_keys(array_keys(self::SECTIONS),3);
        $normal=(new Style())->setFontName('Arial')->setFontSize(10)->setShouldWrapText();
        $error=(new Style())->setFontName('Arial')->setFontSize(10)->setFontColor('9F1239')->setBackgroundColor('FFF1F2');
        $warning=(new Style())->setFontName('Arial')->setFontSize(10)->setFontColor('92400E')->setBackgroundColor('FFFBEB');
        try {
            foreach (self::SECTIONS as $key=>$title) {
                $sheet=$sheets ? $writer->addNewSheetAndMakeItCurrent() : $writer->getCurrentSheet();
                $sheet->setName($title)->setSheetView((new SheetView())->setRightToLeft(true)->setShowGridLines(true)->setFreezeRow(4));
                foreach ([19,12,14,19,30,23,19,53,54,18,31] as $index=>$width) {
                    $sheet->setColumnWidth($width,$index+1);
                }
                $writer->addRow(Row::fromValues([$title],(new Style())->setFontName('Arial')->setFontBold()->setFontSize(15)->setFontColor('134E4A')));
                $writer->addRow(Row::fromValues(['صحح القيم في ورقة Excel الأصلية ثم أعد المعاينة. استخدم رقم السطر لتحديد الموضع.'], $normal));
                $writer->addRow(Row::fromValues(['الورقة الأصلية','سطر Excel','الرقم التسلسلي','رقم الهوية','اسم المستفيد','الحقل',
                    'الفئة','التوضيح','التصحيح المقترح','الدرجة','القيمة المستوردة'],WorkbookTemplate::headingStyle()));
                $sheets[$key]=$sheet;
            }
            $rows=DB::table('import_rows')->where('import_batch_id',$batch)
                ->where(fn ($q)=>$q->whereIn('status',['invalid','duplicate_in_file','exists_diff','unmatched','needs_repair','review_match'])
                    ->orWhereNotNull('relationship_issue')->orWhereNotNull('mother_resolution'))
                ->lazyById(500,'line');
            foreach ($rows as $row) {
                $data=json_decode($row->data,true) ?: [];
                foreach ($this->issues($row,$data) as [$category,$field,$message,$correction,$severity]) {
                    $writer->setCurrentSheet($sheets[$category]);
                    $header=FamilyWorkbook::LABELS[$field][1] ?? $field;
                    $values=[$row->original_sheet ?: ($row->source_sheet==='children' ? 'أبناء' : ($row->source_sheet ? 'المستفيدون' : 'الملف')),
                        $row->source_line ?? $row->line,$row->serial_number,$row->national_id,
                        ($data['full_name'] ?? '') ?: (($data['full_name_ar'] ?? '') ?: ($data['full_name_en'] ?? '')),
                        $header,self::SECTIONS[$category],$message,$correction,$severity,$data['issues'][$field]['original'] ?? $data[$field] ?? ''];
                    $cells=[];
                    foreach ($values as $index=>$value) {
                        $style=$index===9 ? match($severity) {'خطأ'=>$error,'مراجعة'=>$warning,default=>$normal} : $normal;
                        $cells[]=new StringCell(mb_substr((string)$value,0,1000),$style);
                    }
                    $writer->addRow((new Row($cells))->setHeight(31));
                    $counts[$category]++;
                }
            }
            foreach ($sheets as $key=>$sheet) {
                $sheet->setAutoFilter(new AutoFilter(0,3,10,$counts[$key]));
            }
        } finally {
            $writer->close();
        }

        $this->fixViews($path,count($sheets));
    }

    private function issues(object $row,array $data): iterable
    {
        $message=(string)$row->message;
        if ($row->status==='duplicate_in_file') {
            yield ['duplicate','national_id',$message,'احتفظ بسطر واحد لكل هوية في المصنف.','خطأ'];
        } elseif ($row->status === 'needs_repair') {
            foreach ($data['issues'] ?? [] as $field => $issue) {
                yield ['invalid',$field,__($issue['reason']),implode(' / ', $issue['options'] ?? []),'مراجعة'];
            }
        } elseif ($row->status === 'review_match') {
            yield ['other','national_id','مطابقة محتملة مع هوية مختلفة.','افتح المقارنة في معاينة OHON.','مراجعة'];
        } elseif ($row->status==='exists_diff') {
            $diff=json_decode($row->diff ?? '{}',true) ?: [];
            foreach (array_keys($diff ?: ['البيانات'=>null]) as $field) {
                yield ['existing',$field,$message,'راجع القيمة الجديدة في المعاينة ووافق على تعديل السطر إذا كانت صحيحة.','مراجعة'];
            }
        } elseif (in_array($row->status,['invalid','unmatched'],true)) {
            if (!empty($data['formula_cells'])) {
                foreach ($data['formula_cells'] as $issue) {
                    yield ['invalid',$issue['field'],WorkbookFormulaIssue::describe($issue),__(WorkbookFormulaIssue::REPAIR),'خطأ'];
                }
            } elseif (!empty($data['geography_review'])) {
                yield ['geography','city',$message,'اختر المدينة ثم الحي ثم المنطقة من قالب حديث لـ OHON.','خطأ'];
            } else {
                [$field,$suggestion]=match(true) {
                    str_contains($message,'تاريخ')=>['date_of_birth','أدخل تاريخًا صحيحًا بصيغة YYYY-MM-DD.'],
                    str_contains($message,'التسلسلي')=>['serial_number','استخدم الترقيم التلقائي للصفوف في القالب.'],
                    str_contains($message,'الجوال')=>['phone','اكتب رقم الهاتف دون حروف.'],
                    str_contains($message,'الاسم')=>['full_name','أدخل الاسم الكامل.'],
                    str_contains($message,'اجتماعية')=>['marital_status','اختر الحالة الاجتماعية من القائمة.'],
                    str_contains($message,'هوية')=>['national_id','تحقق من رقم الهوية والصقه كنص للحفاظ على الأصفار الأولى.'],
                    default=>['البيانات','راجع القيم في سطر Excel الموضح وأعد المعاينة.'],
                };
                yield ['invalid',$field,$message,$suggestion,'خطأ'];
            }
        }

        foreach (explode("\n",(string)$row->relationship_issue) as $warning) {
            if ($warning==='') {
                continue;
            }
            $ambiguous=str_contains($warning,'أكثر من') || str_contains($warning,'تعارض') || str_contains($warning,'مختلفة') || str_contains($warning,'حلقة');
            $mother=str_contains($warning,'الأم');
            yield [$ambiguous ? 'ambiguous' : 'missing',$mother ? 'mother_national_id' : 'القرابة',$warning,
                $mother ? 'أدخل هوية الأم الصحيحة صراحةً.' : 'تحقق من هوية القريب وسجله وعلاقته في OHON.','مراجعة'];
        }
        if ($row->mother_resolution && !str_contains((string)$row->relationship_issue,$row->mother_resolution)) {
            yield ['other','mother_national_id',$row->mother_resolution,'راجع طريقة مطابقة صلة الأم قبل اعتماد الدفعة.','معلومة'];
        }
    }

    /** OpenSpout writes showZeroes, whereas SpreadsheetML calls the same attribute showZeros. */
    private function fixViews(string $file,int $total): void
    {
        $zip=new ZipArchive();
        if ($zip->open($file)!==true) {
            throw new RuntimeException('Unable to finalize error workbook.');
        }
        $paths=[];
        try {
            for ($index=1;$index<=$total;$index++) {
                $part="xl/worksheets/sheet{$index}.xml";
                $input=$zip->getStream($part);
                $tmp=tempnam(sys_get_temp_dir(),'ohon-sheet-');
                if (!$input || $tmp===false) {
                    throw new RuntimeException('Unable to read spreadsheet part.');
                }
                $paths[]=$tmp;
                $output=fopen($tmp,'wb');
                if (!$output) {
                    fclose($input);
                    throw new RuntimeException('Unable to open spreadsheet part.');
                }
                fwrite($output,str_replace('showZeroes=','showZeros=',fread($input,8192)));
                stream_copy_to_stream($input,$output);
                fclose($input);
                fclose($output);
                if (!$zip->addFile($tmp,$part)) {
                    throw new RuntimeException('Unable to prepare spreadsheet part.');
                }
            }
        } finally {
            $zip->close();
            foreach ($paths as $path) {
                unlink($path);
            }
        }
    }
}
