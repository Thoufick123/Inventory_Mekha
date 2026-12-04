<?php

namespace App\Services;

use App\Core\DB;
use InvalidArgumentException;
use RuntimeException;

class CashDenominationService {
    private const FIXED_COIN_DENOMINATIONS = ['1.00', '2.00', '5.00', '10.00', '20.00', '100.00'];

    public static function ensureSchema(): void {
        DB::query(
            "CREATE TABLE IF NOT EXISTS cashier_coin_denominations (
                id INT NOT NULL AUTO_INCREMENT,
                concern_id INT NOT NULL,
                denomination_value DECIMAL(10,2) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by INT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_ccd_concern_active (concern_id, is_active, denomination_value),
                CONSTRAINT fk_ccd_concern FOREIGN KEY (concern_id) REFERENCES concerns(id) ON DELETE CASCADE,
                CONSTRAINT fk_ccd_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public static function listForConcern(int $concernId, bool $includeInactive = false): array {
        $sql = "SELECT id, denomination_value FROM cashier_coin_denominations WHERE concern_id = ?";
        if (!$includeInactive) {
            $sql .= " AND is_active = 1";
        }
        $sql .= " ORDER BY denomination_value DESC, id ASC";

        return DB::fetchAll($sql, [$concernId]);
    }

    public static function create(int $concernId, string $rawValue, ?int $userId): void {
        $value = self::normalizeValue($rawValue);
        self::assertAvailableValue($concernId, $value);

        DB::query(
            "INSERT INTO cashier_coin_denominations (concern_id, denomination_value, created_by)
             VALUES (?, ?, ?)",
            [$concernId, $value, $userId]
        );
    }

    public static function update(int $concernId, int $id, string $rawValue): void {
        $value = self::normalizeValue($rawValue);
        $existing = DB::fetch(
            "SELECT id FROM cashier_coin_denominations WHERE id = ? AND concern_id = ? AND is_active = 1",
            [$id, $concernId]
        );
        if (!$existing) {
            throw new RuntimeException('Custom coin denomination not found.');
        }
        self::assertAvailableValue($concernId, $value, $id);

        DB::query(
            "UPDATE cashier_coin_denominations SET denomination_value = ? WHERE id = ? AND concern_id = ?",
            [$value, $id, $concernId]
        );
    }

    public static function delete(int $concernId, int $id): void {
        $result = DB::query(
            "UPDATE cashier_coin_denominations SET is_active = 0 WHERE id = ? AND concern_id = ? AND is_active = 1",
            [$id, $concernId]
        );
        if ($result->rowCount() < 1) {
            throw new RuntimeException('Custom coin denomination not found.');
        }
    }

    public static function normalizeValue(string $rawValue): string {
        $value = trim($rawValue);
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $value) !== 1 || (float)$value <= 0 || (float)$value > 100000) {
            throw new InvalidArgumentException('Coin denomination must be between ₹0.01 and ₹100,000.00.');
        }

        return number_format((float)$value, 2, '.', '');
    }

    private static function assertAvailableValue(int $concernId, string $value, ?int $excludeId = null): void {
        if (in_array($value, self::FIXED_COIN_DENOMINATIONS, true)) {
            throw new InvalidArgumentException('This coin denomination is already included as a standard value.');
        }

        $sql = "SELECT id FROM cashier_coin_denominations
                WHERE concern_id = ? AND denomination_value = ? AND is_active = 1";
        $params = [$concernId, $value];
        if ($excludeId !== null) {
            $sql .= " AND id <> ?";
            $params[] = $excludeId;
        }
        $sql .= " LIMIT 1";

        if (DB::fetch($sql, $params)) {
            throw new InvalidArgumentException('This coin denomination already exists for the selected concern.');
        }
    }
}
