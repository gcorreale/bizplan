<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\CompanyAsset;
use App\Models\CompanyAssetFolder;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Household;
use App\Models\User;
use App\Services\FileLibrary;

final class CompanyAssetTest extends DatabaseTestCase
{
    public function testMigrationCreatesAssetTablesAndJobRole(): void
    {
        $hu = array_column(Database::fetchAll('PRAGMA table_info(household_users)'), 'name');
        $this->assertContains('job_role', $hu);
        $assets = Database::fetchAll("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('company_assets','company_asset_shares','company_asset_folders')");
        $this->assertEqualsCanonicalizing(
            ['company_asset_folders', 'company_asset_shares', 'company_assets'],
            array_column($assets, 'name')
        );
        $cols = array_column(Database::fetchAll('PRAGMA table_info(company_assets)'), 'name');
        foreach ([
            'supplier', 'category', 'cost_center', 'description', 'invoice_number',
            'document_date', 'currency', 'file_type', 'expires_on', 'remind_expiry', 'deadline_id',
            'folder_id',
        ] as $col) {
            $this->assertContains($col, $cols);
        }
        $tables = array_column(Database::fetchAll("SELECT name FROM sqlite_master WHERE type = 'table'"), 'name');
        $this->assertContains('company_asset_reads', $tables);
        $this->assertContains('company_asset_folders', $tables);
        $deadlineCols = array_column(Database::fetchAll('PRAGMA table_info(deadlines)'), 'name');
        $this->assertContains('cost_center', $deadlineCols);
    }

    public function testDocumentMetaFieldsPersist(): void
    {
        [$ada] = $this->company();
        $hid = Household::ensure($ada);
        $id = CompanyAsset::create([
            'user_id' => $ada,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'title' => 'Fattura caffe',
            'original_name' => 'fattura.pdf',
            'path' => '/uploads/documents/fattura.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 120,
            'share_mode' => 'private',
            'supplier' => "ALS CAFFE' DI MARIA MADIA",
            'category' => 'merci c/acquisti',
            'cost_center' => 'Bar',
            'description' => 'caffe',
            'invoice_number' => '291',
            'document_date' => '2026-11-23',
            'currency' => 'EUR',
        ]);
        $row = CompanyAsset::findOwned($id, $ada);
        $this->assertSame("ALS CAFFE' DI MARIA MADIA", $row['supplier']);
        $this->assertSame('Bar', $row['cost_center']);
        $this->assertSame('291', $row['invoice_number']);
        $this->assertSame('2026-11-23', $row['document_date']);
    }

    public function testSharedFileUnreadAndMarkRead(): void
    {
        [$ada, $bea] = $this->company();
        $hid = Household::ensure($ada);
        $id = CompanyAsset::create([
            'user_id' => $ada,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'Manuale condiviso',
            'original_name' => 'manuale.pdf',
            'path' => '/uploads/files/manuale-read.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 40,
            'share_mode' => 'company',
        ]);
        $this->assertSame(1, CompanyAsset::unreadCountFor(CompanyAsset::KIND_FILE, $bea));
        $this->assertSame(0, CompanyAsset::unreadCountFor(CompanyAsset::KIND_FILE, $ada));
        CompanyAsset::markRead($id, $bea, $ada);
        $this->assertSame(0, CompanyAsset::unreadCountFor(CompanyAsset::KIND_FILE, $bea));
        $readers = CompanyAsset::readers($id);
        $this->assertCount(1, $readers);
        $this->assertSame('Bea', $readers[0]['name']);
        $notices = CompanyAsset::pendingReadNotices($ada, CompanyAsset::KIND_FILE);
        $this->assertCount(1, $notices);
        $this->assertSame('Bea', $notices[0]['reader_name']);
        CompanyAsset::markNoticesSeen($ada, CompanyAsset::KIND_FILE);
        $this->assertSame([], CompanyAsset::pendingReadNotices($ada, CompanyAsset::KIND_FILE));
    }

    public function testDocumentExpiryCreatesLinkedDeadline(): void
    {
        [$ada] = $this->company();
        $hid = Household::ensure($ada);
        $id = CompanyAsset::create([
            'user_id' => $ada,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'title' => 'Assicurazione',
            'original_name' => 'polizza.pdf',
            'path' => '/uploads/documents/polizza.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 80,
            'share_mode' => 'company',
            'expires_on' => '2027-03-15',
            'remind_expiry' => 1,
            'deadline_id' => null,
        ]);
        $deadlineId = Deadline::create([
            'user_id' => $ada,
            'title' => 'Documento: Assicurazione',
            'description' => 'Scadenza da documento aziendale',
            'due_on' => '2027-03-15',
            'shared_with_family' => 1,
            'is_active' => 1,
            'is_completed' => 0,
        ]);
        CompanyAsset::updateById($id, ['deadline_id' => $deadlineId]);
        $row = CompanyAsset::findOwned($id, $ada);
        $this->assertSame('2027-03-15', $row['expires_on']);
        $this->assertSame(1, (int) $row['remind_expiry']);
        $this->assertSame($deadlineId, (int) $row['deadline_id']);
        $deadline = Deadline::owned($deadlineId, $ada);
        $this->assertNotNull($deadline);
        $this->assertSame('2027-03-15', $deadline['due_on']);

        $listed = FileLibrary::listed($ada, $hid, [$ada]);
        foreach ($listed as $item) {
            $this->assertNotSame(CompanyAsset::KIND_DOCUMENT, (string) (($item['raw']['kind'] ?? '')));
            $this->assertNotSame('/uploads/documents/polizza.pdf', (string) ($item['path'] ?? ''));
        }
    }

    public function testOwnerCanAssignJobRoleAndColleagueCardAppears(): void
    {
        [$ada, $bea] = $this->company();
        Household::setJobRole($ada, $bea, 'tecnico');
        $members = Household::members($ada);
        $beaRow = null;
        foreach ($members as $member) {
            if ((int) $member['id'] === $bea) {
                $beaRow = $member;
                break;
            }
        }
        $this->assertNotNull($beaRow);
        $this->assertSame('tecnico', $beaRow['job_role']);
        $this->assertSame('Tecnico', Household::jobRoleLabel('tecnico', 'member'));

        Contact::syncHouseholdColleagues($ada);
        $cards = Contact::listed(Household::memberIds($ada), $bea);
        $linked = array_values(array_filter(
            $cards,
            static fn (array $row): bool => (int) ($row['linked_user_id'] ?? 0) === $bea
        ));
        $this->assertNotEmpty($linked);
        $this->assertTrue(Contact::mayEdit($linked[0], $bea));
        $this->assertSame('Tecnico', $linked[0]['job_title']);
    }

    public function testFoldersNestMoveAndDeletePreservesAssets(): void
    {
        [$ada] = $this->company();
        $hid = Household::ensure($ada);
        $rootFolder = CompanyAssetFolder::create([
            'household_id' => $hid,
            'user_id' => $ada,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'parent_id' => null,
            'name' => 'Contratti',
        ]);
        $childFolder = CompanyAssetFolder::create([
            'household_id' => $hid,
            'user_id' => $ada,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'parent_id' => $rootFolder,
            'name' => '2026',
        ]);
        $assetId = CompanyAsset::create([
            'user_id' => $ada,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'title' => 'NDA',
            'original_name' => 'nda.pdf',
            'path' => '/uploads/documents/nda.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 50,
            'share_mode' => 'company',
            'folder_id' => $childFolder,
        ]);
        $breadcrumb = CompanyAssetFolder::breadcrumb($childFolder, $hid, CompanyAsset::KIND_DOCUMENT);
        $this->assertSame(['Contratti', '2026'], array_column($breadcrumb, 'name'));
        $children = CompanyAssetFolder::childrenOf($hid, CompanyAsset::KIND_DOCUMENT, $rootFolder);
        $this->assertSame(['2026'], array_column($children, 'name'));
        $this->assertFalse(CompanyAssetFolder::isValidParent($childFolder, $hid, CompanyAsset::KIND_DOCUMENT, $rootFolder));
        $this->assertTrue(CompanyAssetFolder::isValidParent($rootFolder, $hid, CompanyAsset::KIND_DOCUMENT, $childFolder));

        $result = CompanyAssetFolder::deleteMovingContents($childFolder, $hid, CompanyAsset::KIND_DOCUMENT);
        $this->assertSame($rootFolder, $result['parent_id']);
        $this->assertNull(CompanyAssetFolder::findInHousehold($childFolder, $hid, CompanyAsset::KIND_DOCUMENT));
        $moved = CompanyAsset::findOwned($assetId, $ada);
        $this->assertSame($rootFolder, (int) $moved['folder_id']);

        CompanyAssetFolder::deleteMovingContents($rootFolder, $hid, CompanyAsset::KIND_DOCUMENT);
        $atRoot = CompanyAsset::findOwned($assetId, $ada);
        $this->assertTrue($atRoot['folder_id'] === null || (int) $atRoot['folder_id'] === 0);
    }

    public function testFileFoldersAreScopedByKind(): void
    {
        [$ada] = $this->company();
        $hid = Household::ensure($ada);
        $docFolder = CompanyAssetFolder::create([
            'household_id' => $hid,
            'user_id' => $ada,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'parent_id' => null,
            'name' => 'Solo documenti',
        ]);
        $fileFolder = CompanyAssetFolder::create([
            'household_id' => $hid,
            'user_id' => $ada,
            'kind' => CompanyAsset::KIND_FILE,
            'parent_id' => null,
            'name' => 'Solo file',
        ]);
        $this->assertNull(CompanyAssetFolder::findInHousehold($docFolder, $hid, CompanyAsset::KIND_FILE));
        $this->assertNotNull(CompanyAssetFolder::findInHousehold($fileFolder, $hid, CompanyAsset::KIND_FILE));
        $this->assertSame(
            ['Solo file'],
            array_column(CompanyAssetFolder::childrenOf($hid, CompanyAsset::KIND_FILE, null), 'name')
        );
    }

    public function testAssetsListLinksToDedicatedFolderCreatePage(): void
    {
        $kind = 'document';
        $basePath = '/app/documenti';
        $createPath = '/app/documenti/carica?cartella=12';
        $folderCreatePath = '/app/documenti/cartelle/nuova?cartella=12';
        $items = [];
        $folders = [];
        $folderOptions = [];
        $folderCounts = [];
        $folderBreadcrumb = [['id' => 12, 'name' => 'Contratti']];
        $folderId = 12;
        $canManageFolders = true;
        $members = [];
        $currentUserId = 1;
        $listOnly = true;
        $libraryMode = false;
        $q = '';
        $shareFilter = '';
        $typeFilter = '';
        $sourceFilter = '';
        $fileTypes = [];
        $sourceLabels = [];
        $perPage = 25;
        $page = 1;
        $totalPages = 1;
        $totalRows = 0;
        $readNotices = [];
        $readersByAsset = [];
        $canEditShared = true;
        ob_start();
        require dirname(__DIR__) . '/views/app/assets.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('href="/app/documenti/cartelle/nuova?cartella=12"', $html);
        $this->assertStringContainsString('Nuova cartella', $html);
        $this->assertStringContainsString('href="/app/documenti/carica?cartella=12"', $html);
        $this->assertStringContainsString('Cartella: Contratti', $html);
        $this->assertStringContainsString('Torna a Radice', $html);
        $this->assertStringContainsString('Cartella superiore', $html);
        $this->assertStringContainsString('asset-breadcrumb-current', $html);
        $this->assertStringContainsString('Questa cartella è vuota', $html);
        $this->assertStringNotContainsString('data-folder-create', $html);
        $this->assertStringNotContainsString('folder-name-new', $html);
        $this->assertStringNotContainsString('data-folder-open-create', $html);
    }

    public function testAssetsListSeparatesFoldersAndLabeledActions(): void
    {
        $kind = 'file';
        $basePath = '/app/file';
        $createPath = '/app/file/carica';
        $folderCreatePath = '/app/file/cartelle/nuova';
        $folders = [[
            'id' => 3,
            'household_id' => 1,
            'kind' => 'file',
            'parent_id' => null,
            'name' => 'Progetti',
        ]];
        $folderCounts = [3 => ['folders' => 1, 'assets' => 2, 'total' => 3]];
        $folderOptions = [['id' => 3, 'label' => 'Progetti', 'depth' => 0]];
        $folderBreadcrumb = [];
        $folderId = null;
        $canManageFolders = true;
        $items = [[
            'id' => 11,
            'user_id' => 1,
            'asset_id' => 11,
            'title' => 'Brief.pdf',
            'original_name' => 'Brief.pdf',
            'path' => '/uploads/files/brief.pdf',
            'size_bytes' => 1200,
            'share_mode' => 'private',
            'file_type' => '',
            'source_label' => '',
            'source_url' => '',
            'detail' => '',
            'manageable' => true,
            'owner_name' => 'Ada',
            'raw' => ['title' => 'Brief.pdf', 'folder_id' => null, 'file_type' => ''],
        ]];
        $members = [];
        $currentUserId = 1;
        $listOnly = true;
        $libraryMode = true;
        $q = '';
        $shareFilter = '';
        $typeFilter = '';
        $sourceFilter = '';
        $fileTypes = [];
        $sourceLabels = [];
        $perPage = 25;
        $page = 1;
        $totalPages = 1;
        $totalRows = 1;
        $readNotices = [];
        $readersByAsset = [];
        $canEditShared = true;
        ob_start();
        require dirname(__DIR__) . '/views/app/assets.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Brief.pdf', $html);
        $this->assertStringContainsString('<h3>Cartelle</h3>', $html);
        $this->assertStringContainsString('<h3>File</h3>', $html);
        $this->assertStringContainsString('Tutte le cartelle', $html);
        $this->assertStringContainsString('data-asset-folder-jump', $html);
        $this->assertStringContainsString('asset-breadcrumb-current', $html);
        $this->assertStringContainsString('Radice', $html);
        $this->assertStringNotContainsString('Torna a Radice', $html);
        $this->assertStringContainsString('3 elementi', $html);
        $this->assertStringContainsString(' Apri</a>', $html);
        $this->assertStringContainsString(' Rinomina</button>', $html);
        $this->assertMatchesRegularExpression('/asset-btn-danger[^>]*>[\s\S]*?Elimina<\/button>/', $html);
        $this->assertMatchesRegularExpression('/Anteprima<\/(a|button)>/', $html);
        $this->assertStringContainsString('data-file-preview', $html);
        $this->assertStringContainsString('id="file-viewer"', $html);
        $this->assertStringContainsString(' Scarica</a>', $html);
        $this->assertStringContainsString('data-asset-toggle="11"', $html);
        $this->assertStringContainsString(' Modifica</button>', $html);
        $this->assertStringContainsString('data-asset-move-toggle="11"', $html);
        $this->assertStringContainsString(' Sposta</button>', $html);
        $this->assertStringContainsString('action="/app/file/11/sposta"', $html);
        $this->assertStringContainsString('id="asset-bulk-form"', $html);
        $this->assertStringContainsString('asset-bulk-toolbar', $html);
        $this->assertStringContainsString('data-asset-select-all', $html);
        $this->assertStringContainsString('Sposta in:', $html);
        $this->assertStringContainsString('asset-panel-summary', $html);
        $this->assertStringContainsString('data-asset-pick', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $appJs = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('initAssetBulkSelection', $appJs);
        $this->assertStringContainsString('data-asset-select-all', $appJs);
        $routes = (string) file_get_contents(dirname(__DIR__) . '/routes/web.php');
        $this->assertStringContainsString("'/file/massive'", $routes);
        $this->assertStringContainsString("'/documenti/massive'", $routes);
        $this->assertStringContainsString("'/file/{id}/sposta'", $routes);
        $this->assertStringContainsString("'/documenti/{id}/sposta'", $routes);
    }

    public function testAssetBulkSelectAllLogicInAppJs(): void
    {
        $appJs = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('initAssetBulkSelection', $appJs);
        $this->assertStringContainsString('selectAll.indeterminate', $appJs);
        $this->assertStringContainsString("pick.checked = checked", $appJs);
        $this->assertStringContainsString("bar.hidden = count === 0", $appJs);
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertMatchesRegularExpression('/app\.js\?v=\d+/', $layout);
        $this->assertStringContainsString('initAssetFolderJump', $appJs);
        $this->assertStringContainsString('data-asset-folder-jump', $appJs);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", (string) file_get_contents(dirname(__DIR__) . '/app/Middleware/SecurityHeaders.php'));
    }

    public function testUploadFormShowsDestinationBanner(): void
    {
        $kind = 'file';
        $basePath = '/app/file';
        $folderId = 4;
        $folderOptions = [['id' => 4, 'label' => 'test', 'depth' => 0]];
        $folderBreadcrumb = [['id' => 4, 'name' => 'test']];
        $members = [];
        $currentUserId = 1;
        $fileTypes = [];
        $defaultShareMode = 'private';
        ob_start();
        require dirname(__DIR__) . '/views/app/assets-upload.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Verrà salvato in:', $html);
        $this->assertStringContainsString('Radice / test', $html);
        $this->assertStringContainsString('data-asset-dest-label', $html);
        $this->assertStringContainsString('href="/app/file?cartella=4"', $html);
        $this->assertStringContainsString('Annulla', $html);
    }

    public function testFlashSuccessLinkToRoot(): void
    {
        $flashes = [
            'success' => 'Caricamento completato in «test».',
            'success_link' => ['href' => '/app/file', 'label' => 'Vai alla radice'],
        ];
        ob_start();
        require dirname(__DIR__) . '/views/partials/flashes.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Caricamento completato in «test».', $html);
        $this->assertStringContainsString('href="/app/file"', $html);
        $this->assertStringContainsString('Vai alla radice', $html);
    }

    public function testFolderContentCounts(): void
    {
        [$ada] = $this->company();
        $hid = Household::ensure($ada);
        $root = CompanyAssetFolder::create([
            'household_id' => $hid,
            'user_id' => $ada,
            'kind' => CompanyAsset::KIND_FILE,
            'parent_id' => null,
            'name' => 'Root count',
        ]);
        CompanyAssetFolder::create([
            'household_id' => $hid,
            'user_id' => $ada,
            'kind' => CompanyAsset::KIND_FILE,
            'parent_id' => $root,
            'name' => 'Child count',
        ]);
        CompanyAsset::create([
            'user_id' => $ada,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'In root',
            'original_name' => 'in-root.txt',
            'path' => '/uploads/files/in-root.txt',
            'mime' => 'text/plain',
            'size_bytes' => 10,
            'share_mode' => 'private',
            'folder_id' => $root,
        ]);
        $counts = CompanyAssetFolder::contentCounts($hid, CompanyAsset::KIND_FILE, [$root]);
        $this->assertSame(1, $counts[$root]['folders']);
        $this->assertSame(1, $counts[$root]['assets']);
        $this->assertSame(2, $counts[$root]['total']);
    }

    public function testFolderCreateFormHasNameParentSaveCancel(): void
    {
        $kind = 'document';
        $basePath = '/app/documenti';
        $folderId = 7;
        $folderOptions = [
            ['id' => 7, 'label' => 'Contratti', 'depth' => 0],
            ['id' => 9, 'label' => '— 2026', 'depth' => 1],
        ];
        $folderBreadcrumb = [['id' => 7, 'name' => 'Contratti']];
        ob_start();
        require dirname(__DIR__) . '/views/app/assets-folder-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Nuova cartella', $html);
        $this->assertStringContainsString('action="/app/documenti/cartelle"', $html);
        $this->assertStringContainsString('name="name"', $html);
        $this->assertStringContainsString('name="parent_id"', $html);
        $this->assertStringContainsString('value="7"', $html);
        $this->assertStringContainsString('selected', $html);
        $this->assertStringContainsString('Salva', $html);
        $this->assertStringContainsString('Annulla', $html);
        $this->assertStringContainsString('href="/app/documenti?cartella=7"', $html);
        $this->assertStringContainsString('Verrà creata in:', $html);
        $this->assertStringContainsString('Radice / Contratti', $html);
        $this->assertStringContainsString('data-asset-dest-label', $html);

        $routes = (string) file_get_contents(dirname(__DIR__) . '/routes/web.php');
        $this->assertStringContainsString("'/documenti/cartelle/nuova'", $routes);
        $this->assertStringContainsString("'/file/cartelle/nuova'", $routes);
        $this->assertStringContainsString('createDocumentFolder', $routes);
        $this->assertStringContainsString('createFileFolder', $routes);
    }

    public function testAssetSharingModes(): void
    {
        [$ada, $bea] = $this->company();
        $hid = Household::ensure($ada);
        $privateId = CompanyAsset::create([
            'user_id' => $ada,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'title' => 'Privato',
            'original_name' => 'privato.pdf',
            'path' => '/uploads/documents/privato.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 100,
            'share_mode' => 'private',
        ]);
        $companyId = CompanyAsset::create([
            'user_id' => $ada,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'title' => 'Aziendale',
            'original_name' => 'aziendale.pdf',
            'path' => '/uploads/documents/aziendale.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 200,
            'share_mode' => 'company',
        ]);
        $selectedId = CompanyAsset::create([
            'user_id' => $ada,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'Selezionato',
            'original_name' => 'sel.zip',
            'path' => '/uploads/files/sel.zip',
            'mime' => 'application/zip',
            'size_bytes' => 300,
            'share_mode' => 'selected',
        ]);
        CompanyAsset::replaceShares($selectedId, [$bea]);

        $docsForBea = CompanyAsset::listed(CompanyAsset::KIND_DOCUMENT, $bea, $hid, [$ada, $bea]);
        $this->assertSame(['Aziendale'], array_column($docsForBea, 'title'));
        $this->assertNull(CompanyAsset::visibleTo($privateId, $bea));
        $this->assertNotNull(CompanyAsset::visibleTo($companyId, $bea));
        $this->assertNotNull(CompanyAsset::visibleTo($selectedId, $bea));
        $this->assertSame([$bea], CompanyAsset::sharedUserIds($selectedId));
    }

    /** @return array{0:int,1:int} */
    private function company(): array
    {
        $ada = User::create([
            'name' => 'Ada',
            'email' => 'ada-asset@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $bea = User::create([
            'name' => 'Bea',
            'email' => 'bea-asset@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-asset@example.test');
        Household::acceptToken($bea, $invite['token']);

        return [$ada, $bea];
    }
}
