<?php

namespace App\Modules\Imports\Services;

use DateTimeInterface;
use Generator;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Helper\CellHelper;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use ZipArchive;

class Spreadsheet
{
    public static function read(string $path, bool $families = false): Generator
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'xlsx') {
            $stream = is_file($path) ? fopen($path, 'rb') : false;
            if (! is_resource($stream)) {
                throw ValidationException::withMessages(['file' => 'ملف الاستيراد غير متاح.']);
            }
            try {
                yield from Csv::read($stream);
            } finally {
                fclose($stream);
            }

            return;
        }
        self::checkArchive($path);
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $reader->open($path);
        try {
            $sheetIndex = 0;
            $familyWorkbook = false;
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheetIndex > 1 || ($sheetIndex === 1 && ! $familyWorkbook)) {
                    break;
                }
                $sheetKey = $sheetIndex === 0 ? 'beneficiaries' : 'children';
                $headers = null;
                $headerLabels = [];
                $headerLine = null;
                $preamble = false;
                $sheetName = mb_substr($sheet->getName(), 0, 100);
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = [];
                    $formulas = [];
                    foreach ($row->getCells() as $index => $cell) {
                        if ($cell instanceof FormulaCell) {
                            $values[$index] = '';
                            $field = FamilyWorkbook::header($headers[$index] ?? '');
                            if ($headers === null || $field !== 'serial_number') {
                                $column = CellHelper::getColumnLettersFromColumnIndex($index);
                                $formulas[] = ['sheet' => $sheetName, 'row' => $line, 'field' => $field,
                                    'label' => mb_substr($headerLabels[$index] ?? '', 0, 100), 'column' => $column, 'cell' => $column.$line];
                            }

                            continue;
                        }
                        $value = $cell->getValue();
                        $values[$index] = $value instanceof DateTimeInterface ? $value->format('Y-m-d') : (is_scalar($value) ? (string) $value : '');
                    }
                    if ($headers === null) {
                        if ($formulas) {
                            throw ValidationException::withMessages(['file' => WorkbookFormulaIssue::describe($formulas[0]).' '.__('اكتب عنوان العمود كنص ثابت في القالب.')]);
                        }
                        if (array_filter($values, 'strlen') === []) {
                            continue;
                        }
                        if ($families && $line === 1 && count(array_filter($values, 'strlen')) === 1 && str_starts_with($values[0] ?? '', 'OHON — ')) {
                            $preamble = true;

                            continue;
                        }
                        if ($preamble && $line === 2) {
                            continue;
                        }
                        $normalized = array_map([FamilyWorkbook::class, 'header'], $values);
                        if ($sheetIndex === 0) {
                            $familyWorkbook = $families && ($preamble || (
                                in_array('serial_number', $normalized, true) && in_array('father_national_id', $normalized, true)
                            ));
                        }
                        $headers = $familyWorkbook ? $normalized : array_map(static fn ($value) => strtolower(trim($value)), $values);
                        $headerLabels = array_map('trim', $values);
                        $headerLine = $line;
                        if ($familyWorkbook) {
                            $required = $sheetIndex === 0 ? FamilyWorkbook::LEGACY_MAIN : FamilyWorkbook::LEGACY_CHILDREN;
                            if (array_diff($required, $headers) || count($headers) !== count(array_unique($headers))) {
                                throw ValidationException::withMessages(['file' => 'أعمدة إحدى أوراق المصنف غير مطابقة للقالب الرسمي.']);
                            }
                        }
                        if ($sheetIndex === 0) {
                            yield $line => $headers;
                        }

                        continue;
                    }
                    $record = [];
                    foreach ($headers as $index => $header) {
                        $record[$header] = $values[$index] ?? '';
                    }
                    $hasData = false;
                    foreach ($record as $field => $value) {
                        if (trim($value) !== '' && FamilyWorkbook::header($field) !== 'serial_number') {
                            $hasData = true;
                            break;
                        }
                    }
                    if ($hasData || $formulas) {
                        $record['_sheet_name'] = $sheetName;
                        $record['_line'] = $line;
                        if ($formulas) {
                            $record['_formula_cells'] = $formulas;
                        }
                        if ($families) {
                            foreach ($row->getCells() as $index => $cell) {
                                $field = $headers[$index] ?? '';
                                if (! in_array($field, ['date_of_birth', 'national_id', ...array_keys(FamilyWorkbook::RELATIONS)], true)
                                    || $cell instanceof FormulaCell) {
                                    continue;
                                }
                                $value = $cell->getValue();
                                if ($value instanceof DateTimeInterface) {
                                    $record['_cell_types'][$field] = 'date';
                                } elseif (is_numeric($value) && ! is_string($value)) {
                                    $record['_cell_types'][$field] = 'number';
                                    if (is_finite((float) $value) && floor((float) $value) === (float) $value && abs($value) < 1e15) {
                                        $record[$field] = sprintf('%.0f', $value);
                                    }
                                } elseif (! is_string($value) && $value !== null) {
                                    $record['_cell_types'][$field] = 'invalid';
                                }
                            }
                            if ($options->SHOULD_USE_1904_DATES) {
                                $record['_date_1904'] = true;
                            }
                        }
                        if ($familyWorkbook) {
                            $record['serial_number'] = filled($record['serial_number'] ?? null) ? $record['serial_number'] : (string) ($line - $headerLine);
                            $record['_sheet'] = $sheetKey;
                        }
                        yield $sheetIndex * 1_048_576 + $line => $record;
                    }
                }
                $sheetIndex++;
                if (! $familyWorkbook) {
                    break;
                }
            }
        } finally {
            $reader->close();
        }
    }

    private static function checkArchive(string $path): void
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['file' => 'الملف ليس مصنف XLSX صالحًا.']);
        }
        try {
            $size = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $size += $archive->statIndex($index)['size'] ?? 0;
                if ($size > 160 * 1024 * 1024 || $archive->numFiles > 1000) {
                    throw ValidationException::withMessages(['file' => 'يتجاوز حجم ملف Excel بعد فك الضغط الحد المسموح.']);
                }
            }
        } finally {
            $archive->close();
        }
    }

    public static function outputXlsx(array $headers, iterable $rows): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ohon-xlsx-');
        if ($file === false) {
            throw new RuntimeException('Unable to create the export file.');
        }
        try {
            self::writeXlsx($file, $headers, $rows);
            readfile($file);
        } finally {
            unlink($file);
        }
    }

    public static function writeXlsx(string $file, array $headers, iterable $rows): void
    {
        $writer = new Writer;
        $writer->openToFile($file);
        try {
            $sheet = $writer->getCurrentSheet();
            foreach ($headers as $index => $name) {
                $sheet->setColumnWidth(max(16, min(38, mb_strlen((string) $name) + 8)), $index + 1);
            }
            $heading = WorkbookTemplate::headingStyle();
            $writer->addRow(Row::fromValues($headers, $heading)->setHeight(27));
            $last = 1;
            foreach ($rows as $row) {
                $last++;
                $writer->addRow(self::textRow($row));
            }
            if ($headers) {
                $sheet->setAutoFilter(new AutoFilter(0, 1, count($headers) - 1, $last));
            }
        } finally {
            $writer->close();
        }
    }

    private static function textRow(array $values): Row
    {
        return new Row(array_map(fn ($value) => new StringCell(Csv::safe($value), null), $values));
    }
}
