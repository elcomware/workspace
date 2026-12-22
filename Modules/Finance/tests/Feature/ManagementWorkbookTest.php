<?php

namespace Modules\Finance\Tests\Feature;

use DOMDocument;
use DOMXPath;
use Modules\Finance\Services\Exports\ManagementWorkbook;
use Tests\TestCase;
use ZipArchive;

final class ManagementWorkbookTest extends TestCase
{
    public function test_exact_decimal_and_formula_like_text_are_literal_in_native_workbook(): void
    {
        if (! ManagementWorkbook::available()) {
            $this->markTestSkipped('Native workbook platform extensions unavailable.');
        }
        $path = app(ManagementWorkbook::class)->build([
            ['Account', 'Current', 'Prior', 'Variance'],
            ['  =SUM(A1:A2) & é  ', '9999999999999999.1234', '-0.0001', '0.0000'],
            ['_x0041_', '01', '2026-12-22', '+cmd'],
        ]);
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $this->assertSame(5, $zip->numFiles);
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertIsString($xml);
            $doc = new DOMDocument;
            $this->assertTrue($doc->loadXML($xml, LIBXML_NONET));
            $xp = new DOMXPath($doc);
            $xp->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $this->assertSame(0, (int) $xp->evaluate('count(//x:f)'));
            $this->assertSame(12, (int) $xp->evaluate('count(//x:c[@t="inlineStr"])'));
            $this->assertSame('  =SUM(A1:A2) & é  ', $xp->evaluate('string(//x:c[@r="A2"]/x:is/x:t)'));
            $this->assertSame('9999999999999999.1234', $xp->evaluate('string(//x:c[@r="B2"]/x:is/x:t)'));
            $this->assertSame('-0.0001', $xp->evaluate('string(//x:c[@r="C2"]/x:is/x:t)'));
            $this->assertSame('0.0000', $xp->evaluate('string(//x:c[@r="D2"]/x:is/x:t)'));
            $this->assertSame('_x005F_x0041_', $xp->evaluate('string(//x:c[@r="A3"]/x:is/x:t)'));
            $zip->close();
        } finally {
            unlink($path);
        }
    }
}
