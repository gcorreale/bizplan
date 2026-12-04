<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Models\CompanyAsset;
use App\Models\Household;
use App\Models\User;
use App\Services\FilePreview;
use App\Services\P7mExtractor;

final class FileViewerTest extends DatabaseTestCase
{
    public function testP7mExtractorUnwrapsSignedContentWithOpenSsl(): void
    {
        if (!$this->opensslAvailable()) {
            $this->markTestSkipped('openssl non disponibile');
        }
        $dir = sys_get_temp_dir() . '/bizplan-p7m-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        try {
            $payload = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\nBizPlan-P7M-Test";
            $inner = $dir . '/sample.pdf';
            file_put_contents($inner, $payload);
            $p7m = $this->signDetached($dir, $inner, 'sample.pdf.p7m');
            $this->assertFileExists($p7m);

            $result = P7mExtractor::extractFromFile($p7m, 'sample.pdf.p7m');
            $this->assertSame(1, $result['depth']);
            $this->assertSame('sample.pdf', $result['name']);
            $this->assertSame('pdf', $result['ext']);
            $this->assertSame('application/pdf', $result['mime']);
            $this->assertStringContainsString('BizPlan-P7M-Test', $result['content']);
            $this->assertStringStartsWith('%PDF', $result['content']);
        } finally {
            $this->wipeDir($dir);
        }
    }

    public function testNestedP7mAndOriginalName(): void
    {
        if (!$this->opensslAvailable()) {
            $this->markTestSkipped('openssl non disponibile');
        }
        $dir = sys_get_temp_dir() . '/bizplan-p7m-nest-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        try {
            $inner = $dir . '/contratto.docx';
            // Minimal ZIP header so mime heuristic can see PK
            file_put_contents($inner, "PK\x03\x04nested-docx-body");
            $once = $this->signDetached($dir, $inner, 'contratto.docx.p7m');
            $twice = $this->signDetached($dir, $once, 'contratto.docx.p7m.p7m');

            $result = P7mExtractor::extractFromFile($twice, 'contratto.docx.p7m.p7m');
            $this->assertGreaterThanOrEqual(2, $result['depth']);
            $this->assertSame('contratto.docx', $result['name']);
            $this->assertSame('docx', $result['ext']);
            $this->assertStringContainsString('nested-docx-body', $result['content']);
        } finally {
            $this->wipeDir($dir);
        }
    }

    public function testPemAndBase64P7m(): void
    {
        if (!$this->opensslAvailable()) {
            $this->markTestSkipped('openssl non disponibile');
        }
        $dir = sys_get_temp_dir() . '/bizplan-p7m-pem-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        try {
            $inner = $dir . '/note.txt';
            file_put_contents($inner, "Ciao dal P7M in PEM\n");
            $der = $this->signDetached($dir, $inner, 'note.txt.p7m');
            $derBytes = (string) file_get_contents($der);
            $pem = "-----BEGIN PKCS7-----\n"
                . chunk_split(base64_encode($derBytes), 64, "\n")
                . "-----END PKCS7-----\n";
            $pemPath = $dir . '/note.txt.p7m.pem';
            file_put_contents($pemPath, $pem);

            $fromPem = P7mExtractor::extractFromFile($pemPath, 'note.txt.p7m');
            $this->assertStringContainsString('Ciao dal P7M in PEM', $fromPem['content']);

            $b64Path = $dir . '/note.b64.p7m';
            file_put_contents($b64Path, base64_encode($derBytes));
            $fromB64 = P7mExtractor::extractFromFile($b64Path, 'note.txt.p7m');
            $this->assertStringContainsString('Ciao dal P7M in PEM', $fromB64['content']);
        } finally {
            $this->wipeDir($dir);
        }
    }

    public function testInvalidP7mGivesClearError(): void
    {
        $this->expectException(\RuntimeException::class);
        P7mExtractor::extractFromBytes('this is not pkcs7', 'broken.p7m');
    }

    public function testPreviewAccessControlAndPathTraversal(): void
    {
        [$ada, $bea] = $this->company();
        $hid = Household::ensure($ada);
        $uploads = App::path('public/uploads/files');
        if (!is_dir($uploads)) {
            mkdir($uploads, 0750, true);
        }
        $stored = $uploads . '/viewer-secret.pdf';
        file_put_contents($stored, "%PDF-1.4\nsecret-for-ada\n%%EOF\n");
        $id = CompanyAsset::create([
            'user_id' => $ada,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'Segreto',
            'original_name' => 'segreto.pdf',
            'path' => '/uploads/files/viewer-secret.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => filesize($stored) ?: 20,
            'share_mode' => 'private',
        ]);

        $this->assertNotNull(CompanyAsset::visibleTo($id, $ada));
        $this->assertNull(CompanyAsset::visibleTo($id, $bea));

        $outsider = User::create([
            'name' => 'Out',
            'email' => 'out-viewer@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $this->assertNull(CompanyAsset::visibleTo($id, $outsider));

        $this->assertNotNull(FilePreview::safeResolveUpload('/uploads/files/viewer-secret.pdf'));
        $this->assertNull(FilePreview::safeResolveUpload('/uploads/../.env'));
        $this->assertNull(FilePreview::safeResolveUpload('/uploads/files/../../composer.json'));
        $this->assertNull(FilePreview::safeResolveUpload('/etc/passwd'));
        $this->assertSame('pdf', FilePreview::viewerFor('a.pdf', 'application/pdf'));
        $this->assertSame('docx', FilePreview::viewerFor('a.docx', ''));
        $this->assertSame('xlsx', FilePreview::viewerFor('a.xlsx', ''));
        $this->assertSame('p7m', FilePreview::viewerFor('a.pdf.p7m', 'application/pkcs7-mime'));

        @unlink($stored);
    }

    public function testAssetsViewWiresInlinePreviewButtonAndViewer(): void
    {
        $kind = 'file';
        $basePath = '/app/file';
        $createPath = '/app/file/carica';
        $listOnly = true;
        $libraryMode = true;
        $currentUserId = 1;
        $members = [['id' => 1, 'name' => 'Ada']];
        $items = [[
            'library_key' => 'asset:42',
            'asset_id' => 42,
            'user_id' => 1,
            'share_mode' => 'private',
            'manageable' => true,
            'path' => '/uploads/files/brief.pdf',
            'title' => 'Brief',
            'original_name' => 'Brief.pdf',
            'size_bytes' => 10,
            'file_type' => '',
            'source_label' => 'Files',
            'source_url' => '/app/file',
            'detail' => '',
            'raw' => ['id' => 42, 'title' => 'Brief', 'file_type' => '', 'folder_id' => null],
            'owner_name' => 'Ada',
        ]];
        $folders = [];
        $folderOptions = [];
        $folderCounts = [];
        $folderBreadcrumb = [];
        $folderId = null;
        $canManageFolders = true;
        $folderCreatePath = '/app/file/cartelle/nuova';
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
        $quota = ['used' => 0, 'limit' => 100, 'percent' => 0, 'remaining' => 100];
        ob_start();
        require dirname(__DIR__) . '/views/app/assets.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('data-file-preview', $html);
        $this->assertStringContainsString('id="file-viewer"', $html);
        $this->assertStringContainsString('Salva come PDF', $html);
        $this->assertStringContainsString('/assets/js/file-viewer.js', $html);
        $this->assertStringContainsString(' Anteprima</button>', $html);

        $routes = (string) file_get_contents(dirname(__DIR__) . '/routes/web.php');
        $this->assertStringContainsString("'/file/{id}/anteprima'", $routes);
        $this->assertStringContainsString("'/documenti/{id}/contenuto'", $routes);
        $this->assertStringContainsString("'/file/{id}/pdf'", $routes);

        $csp = (string) file_get_contents(dirname(__DIR__) . '/app/Middleware/SecurityHeaders.php');
        $this->assertStringContainsString("worker-src 'self' blob:", $csp);

        $this->assertFileExists(dirname(__DIR__) . '/public/assets/vendor/pdfjs/VERSION.txt');
        $this->assertFileExists(dirname(__DIR__) . '/public/assets/vendor/mammoth/VERSION.txt');
        $this->assertFileExists(dirname(__DIR__) . '/public/assets/vendor/xlsx/VERSION.txt');
        $this->assertFileExists(dirname(__DIR__) . '/public/assets/vendor/html2pdf/VERSION.txt');
    }

    private function opensslAvailable(): bool
    {
        return is_executable('/usr/bin/openssl') || trim((string) shell_exec('command -v openssl 2>/dev/null')) !== '';
    }

    private function signDetached(string $dir, string $inputFile, string $outName): string
    {
        $key = $dir . '/key.pem';
        $cert = $dir . '/cert.pem';
        if (!is_file($key) || !is_file($cert)) {
            $cmd = 'openssl req -x509 -newkey rsa:2048 -keyout '
                . escapeshellarg($key) . ' -out ' . escapeshellarg($cert)
                . ' -days 1 -nodes -subj ' . escapeshellarg('/CN=BizPlanTest')
                . ' 2>/dev/null';
            exec($cmd, $o, $code);
            $this->assertSame(0, $code, 'generazione certificato openssl fallita');
        }
        $out = $dir . '/' . $outName;
        $cmd = 'openssl smime -sign -binary -nodetach -in ' . escapeshellarg($inputFile)
            . ' -signer ' . escapeshellarg($cert)
            . ' -inkey ' . escapeshellarg($key)
            . ' -outform DER -out ' . escapeshellarg($out) . ' 2>/dev/null';
        exec($cmd, $o2, $code2);
        $this->assertSame(0, $code2, 'firma smime fallita');
        $this->assertFileExists($out);
        return $out;
    }

    private function wipeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->wipeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /** @return array{0:int,1:int} */
    private function company(): array
    {
        $ada = User::create([
            'name' => 'Ada',
            'email' => 'ada-viewer@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $bea = User::create([
            'name' => 'Bea',
            'email' => 'bea-viewer@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-viewer@example.test');
        Household::acceptToken($bea, $invite['token']);

        return [$ada, $bea];
    }
}
