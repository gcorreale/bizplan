<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Session;
use App\Models\Household;
use App\Models\User;
use App\Models\WorkReport;

final class WorkReportTest extends DatabaseTestCase
{
    public function testListedFiltersByQueryAndOwner(): void
    {
        [$ada, $bea] = $this->family();
        WorkReport::create([
            'user_id' => $ada,
            'report_date' => '2026-11-10',
            'weather' => 'Buono',
            'job_number' => 'CO-1',
            'site_description' => 'Cantiere nord',
            'client_name' => 'Acme',
            'supervisor_name' => 'Ada',
            'work_description' => 'Scavo fondazioni',
            'notes' => '',
            'duration_minutes' => 480,
            'personnel_json' => '[]',
            'equipment_json' => '[]',
            'materials_json' => '[]',
            'subcontractors_json' => '[]',
            'shared_with_family' => 1,
        ]);
        WorkReport::create([
            'user_id' => $bea,
            'report_date' => '2026-11-12',
            'weather' => 'Pioggia',
            'job_number' => 'CO-2',
            'site_description' => 'Cantiere sud',
            'client_name' => 'Beta',
            'supervisor_name' => 'Bea',
            'work_description' => 'Getto calcestruzzo',
            'notes' => '',
            'duration_minutes' => 360,
            'personnel_json' => '[]',
            'equipment_json' => '[]',
            'materials_json' => '[]',
            'subcontractors_json' => '[]',
            'shared_with_family' => 1,
        ]);

        $ids = Household::memberIds($ada);
        $found = WorkReport::listed($ids, $ada, ['q' => 'scavo']);
        $this->assertCount(1, $found);
        $this->assertSame('CO-1', $found[0]['job_number']);

        $onlyBea = WorkReport::listed($ids, $ada, ['owner_ids' => [$bea]]);
        $this->assertCount(1, $onlyBea);
        $this->assertSame('CO-2', $onlyBea[0]['job_number']);

        $range = WorkReport::listed($ids, $ada, ['from' => '2026-11-11', 'to' => '2026-11-30']);
        $this->assertCount(1, $range);
        $this->assertSame('CO-2', $range[0]['job_number']);
    }

    public function testListViewShowsFiltersAndActions(): void
    {
        $items = [[
            'id' => 9,
            'user_id' => 1,
            'report_date' => '2026-11-30',
            'duration_minutes' => 480,
            'work_description' => 'Lavori tetto',
            'client_name' => 'Cliente',
            'job_number' => 'A1',
            'shared_with_family' => 1,
            'owner_name' => 'Ada',
        ]];
        $currentUserId = 1;
        $shared = [['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Bea']];
        $chi = 'famiglia';
        $scopeLabel = 'Tutta l\'azienda';
        $q = '';
        $from = '';
        $to = '';
        $perPage = 25;
        $page = 1;
        $totalRows = 1;
        $totalPages = 1;
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/work-reports.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="chi"', $html);
        $this->assertStringContainsString('name="per_page"', $html);
        $this->assertStringContainsString('Visualizza', $html);
        $this->assertStringContainsString('title="Visualizza"', $html);
        $this->assertStringContainsString('aria-label="Visualizza"', $html);
        $this->assertStringContainsString('data-record-url="/app/rapportini/9/dettaglio"', $html);
        $this->assertStringContainsString('title="Condividi"', $html);
        $this->assertStringContainsString('aria-label="Condividi"', $html);
        $this->assertStringContainsString('data-share-pdf="email"', $html);
        $this->assertStringContainsString('data-share-url="/app/rapportini/9?stampa=1"', $html);
        $this->assertStringContainsString('title="Stampa"', $html);
        $this->assertStringContainsString('href="/app/rapportini/9?stampa=1"', $html);
        $this->assertStringContainsString('data-print-sheet', $html);
        $this->assertStringContainsString('btn-icon-only', $html);
        $this->assertStringContainsString('Modifica', $html);
        $this->assertStringContainsString('title="Elimina"', $html);
        $this->assertStringContainsString('/app/rapportini/9/modifica', $html);
        $this->assertStringContainsString('/app/rapportini/9/elimina', $html);
        $this->assertStringNotContainsString('> Visualizza</a>', $html);
        $this->assertStringNotContainsString('> Modifica</a>', $html);
    }

    public function testShowViewHasPrintButton(): void
    {
        $report = [
            'id' => 3,
            'user_id' => 1,
            'report_date' => '2026-11-30',
            'duration_minutes' => 480,
            'work_description' => 'Montaggio',
            'client_name' => 'Acme',
            'job_number' => 'X',
            'weather' => 'Buono',
            'site_description' => 'Via Roma',
            'supervisor_name' => 'Ada',
            'notes' => '',
            'shared_with_family' => 1,
            'owner_name' => 'Ada',
        ];
        $lines = [
            'personnel' => [['role' => 'Operaio', 'count' => 2, 'hours' => 8]],
            'equipment' => [],
            'materials' => [],
            'subcontractors' => [],
        ];
        $attachments = [[
            'id' => 1,
            'path' => '/uploads/work-reports/demo.jpg',
            'original_name' => 'foto-cantiere.jpg',
            'mime' => 'image/jpeg',
        ]];
        $canEdit = true;
        $currentUserId = 1;
        $printUrl = '/app/rapportini/3?stampa=1';
        ob_start();
        require dirname(__DIR__) . '/views/app/work-report-show.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Stampa', $html);
        $this->assertStringContainsString('data-print-sheet', $html);
        $this->assertStringContainsString('Modifica', $html);
        $this->assertStringContainsString('Operaio', $html);
        $this->assertStringContainsString('foto-cantiere.jpg', $html);
        $this->assertStringContainsString('Allegati', $html);
    }

    public function testPrintLayoutUsesReadableSections(): void
    {
        $report = [
            'id' => 3,
            'user_id' => 1,
            'report_date' => '2026-11-30',
            'duration_minutes' => 480,
            'work_description' => 'Montaggio',
            'client_name' => 'Acme',
            'job_number' => 'X',
            'weather' => 'Buono',
            'site_description' => 'Via Roma',
            'supervisor_name' => 'Ada',
            'notes' => 'Ok',
            'shared_with_family' => 1,
            'owner_name' => 'Ada',
        ];
        $lines = [
            'personnel' => [
                ['role' => 'Operaio', 'count' => 2, 'hours' => 8],
                ['role' => 'Caposquadra', 'count' => 1, 'hours' => 8],
            ],
            'equipment' => [],
            'materials' => [],
            'subcontractors' => [],
        ];
        $title = 'Stampa rapportino';
        $settings = ['site_name' => 'BizPlan'];
        ob_start();
        require dirname(__DIR__) . '/views/app/work-report-print.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('print-section', $html);
        $this->assertStringContainsString('print-kv', $html);
        $this->assertStringContainsString('Dati principali', $html);
        $this->assertStringContainsString('Descrizione', $html);
        $this->assertStringContainsString('Personale presente', $html);
        $this->assertStringContainsString('Montaggio', $html);
        $this->assertStringContainsString('Operaio', $html);
        $this->assertStringContainsString('Anteprima di stampa', $html);
        $this->assertStringContainsString('data-print-action="print"', $html);
        $this->assertStringContainsString('data-print-orientation', $html);
        $this->assertStringContainsString('Verticale', $html);
        $this->assertStringContainsString('Orizzontale', $html);
        $this->assertStringContainsString('/assets/js/print-sheet.js?v=3', $html);
        $attachments = [[
            'id' => 1,
            'path' => '/uploads/work-reports/demo.jpg',
            'original_name' => 'foto-cantiere.jpg',
            'mime' => 'image/jpeg',
        ]];
        ob_start();
        require dirname(__DIR__) . '/views/app/work-report-print.php';
        $withFiles = (string) ob_get_clean();
        $this->assertStringContainsString('Allegati', $withFiles);
        $this->assertStringContainsString('foto-cantiere.jpg', $withFiles);
    }

    public function testFormAllowsCameraAndFileUpload(): void
    {
        $report = null;
        $lines = [
            'personnel' => [['role' => '', 'count' => '1', 'hours' => '8']],
            'equipment' => [['label' => '', 'count' => '1', 'hours' => '8']],
            'materials' => [['delivery_note' => '', 'description' => '', 'unit' => '', 'quantity' => '', 'origin' => '', 'via' => '']],
            'subcontractors' => [],
        ];
        $attachments = [];
        $authUser = ['name' => 'Ada'];
        ob_start();
        require dirname(__DIR__) . '/views/app/work-report-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('enctype="multipart/form-data"', $html);
        $this->assertStringContainsString('name="attachments[]"', $html);
        $this->assertStringContainsString('upload-panel', $html);
        $this->assertStringContainsString('Trascina qui o clicca per scegliere', $html);
        $this->assertStringContainsString('data-upload-form', $html);
        $this->assertStringNotContainsString('name="camera"', $html);
        $this->assertStringNotContainsString('capture="environment"', $html);
        $this->assertStringNotContainsString('Scatta foto', $html);
    }

    /** @return array{0:int,1:int} */
    private function family(): array
    {
        $ada = $this->user('Ada', 'ada-report@example.test');
        $bea = $this->user('Bea', 'bea-report@example.test');
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-report@example.test');
        Household::acceptToken($bea, $invite['token']);

        return [$ada, $bea];
    }

    private function user(string $name, string $email): int
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
    }
}
