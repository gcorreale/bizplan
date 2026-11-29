<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use RuntimeException;

/**
 * Magazzino condiviso dall'azienda: marchi, categorie, prodotti e movimenti.
 * La giacenza si ricalcola dai movimenti, in ordine di data.
 */
final class Warehouse
{
    /** @var array<string, string> */
    public const UNITS = [
        'pz' => 'pz',
        'kg' => 'kg',
        'g' => 'g',
        'm' => 'm',
        'mq' => 'm²',
        'l' => 'l',
        'conf' => 'conf.',
        'scatola' => 'scatola',
    ];

    /** @var array<string, string> */
    public const KINDS = [
        'in' => 'Carico',
        'out' => 'Scarico',
        'adjust' => 'Rettifica',
    ];

    public static function householdId(int $userId): int
    {
        return Household::ensure($userId);
    }

    /** @return list<array<string, mixed>> */
    public static function brands(int $householdId): array
    {
        return Database::fetchAll(
            'SELECT * FROM warehouse_brands WHERE household_id = ? ORDER BY name, id',
            [$householdId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function categories(int $householdId): array
    {
        return Database::fetchAll(
            'SELECT * FROM warehouse_categories WHERE household_id = ? ORDER BY name, id',
            [$householdId]
        );
    }

    /** @return array<string, mixed> */
    public static function brand(int $id, int $householdId): array
    {
        $row = Database::fetch(
            'SELECT * FROM warehouse_brands WHERE id = ? AND household_id = ? LIMIT 1',
            [$id, $householdId]
        );
        if ($row === null) {
            throw new RuntimeException('Marchio non trovato.');
        }

        return $row;
    }

    /** @return array<string, mixed> */
    public static function category(int $id, int $householdId): array
    {
        $row = Database::fetch(
            'SELECT * FROM warehouse_categories WHERE id = ? AND household_id = ? LIMIT 1',
            [$id, $householdId]
        );
        if ($row === null) {
            throw new RuntimeException('Categoria non trovata.');
        }

        return $row;
    }

    public static function saveBrand(int $householdId, int $userId, string $name, string $notes, int $id = 0): int
    {
        $name = self::clip($name, 120);
        if ($name === '') {
            throw new RuntimeException('Scrivi il nome del marchio.');
        }
        self::assertUniqueName('warehouse_brands', $householdId, $name, $id);
        $notes = self::clip($notes, 500);
        if ($id > 0) {
            self::brand($id, $householdId);
            Database::execute(
                'UPDATE warehouse_brands SET name = ?, notes = ?, updated_at = ? WHERE id = ? AND household_id = ?',
                [$name, $notes, date('Y-m-d H:i:s'), $id, $householdId]
            );

            return $id;
        }

        return Database::insert(
            'INSERT INTO warehouse_brands (household_id, user_id, name, notes) VALUES (?, ?, ?, ?)',
            [$householdId, $userId, $name, $notes]
        );
    }

    public static function saveCategory(int $householdId, int $userId, string $name, string $notes, int $id = 0): int
    {
        $name = self::clip($name, 120);
        if ($name === '') {
            throw new RuntimeException('Scrivi il nome della categoria.');
        }
        self::assertUniqueName('warehouse_categories', $householdId, $name, $id);
        $notes = self::clip($notes, 500);
        if ($id > 0) {
            self::category($id, $householdId);
            Database::execute(
                'UPDATE warehouse_categories SET name = ?, notes = ?, updated_at = ? WHERE id = ? AND household_id = ?',
                [$name, $notes, date('Y-m-d H:i:s'), $id, $householdId]
            );

            return $id;
        }

        return Database::insert(
            'INSERT INTO warehouse_categories (household_id, user_id, name, notes) VALUES (?, ?, ?, ?)',
            [$householdId, $userId, $name, $notes]
        );
    }

    public static function deleteBrand(int $id, int $householdId): void
    {
        self::brand($id, $householdId);
        $used = Database::fetch(
            'SELECT COUNT(*) AS c FROM warehouse_products WHERE household_id = ? AND brand_id = ?',
            [$householdId, $id]
        );
        if ((int) ($used['c'] ?? 0) > 0) {
            throw new RuntimeException('Ci sono prodotti con questo marchio. Spostali prima di eliminarlo.');
        }
        Database::execute('DELETE FROM warehouse_brands WHERE id = ? AND household_id = ?', [$id, $householdId]);
    }

    public static function deleteCategory(int $id, int $householdId): void
    {
        self::category($id, $householdId);
        $used = Database::fetch(
            'SELECT COUNT(*) AS c FROM warehouse_products WHERE household_id = ? AND category_id = ?',
            [$householdId, $id]
        );
        if ((int) ($used['c'] ?? 0) > 0) {
            throw new RuntimeException('Ci sono prodotti in questa categoria. Spostali prima di eliminarla.');
        }
        Database::execute('DELETE FROM warehouse_categories WHERE id = ? AND household_id = ?', [$id, $householdId]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function products(int $householdId): array
    {
        $rows = Database::fetchAll(
            'SELECT p.*, b.name AS brand_name, c.name AS category_name
             FROM warehouse_products p
             LEFT JOIN warehouse_brands b ON b.id = p.brand_id
             LEFT JOIN warehouse_categories c ON c.id = p.category_id
             WHERE p.household_id = ?
             ORDER BY p.name, p.id',
            [$householdId]
        );
        $stocks = self::stocks($householdId);
        foreach ($rows as &$row) {
            $qty = $stocks[(int) $row['id']] ?? 0.0;
            $row['stock'] = $qty;
            $row['low'] = (float) $row['min_qty'] > 0 && $qty <= (float) $row['min_qty'];
            $row['value'] = round($qty * (float) $row['unit_cost'], 2);
        }
        unset($row);

        return $rows;
    }

    /** @return array<string, mixed> */
    public static function product(int $id, int $householdId): array
    {
        $row = Database::fetch(
            'SELECT p.*, b.name AS brand_name, c.name AS category_name
             FROM warehouse_products p
             LEFT JOIN warehouse_brands b ON b.id = p.brand_id
             LEFT JOIN warehouse_categories c ON c.id = p.category_id
             WHERE p.id = ? AND p.household_id = ? LIMIT 1',
            [$id, $householdId]
        );
        if ($row === null) {
            throw new RuntimeException('Prodotto non trovato.');
        }
        $row['stock'] = self::stockOf((int) $row['id']);

        return $row;
    }

    /**
     * @param array{sku?:string, name?:string, brand_id?:int, category_id?:int, unit?:string, min_qty?:float, unit_cost?:float, location?:string, notes?:string, is_active?:int} $data
     */
    public static function saveProduct(int $householdId, int $userId, array $data, int $id = 0): int
    {
        $name = self::clip((string) ($data['name'] ?? ''), 160);
        if ($name === '') {
            throw new RuntimeException('Scrivi il nome del prodotto.');
        }
        $sku = self::clip((string) ($data['sku'] ?? ''), 40);
        if ($sku !== '') {
            $dup = Database::fetch(
                'SELECT id FROM warehouse_products WHERE household_id = ? AND sku = ? AND id <> ? LIMIT 1',
                [$householdId, $sku, $id]
            );
            if ($dup !== null) {
                throw new RuntimeException('Questo codice è già usato da un altro prodotto.');
            }
        }
        $brandId = self::optionalId('warehouse_brands', (int) ($data['brand_id'] ?? 0), $householdId);
        $categoryId = self::optionalId('warehouse_categories', (int) ($data['category_id'] ?? 0), $householdId);
        $unit = self::clip((string) ($data['unit'] ?? 'pz'), 16);
        if ($unit === '') {
            $unit = 'pz';
        }
        $min = max(0, round((float) ($data['min_qty'] ?? 0), 3));
        $cost = max(0, round((float) ($data['unit_cost'] ?? 0), 2));
        $location = self::clip((string) ($data['location'] ?? ''), 80);
        $notes = self::clip((string) ($data['notes'] ?? ''), 1000);
        $active = (int) ($data['is_active'] ?? 1) === 1 ? 1 : 0;
        if ($id > 0) {
            self::product($id, $householdId);
            Database::execute(
                'UPDATE warehouse_products
                 SET brand_id = ?, category_id = ?, sku = ?, name = ?, unit = ?, min_qty = ?, unit_cost = ?, location = ?, notes = ?, is_active = ?, updated_at = ?
                 WHERE id = ? AND household_id = ?',
                [$brandId, $categoryId, $sku, $name, $unit, $min, $cost, $location, $notes, $active, date('Y-m-d H:i:s'), $id, $householdId]
            );

            return $id;
        }

        return Database::insert(
            'INSERT INTO warehouse_products
             (household_id, user_id, brand_id, category_id, sku, name, unit, min_qty, unit_cost, location, notes, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$householdId, $userId, $brandId, $categoryId, $sku, $name, $unit, $min, $cost, $location, $notes, $active]
        );
    }

    public static function deleteProduct(int $id, int $householdId): void
    {
        self::product($id, $householdId);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::execute(
                'DELETE FROM warehouse_movements WHERE product_id = ? AND household_id = ?',
                [$id, $householdId]
            );
            Database::execute(
                'DELETE FROM warehouse_products WHERE id = ? AND household_id = ?',
                [$id, $householdId]
            );
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function movements(int $householdId, int $productId = 0, int $limit = 200): array
    {
        $sql = 'SELECT m.*, p.name AS product_name, p.sku, p.unit, u.name AS owner_name
                FROM warehouse_movements m
                JOIN warehouse_products p ON p.id = m.product_id
                LEFT JOIN users u ON u.id = m.user_id
                WHERE m.household_id = ?';
        $params = [$householdId];
        if ($productId > 0) {
            $sql .= ' AND m.product_id = ?';
            $params[] = $productId;
        }
        $sql .= ' ORDER BY m.happened_on DESC, m.id DESC LIMIT ' . max(1, min(500, $limit));

        return Database::fetchAll($sql, $params);
    }

    /**
     * @param array{product_id?:int, kind?:string, qty?:float, happened_on?:string, unit_cost?:float|null, supplier?:string, note?:string} $data
     */
    public static function record(int $householdId, int $userId, array $data): int
    {
        $product = self::product((int) ($data['product_id'] ?? 0), $householdId);
        $kind = (string) ($data['kind'] ?? '');
        if (!isset(self::KINDS[$kind])) {
            throw new RuntimeException('Scegli carico, scarico o rettifica.');
        }
        $qty = round((float) ($data['qty'] ?? 0), 3);
        if ($kind === 'adjust') {
            if ($qty < 0) {
                throw new RuntimeException('La giacenza rilevata non può essere negativa.');
            }
        } elseif ($qty <= 0) {
            throw new RuntimeException('La quantità deve essere maggiore di zero.');
        }
        $date = self::date((string) ($data['happened_on'] ?? ''));
        $cost = $data['unit_cost'] ?? null;
        $unitCost = ($cost === null || $cost === '') ? null : max(0, round((float) $cost, 2));
        $supplier = self::clip((string) ($data['supplier'] ?? ''), 120);
        $note = self::clip((string) ($data['note'] ?? ''), 300);
        if ($kind === 'out' && $qty > self::stockOf((int) $product['id']) + 0.0005) {
            throw new RuntimeException('Giacenza insufficiente per questo scarico.');
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $id = Database::insert(
                'INSERT INTO warehouse_movements
                 (household_id, user_id, product_id, kind, qty, unit_cost, supplier, note, happened_on)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$householdId, $userId, (int) $product['id'], $kind, $qty, $unitCost, $supplier, $note, $date]
            );
            self::assertStock((int) $product['id']);
            $latest = Database::fetch(
                'SELECT id FROM warehouse_movements WHERE product_id = ? ORDER BY happened_on DESC, id DESC LIMIT 1',
                [(int) $product['id']]
            );
            if ($kind === 'in' && $unitCost !== null && $unitCost > 0 && (int) ($latest['id'] ?? 0) === $id) {
                self::applyIncomingCost((int) $product['id'], $qty, $unitCost);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $id;
    }

    public static function deleteMovement(int $id, int $householdId): void
    {
        $row = Database::fetch(
            'SELECT * FROM warehouse_movements WHERE id = ? AND household_id = ? LIMIT 1',
            [$id, $householdId]
        );
        if ($row === null) {
            throw new RuntimeException('Movimento non trovato.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::execute(
                'DELETE FROM warehouse_movements WHERE id = ? AND household_id = ?',
                [$id, $householdId]
            );
            self::assertStock((int) $row['product_id']);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function stockOf(int $productId): float
    {
        $rows = Database::fetchAll(
            'SELECT kind, qty FROM warehouse_movements WHERE product_id = ? ORDER BY happened_on ASC, id ASC',
            [$productId]
        );

        return self::replay($rows);
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    public static function replay(array $rows): float
    {
        $qty = 0.0;
        foreach ($rows as $row) {
            $amount = (float) ($row['qty'] ?? 0);
            $qty = match ((string) ($row['kind'] ?? '')) {
                'in' => $qty + $amount,
                'out' => $qty - $amount,
                'adjust' => $amount,
                default => $qty,
            };
        }

        return round($qty, 3);
    }

    public static function formatQty(float $qty): string
    {
        $text = number_format($qty, 3, ',', '.');
        $text = rtrim(rtrim($text, '0'), ',');

        return $text === '' ? '0' : $text;
    }

    /** @return array<int, float> */
    private static function stocks(int $householdId): array
    {
        $rows = Database::fetchAll(
            'SELECT product_id, kind, qty FROM warehouse_movements WHERE household_id = ? ORDER BY happened_on ASC, id ASC',
            [$householdId]
        );
        $stock = [];
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['product_id']][] = $row;
        }
        foreach ($grouped as $productId => $moves) {
            $stock[$productId] = self::replay($moves);
        }

        return $stock;
    }

    private static function assertStock(int $productId): void
    {
        $rows = Database::fetchAll(
            'SELECT kind, qty FROM warehouse_movements WHERE product_id = ? ORDER BY happened_on ASC, id ASC',
            [$productId]
        );
        $qty = 0.0;
        foreach ($rows as $row) {
            $amount = (float) $row['qty'];
            $qty = match ((string) $row['kind']) {
                'in' => $qty + $amount,
                'out' => $qty - $amount,
                'adjust' => $amount,
                default => $qty,
            };
            if ($qty < -0.0005) {
                throw new RuntimeException('La giacenza non può andare sotto zero.');
            }
        }
    }

    private static function applyIncomingCost(int $productId, float $incomingQty, float $incomingCost): void
    {
        $product = Database::fetch('SELECT unit_cost FROM warehouse_products WHERE id = ?', [$productId]);
        if ($product === null) {
            return;
        }
        $after = self::stockOf($productId);
        $before = $after - $incomingQty;
        $old = (float) $product['unit_cost'];
        if ($before <= 0) {
            $avg = $incomingCost;
        } else {
            $avg = (($before * $old) + ($incomingQty * $incomingCost)) / ($before + $incomingQty);
        }
        Database::execute(
            'UPDATE warehouse_products SET unit_cost = ?, updated_at = ? WHERE id = ?',
            [round($avg, 2), date('Y-m-d H:i:s'), $productId]
        );
    }

    private static function optionalId(string $table, int $id, int $householdId): ?int
    {
        if ($id <= 0) {
            return null;
        }
        $row = Database::fetch(
            'SELECT id FROM ' . $table . ' WHERE id = ? AND household_id = ? LIMIT 1',
            [$id, $householdId]
        );
        if ($row === null) {
            throw new RuntimeException('La voce scelta non è nel magazzino dell’azienda.');
        }

        return $id;
    }

    private static function assertUniqueName(string $table, int $householdId, string $name, int $exceptId): void
    {
        $dup = Database::fetch(
            'SELECT id FROM ' . $table . ' WHERE household_id = ? AND LOWER(name) = LOWER(?) AND id <> ? LIMIT 1',
            [$householdId, $name, $exceptId]
        );
        if ($dup !== null) {
            throw new RuntimeException('Questo nome è già presente.');
        }
    }

    private static function date(string $value): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new RuntimeException('Indica una data valida.');
        }

        return $value;
    }

    private static function clip(string $value, int $max): string
    {
        $value = trim($value);
        if (mb_strlen($value) <= $max) {
            return $value;
        }

        return mb_substr($value, 0, $max);
    }
}
