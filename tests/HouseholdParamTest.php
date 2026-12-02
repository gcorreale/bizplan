<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Household;
use App\Models\HouseholdParam;
use App\Models\User;

final class HouseholdParamTest extends DatabaseTestCase
{
    public function testMigrationCreatesParamOptionsTable(): void
    {
        $tables = array_column(Database::fetchAll("SELECT name FROM sqlite_master WHERE type = 'table'"), 'name');
        $this->assertContains('household_param_options', $tables);
    }

    public function testSeedAndCustomRecipientType(): void
    {
        $uid = User::create([
            'name' => 'Param User',
            'email' => 'param-user@example.test',
            'password' => 'x',
            'status' => 1,
        ]);
        $hid = Household::ensure($uid);
        $options = HouseholdParam::options(HouseholdParam::CATALOG_RECIPIENT_TYPES, $hid);
        $this->assertArrayHasKey('fornitore', $options);
        $this->assertArrayHasKey('altro', $options);
        $fileTypes = HouseholdParam::options(HouseholdParam::CATALOG_FILE_TYPES, $hid);
        $this->assertArrayHasKey('documento', $fileTypes);
        $this->assertArrayHasKey('foto', $fileTypes);
        $this->assertSame('Tipo file', HouseholdParam::catalogs()[HouseholdParam::CATALOG_FILE_TYPES]);

        $key = HouseholdParam::addCustom($hid, HouseholdParam::CATALOG_RECIPIENT_TYPES, 'Assicurazione');
        $this->assertNotSame('', $key);
        $this->assertSame('assicurazione', $key);
        $again = HouseholdParam::options(HouseholdParam::CATALOG_RECIPIENT_TYPES, $hid);
        $this->assertArrayHasKey('assicurazione', $again);
        $this->assertSame('Assicurazione', $again['assicurazione']);
        $this->assertSame('Assicurazione', deadline_recipient_type_label('assicurazione', $hid));
    }

    public function testParametriPanelShowsCatalogAndAddForm(): void
    {
        $paramCatalogs = HouseholdParam::catalogs();
        $activeCatalog = HouseholdParam::CATALOG_RECIPIENT_TYPES;
        $paramOptions = [
            $activeCatalog => [
                [
                    'id' => 1,
                    'option_key' => 'fornitore',
                    'option_label' => 'Fornitore',
                    'is_active' => 1,
                    'catalog' => $activeCatalog,
                ],
            ],
        ];
        $canEditParams = true;
        ob_start();
        require dirname(__DIR__) . '/views/app/azienda-parametri.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Parametri', $html);
        $this->assertStringContainsString('Tipo destinatario', $html);
        $this->assertStringContainsString('name="label"', $html);
        $this->assertStringContainsString('Aggiungi voce', $html);
        $this->assertStringContainsString('data-deadline-recipient-type', (string) file_get_contents(dirname(__DIR__) . '/views/app/deadline-form.php'));
        $this->assertStringContainsString('recipient_type_other', (string) file_get_contents(dirname(__DIR__) . '/views/app/deadline-form.php'));
    }
}
