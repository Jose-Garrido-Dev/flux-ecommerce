<?php

namespace Tests\Feature\Security;

use App\Domain\Catalog\Import\SpreadsheetReader;
use App\Support\Security\SpreadsheetSafe;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

/** Fase 13: un texto de un cliente nunca se convierte en fórmula al abrir un Excel o CSV exportado. */
class SpreadsheetInjectionTest extends TestCase
{
    private const EVIL = ['=HYPERLINK("http://malo.example","clic")', '+SUM(1,1)', '-2+3', '@SUM(A1)', "\t=1+1"];

    public function test_csv_values_that_start_like_a_formula_are_neutralized(): void
    {
        foreach (self::EVIL as $value) {
            $this->assertSame("'".$value, SpreadsheetSafe::text($value));
        }
        $this->assertSame('-1500', SpreadsheetSafe::text('-1500'));
        $this->assertSame('Ana Pérez', SpreadsheetSafe::text('Ana Pérez'));
        $this->assertSame(['x', 5, "'=1"], SpreadsheetSafe::csvRow(['x', 5, '=1']));
    }

    public function test_xlsx_cells_are_written_as_text_not_formulas(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'flux').'.xlsx';
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(SpreadsheetSafe::row([...self::EVIL, 1200]));
        $writer->close();

        // En el XML de la hoja no debe haber ninguna fórmula (<f>), solo textos
        $zip = new \ZipArchive;
        $zip->open($path);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $strings = (string) $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        $this->assertStringNotContainsString('<f>', $sheet);
        $this->assertStringContainsString('HYPERLINK', $sheet.$strings);
        @unlink($path);
    }

    public function test_csv_export_reimports_without_the_protective_apostrophe(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'flux').'.csv';
        $writer = new CsvWriter;
        $writer->openToFile($path);
        $writer->addRow(SpreadsheetSafe::row(['nombre', 'descripcion'], csv: true));
        $writer->addRow(SpreadsheetSafe::row(['=Taza', '- lista en markdown'], csv: true));
        $writer->close();

        $this->assertStringContainsString("'=Taza", file_get_contents($path));
        $rows = iterator_to_array(SpreadsheetReader::rows($path, 'csv'), false);
        $last = end($rows);
        $this->assertContains('=Taza', $last);
        $this->assertContains('- lista en markdown', $last);
        @unlink($path);
    }
}
