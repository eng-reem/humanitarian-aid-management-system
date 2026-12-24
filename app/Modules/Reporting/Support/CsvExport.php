<?php

namespace App\Modules\Reporting\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a CSV that Excel opens correctly in Arabic (UTF-8 with BOM).
 * Rows are written as they are read, so large lists do not fill memory.
 */
class CsvExport
{
    public static function stream(string $name, array $headings, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headings);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => self::safe($v), $row));
            }
            fclose($out);
        }, $name.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Neutralise spreadsheet formulas (CSV injection): =, +, -, @ at the start of text. */
    private static function safe(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value)) {
            return "'".$value;
        }

        return $value;
    }
}
