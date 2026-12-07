<?php
namespace App\Services;

use App\Core\DB;

final class VariantLabelPriceSnapshotService
{
    private static bool $schemaEnsured = false;

    public static function ensureSchema(): void
    {
        if (self::$schemaEnsured || \App\Core\SchemaGuard::isReady('variant_price_snapshot')) {
            self::$schemaEnsured = true;
            return;
        }

        $columns = array_column(DB::fetchAll('SHOW COLUMNS FROM `variants`'), 'Field');
        if (!in_array('label_price_snapshot', $columns, true)) {
            DB::query('ALTER TABLE `variants` ADD COLUMN `label_price_snapshot` DECIMAL(12,2) NULL DEFAULT NULL AFTER `mrp`');
        }
        if (!in_array('label_mrp_snapshot', $columns, true)) {
            DB::query('ALTER TABLE `variants` ADD COLUMN `label_mrp_snapshot` DECIMAL(12,2) NULL DEFAULT NULL AFTER `label_price_snapshot`');
        }

        self::$schemaEnsured = true;
        \App\Core\SchemaGuard::markReady('variant_price_snapshot');
    }

    public static function preservePrintedVariantPrices(int $concernId, int $variantId): void
    {
        self::ensureSchema();

        $hasPrintedLabel = DB::fetchValue(
            'SELECT id
             FROM `label_jobs` lj
             WHERE lj.concern_id = ?
               AND (
                   lj.variant_id = ?
                   OR (
                       lj.label_type = \'production\'
                       AND lj.ref_id IN (
                           SELECT si.stitching_id
                           FROM `stitching_items` si
                           WHERE si.variant_id = ?
                       )
                   )
                   OR (
                       lj.label_type = \'production\'
                       AND lj.ref_id IN (
                           SELECT sl.id
                           FROM `stitching_logs` sl
                           WHERE sl.produced_variant_id = ?
                       )
                   )
               )
             LIMIT 1',
            [$concernId, $variantId, $variantId, $variantId]
        );
        if (!$hasPrintedLabel) {
            return;
        }

        DB::query(
            'UPDATE `variants`
             SET label_price_snapshot = COALESCE(label_price_snapshot, price),
                 label_mrp_snapshot = COALESCE(label_mrp_snapshot, mrp)
             WHERE id = ? AND concern_id = ?',
            [$variantId, $concernId]
        );
    }

    public static function captureLabelPrices(
        int $concernId,
        int $variantId,
        float $labelPrice,
        float $labelMrp
    ): void {
        self::ensureSchema();

        DB::query(
            'UPDATE `variants`
             SET label_price_snapshot = COALESCE(label_price_snapshot, ?),
                 label_mrp_snapshot = COALESCE(label_mrp_snapshot, ?)
             WHERE id = ? AND concern_id = ?',
            [$labelPrice, $labelMrp, $variantId, $concernId]
        );
    }
}
