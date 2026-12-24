<?php

namespace App\Modules\Imports\Services;

use DOMDocument;
use DOMElement;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use ZipArchive;

class WorkbookTemplate
{
    private const XML = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const SERIAL_LAST = 2003;

    private const LAST = 100003;

    private const LISTS = "'_OHON_Lists'!";

    public function write(string $file, bool $english, array $geography, array $requiredFields = []): void
    {
        [$rows, $ranges] = $this->referenceData($english, $geography);
        $writer = new Writer;
        $writer->openToFile($file);
        try {
            $this->sheet($writer, $writer->getCurrentSheet(), $english, false, $requiredFields);
            $this->sheet($writer, $writer->addNewSheetAndMakeItCurrent(), $english, true, array_intersect($requiredFields, ['date_of_birth']));
            $writer->addNewSheetAndMakeItCurrent()->setName('_OHON_Lists')->setIsVisible(false);
            for ($i = 0; $i < max(array_map('count', $rows)); $i++) {
                $cells = array_map(fn ($column) => isset($column[$i])
                    ? new StringCell((string) $column[$i], null)
                    : new EmptyCell(null, null), $rows);
                $writer->addRow(new Row($cells));
            }
        } finally {
            $writer->close();
        }
        $this->amendWorkbook($file, $ranges);
    }

    private function sheet(Writer $writer, Sheet $sheet, bool $english, bool $children, array $requiredFields): void
    {
        $columns = $children ? FamilyWorkbook::CHILDREN : FamilyWorkbook::MAIN;
        $sheetName = $english ? ($children ? 'Children' : 'Beneficiaries') : ($children ? 'أبناء' : 'المستفيدون');
        $sheet->setName($sheetName)->setSheetView((new SheetView)->setRightToLeft(! $english)->setFreezeRow(4)->setShowGridLines(true));
        $sheet->setAutoFilter(new AutoFilter(0, 3, count($columns) - 1, self::LAST));
        $sheet->setPrintTitleRows('$1:$3');
        $sheet->setColumnWidthForRange(23, 1, count($columns));
        $sheet->setColumnWidth(16, 1);
        $sheet->setColumnWidth(34, 3);
        if (! $children) {
            $sheet->setColumnWidth(34, 9);
        }

        $heading = (new Style)->setFontName('Arial')->setFontBold()->setFontSize(19)->setFontColor('FFFFFF')->setBackgroundColor('134E4A');
        $note = (new Style)->setFontName('Arial')->setFontSize(11)->setFontColor('134E4A')->setBackgroundColor('ECFDF5')->setShouldWrapText();
        $writer->addRow(Row::fromValues(['OHON — '.$sheetName], $heading)->setHeight(33));
        $writer->addRow(Row::fromValues([$english
            ? 'Enter a full name in column C or use the Arabic and English columns at the end. Dark headers are required. Keep IDs as text. Use YYYY-MM-DD for dates.'
            : 'اكتب الاسم في العمود C أو استخدم عمودَي الاسم بالعربية والإنجليزية في آخر الورقة. العناوين الداكنة إلزامية. اكتب الهوية كنص والتاريخ بصيغة YYYY-MM-DD.'], $note)->setHeight(28));
        $required = self::headingStyle(true);
        $optional = self::headingStyle(false);
        $cells = array_map(fn ($key, $index) => new StringCell(
            FamilyWorkbook::LABELS[$key][$english ? 0 : 1], $index === 1 || in_array($key, $requiredFields, true) ? $required : $optional
        ), $columns, array_keys($columns));
        $writer->addRow((new Row($cells))->setHeight(32));
        for ($row = 4; $row <= self::SERIAL_LAST; $row++) {
            $writer->addRow(Row::fromValues([$row - 3]));
        }
    }

    public static function headingStyle(bool $required = true): Style
    {
        return (new Style)->setFontName('Arial')->setFontBold()->setFontSize(11)
            ->setFontColor($required ? 'FFFFFF' : '134E4A')->setBackgroundColor($required ? '0F766E' : 'CCFBF1')
            ->setCellAlignment(CellAlignment::CENTER)->setShouldWrapText()
            ->setBorder(new Border(new BorderPart(Border::BOTTOM, '94A3B8')));
    }

    private function referenceData(bool $english, array $geography): array
    {
        $columns = array_fill(0, 7, []);
        $columns[6] = $english ? ['Single', 'Married', 'Divorced', 'Widowed'] : ['أعزب', 'متزوج', 'مطلق', 'أرمل'];
        $ranges = ['OHON_EMPTY' => self::LISTS.'$I$1', 'OHON_STATUS' => self::LISTS.'$G$1:$G$4'];
        foreach ($geography as $city => $neighborhoods) {
            $number = count($columns[0]) + 1;
            $columns[0][] = (string) $city;
            $columns[1][] = $neighborhoods ? 'OHON_N'.$number : 'OHON_EMPTY';
            $columns[2][] = $neighborhoods ? 'OHON_M'.$number : 'OHON_EMPTY';
            if (! $neighborhoods) {
                continue;
            }
            $start = count($columns[3]) + 1;
            foreach ($neighborhoods as $neighborhood => $areas) {
                $row = count($columns[3]) + 1;
                $columns[3][] = (string) $neighborhood;
                $areaStart = count($columns[5]) + 1;
                $columns[4][] = $areas ? 'OHON_A'.$row : 'OHON_EMPTY';
                if ($areas) {
                    array_push($columns[5], ...$areas);
                    $end = count($columns[5]);
                    $ranges['OHON_A'.$row] = self::LISTS."\$F\${$areaStart}:\$F\${$end}";
                }
            }
            $end = count($columns[3]);
            $ranges['OHON_N'.$number] = self::LISTS."\$D\${$start}:\$D\${$end}";
            $ranges['OHON_M'.$number] = self::LISTS."\$D\${$start}:\$E\${$end}";
        }
        $end = count($columns[0]);
        $ranges['OHON_CITIES'] = $end ? self::LISTS."\$A\$1:\$A\${$end}" : $ranges['OHON_EMPTY'];
        $ranges['OHON_CMAP'] = $end ? self::LISTS."\$A\$1:\$C\${$end}" : $ranges['OHON_EMPTY'];

        return [$columns, $ranges];
    }

    private function amendWorkbook(string $file, array $ranges): void
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            throw new RuntimeException('Unable to add workbook dropdowns.');
        }
        try {
            $this->edit($zip, 'xl/workbook.xml', function (DOMElement $root) use ($ranges) {
                $names = $root->getElementsByTagNameNS(self::XML, 'definedNames')->item(0) ?? $this->element($root, 'definedNames');
                if (! $names->parentNode) {
                    $after = $root->getElementsByTagNameNS(self::XML, 'calcPr')->item(0);
                    $root->insertBefore($names, $after);
                }
                foreach ($ranges as $name => $location) {
                    $entry = $this->element($root, 'definedName', $location);
                    $entry->setAttribute('name', $name);
                    $names->appendChild($entry);
                }
            });
            $style = 0;
            $this->edit($zip, 'xl/styles.xml', function (DOMElement $root) use (&$style) {
                $formats = $root->getElementsByTagNameNS(self::XML, 'cellXfs')->item(0);
                $style = $formats->getElementsByTagNameNS(self::XML, 'xf')->length;
                $format = $this->element($root, 'xf');
                foreach (['numFmtId' => '49', 'fontId' => '0', 'fillId' => '0', 'borderId' => '0', 'xfId' => '0', 'applyNumberFormat' => '1'] as $key => $val) {
                    $format->setAttribute($key, $val);
                }
                $formats->appendChild($format);
                $formats->setAttribute('count', (string) ($style + 1));
            });
            foreach ([1 => [2, 5, 11, 12], 2 => [2, 5, 6]] as $index => $textColumns) {
                $this->edit($zip, "xl/worksheets/sheet{$index}.xml", function (DOMElement $sheet) use ($index, $textColumns, $style) {
                    $fields = $index === 1 ? FamilyWorkbook::MAIN : FamilyWorkbook::CHILDREN;
                    $last = chr(64 + count($fields));
                    $view = $sheet->getElementsByTagNameNS(self::XML, 'sheetView')->item(0);
                    $view->setAttribute('showZeros', $view->getAttribute('showZeroes'));
                    $view->removeAttribute('showZeroes');
                    $cols = $sheet->getElementsByTagNameNS(self::XML, 'cols')->item(0);
                    while ($cols->firstChild) {
                        $cols->removeChild($cols->firstChild);
                    }
                    for ($column = 1; $column <= count($fields); $column++) {
                        $col = $this->element($sheet, 'col');
                        $width = match ($column) {
                            1 => 16, 9 => 38, default => str_starts_with($fields[$column - 1], 'full_name') ? 34 : 23
                        };
                        foreach (['min' => $column, 'max' => $column, 'width' => $width, 'customWidth' => 1] as $key => $value) {
                            $col->setAttribute($key, (string) $value);
                        }
                        if (in_array($column, $textColumns, true)) {
                            $col->setAttribute('style', (string) $style);
                        }
                        $cols->appendChild($col);
                    }
                    $merges = $this->element($sheet, 'mergeCells');
                    $merges->setAttribute('count', '2');
                    foreach ([1, 2] as $row) {
                        $merge = $this->element($sheet, 'mergeCell');
                        $merge->setAttribute('ref', "A{$row}:{$last}{$row}");
                        $merges->appendChild($merge);
                    }
                    $next = $sheet->getElementsByTagNameNS(self::XML, 'pageMargins')->item(0)
                        ?? $sheet->getElementsByTagNameNS(self::XML, 'pageSetup')->item(0)
                        ?? $sheet->getElementsByTagNameNS(self::XML, 'headerFooter')->item(0)
                        ?? $sheet->getElementsByTagNameNS(self::XML, 'legacyDrawing')->item(0);
                    $sheet->insertBefore($merges, $next);
                    if ($index === 1) {
                        $validations = $this->validations($sheet);
                        $sheet->insertBefore($validations, $next);
                    }
                });
            }
        } finally {
            $zip->close();
        }
    }

    private function validations(DOMElement $sheet): DOMElement
    {
        // Escape the wildcard characters that VLOOKUP treats specially in an exact search.
        $city = 'SUBSTITUTE(SUBSTITUTE(SUBSTITUTE($F4,"~","~~"),"*","~*"),"?","~?")';
        $neighborhood = 'SUBSTITUTE(SUBSTITUTE(SUBSTITUTE($G4,"~","~~"),"*","~*"),"?","~?")';
        $map = [
            'D' => 'OHON_STATUS',
            'F' => 'OHON_CITIES',
            'G' => "INDIRECT(IFERROR(VLOOKUP({$city},OHON_CMAP,2,FALSE),\"OHON_EMPTY\"))",
            'H' => "INDIRECT(IFERROR(VLOOKUP({$neighborhood},INDIRECT(VLOOKUP({$city},OHON_CMAP,3,FALSE)),2,FALSE),\"OHON_EMPTY\"))",
        ];
        $root = $this->element($sheet, 'dataValidations');
        $root->setAttribute('count', (string) count($map));
        foreach ($map as $column => $formula) {
            $rule = $this->element($sheet, 'dataValidation');
            foreach (['type' => 'list', 'allowBlank' => '1', 'showDropDown' => '0', 'showErrorMessage' => '1',
                'errorStyle' => 'stop', 'sqref' => "{$column}4:{$column}".self::LAST] as $attribute => $value) {
                $rule->setAttribute($attribute, $value);
            }
            $rule->appendChild($this->element($sheet, 'formula1', $formula));
            $root->appendChild($rule);
        }

        return $root;
    }

    private function edit(ZipArchive $zip, string $path, callable $change): void
    {
        $doc = new DOMDocument;
        $xml = $zip->getFromName($path);
        if ($xml === false || ! $doc->loadXML($xml, LIBXML_NONET) || ! $doc->documentElement) {
            throw new RuntimeException("Unable to format {$path}.");
        }
        $change($doc->documentElement);
        if (! $zip->addFromString($path, $doc->saveXML())) {
            throw new RuntimeException("Unable to save {$path}.");
        }
    }

    private function element(DOMElement $root, string $name, string $value = ''): DOMElement
    {
        $element = $root->ownerDocument->createElementNS(self::XML, $name);
        if ($value !== '') {
            $element->appendChild($root->ownerDocument->createTextNode($value));
        }

        return $element;
    }
}
