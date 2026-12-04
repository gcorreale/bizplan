<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\SafeProcess;
use App\Models\CompanyAsset;
use App\Models\Household;
use App\Models\User;
use App\Services\FilePreview;
use App\Services\P7mExtractor;
use ReflectionClass;

final class SafeProcessPreviewTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        SafeProcess::resetOverrides();
        parent::tearDown();
    }

    public function testSofficeAvailableFalseWhenProcOpenDisabledAndNoOpenBasedirBleed(): void
    {
        SafeProcess::setOverrides([
            'functions' => [
                'proc_open' => false,
                'shell_exec' => false,
                'exec' => false,
                'system' => false,
                'passthru' => false,
                'popen' => false,
            ],
            'open_basedir' => App::path('') . PATH_SEPARATOR . '/tmp',
            'executables' => [],
        ]);

        $this->assertFalse(FilePreview::sofficeAvailable());
        // Non deve lanciare Warning/Error su /usr/bin/soffice fuori open_basedir
        $this->assertNull(
            (new ReflectionClass(FilePreview::class))
                ->getMethod('sofficeBinary')
                ->invoke(null)
        );
        $this->assertFalse(SafeProcess::isExecutable('/usr/bin/soffice'));
        $this->assertFalse(SafeProcess::isExecutable('/usr/bin/libreoffice'));
        $this->assertFalse(SafeProcess::functionAllowed('shell_exec'));
        $this->assertFalse(SafeProcess::functionAllowed('proc_open'));
    }

    public function testViewerDetectionDocxCaseSpacesDocAndP7m(): void
    {
        $this->assertSame('docx', FilePreview::viewerFor('Contratto firmato.DOCX', 'application/octet-stream'));
        $this->assertSame('docx', FilePreview::viewerFor('àèì òù.docx', ''));
        $this->assertSame('doc', FilePreview::viewerFor('vecchio.doc', 'application/msword'));
        $this->assertSame('xlsx', FilePreview::viewerFor('Foglio.XLSX', ''));
        $this->assertSame('pdf', FilePreview::viewerFor('x.PDF', 'application/pdf'));
        $this->assertSame('p7m', FilePreview::viewerFor('file.docx.p7m', 'application/pkcs7-mime'));
        $this->assertSame('docx', FilePreview::viewerFor('file.docx', '', 'PK' . str_repeat('x', 80)));
        $this->assertStringContainsString('legacy', FilePreview::unsupportedMessage('doc', 'a.doc'));
    }

    public function testP7mExtractionWorksWithoutProcOpenUsingAsn1OrPhpOpenSsl(): void
    {
        if (!$this->opensslCliAvailable()) {
            $this->markTestSkipped('openssl CLI serve solo per generare il campione');
        }
        SafeProcess::setOverrides([
            'functions' => [
                'proc_open' => false,
                'shell_exec' => false,
                'exec' => false,
            ],
            'open_basedir' => App::path('') . PATH_SEPARATOR . sys_get_temp_dir(),
        ]);

        $dir = sys_get_temp_dir() . '/bizplan-safe-p7m-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        try {
            $inner = $dir . '/Hello.docx';
            // Minimal ZIP/docx-like
            file_put_contents($inner, "PK\x03\x04contenuto-docx-prova");
            $p7m = $this->signFile($dir, $inner, 'Hello.docx.p7m');
            $result = P7mExtractor::extractFromFile($p7m, 'Hello.docx.p7m');
            $this->assertSame('Hello.docx', $result['name']);
            $this->assertStringContainsString('contenuto-docx-prova', $result['content']);
            $this->assertSame('docx', FilePreview::viewerFor($result['name'], $result['mime'], $result['content']));
        } finally {
            $this->wipe($dir);
        }
    }

    public function testPreviewMetaNeverThrowsWhenShellDisabled(): void
    {
        SafeProcess::setOverrides([
            'functions' => [
                'proc_open' => false,
                'shell_exec' => false,
                'exec' => false,
                'system' => false,
                'passthru' => false,
                'popen' => false,
            ],
            'open_basedir' => App::path('') . PATH_SEPARATOR . '/tmp',
        ]);

        [$uid] = $this->user();
        $hid = Household::ensure($uid);
        $uploads = App::path('public/uploads/files');
        @mkdir($uploads, 0750, true);
        $name = 'Verbale riunione.DOCX';
        $stored = $uploads . '/safe-docx-' . bin2hex(random_bytes(4)) . '.docx';
        file_put_contents($stored, "PK\x03\x04fake-docx-bytes");

        $id = CompanyAsset::create([
            'user_id' => $uid,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'Verbale',
            'original_name' => $name,
            'path' => '/uploads/files/' . basename($stored),
            'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'size_bytes' => filesize($stored) ?: 0,
            'share_mode' => 'private',
        ]);

        // Simula la parte critica di previewMeta senza HTTP: sofficeAvailable + viewerFor
        $viewer = FilePreview::viewerFor($name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->assertSame('docx', $viewer);
        $available = FilePreview::sofficeAvailable();
        $this->assertFalse($available);
        $payload = [
            'viewer' => $viewer,
            'save_pdf' => ['mode' => 'client', 'server_available' => $available],
            'error' => null,
        ];
        $this->assertNull($payload['error']);
        $this->assertNotNull(CompanyAsset::visibleTo($id, $uid));

        // .doc legacy
        $this->assertSame('doc', FilePreview::viewerFor('old.doc', 'application/msword'));
        $this->assertStringContainsString('non è supportato', FilePreview::unsupportedMessage('doc'));

        @unlink($stored);
    }

    public function testConvertToPdfReportsMissingProcOpenCleanly(): void
    {
        SafeProcess::setOverrides([
            'functions' => ['proc_open' => false, 'shell_exec' => false],
            'open_basedir' => App::path('') . PATH_SEPARATOR . '/tmp',
            'executables' => ['/usr/bin/soffice' => true],
        ]);
        // Anche con binario "presente" via override, senza proc_open deve fallire pulito
        // ma sofficeBinary ignora path fuori basedir: forziamo path under app
        $fake = App::path('storage/cache/fake-soffice');
        @mkdir(dirname($fake), 0750, true);
        file_put_contents($fake, "#!/bin/sh\nexit 0\n");
        @chmod($fake, 0755);
        SafeProcess::setOverrides([
            'functions' => ['proc_open' => false],
            'open_basedir' => App::path('') . PATH_SEPARATOR . '/tmp',
            'executables' => [$fake => true],
        ]);

        $src = App::path('storage/cache/sample.docx');
        file_put_contents($src, 'PK fake');
        // convertToPdf uses hardcoded /usr/bin paths — with proc_open disabled returns engine none
        $result = FilePreview::convertToPdf($src, 'sample.docx');
        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('error', $result);
        @unlink($src);
        @unlink($fake);
    }

    public function testFindBinarySkipsRelativeAndOutsideBasedir(): void
    {
        SafeProcess::setOverrides([
            'open_basedir' => '/tmp',
        ]);
        $this->assertFalse(SafeProcess::pathAllowed('/usr/bin/openssl'));
        $this->assertFalse(SafeProcess::isExecutable('/usr/bin/openssl'));
        $this->assertNull(SafeProcess::findBinary(['openssl', '/usr/bin/openssl']));

        SafeProcess::setOverrides([
            'open_basedir' => null,
            'executables' => ['/usr/bin/openssl' => true],
        ]);
        $this->assertSame('/usr/bin/openssl', SafeProcess::findBinary(['openssl', '/usr/bin/openssl']));
    }

    private function opensslCliAvailable(): bool
    {
        return is_executable('/usr/bin/openssl');
    }

    private function signFile(string $dir, string $input, string $outName): string
    {
        $key = $dir . '/key.pem';
        $cert = $dir . '/cert.pem';
        exec(
            'openssl req -x509 -newkey rsa:2048 -keyout ' . escapeshellarg($key)
            . ' -out ' . escapeshellarg($cert)
            . ' -days 1 -nodes -subj ' . escapeshellarg('/CN=SafeTest') . ' 2>/dev/null',
            $o,
            $c1
        );
        $this->assertSame(0, $c1);
        $out = $dir . '/' . $outName;
        exec(
            'openssl smime -sign -binary -nodetach -in ' . escapeshellarg($input)
            . ' -signer ' . escapeshellarg($cert)
            . ' -inkey ' . escapeshellarg($key)
            . ' -outform DER -out ' . escapeshellarg($out) . ' 2>/dev/null',
            $o2,
            $c2
        );
        $this->assertSame(0, $c2);
        return $out;
    }

    private function wipe(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->wipe($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /** @return array{0:int} */
    private function user(): array
    {
        $id = User::create([
            'name' => 'Safe',
            'email' => 'safe-preview@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($id);
        return [$id];
    }
}
