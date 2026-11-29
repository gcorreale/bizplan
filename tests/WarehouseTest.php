<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Models\Warehouse;
use App\Services\UserDataPortability;
use RuntimeException;

final class WarehouseTest extends DatabaseTestCase
{
    public function testStockFollowsLoadsUnloadsAndAdjustments(): void
    {
        $user = $this->user('Ada', 'ada-wh@example.test');
        $hid = Warehouse::householdId($user);
        $brand = Warehouse::saveBrand($hid, $user, 'Bosch', '');
        $category = Warehouse::saveCategory($hid, $user, 'Utensili', '');
        $product = Warehouse::saveProduct($hid, $user, [
            'name' => 'Trapano',
            'sku' => 'TR-1',
            'brand_id' => $brand,
            'category_id' => $category,
            'unit' => 'pz',
            'min_qty' => 2,
            'unit_cost' => 0,
            'location' => 'S1',
        ]);

        Warehouse::record($hid, $user, [
            'product_id' => $product,
            'kind' => 'in',
            'qty' => 5,
            'happened_on' => '2026-11-01',
            'unit_cost' => 80,
            'supplier' => 'Ferramenta',
        ]);
        $this->assertSame(5.0, Warehouse::stockOf($product));
        $saved = Warehouse::product($product, $hid);
        $this->assertSame(80.0, (float) $saved['unit_cost']);

        Warehouse::record($hid, $user, [
            'product_id' => $product,
            'kind' => 'in',
            'qty' => 5,
            'happened_on' => '2026-11-02',
            'unit_cost' => 100,
        ]);
        $this->assertSame(90.0, (float) Warehouse::product($product, $hid)['unit_cost']);

        Warehouse::record($hid, $user, [
            'product_id' => $product,
            'kind' => 'out',
            'qty' => 3,
            'happened_on' => '2026-11-03',
        ]);
        $this->assertSame(7.0, Warehouse::stockOf($product));

        try {
            Warehouse::record($hid, $user, [
                'product_id' => $product,
                'kind' => 'out',
                'qty' => 8,
                'happened_on' => '2026-11-04',
            ]);
            $this->fail('Lo scarico oltre giacenza doveva essere rifiutato.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('insufficiente', $exception->getMessage());
        }
        $this->assertSame(7.0, Warehouse::stockOf($product));

        Warehouse::record($hid, $user, [
            'product_id' => $product,
            'kind' => 'adjust',
            'qty' => 2,
            'happened_on' => '2026-11-05',
        ]);
        $this->assertSame(2.0, Warehouse::stockOf($product));
        $listed = Warehouse::products($hid);
        $this->assertTrue($listed[0]['low']);
        $this->assertSame(180.0, $listed[0]['value']);
    }

    public function testDeletingAMovementCannotDriveStockNegative(): void
    {
        $user = $this->user('Neri', 'neri-wh@example.test');
        $hid = Warehouse::householdId($user);
        $product = Warehouse::saveProduct($hid, $user, ['name' => 'Vite', 'unit' => 'pz']);
        $load = Warehouse::record($hid, $user, [
            'product_id' => $product,
            'kind' => 'in',
            'qty' => 4,
            'happened_on' => '2026-11-01',
        ]);
        Warehouse::record($hid, $user, [
            'product_id' => $product,
            'kind' => 'out',
            'qty' => 4,
            'happened_on' => '2026-11-02',
        ]);
        try {
            Warehouse::deleteMovement($load, $hid);
            $this->fail('Cancellare il carico doveva lasciare lo scarico scoperto.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('sotto zero', $exception->getMessage());
        }
        $this->assertSame(0.0, Warehouse::stockOf($product));
    }

    public function testBrandStaysWhileAProductUsesItAndAnotherCompanyDoesNotSeeIt(): void
    {
        $ada = $this->user('Ada', 'ada-house@example.test');
        $bea = $this->user('Bea', 'bea-house@example.test');
        $adaHouse = Warehouse::householdId($ada);
        $beaHouse = Warehouse::householdId($bea);
        $brand = Warehouse::saveBrand($adaHouse, $ada, 'Makita', '');
        Warehouse::saveProduct($adaHouse, $ada, ['name' => 'Smerigliatrice', 'brand_id' => $brand]);

        try {
            Warehouse::deleteBrand($brand, $adaHouse);
            $this->fail('Il marchio usato da un prodotto doveva restare.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('prodotti', $exception->getMessage());
        }
        $this->assertSame([], Warehouse::products($beaHouse));
        $this->assertSame('Makita', Warehouse::brands($adaHouse)[0]['name']);
    }

    public function testWarehouseRoundTripKeepsStockInTheImporterCompany(): void
    {
        $ada = $this->user('Ada', 'ada-port@example.test');
        $bia = $this->user('Bia', 'bia-port@example.test');
        $hid = Warehouse::householdId($ada);
        $brand = Warehouse::saveBrand($hid, $ada, 'Fischer', '');
        $product = Warehouse::saveProduct($hid, $ada, [
            'name' => 'Tassello',
            'sku' => 'T-8',
            'brand_id' => $brand,
            'unit' => 'conf',
            'min_qty' => 1,
        ]);
        Warehouse::record($hid, $ada, [
            'product_id' => $product,
            'kind' => 'in',
            'qty' => 6,
            'happened_on' => '2026-11-10',
            'supplier' => 'Edil',
        ]);

        $document = UserDataPortability::export($ada, ['warehouse']);
        $imported = UserDataPortability::import($bia, $document, ['warehouse'], 'add');
        $this->assertSame(3, $imported['imported']['warehouse']);

        $rows = Warehouse::products(Warehouse::householdId($bia));
        $this->assertCount(1, $rows);
        $this->assertSame('Tassello', $rows[0]['name']);
        $this->assertSame('Fischer', $rows[0]['brand_name']);
        $this->assertSame(6.0, (float) $rows[0]['stock']);
        $this->assertSame(6.0, Warehouse::stockOf((int) Warehouse::products($hid)[0]['id']));
    }

    private function user(string $name, string $email): int
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'hash',
            'status' => 1,
        ]);
    }
}
