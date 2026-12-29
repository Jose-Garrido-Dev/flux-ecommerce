<?php

namespace App\Domain\Finance\Reports;

use App\Domain\Finance\Support\Period;
use App\Domain\System\Services\SettingsRepository;
use App\Support\Security\SpreadsheetSafe;
use Dompdf\Dompdf;
use Dompdf\Options;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Options as CsvOptions;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Escribe un informe en CSV, Excel o PDF en el servidor, sin servicios externos
 * (OpenSpout para CSV y Excel, Dompdf para PDF). Devuelve la cantidad de filas escritas.
 */
class ReportWriter
{
    public function __construct(private readonly ReportCatalog $catalog) {}

    public function write(string $report, ?Period $period, string $format, string $path): int
    {
        return match ($format) {
            'csv', 'xlsx' => $this->spreadsheet($report, $period, $format, $path),
            'pdf' => $this->pdf($report, $period, $path),
            default => throw new \InvalidArgumentException('Formato no válido.'),
        };
    }

    private function spreadsheet(string $report, ?Period $period, string $format, string $path): int
    {
        if ($format === 'xlsx') {
            $writer = new XlsxWriter;
        } else {
            $options = new CsvOptions;
            $options->FIELD_DELIMITER = ';'; // Excel en español abre bien el punto y coma
            $options->SHOULD_ADD_BOM = true;
            $writer = new CsvWriter($options);
        }
        $writer->openToFile($path);
        if ($writer instanceof XlsxWriter) {
            $writer->getCurrentSheet()->setName(mb_substr(ReportCatalog::label($report), 0, 31));
        }

        $columns = $this->catalog->columns($report);
        $types = array_values($columns);
        $bold = (new Style)->setFontBold();
        $money = (new Style)->setFormat('"$"#,##0');
        $percent = (new Style)->setFormat('0.0');

        // Título y período: en CSV van como primeras filas para que el archivo se entienda solo
        $writer->addRow(Row::fromValues([ReportCatalog::label($report)], $bold));
        $writer->addRow(Row::fromValues([$period ? 'Período: '.$period->label() : 'Fecha: '.Period::now()->format('d-m-Y H:i')]));
        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(Row::fromValues(array_keys($columns), $bold));

        $count = 0;
        $totals = array_fill(0, count($types), 0);
        foreach ($this->catalog->rows($report, $period) as $row) {
            $writer->addRow($this->row($row, $types, $format === 'xlsx' ? $money : null, $format === 'xlsx' ? $percent : null, null, $format === 'csv'));
            foreach ($types as $i => $type) {
                if (in_array($type, ['int', 'money'], true)) {
                    $totals[$i] += (int) ($row[$i] ?? 0);
                }
            }
            $count++;
        }

        if ($count > 0 && (ReportCatalog::REPORTS[$report]['totals'] ?? false)) {
            $out = [];
            foreach ($types as $i => $type) {
                $out[] = $i === 0 ? 'Total' : (in_array($type, ['int', 'money'], true) ? $totals[$i] : '');
            }
            $writer->addRow($this->row($out, $types, $format === 'xlsx' ? $money : null, null, $bold, $format === 'csv'));
        }
        $writer->close();

        return $count;
    }

    /** @param list<mixed> $values @param list<string> $types */
    private function row(array $values, array $types, ?Style $money, ?Style $percent, ?Style $base = null, bool $csv = false): Row
    {
        $cells = [];
        foreach ($values as $i => $value) {
            $style = match (true) {
                $types[$i] === 'money' && $money && is_int($value) => $money,
                $types[$i] === 'percent' && $percent && is_numeric($value) => $percent,
                default => null,
            };
            // Nunca como fórmula: nombres de clientes o productos vienen de afuera (Fase 13)
            $cells[] = SpreadsheetSafe::cell($value ?? '', $style, $csv);
        }

        return new Row($cells, $base);
    }

    private function pdf(string $report, ?Period $period, string $path): int
    {
        $rows = [];
        $truncated = false;
        foreach ($this->catalog->rows($report, $period) as $row) {
            if (count($rows) >= ReportCatalog::PDF_MAX_ROWS) {
                $truncated = true;
                break;
            }
            $rows[] = $row;
        }

        $html = view('finance.report-pdf', [
            'title' => ReportCatalog::label($report),
            'description' => ReportCatalog::REPORTS[$report]['description'],
            'period' => $period?->label(),
            'generatedAt' => Period::now()->format('d-m-Y H:i'),
            'store' => app(SettingsRepository::class)->get('business', 'store_name', config('app.name')),
            'columns' => $this->catalog->columns($report),
            'rows' => $rows,
            'totals' => $truncated ? null : $this->catalog->totals($report, $rows),
            'truncated' => $truncated,
            'maxRows' => ReportCatalog::PDF_MAX_ROWS,
        ])->render();

        $options = new Options;
        $options->setIsRemoteEnabled(false); // Nunca descarga recursos externos
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot(storage_path('app'));
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', count($this->catalog->columns($report)) > 6 ? 'landscape' : 'portrait');
        $dompdf->render();
        file_put_contents($path, $dompdf->output());

        return count($rows);
    }

    /** Valor de una celda para mostrar en pantalla o en PDF. */
    public static function display(mixed $value, string $type): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($type) {
            'money' => ($value < 0 ? '−$' : '$').number_format(abs((int) $value), 0, ',', '.'),
            'int' => number_format((int) $value, 0, ',', '.'),
            'percent' => number_format((float) $value, 1, ',', '.').'%',
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) ? implode('-', array_reverse(explode('-', (string) $value))) : (string) $value,
            default => (string) $value,
        };
    }
}
