<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\CompanyAsset;
use App\Models\Contact;
use App\Models\Household;
use App\Models\User;

final class CompanyAssetTest extends DatabaseTestCase
{
    public function testMigrationCreatesAssetTablesAndJobRole(): void
    {
        $hu = array_column(Database::fetchAll('PRAGMA table_info(household_users)'), 'name');
        $this->assertContains('job_role', $hu);
        $assets = Database::fetchAll("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('company_assets','company_asset_shares')");
        $this->assertEqualsCanonicalizing(
            ['company_asset_shares', 'company_assets'],
            array_column($assets, 'name')
        );
        $cols = array_column(Database::fetchAll('PRAGMA table_info(company_assets)'), 'name');
        foreach (['supplier', 'category', 'cost_center', 'description', 'invoice_number', 'document_date', 'currency', 'file_type'] as $col) {
            $this->assertContains($col, $cols);
        }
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
