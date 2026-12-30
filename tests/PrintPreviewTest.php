<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class PrintPreviewTest extends TestCase
{
    public function testPrintSheetShowsPreviewBeforeConfirm(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/print-sheet.js');
        $this->assertStringContainsString("params.get('auto') === '1'", $js);
        $this->assertStringNotContainsString("params.get('auto') !== '0'", $js);
        $this->assertStringContainsString("data-print-action=\"print\"", $js);
        $this->assertStringContainsString('data-print-orientation', $js);
        $this->assertStringContainsString('print-landscape', $js);
        $this->assertStringContainsString('@page { size: A4 landscape; }', $js);
        // Anteprima resta aperta dopo la dialog di sistema.
        $this->assertStringNotContainsString("window.addEventListener('afterprint'", $js);
    }

    public function testPrintDocumentPartialIsPreviewChrome(): void
    {
        $start = (string) file_get_contents(dirname(__DIR__) . '/views/partials/print-document-start.php');
        $end = (string) file_get_contents(dirname(__DIR__) . '/views/partials/print-document-end.php');

        $this->assertStringContainsString('Anteprima di stampa', $start);
        $this->assertStringContainsString('data-print-action="print"', $start);
        $this->assertStringContainsString('data-print-action="close"', $start);
        $this->assertStringContainsString('data-print-orientation', $start);
        $this->assertStringContainsString('Verticale', $start);
        $this->assertStringContainsString('Orizzontale', $start);
        $this->assertStringContainsString('/assets/css/print-sheet.css?v=7', $start);
        $this->assertStringContainsString('id="print-page-rule"', $start);
        $this->assertStringNotContainsString('onclick=', $start);
        $this->assertStringContainsString('/assets/js/print-sheet.js?v=3', $end);
        $this->assertFileExists(dirname(__DIR__) . '/public/assets/css/print-sheet.css');
    }

    public function testAppPrintOpenerDoesNotForceAutoPrint(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('openPrintSheet', $js);
        $this->assertStringContainsString('bizplan-print', $js);
        $this->assertStringContainsString('data-print-sheet', $js);
        $this->assertStringNotContainsString("url + sep + 'auto=1'", $js);
        $this->assertStringContainsString('window.location.assign(url);', $js);

        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertGreaterThanOrEqual(82, (int) (preg_match('/app\.js\?v=(\d+)/', $layout, $m) ? $m[1] : 0));
    }

    public function testFileViewerPrintFallbackUsesPreviewConfirm(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/file-viewer.js');
        $this->assertStringContainsString('Anteprima di stampa', $js);
        $this->assertStringContainsString('data-print-action="print"', $js);
        $this->assertStringContainsString('data-print-action="close"', $js);
        $this->assertStringContainsString('data-print-orientation', $js);
        $this->assertStringNotContainsString('setTimeout(() => win.print(), 300)', $js);

        $assets = (string) file_get_contents(dirname(__DIR__) . '/views/app/assets.php');
        $this->assertStringContainsString('/assets/js/file-viewer.js?v=4', $assets);
    }

    public function testPrintEntryPointsUseSharedPreviewFlow(): void
    {
        $views = [
            'views/app/events.php',
            'views/app/deadlines.php',
            'views/app/transactions.php',
            'views/app/ledgers.php',
            'views/app/warehouse.php',
            'views/app/work-report-show.php',
            'views/app/work-reports.php',
            'views/app/members.php',
            'views/app/commercial-docs.php',
            'views/app/commercial-doc-show.php',
            'views/app/commercial-doc-form.php',
        ];
        foreach ($views as $rel) {
            $html = (string) file_get_contents(dirname(__DIR__) . '/' . $rel);
            $this->assertStringContainsString('data-print-sheet', $html, $rel);
            $this->assertStringNotContainsString('onclick="window.print', $html, $rel);
            $this->assertStringNotContainsString("onclick='window.print", $html, $rel);
        }

        $printViews = [
            'views/app/events-print.php',
            'views/app/deadlines-print.php',
            'views/app/transactions-print.php',
            'views/app/ledgers-print.php',
            'views/app/warehouse-print.php',
            'views/app/work-report-print.php',
            'views/app/members-print.php',
            'views/app/household-roles-print.php',
            'views/app/commercial-doc-print.php',
            'views/app/commercial-docs-print.php',
        ];
        foreach ($printViews as $rel) {
            $src = (string) file_get_contents(dirname(__DIR__) . '/' . $rel);
            $this->assertStringContainsString('print-document-start.php', $src, $rel);
            $this->assertStringContainsString('print-document-end.php', $src, $rel);
        }
    }

    public function testCspKeepsScriptsExternalForPrint(): void
    {
        $csp = (string) file_get_contents(dirname(__DIR__) . '/app/Middleware/SecurityHeaders.php');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
    }
}
