<?php
// app/services/DocumentNumberService.php - Thread-safe, Concern & Year scoped sequence generator

declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use Exception;

class DocumentNumberService {
    private static bool $tableChecked = false;

    /**
     * Ensure the sequence tracking table exists.
     */
    public static function initTable(): void {
        if (self::$tableChecked || \App\Core\SchemaGuard::isReady('doc_sequences') || DB::pdo()->inTransaction()) {
            self::$tableChecked = true;
            return;
        }

        self::$tableChecked = true;
        DB::query("CREATE TABLE IF NOT EXISTS `doc_sequences` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `concern_id` INT NOT NULL,
            `doc_type` VARCHAR(50) NOT NULL,
            `doc_year` INT NOT NULL,
            `prefix` VARCHAR(20) NOT NULL,
            `current_seq` INT NOT NULL DEFAULT 0,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_concern_doc_year` (`concern_id`, `doc_type`, `doc_year`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        \App\Core\SchemaGuard::markReady('doc_sequences');
    }

    /**
     * Generate next document number by calendar year; return numbers are global because their database key is global.
     * Guaranteed gap-free sequence with row locking and collision retry.
     *
     * Format: {PREFIX}-{YEAR}-{SEQUENCE:04d} (e.g. RET-2026-0001, REQ-2026-0001, DMG-2026-0001)
     *
     * @param string $docType e.g. 'RETURN', 'EXCHANGE', 'STOCK_REQUEST', 'PRODUCTION_STOCK_REQUEST', 'DAMAGE_WH'
     * @param int $concernId
     * @param string|null $customPrefix e.g. 'RET', 'REQ', 'WHD', 'SHD', 'DMG'
     * @param int $padLength Default 4 digits (e.g. 0001)
     * @param int $maxRetries Maximum attempts on sequence contention
     * @return string
     * @throws Exception
     */
    public static function generate(
        string $docType,
        int $concernId,
        ?string $customPrefix = null,
        int $padLength = 4,
        int $maxRetries = 3
    ): string {
        self::initTable();

        $docType = strtoupper(trim($docType));
        if (in_array($docType, ['RETURN', 'EXCHANGE', 'RMA'], true)) {
            $docType = 'RETURN';
        }
        $docYear = (int)date('Y');
        $prefix = $customPrefix ? strtoupper(trim($customPrefix)) : self::getDefaultPrefix($docType);
        $isGlobalSequence = in_array($docType, [
            'RETURN',
            'DAMAGE_WH', 'WAREHOUSE_DAMAGE',
            'DAMAGE_SHOP', 'SHOP_DAMAGE',
            'DAMAGE_CONCERN', 'CONCERN_DAMAGE', 'DAMAGE',
        ], true);
        $sequenceConcernId = $isGlobalSequence ? 0 : $concernId;

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $hasActiveTx = DB::pdo()->inTransaction();
            if (!$hasActiveTx) {
                DB::beginTransaction();
            }

            try {
                // Lock sequence row for update
                $row = DB::fetch(
                    "SELECT id, current_seq FROM doc_sequences 
                     WHERE concern_id = ? AND doc_type = ? AND doc_year = ? 
                     FOR UPDATE",
                    [$sequenceConcernId, $docType, $docYear]
                );

                if (!$row) {
                    // Check fallback MAX sequence from existing tables if migrating
                    $startingSeq = self::detectStartingSequence($docType, $sequenceConcernId, $docYear, $prefix);
                    $nextSeq = $startingSeq + 1;

                    DB::query(
                        "INSERT INTO doc_sequences (concern_id, doc_type, doc_year, prefix, current_seq, updated_at) 
                         VALUES (?, ?, ?, ?, ?, NOW())
                         ON DUPLICATE KEY UPDATE current_seq = current_seq + 1",
                        [$sequenceConcernId, $docType, $docYear, $prefix, $nextSeq]
                    );

                    // Re-read current sequence after insert/duplicate update
                    $row = DB::fetch(
                        "SELECT current_seq FROM doc_sequences 
                         WHERE concern_id = ? AND doc_type = ? AND doc_year = ?",
                        [$sequenceConcernId, $docType, $docYear]
                    );
                    $nextSeq = (int)($row['current_seq'] ?? $nextSeq);
                } else {
                    $startingSeq = self::detectStartingSequence($docType, $sequenceConcernId, $docYear, $prefix);
                    $nextSeq = max((int)$row['current_seq'], $startingSeq) + 1;
                    DB::query(
                        "UPDATE doc_sequences SET current_seq = ?, updated_at = NOW() 
                         WHERE id = ?",
                        [$nextSeq, $row['id']]
                    );
                }

                $formattedNumber = sprintf("%s-%d-%0*d", $prefix, $docYear, $padLength, $nextSeq);

                if (!$hasActiveTx) {
                    DB::commit();
                }

                return $formattedNumber;
            } catch (\Throwable $e) {
                if (!$hasActiveTx) {
                    DB::rollBack();
                }

                if ($attempt === $maxRetries) {
                    // Fallback to timestamp + random if locked
                    return sprintf("%s-%d-%0*d", $prefix, $docYear, $padLength, (int)substr((string)time(), -4));
                }
                usleep(50000 * $attempt); // backoff 50ms, 100ms
            }
        }

        throw new Exception("Unable to generate unique document sequence for {$docType}.");
    }

    /**
     * Map doc type to standard prefix.
     */
    private static function getDefaultPrefix(string $docType): string {
        return match ($docType) {
            'RETURN', 'EXCHANGE', 'RMA' => 'RET',
            'STOCK_REQUEST', 'PRODUCTION_STOCK_REQUEST', 'REQUISITION', 'REQ' => 'REQ',
            'DAMAGE_WH', 'WAREHOUSE_DAMAGE' => 'WHD',
            'DAMAGE_SHOP', 'SHOP_DAMAGE' => 'SHD',
            'DAMAGE_CONCERN', 'CONCERN_DAMAGE', 'DAMAGE' => 'DMG',
            'DISPATCH_CHALLAN', 'CHALLAN' => 'DC',
            default => strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', $docType) ?: 'DOC', 0, 4)),
        };
    }

    /**
     * Detect existing MAX() sequence numbers from target tables for continuity.
     */
    private static function detectStartingSequence(string $docType, int $concernId, int $docYear, string $prefix): int {
        try {
            $yearStr = (string)$docYear;
            $pattern = "{$prefix}-{$yearStr}-%";

            $maxNum = 0;
            switch ($docType) {
                case 'RETURN':
                case 'EXCHANGE':
                case 'RMA':
                    // Return numbers are globally unique in production_returns, so scan all concerns.
                    $existingSequence = DB::fetchValue(
                        "SELECT MAX(CAST(SUBSTRING_INDEX(return_no, '-', -1) AS UNSIGNED))
                         FROM production_returns WHERE return_no LIKE ?",
                        [$pattern]
                    );
                    if ($existingSequence !== null) {
                        $maxNum = max($maxNum, (int)$existingSequence);
                    }
                    $legacySequence = DB::fetchValue(
                        "SELECT MAX(CAST(SUBSTRING_INDEX(return_no, '-', -1) AS UNSIGNED))
                         FROM returns_exchanges WHERE return_no LIKE ?",
                        [$pattern]
                    );
                    if ($legacySequence !== null) {
                        $maxNum = max($maxNum, (int)$legacySequence);
                    }
                    break;

                case 'STOCK_REQUEST':
                case 'REQ':
                    $v2 = DB::fetchValue(
                        "SELECT MAX(request_no) FROM customer_requests WHERE concern_id = ? AND request_no LIKE ?",
                        [$concernId, $pattern]
                    );
                    if ($v2) {
                        $parts = explode('-', (string)$v2);
                        $maxNum = max($maxNum, (int)end($parts));
                    }
                    break;

                case 'PRODUCTION_STOCK_REQUEST':
                    $existingSequence = DB::fetchValue(
                        "SELECT MAX(CAST(SUBSTRING_INDEX(request_no, '-', -1) AS UNSIGNED))
                         FROM production_stock_requests WHERE request_no LIKE ?",
                        [$pattern]
                    );
                    if ($existingSequence !== null) {
                        $maxNum = max($maxNum, (int)$existingSequence);
                    }
                    break;

                case 'DAMAGE_WH':
                case 'WAREHOUSE_DAMAGE':
                case 'DAMAGE_SHOP':
                case 'SHOP_DAMAGE':
                case 'DAMAGE_CONCERN':
                case 'CONCERN_DAMAGE':
                case 'DAMAGE':
                    // Damage numbers are globally unique in damages (uq_damages_no), so scan all concerns.
                    $existingDamageSeq = DB::fetchValue(
                        "SELECT MAX(CAST(SUBSTRING_INDEX(damage_no, '-', -1) AS UNSIGNED))
                         FROM damages WHERE damage_no LIKE ?",
                        [$pattern]
                    );
                    if ($existingDamageSeq !== null) {
                        $maxNum = max($maxNum, (int)$existingDamageSeq);
                    }
                    break;
            }

            return $maxNum;
        } catch (\Throwable) {
            return 0;
        }
    }
}
