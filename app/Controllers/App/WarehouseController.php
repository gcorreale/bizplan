<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\HouseholdAccess;
use App\Models\Warehouse;
use RuntimeException;

final class WarehouseController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'warehouse', HouseholdAccess::ACTION_VIEW, '/app');
        $hid = Warehouse::householdId($uid);
        $vista = $request->string('vista', 'giacenze');
        if (!in_array($vista, ['giacenze', 'movimenti', 'prodotti', 'marchi', 'categorie'], true)) {
            $vista = 'giacenze';
        }
        $products = Warehouse::products($hid);
        $q = mb_strtolower($request->string('q'));
        $brandId = (int) $request->input('marchio', 0);
        $categoryId = (int) $request->input('categoria', 0);
        $lowOnly = $request->string('sotto') === '1';
        $filtered = [];
        foreach ($products as $product) {
            if ($brandId > 0 && (int) ($product['brand_id'] ?? 0) !== $brandId) {
                continue;
            }
            if ($categoryId > 0 && (int) ($product['category_id'] ?? 0) !== $categoryId) {
                continue;
            }
            if ($q !== '') {
                $hay = mb_strtolower(
                    (string) $product['name'] . ' ' . (string) $product['sku'] . ' ' . (string) $product['location']
                    . ' ' . (string) ($product['brand_name'] ?? '') . ' ' . (string) ($product['category_name'] ?? '')
                );
                if (!str_contains($hay, $q)) {
                    continue;
                }
            }
            if ($vista === 'giacenze' && (int) $product['is_active'] !== 1 && abs((float) $product['stock']) < 0.0005) {
                continue;
            }
            if ($lowOnly && empty($product['low'])) {
                continue;
            }
            $filtered[] = $product;
        }
        $value = 0.0;
        $lowCount = 0;
        $active = 0;
        foreach ($products as $product) {
            if ((int) $product['is_active'] === 1) {
                $active++;
            }
            if (!empty($product['low'])) {
                $lowCount++;
            }
            if ((float) $product['stock'] > 0) {
                $value += (float) $product['value'];
            }
        }
        $brands = Warehouse::brands($hid);
        $categories = Warehouse::categories($hid);
        $movements = Warehouse::movements($hid);
        $allowedIds = array_map(static fn (array $p): int => (int) ($p['id'] ?? 0), $filtered);
        $filteredMovements = $movements;
        if ($q !== '' || $brandId > 0 || $categoryId > 0) {
            $filteredMovements = array_values(array_filter(
                $movements,
                static function (array $row) use ($q, $brandId, $categoryId, $allowedIds): bool {
                    if (($brandId > 0 || $categoryId > 0) && !in_array((int) ($row['product_id'] ?? 0), $allowedIds, true)) {
                        return false;
                    }
                    if ($q === '') {
                        return true;
                    }
                    $hay = mb_strtolower(
                        (string) ($row['product_name'] ?? '') . ' '
                        . (string) ($row['note'] ?? '') . ' '
                        . (string) ($row['supplier'] ?? '') . ' '
                        . (string) ($row['owner_name'] ?? '') . ' '
                        . (string) ($row['sku'] ?? '')
                    );

                    return str_contains($hay, $q);
                }
            ));
        }
        $printQuery = array_filter([
            'vista' => $vista !== 'giacenze' ? $vista : null,
            'q' => $q !== '' ? $request->string('q') : null,
            'marchio' => $brandId > 0 ? (string) $brandId : null,
            'categoria' => $categoryId > 0 ? (string) $categoryId : null,
            'sotto' => $lowOnly ? '1' : null,
            'stampa' => '1',
        ], static fn ($v) => $v !== null && $v !== '');
        if ($request->string('stampa') === '1') {
            $printBrands = $brands;
            $printCategories = $categories;
            if ($vista === 'marchi' && $q !== '') {
                $printBrands = array_values(array_filter(
                    $printBrands,
                    static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['name'] ?? '')), $q)
                ));
            }
            if ($vista === 'categorie' && $q !== '') {
                $printCategories = array_values(array_filter(
                    $printCategories,
                    static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['name'] ?? '')), $q)
                ));
            }
            View::render('app.warehouse-print', [
                'title' => 'Stampa magazzino',
                'vista' => $vista,
                'products' => $vista === 'prodotti' ? $products : $filtered,
                'movements' => $filteredMovements,
                'brands' => $printBrands,
                'categories' => $printCategories,
                'q' => $request->string('q'),
                'brandId' => $brandId,
                'categoryId' => $categoryId,
                'lowOnly' => $lowOnly,
            ], '');
        }
        View::render('app.warehouse', [
            'title' => 'Magazzino',
            'vista' => $vista,
            'products' => $filtered,
            'allProducts' => $products,
            'brands' => $brands,
            'categories' => $categories,
            'movements' => $vista === 'movimenti' ? $filteredMovements : $movements,
            'q' => $request->string('q'),
            'brandId' => $brandId,
            'categoryId' => $categoryId,
            'lowOnly' => $lowOnly,
            'summary' => [
                'active' => $active,
                'low' => $lowCount,
                'value' => round($value, 2),
            ],
            'today' => date('Y-m-d'),
            'printUrl' => '/app/magazzino?' . http_build_query($printQuery),
            'chartStock' => $this->warehouseStockChart($filtered),
            'chartMoves' => $this->warehouseMoveChart($filteredMovements),
            'hasWarehouseFilters' => $q !== '' || $brandId > 0 || $categoryId > 0 || $lowOnly,
        ], 'app');
    }

    /**
     * @param list<array<string, mixed>> $products
     * @return list<array{label:string,total:float,count:int}>
     */
    private function warehouseStockChart(array $products): array
    {
        $bucket = [];
        foreach ($products as $product) {
            $label = trim((string) ($product['category_name'] ?? ''));
            if ($label === '') {
                $label = 'Senza categoria';
            }
            if (!isset($bucket[$label])) {
                $bucket[$label] = ['label' => $label, 'total' => 0.0, 'count' => 0];
            }
            $value = max(0.0, (float) ($product['value'] ?? 0));
            $bucket[$label]['total'] += $value;
            $bucket[$label]['count']++;
        }
        uasort($bucket, static fn (array $a, array $b): int => ($b['total'] <=> $a['total']) ?: strcmp((string) $a['label'], (string) $b['label']));
        $out = [];
        foreach ($bucket as $row) {
            $out[] = [
                'label' => (string) $row['label'],
                'total' => round((float) $row['total'], 2),
                'count' => (int) $row['count'],
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $moves
     * @return list<array{label:string,a:float,b:float}>
     */
    private function warehouseMoveChart(array $moves): array
    {
        $monthsIt = [1 => 'gen', 2 => 'feb', 3 => 'mar', 4 => 'apr', 5 => 'mag', 6 => 'giu', 7 => 'lug', 8 => 'ago', 9 => 'set', 10 => 'ott', 11 => 'nov', 12 => 'dic'];
        $bucket = [];
        foreach ($moves as $row) {
            $date = (string) ($row['happened_on'] ?? '');
            if (!preg_match('/^(\d{4})-(\d{2})/', $date, $m)) {
                continue;
            }
            $key = $m[1] . '-' . $m[2];
            if (!isset($bucket[$key])) {
                $monthNum = (int) $m[2];
                $bucket[$key] = [
                    'label' => ($monthsIt[$monthNum] ?? $m[2]) . ' ' . substr($m[1], 2),
                    'a' => 0.0,
                    'b' => 0.0,
                ];
            }
            $qty = abs((float) ($row['qty'] ?? 0));
            $kind = (string) ($row['kind'] ?? '');
            if ($kind === 'in') {
                $bucket[$key]['a'] += $qty;
            } elseif ($kind === 'out') {
                $bucket[$key]['b'] += $qty;
            } else {
                // rettifica: conta come carico se positiva non ha senso; split half? skip or add to both lightly
                // Use happened qty as out when setting lower stock is complex; skip adjust for trend clarity
            }
        }
        ksort($bucket);
        $out = [];
        foreach ($bucket as $row) {
            $out[] = [
                'label' => (string) $row['label'],
                'a' => round((float) $row['a'], 3),
                'b' => round((float) $row['b'], 3),
            ];
        }

        return $out;
    }

    public function createProduct(Request $request): void
    {
        $this->requireWarehouseEdit();
        $hid = Warehouse::householdId(Auth::userId());
        View::render('app.warehouse-product', [
            'title' => 'Nuovo prodotto',
            'product' => null,
            'brands' => Warehouse::brands($hid),
            'categories' => Warehouse::categories($hid),
        ], 'app');
    }

    public function editProduct(Request $request): void
    {
        $this->requireWarehouseEdit();
        $hid = Warehouse::householdId(Auth::userId());
        try {
            $product = Warehouse::product((int) $request->param('id'), $hid);
        } catch (RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/magazzino?vista=prodotti');
        }
        View::render('app.warehouse-product', [
            'title' => 'Modifica prodotto',
            'product' => $product,
            'brands' => Warehouse::brands($hid),
            'categories' => Warehouse::categories($hid),
        ], 'app');
    }

    public function storeProduct(Request $request): void
    {
        $this->requireWarehouseEdit();
        $this->saveProduct($request, 0);
    }

    public function updateProduct(Request $request): void
    {
        $this->requireWarehouseEdit();
        $this->saveProduct($request, (int) $request->param('id'));
    }

    public function destroyProduct(Request $request): void
    {
        $this->requireWarehouseEdit();
        $hid = Warehouse::householdId(Auth::userId());
        try {
            Warehouse::deleteProduct((int) $request->param('id'), $hid);
        } catch (RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/magazzino?vista=prodotti');
        }
        Session::flash('success', 'Prodotto eliminato, insieme ai suoi movimenti.');
        Response::redirect('/app/magazzino?vista=prodotti');
    }

    public function storeBrand(Request $request): void
    {
        $this->requireWarehouseEdit();
        $this->saveNamed($request, 'brand', 0);
    }

    public function updateBrand(Request $request): void
    {
        $this->requireWarehouseEdit();
        $this->saveNamed($request, 'brand', (int) $request->param('id'));
    }

    public function destroyBrand(Request $request): void
    {
        $this->requireWarehouseEdit();
        $this->destroyNamed($request, 'brand');
    }

    public function storeCategory(Request $request): void
    {
        $this->requireWarehouseEdit();
        $this->saveNamed($request, 'category', 0);
    }

    public function updateCategory(Request $request): void
    {
        $this->requireWarehouseEdit();
        $this->saveNamed($request, 'category', (int) $request->param('id'));
    }

    public function destroyCategory(Request $request): void
    {
        $this->requireWarehouseEdit();
        $this->destroyNamed($request, 'category');
    }

    public function storeMovement(Request $request): void
    {
        $this->requireWarehouseEdit();
        $uid = Auth::userId();
        $hid = Warehouse::householdId($uid);
        $cost = $request->string('unit_cost');
        try {
            Warehouse::record($hid, $uid, [
                'product_id' => (int) $request->input('product_id', 0),
                'kind' => $request->string('kind'),
                'qty' => self::amount($request->input('qty')),
                'happened_on' => $request->string('happened_on'),
                'unit_cost' => $cost === '' ? null : self::amount($cost),
                'supplier' => $request->string('supplier'),
                'note' => $request->string('note'),
            ]);
        } catch (RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/magazzino');
        }
        Session::flash('success', 'Movimento registrato.');
        Response::redirect('/app/magazzino');
    }

    public function destroyMovement(Request $request): void
    {
        $this->requireWarehouseEdit();
        $hid = Warehouse::householdId(Auth::userId());
        try {
            Warehouse::deleteMovement((int) $request->param('id'), $hid);
        } catch (RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/magazzino?vista=movimenti');
        }
        Session::flash('success', 'Movimento eliminato.');
        Response::redirect('/app/magazzino?vista=movimenti');
    }

    private function saveProduct(Request $request, int $id): void
    {
        $uid = Auth::userId();
        $hid = Warehouse::householdId($uid);
        try {
            Warehouse::saveProduct($hid, $uid, [
                'sku' => $request->string('sku'),
                'name' => $request->string('name'),
                'brand_id' => (int) $request->input('brand_id', 0),
                'category_id' => (int) $request->input('category_id', 0),
                'unit' => $request->string('unit', 'pz'),
                'min_qty' => self::amount($request->input('min_qty', 0)),
                'unit_cost' => self::amount($request->input('unit_cost', 0)),
                'location' => $request->string('location'),
                'notes' => $request->string('notes'),
                'is_active' => $request->bool('is_active') ? 1 : 0,
            ], $id);
        } catch (RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect($id > 0 ? '/app/magazzino/prodotti/' . $id : '/app/magazzino/prodotti/nuovo');
        }
        Session::flash('success', $id > 0 ? 'Prodotto aggiornato.' : 'Prodotto aggiunto.');
        Response::redirect('/app/magazzino?vista=prodotti');
    }

    private function saveNamed(Request $request, string $type, int $id): void
    {
        $uid = Auth::userId();
        $hid = Warehouse::householdId($uid);
        $vista = $type === 'brand' ? 'marchi' : 'categorie';
        try {
            if ($type === 'brand') {
                Warehouse::saveBrand($hid, $uid, $request->string('name'), $request->string('notes'), $id);
            } else {
                Warehouse::saveCategory($hid, $uid, $request->string('name'), $request->string('notes'), $id);
            }
        } catch (RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/magazzino?vista=' . $vista);
        }
        Session::flash('success', $type === 'brand' ? 'Marchio salvato.' : 'Categoria salvata.');
        Response::redirect('/app/magazzino?vista=' . $vista);
    }

    private function destroyNamed(Request $request, string $type): void
    {
        $hid = Warehouse::householdId(Auth::userId());
        $vista = $type === 'brand' ? 'marchi' : 'categorie';
        try {
            if ($type === 'brand') {
                Warehouse::deleteBrand((int) $request->param('id'), $hid);
            } else {
                Warehouse::deleteCategory((int) $request->param('id'), $hid);
            }
        } catch (RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/magazzino?vista=' . $vista);
        }
        Session::flash('success', $type === 'brand' ? 'Marchio eliminato.' : 'Categoria eliminata.');
        Response::redirect('/app/magazzino?vista=' . $vista);
    }

    private function requireWarehouseEdit(): void
    {
        HouseholdAccess::require(Auth::userId(), 'warehouse', HouseholdAccess::ACTION_EDIT, '/app/magazzino');
    }

    private static function amount(mixed $value): float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }
        if (!is_numeric($value)) {
            throw new RuntimeException('Quantità o importo non valido.');
        }

        return round((float) $value, 3);
    }
}
