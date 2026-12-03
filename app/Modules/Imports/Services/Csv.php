<?php

namespace App\Modules\Imports\Services;

/** Minimal CSV read/write. Files open directly in Excel (UTF-8 with BOM). */
class Csv
{
    /** Neutralise spreadsheet formulas in exported text. */
    public static function safe(mixed $v): string
    {
        $s = (string) $v;

        return $s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($s) ? "'" . $s : $s;
    }

    public static function build(array $header, iterable $rows): string
    {
        $f = fopen('php://temp', 'w+');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, array_map([self::class, 'safe'], $header));
        foreach ($rows as $row) {
            fputcsv($f, array_map([self::class, 'safe'], (array) $row));
        }
        rewind($f);
        $out = stream_get_contents($f);
        fclose($f);

        return $out;
    }

    /** @return array{0: string[], 1: array<int, array<string,string>>} headers (lowercase) and rows keyed by file line number */
    public static function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = self::fromWindows1256($content); // Excel "CSV" saved with Arabic on Windows
        }
        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $f = fopen('php://temp', 'w+');
        fwrite($f, $content);
        rewind($f);
        $headers = null;
        $rows = [];
        $line = 0;
        while (($cols = fgetcsv($f, 0, $delimiter)) !== false) {
            $line++;
            if ($cols === [null] || (count($cols) === 1 && trim((string) $cols[0]) === '')) {
                continue; // blank line
            }
            if ($headers === null) {
                $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $cols);
                continue;
            }
            $row = [];
            foreach ($headers as $i => $h) {
                $row[$h] = trim((string) ($cols[$i] ?? ''));
            }
            $rows[$line] = $row;
        }
        fclose($f);

        return [$headers ?? [], $rows];
    }

    /** Windows-1256 to UTF-8. Uses iconv (CP1256), falls back to mbstring, else leaves the text unchanged. */
    private static function fromWindows1256(string $s): string
    {
        if (function_exists('iconv')) {
            $out = @iconv('CP1256', 'UTF-8//IGNORE', $s);
            if ($out !== false) {
                return $out;
            }
        }
        foreach (['CP1256', 'Windows-1256'] as $name) {
            try {
                return mb_convert_encoding($s, 'UTF-8', $name);
            } catch (\Throwable) {
            }
        }

        return $s;
    }
}
