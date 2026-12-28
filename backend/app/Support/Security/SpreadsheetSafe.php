<?php

namespace App\Support\Security;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;

/**
 * Fase 13: evita la "inyección de fórmulas" en Excel y CSV.
 *
 * Un cliente que se registra con el nombre "=HYPERLINK(...)" no debe convertirse en una fórmula
 * cuando alguien abre un informe. En XLSX los textos se guardan siempre como texto; en CSV,
 * a los textos que empiezan con = + - @ o tabulador se les antepone un apóstrofo (recomendación OWASP).
 */
class SpreadsheetSafe
{
    private const DANGEROUS = ['=', '+', '-', '@', "\t", "\r"];

    public static function text(string $value): string
    {
        if ($value !== '' && in_array($value[0], self::DANGEROUS, true) && ! is_numeric($value)) {
            return "'".$value;
        }

        return $value;
    }

    /** Fila para fputcsv */
    public static function csvRow(array $values): array
    {
        return array_map(fn ($v) => is_string($v) ? self::text($v) : $v, $values);
    }

    /** Celda de OpenSpout que nunca se interpreta como fórmula */
    public static function cell(mixed $value, ?Style $style = null, bool $csv = false): Cell
    {
        if (is_string($value)) {
            return new StringCell($csv ? self::text($value) : $value, $style);
        }

        return Cell::fromValue($value, $style);
    }

    public static function row(array $values, bool $csv = false, ?Style $style = null): Row
    {
        return new Row(array_map(fn ($v) => self::cell($v ?? '', null, $csv), $values), $style);
    }

    /** Al importar, quita el apóstrofo que agregó una exportación anterior */
    public static function unescape(string $value): string
    {
        if (strlen($value) > 1 && $value[0] === "'" && in_array($value[1], self::DANGEROUS, true)) {
            return substr($value, 1);
        }

        return $value;
    }
}
