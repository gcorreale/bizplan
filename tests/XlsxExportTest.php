<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Xlsx;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class XlsxExportTest extends TestCase
{
    public function testBuildProducesOpenXmlWorkbookWithHeadersAndRows(): void
    {
        $binary = Xlsx::build(
            ['Data', 'Tipo', 'Importo'],
            [
                ['2026-11-26', 'Uscita', 12.5],
                ['2026-11-25', 'Entrata', 100],
            ],
            'Prima nota'
        );

        $this->assertNotSame('', $binary);
        $this->assertSame('PK', substr($binary, 0, 2));

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->assertNotFalse($tmp);
        file_put_contents($tmp, $binary);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $zip->close();
        @unlink($tmp);

        $this->assertStringContainsString('name="Prima nota"', $workbook);
        $this->assertStringContainsString('Data', $sheet);
        $this->assertStringContainsString('Uscita', $sheet);
        $this->assertStringContainsString('12.5', $sheet);
        $this->assertStringContainsString('Entrata', $sheet);
    }

    public function testTransactionsPageShowsExcelExportLinkWithFilters(): void
    {
        $html = $this->renderTransactions([
            'type' => 'expense',
            'from' => '2026-11-01',
            'to' => '2026-11-30',
            'user_id' => 7,
            'q' => 'spesa',
            'when' => 'avvenuti',
            'category' => 'Casa',
            'sort' => 'occurred_on',
            'dir' => 'desc',
        ]);

        $this->assertStringContainsString('Esporta Excel', $html);
        $this->assertStringContainsString('/app/movimenti/export?', $html);
        $this->assertStringContainsString('type=expense', $html);
        $this->assertStringContainsString('from=2026-11-01', $html);
        $this->assertStringContainsString('categoria=Casa', $html);
        $this->assertStringContainsString('q=spesa', $html);
    }

    /** @param array<string, mixed> $filters */
    private function renderTransactions(array $filters): string
    {
        $items = [];
        $shared = [['id' => 7, 'name' => 'Giuseppe']];
        $categoryNames = ['Casa'];
        $piggyEnabled = false;
        $income = 0.0;
        $expense = 0.0;
        $authUser = ['id' => 7];
        ob_start();
        require dirname(__DIR__) . '/views/app/transactions.php';

        return (string) ob_get_clean();
    }
}
