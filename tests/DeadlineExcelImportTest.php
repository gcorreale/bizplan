<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Xlsx;
use App\Models\Deadline;
use App\Models\User;
use App\Services\DeadlineExcelImport;

final class DeadlineExcelImportTest extends DatabaseTestCase
{
    public function testTemplateRoundTripImport(): void
    {
        $uid = $this->user('Importa', 'import-scadenze@example.test');
        $binary = DeadlineExcelImport::templateBinary();
        $tmp = tempnam(sys_get_temp_dir(), 'scad');
        $this->assertNotFalse($tmp);
        $path = $tmp . '.xlsx';
        @unlink($tmp);
        file_put_contents($path, $binary);

        $rows = Xlsx::read($path);
        $this->assertSame('data scad.', $rows[0][0] ?? null);

        $result = DeadlineExcelImport::importRows($uid, $rows, false);
        @unlink($path);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(0, $result['duplicates']);
        $items = Deadline::listed([$uid], $uid);
        $this->assertCount(1, $items);
        $this->assertSame('Canone software', (string) $items[0]['title']);
        $this->assertSame('2025-05-15', (string) $items[0]['due_on']);
        $this->assertSame('Fornitore Esempio', (string) $items[0]['recipient']);
        $this->assertEqualsWithDelta(1234.56, (float) $items[0]['amount'], 0.001);
    }

    public function testSkipsDuplicatesAgainstExistingAndWithinFile(): void
    {
        $uid = $this->user('Dup', 'dup-scadenze@example.test');
        $rows = [
            ['data scad.', 'a favore di', 'descrizione', 'importo'],
            ['10/07/2025', 'Acme', 'Affitto', '500,00'],
            ['10/07/2025', 'Acme', 'Affitto', '500'],
            ['11/07/2025', 'Beta', 'Utenza', '80'],
        ];
        $first = DeadlineExcelImport::importRows($uid, $rows, false);
        $this->assertSame(2, $first['imported']);
        $this->assertSame(1, $first['duplicates']);

        $again = DeadlineExcelImport::importRows($uid, $rows, false);
        $this->assertSame(0, $again['imported']);
        $this->assertSame(3, $again['duplicates']);
        $this->assertCount(2, Deadline::listed([$uid], $uid));
    }

    public function testReadsUserTemplateHeaders(): void
    {
        $path = '/home/ubuntu/.cursor/projects/agent-repos-bizplan/uploads/template_scadenze_6e14.xlsx';
        if (!is_file($path)) {
            $this->markTestSkipped('Template utente non presente.');
        }
        $rows = Xlsx::read($path);
        $this->assertGreaterThanOrEqual(2, count($rows));
        $joined = implode(' | ', $rows[1] ?? []);
        $this->assertStringContainsString('data scad', mb_strtolower($joined));
        $this->assertStringContainsString('descrizione', mb_strtolower($joined));
        $this->assertStringContainsString('importo', mb_strtolower($joined));

        $uid = $this->user('Hdr', 'hdr-scadenze@example.test');
        $result = DeadlineExcelImport::importRows($uid, $rows, false);
        $this->assertSame(0, $result['imported']);
    }

    public function testMapsSpacedOrAliasHeaders(): void
    {
        $uid = $this->user('Alias', 'alias-scadenze@example.test');
        $rows = [
            ['DATA SCAD.', 'a favore di…..', 'descrizione', 'importo'],
            ['01/06/2025', 'Acme Spa', 'Affitto ufficio', '900'],
            ['', '', '', ''],
        ];
        $result = DeadlineExcelImport::importRows($uid, $rows, true);
        $this->assertSame(1, $result['imported']);
        $items = Deadline::listed([$uid], $uid);
        $this->assertSame('Affitto ufficio', (string) $items[0]['title']);
        $this->assertSame('2025-06-01', (string) $items[0]['due_on']);
        $this->assertSame(1, (int) $items[0]['shared_with_family']);
    }

    private function user(string $name, string $email): int
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'hash',
            'status' => 1,
            'must_change_password' => 0,
            'newsletter_opt_in' => 0,
            'storage_quota_bytes' => 209715200,
            'subscription_status' => 'active',
        ]);
    }
}
