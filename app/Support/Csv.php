<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV para o Excel em português: UTF-8 com BOM (acentos), separador ";" e vírgula decimal.
 * Protege contra "CSV injection": texto que começa com = + - @ vira texto literal na planilha.
 */
final class Csv
{
    /**
     * @param list<string> $header
     * @param iterable<list<mixed>> $rows linhas geradas sob demanda (não carrega tudo na memória)
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map(self::cell(...), $header), ';', '"', '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), ';', '"', '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** 1234.5 → "1234,50" */
    public static function money(float|int|string|null $value): string
    {
        return number_format((float) $value, 2, ',', '');
    }

    private static function cell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        $risky = $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true);
        if ($risky && ! is_numeric(str_replace(',', '.', $text))) {
            return "'".$text;
        }

        return $text;
    }
}
