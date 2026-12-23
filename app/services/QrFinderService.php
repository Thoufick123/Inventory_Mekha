<?php

namespace App\Services;

use App\Core\DB;

/**
 * Universal QR Status Finder across variants, QC tags, fabric rolls, other garments, assets, batches, invoices, and damages.
 */
class QrFinderService {
    public static function trace(string $rawCode, ?int $concernId, bool $isSuperAdmin): array {
        $code = trim($rawCode);
        if ($code === '') {
            return ['found' => false, 'message' => 'Please scan or enter a QR code, barcode, or document number.'];
        }

        $scopeCid = ($concernId !== null && $concernId > 0) ? $concernId : null;
        if (!$isSuperAdmin && $scopeCid === null) {
            return ['found' => false, 'message' => 'No active concern selected for your account.'];
        }

        // 1. Equipment & Assets (AST-...)
        if ($res = self::findAsset($code, $scopeCid)) {
            return $res;
        }

        // 2. QC Garment Piece Tags (e.g. GRMV030)
        if ($res = self::findQcPiece($code, $scopeCid)) {
            return $res;
        }

        // 3. Damages (Concern/Shop/Warehouse + Purchase Quarantine)
        if ($res = self::findDamage($code, $scopeCid)) {
            return $res;
        }

        // 4. Production Batches
        if ($res = self::findBatch($code, $scopeCid)) {
            return $res;
        }

        // 5. Sales Invoices
        if ($res = self::findInvoice($code, $scopeCid)) {
            return $res;
        }

        // 6. Fabric Rolls / Purchase Bill Items (Roll tag, item_code, or roll_piece_tag)
        if ($res = self::findRollOrPurchaseItem($code, $scopeCid)) {
            return $res;
        }

        // 7. Variants / Finished Goods / Other Garments
        if ($res = self::findVariant($code, $scopeCid)) {
            return $res;
        }

        // 8. Purchase Damage fallback by tag_code / item_code
        if ($res = self::findDamage($code, $scopeCid, true)) {
            return $res;
        }

        return [
            'found'   => false,
            'code'    => $code,
            'message' => "No matching product, roll, QC tag, asset, batch, invoice, or damage found for \"{$code}\""
                . ($scopeCid ? ' in the selected concern.' : '.'),
        ];
    }

    private static function findAsset(string $code, ?int $scopeCid): ?array {
        $baseCode = preg_replace('/\s*-\s*\d+\/\d+$/', '', $code) ?? $code;
        $sql = "SELECT a.*, c.name AS concern_name, c.code AS concern_code
                FROM assets a
                LEFT JOIN concerns c ON c.id = a.concern_id
                WHERE UPPER(a.asset_code) = UPPER(?)";
        $params = [$baseCode];
        if ($scopeCid !== null) {
            $sql .= " AND a.concern_id = ?";
            $params[] = $scopeCid;
        }
        $row = DB::fetch($sql . " LIMIT 1", $params);
        if (!$row) {
            return null;
        }

        return [
            'found'       => true,
            'entity_type' => 'ASSET',
            'badge_label' => 'Equipment & Asset',
            'status'      => strtoupper((string)($row['status'] ?? 'ACTIVE')),
            'status_tone' => ($row['status'] ?? '') === 'active' ? 'success' : 'warning',
            'code'        => (string)$row['asset_code'],
            'title'       => (string)$row['name'],
            'subtitle'    => (string)($row['category'] ?? 'Fixed Asset'),
            'concern'     => [
                'id'   => (int)$row['concern_id'],
                'name' => (string)($row['concern_name'] ?? 'Concern #' . $row['concern_id']),
                'code' => (string)($row['concern_code'] ?? ''),
            ],
            'details' => [
                'Asset Code'    => $row['asset_code'],
                'Category'      => $row['category'] ?: '-',
                'Location'      => $row['location'] ?: '-',
                'Purchase Date' => $row['purchase_date'] ?: '-',
                'Purchase Cost' => self::fmtMoney((float)($row['purchase_cost'] ?? 0)),
                'Selling Value' => self::fmtMoney((float)($row['current_value'] ?? 0)),
            ],
            'locations'  => [['location' => (string)($row['location'] ?: 'Assigned Location'), 'qty' => 1]],
            'journey'    => [[
                'date'       => (string)($row['purchase_date'] ?: $row['created_at']),
                'title'      => 'Asset Registered',
                'detail'     => 'Location: ' . ($row['location'] ?: '-'),
                'qty_change' => '1 unit',
            ]],
            'quick_link' => '/admin/assets',
        ];
    }

    private static function findQcPiece(string $code, ?int $scopeCid): ?array {
        $sql = "SELECT qpi.*, qi.qc_no, qi.concern_id, qi.created_at AS qc_date,
                       c.name AS concern_name, c.code AS concern_code
                FROM qc_piece_items qpi
                JOIN qc_inspections qi ON qi.id = qpi.qc_id
                LEFT JOIN concerns c ON c.id = qi.concern_id
                WHERE UPPER(qpi.tag_code) = UPPER(?)";
        $params = [$code];
        if ($scopeCid !== null) {
            $sql .= " AND qi.concern_id = ?";
            $params[] = $scopeCid;
        }
        $row = DB::fetch($sql . " LIMIT 1", $params);
        if (!$row) {
            return null;
        }

        $verdict = strtoupper((string)($row['verdict'] ?? 'PENDING'));
        $tone = match ($verdict) {
            'PASSED'   => 'success',
            'REJECTED' => 'danger',
            'REWORK'   => 'warning',
            default    => 'secondary',
        };
        $variantId = (int)($row['variant_id'] ?? 0);
        $concernId = (int)$row['concern_id'];

        $variantMeta = $variantId > 0 ? self::buildVariantSnapshot($variantId, $concernId) : null;
        $details = [
            'Piece Tag' => $row['tag_code'],
            'QC Batch'  => ($row['qc_no'] ?? '-') . ' (' . $verdict . ')',
            'Piece #'   => ($row['piece_number'] ?? 1) . ' / ' . ($row['total_variant_pieces'] ?? 1),
            'Defect'    => $row['defect_reason'] ?: 'None',
        ];
        if ($variantMeta) {
            $details = array_merge($details, $variantMeta['details']);
        } else {
            $details['Size'] = $row['size'] ?: '-';
            $details['Color'] = $row['color'] ?: '-';
        }

        return [
            'found'       => true,
            'entity_type' => 'QC_PIECE',
            'badge_label' => 'QC Garment Piece Tag',
            'status'      => $verdict,
            'status_tone' => $tone,
            'code'        => (string)$row['tag_code'],
            'variant_id'  => $variantMeta['variant_id'] ?? null,
            'title'       => (string)($variantMeta['title'] ?? $row['catalog_name'] ?? $row['tag_code']),
            'subtitle'    => 'QC Batch: ' . ($row['qc_no'] ?? '-') . ($variantMeta ? ' • ' . $variantMeta['subtitle'] : ''),
            'concern'     => [
                'id'   => $concernId,
                'name' => (string)($row['concern_name'] ?? 'Concern #' . $concernId),
                'code' => (string)($row['concern_code'] ?? ''),
            ],
            'details'           => $details,
            'pipeline'          => $variantMeta['pipeline'] ?? [],
            'locations'         => $variantMeta['locations'] ?? [],
            'billing_rows'      => $variantMeta['billing_rows'] ?? [],
            'damage_rows'       => $variantMeta['damage_rows'] ?? [],
            'exchange_rows'     => $variantMeta['exchange_rows'] ?? [],
            'journey'           => $variantMeta['journey'] ?? [],
            'quick_link'        => '/production/qc',
        ];
    }

    private static function findDamage(string $code, ?int $scopeCid, bool $includeTagCode = false): ?array {
        $sql = "SELECT d.*, c.name AS concern_name, c.code AS concern_code,
                       v.name AS variant_name, v.product_code, v.size
                FROM damages d
                LEFT JOIN concerns c ON c.id = d.concern_id
                LEFT JOIN variants v ON v.id = d.variant_id
                WHERE UPPER(d.damage_no) = UPPER(?)";
        $params = [$code];
        if ($scopeCid !== null) {
            $sql .= " AND d.concern_id = ?";
            $params[] = $scopeCid;
        }
        $row = DB::fetch($sql . " LIMIT 1", $params);
        if ($row) {
            return [
                'found'       => true,
                'entity_type' => 'DAMAGE',
                'badge_label' => ucfirst(strtolower((string)$row['source_scope'])) . ' Damage',
                'status'      => strtoupper((string)($row['status'] ?? 'LOGGED')),
                'status_tone' => ($row['status'] ?? '') === 'RESOLVED' ? 'success' : 'danger',
                'code'        => (string)$row['damage_no'],
                'title'       => (string)($row['variant_name'] ?: $row['damage_no']),
                'subtitle'    => 'Location: ' . ($row['location'] ?? '-'),
                'concern'     => [
                    'id'   => (int)$row['concern_id'],
                    'name' => (string)($row['concern_name'] ?? 'Concern #' . $row['concern_id']),
                    'code' => (string)($row['concern_code'] ?? ''),
                ],
                'details' => [
                    'Damage No'    => $row['damage_no'],
                    'Product Code' => $row['product_code'] ?? '-',
                    'Size'         => $row['size'] ?? '-',
                    'Damaged Qty'  => self::fmtQty((float)($row['qty'] ?? 0)),
                    'Severity'     => $row['severity'] ?? '-',
                    'Action'       => $row['resolution_action'] ?: 'Pending',
                    'Loss Amount'  => self::fmtMoney((float)($row['loss_amount'] ?? 0)),
                    'Reason'       => $row['reason'] ?: ($row['resolution_reason'] ?: '-'),
                ],
                'locations'  => [['location' => (string)($row['location'] ?? 'Quarantine'), 'qty' => (float)($row['qty'] ?? 0)]],
                'journey'    => [[
                    'date'       => (string)$row['created_at'],
                    'title'      => 'Damage Logged (' . ($row['severity'] ?? '') . ')',
                    'detail'     => (string)($row['reason'] ?: $row['resolution_reason'] ?: 'Quarantined'),
                    'qty_change' => '-' . self::fmtQty((float)($row['qty'] ?? 0)),
                ]],
                'quick_link' => '/m/concern_damage',
            ];
        }

        $qWhere = $includeTagCode
            ? "(UPPER(q.damage_no) = UPPER(?) OR UPPER(q.tag_code) = UPPER(?) OR UPPER(q.item_code) = UPPER(?))"
            : "UPPER(q.damage_no) = UPPER(?)";
        $qSql = "SELECT q.*, c.name AS concern_name, c.code AS concern_code,
                        pde.replacement_bill_id, rpb.bill_no AS replacement_bill_no
                 FROM purchase_damage_quarantine q
                 LEFT JOIN concerns c ON c.id = q.concern_id
                 LEFT JOIN purchase_damage_exchanges pde ON pde.damage_id = q.id
                 LEFT JOIN purchase_bills rpb ON rpb.id = pde.replacement_bill_id
                 WHERE {$qWhere}";
        $qParams = $includeTagCode ? [$code, $code, $code] : [$code];
        if ($scopeCid !== null) {
            $qSql .= " AND q.concern_id = ?";
            $qParams[] = $scopeCid;
        }
        $qRow = DB::fetch($qSql . " LIMIT 1", $qParams);
        if (!$qRow) {
            return null;
        }

        return [
            'found'       => true,
            'entity_type' => 'PURCHASE_DAMAGE',
            'badge_label' => 'Purchase Damage Quarantine',
            'status'      => strtoupper((string)($qRow['status'] ?? 'QUARANTINED')),
            'status_tone' => strtoupper((string)($qRow['status'] ?? '')) === 'EXCHANGED' ? 'info' : 'warning',
            'code'        => (string)$qRow['damage_no'],
            'title'       => (string)($qRow['item_name'] ?: $qRow['damage_no']),
            'subtitle'    => 'Supplier: ' . ($qRow['supplier_name'] ?? '-'),
            'concern'     => [
                'id'   => (int)$qRow['concern_id'],
                'name' => (string)($qRow['concern_name'] ?? 'Concern #' . $qRow['concern_id']),
                'code' => (string)($qRow['concern_code'] ?? ''),
            ],
            'details' => [
                'Damage No'         => $qRow['damage_no'],
                'QR / Tag'          => $qRow['tag_code'] ?: ($qRow['item_code'] ?: '-'),
                'Supplier'          => $qRow['supplier_name'] ?: '-',
                'Item Type'         => $qRow['item_type'] ?: '-',
                'Damaged Qty'       => self::fmtQty((float)($qRow['qty'] ?? 0)),
                'Replacement Batch' => $qRow['replacement_bill_no'] ?: '-',
                'Reason'            => $qRow['reason'] ?: '-',
                'Logged Date'       => $qRow['created_at'] ?: '-',
            ],
            'locations'  => [['location' => 'Purchase Quarantine', 'qty' => (float)($qRow['qty'] ?? 0)]],
            'journey'    => [],
            'quick_link' => '/m/purchase_stocks?tab=damage',
        ];
    }

    private static function findBatch(string $code, ?int $scopeCid): ?array {
        $sql = "SELECT b.*, c.name AS concern_name, c.code AS concern_code,
                       v.name AS variant_name, v.product_code, v.size, v.price, v.mrp
                FROM batches b
                LEFT JOIN concerns c ON c.id = b.concern_id
                LEFT JOIN variants v ON v.id = b.variant_id
                WHERE UPPER(b.batch_no) = UPPER(?)";
        $params = [$code];
        if ($scopeCid !== null) {
            $sql .= " AND b.concern_id = ?";
            $params[] = $scopeCid;
        }
        $row = DB::fetch($sql . " LIMIT 1", $params);
        if (!$row) {
            return null;
        }

        $vid = (int)($row['variant_id'] ?? 0);
        $cid = (int)$row['concern_id'];
        $meta = $vid > 0 ? self::buildVariantSnapshot($vid, $cid) : null;

        return [
            'found'         => true,
            'entity_type'   => 'BATCH',
            'badge_label'   => 'Production Batch',
            'status'        => strtoupper((string)($row['status'] ?? 'ACTIVE')),
            'status_tone'   => 'primary',
            'code'          => (string)$row['batch_no'],
            'title'         => (string)($row['variant_name'] ?: $row['batch_no']),
            'subtitle'      => 'Warehouse: ' . ($row['warehouse_name'] ?: 'Main Store'),
            'concern'       => [
                'id'   => $cid,
                'name' => (string)($row['concern_name'] ?? 'Concern #' . $cid),
                'code' => (string)($row['concern_code'] ?? ''),
            ],
            'details'       => array_merge([
                'Batch No'    => $row['batch_no'],
                'Batch Qty'   => self::fmtQty((float)($row['batch_qty'] ?? 0)),
                'Boxes'       => (string)($row['total_boxes'] ?? 0),
                'Total Value' => self::fmtMoney((float)($row['total_amount'] ?? 0)),
            ], $meta['details'] ?? []),
            'pipeline'      => $meta['pipeline'] ?? [],
            'locations'     => $meta['locations'] ?? [],
            'billing_rows'  => $meta['billing_rows'] ?? [],
            'damage_rows'   => $meta['damage_rows'] ?? [],
            'exchange_rows' => $meta['exchange_rows'] ?? [],
            'journey'       => $meta['journey'] ?? [],
            'quick_link'    => '/m/stocks',
        ];
    }

    private static function findInvoice(string $code, ?int $scopeCid): ?array {
        $sql = "SELECT si.*, c.name AS concern_name, c.code AS concern_code,
                       cust.name AS customer_name, cust.phone AS customer_phone
                FROM sales_invoices si
                LEFT JOIN concerns c ON c.id = si.concern_id
                LEFT JOIN customers cust ON cust.id = si.customer_id
                WHERE UPPER(si.invoice_no) = UPPER(?)";
        $params = [$code];
        if ($scopeCid !== null) {
            $sql .= " AND si.concern_id = ?";
            $params[] = $scopeCid;
        }
        $row = DB::fetch($sql . " LIMIT 1", $params);
        if (!$row) {
            return null;
        }

        $items = DB::fetchAll(
            "SELECT sii.*, v.name AS variant_name, v.product_code, v.size
             FROM sales_invoice_items sii
             LEFT JOIN variants v ON v.id = sii.variant_id
             WHERE sii.sales_invoice_id = ?
             ORDER BY sii.id ASC",
            [(int)$row['id']]
        );
        $billingRows = [];
        foreach ($items as $it) {
            $mrp = (float)($it['mrp_price'] ?? 0);
            $unit = (float)($it['unit_price'] ?? 0);
            $disc = max(0.0, ($mrp - $unit) * (float)($it['qty'] ?? 0));
            $billingRows[] = [
                'invoice_no' => $row['invoice_no'],
                'date'       => $row['invoice_date'] ?: $row['created_at'],
                'item'       => trim(($it['variant_name'] ?: '-') . ' (' . ($it['size'] ?: '-') . ')'),
                'qty'        => self::fmtQty((float)($it['qty'] ?? 0)),
                'price'      => self::fmtMoney($unit),
                'discount'   => self::fmtMoney($disc),
                'total'      => self::fmtMoney((float)($it['total_price'] ?? 0)),
                'status'     => strtoupper((string)($row['payment_status'] ?? 'PAID')),
            ];
        }

        return [
            'found'        => true,
            'entity_type'  => 'INVOICE',
            'badge_label'  => 'POS Sales Invoice',
            'status'       => strtoupper((string)($row['payment_status'] ?? 'PAID')),
            'status_tone'  => ($row['payment_status'] ?? '') === 'paid' ? 'success' : 'warning',
            'code'         => (string)$row['invoice_no'],
            'title'        => 'Invoice #' . $row['invoice_no'],
            'subtitle'     => 'Customer: ' . ($row['customer_name'] ?: 'Walk-in Customer'),
            'concern'      => [
                'id'   => (int)$row['concern_id'],
                'name' => (string)($row['concern_name'] ?? 'Concern #' . $row['concern_id']),
                'code' => (string)($row['concern_code'] ?? ''),
            ],
            'details' => [
                'Invoice No'     => $row['invoice_no'],
                'Invoice Date'   => $row['invoice_date'] ?: '-',
                'Customer'       => $row['customer_name'] ?: 'Walk-in',
                'Phone'          => $row['customer_phone'] ?: '-',
                'Payment Method' => strtoupper((string)($row['payment_method'] ?? '-')),
                'Discount'       => self::fmtMoney((float)($row['discount_amount'] ?? 0) + (float)($row['coupon_discount_amount'] ?? 0)),
                'Tax (GST)'      => self::fmtMoney((float)($row['tax_amount'] ?? 0)),
                'Net Amount'     => self::fmtMoney((float)($row['net_amount'] ?? 0)),
            ],
            'billing_rows' => $billingRows,
            'locations'    => [],
            'journey'      => [],
            'quick_link'   => '/m/billing',
        ];
    }

    private static function findRollOrPurchaseItem(string $code, ?int $scopeCid): ?array {
        $baseSql = "SELECT pbi.*, pb.bill_no, pb.bill_date, pb.concern_id, pb.supplier_id,
                           c.name AS concern_name, c.code AS concern_code,
                           s.name AS supplier_name, s.phone AS supplier_phone
                    FROM purchase_bill_items pbi
                    JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                    LEFT JOIN concerns c ON c.id = pb.concern_id
                    LEFT JOIN suppliers s ON s.id = pb.supplier_id";

        $params = [$code];
        $where = "WHERE UPPER(pbi.item_code) = UPPER(?)";
        if ($scopeCid !== null) {
            $where .= " AND pb.concern_id = ?";
            $params[] = $scopeCid;
        }
        $row = DB::fetch($baseSql . " " . $where . " ORDER BY pbi.id DESC LIMIT 1", $params);

        // Check program_rolls.roll_piece_tag (e.g. COT-R-00)
        if (!$row) {
            $prSql = "SELECT pbi.*, pb.bill_no, pb.bill_date, pb.concern_id, pb.supplier_id,
                             c.name AS concern_name, c.code AS concern_code,
                             s.name AS supplier_name, s.phone AS supplier_phone
                      FROM program_rolls pr
                      JOIN purchase_bill_items pbi ON pbi.id = pr.purchase_bill_item_id
                      JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                      LEFT JOIN concerns c ON c.id = pb.concern_id
                      LEFT JOIN suppliers s ON s.id = pb.supplier_id
                      WHERE UPPER(pr.roll_piece_tag) = UPPER(?)";
            $prParams = [$code];
            if ($scopeCid !== null) {
                $prSql .= " AND pb.concern_id = ?";
                $prParams[] = $scopeCid;
            }
            $row = DB::fetch($prSql . " ORDER BY pr.id DESC LIMIT 1", $prParams);
        }

        // Check label_jobs saved qr_payload / item_code linked to purchase_bill_items
        if (!$row) {
            $ljSql = $baseSql . "
                      JOIN label_jobs lj ON lj.ref_id = pbi.id
                       AND lj.concern_id = pbi.concern_id
                       AND lj.label_type IN ('purchase_raw', 'purchase_rolls', 'purchase_other', 'purchase_fg')
                      WHERE (UPPER(lj.qr_payload) = UPPER(?) OR UPPER(lj.item_code) = UPPER(?))";
            $ljParams = [$code, $code];
            if ($scopeCid !== null) {
                $ljSql .= " AND pb.concern_id = ?";
                $ljParams[] = $scopeCid;
            }
            $row = DB::fetch($ljSql . " ORDER BY lj.id DESC, pbi.id DESC LIMIT 1", $ljParams);
        }

        // Fallback: match computed tag QrService::generateTagCode(...) on rolls & other garment items
        if (!$row) {
            $candSql = $baseSql . " WHERE pbi.section_type IN ('rolls', 'garment_other')" . ($scopeCid !== null ? " AND pb.concern_id = ?" : "") . " ORDER BY pbi.id DESC LIMIT 500";
            $cands = DB::fetchAll($candSql, $scopeCid !== null ? [$scopeCid] : []);
            $cands = PurchaseStockItemOverrideService::applyToItems($cands, false);
            foreach ($cands as $cand) {
                $candIsRoll = (($cand['section_type'] ?? '') === 'rolls');
                $candDesign = trim((string)($cand['pattern'] ?: ($cand['specification'] ?: ($cand['design_name'] ?: ($candIsRoll ? 'PLAIN' : 'STANDARD')))));
                $genTag = QrService::generateTagCode(
                    $cand['item_name'] ?? '',
                    $cand['color'] ?? '',
                    $candDesign,
                    (string)$cand['id']
                );
                if (strcasecmp($genTag, $code) === 0) {
                    $row = $cand;
                    break;
                }
            }
        }

        if (!$row) {
            return null;
        }

        $row = PurchaseStockItemOverrideService::applyToItems([$row], false)[0];
        $cid = (int)$row['concern_id'];
        $pbiId = (int)$row['id'];
        $section = strtolower((string)($row['section_type'] ?? 'rolls'));
        $isRollSection = in_array($section, ['roll', 'rolls'], true);
        $resolvedDesign = trim((string)($row['pattern'] ?: ($row['specification'] ?: ($row['design_name'] ?: ($isRollSection ? 'PLAIN' : 'STANDARD')))));
        $rollTag = QrService::generateTagCode(
            $row['item_name'] ?? '',
            $row['color'] ?? '',
            $resolvedDesign,
            (string)$pbiId
        );

        // If this is a finished/other garment with a linked variant, merge full variant details & flow
        if (!$isRollSection && !empty($row['variant_id'])) {
            $meta = self::buildVariantSnapshot((int)$row['variant_id'], $cid);
            if ($meta) {
                $meta['code'] = (string)($row['item_code'] ?: $meta['code']);
                $meta['badge_label'] = $section === 'other' ? 'Other Garments & Supplies' : 'Finished Goods (Purchase)';
                return $meta;
            }
        }

        // Full Roll -> Program -> Cutting -> Stitching -> QC -> Finished Stock pipeline
        $pipeline = [];
        $journey = [];
        $producedVariants = [];
        $locations = [];
        $damageRows = [];
        $exchangeRows = [];

        $purchaseDate = $row['purchase_date'] ?: ($row['bill_date'] ?: '-');
        $journey[] = [
            'date'       => (string)$purchaseDate,
            'title'      => 'Purchase Bill (' . ($row['bill_no'] ?: '-') . ')',
            'detail'     => 'Supplier: ' . ($row['supplier_name'] ?: '-') . ' • ' . ($row['item_name'] ?: 'Roll'),
            'qty_change' => '+' . self::fmtQty((float)($row['qty'] ?? 0)) . ' (' . self::fmtQty((float)($row['net_weight'] ?? 0)) . ' kg)',
        ];

        $pipeline[] = [
            'stage'   => 'Purchase Stock',
            'ref_no'  => (string)($row['bill_no'] ?: $rollTag),
            'details' => ($row['item_name'] ?: '-') . ' • ' . ($row['color'] ?: '-') . ($row['design_name'] ? ' / ' . $row['design_name'] : ''),
            'qty'     => self::fmtQty((float)($row['qty'] ?? 0)) . ' / ' . self::fmtQty((float)($row['net_weight'] ?? 0)) . ' kg',
            'status'  => strtoupper((string)($row['inward_status'] ?: 'STOCKED')),
            'date'    => (string)$purchaseDate,
        ];

        // Program allocations for this roll
        $progRolls = DB::fetchAll(
            "SELECT pr.*, pp.program_no, pp.program_name, pp.status AS program_status, pp.created_at AS program_date
             FROM program_rolls pr
             JOIN production_programs pp ON pp.id = pr.program_id
             WHERE pr.purchase_bill_item_id = ?
             ORDER BY pr.id ASC",
            [$pbiId]
        );

        $progRollIds = [];
        foreach ($progRolls as $pr) {
            $progRollIds[] = (int)$pr['id'];
            $pipeline[] = [
                'stage'   => 'Program',
                'ref_no'  => (string)$pr['program_no'],
                'details' => ($pr['program_name'] ?: '-') . ($pr['roll_piece_tag'] ? ' [' . $pr['roll_piece_tag'] . ']' : ''),
                'qty'     => self::fmtQty((float)($pr['allocated_qty'] ?? 0)) . ' ' . ($pr['unit'] ?: 'kg'),
                'status'  => strtoupper((string)($pr['program_status'] ?: 'ACTIVE')),
                'date'    => (string)$pr['program_date'],
            ];
            $journey[] = [
                'date'       => (string)$pr['program_date'],
                'title'      => 'Program Allocation (' . $pr['program_no'] . ')',
                'detail'     => 'Tag: ' . ($pr['roll_piece_tag'] ?: $rollTag) . ' • ' . ($pr['program_name'] ?: ''),
                'qty_change' => '-' . self::fmtQty((float)($pr['allocated_qty'] ?? 0)),
            ];
        }

        // Cutting -> Stitching -> QC -> Variants produced from this roll
        if (!empty($progRollIds)) {
            $prPlaceholders = implode(',', array_fill(0, count($progRollIds), '?'));
            $cutRows = DB::fetchAll(
                "SELECT ci.*, cl.log_no, cl.batch_no, cl.status AS cut_status, cl.created_at AS cut_date,
                        cm.name AS master_name
                 FROM cutting_items ci
                 JOIN cutting_logs cl ON cl.id = ci.cutting_id
                 LEFT JOIN cutting_masters cm ON cm.id = cl.cutting_master_id
                 WHERE ci.program_roll_id IN ({$prPlaceholders})
                 ORDER BY ci.id ASC",
                $progRollIds
            );

            $cutItemIds = [];
            $seenCut = [];
            foreach ($cutRows as $cr) {
                $cutItemIds[] = (int)$cr['id'];
                if (!isset($seenCut[$cr['cutting_id']])) {
                    $seenCut[$cr['cutting_id']] = true;
                    $pipeline[] = [
                        'stage'   => 'Cutting',
                        'ref_no'  => (string)($cr['batch_no'] ?: $cr['log_no']),
                        'details' => 'Master: ' . ($cr['master_name'] ?: '-'),
                        'qty'     => (int)($cr['cut_pieces'] ?? 0) . ' pcs',
                        'status'  => strtoupper((string)($cr['cut_status'] ?: 'IN_PROGRESS')),
                        'date'    => (string)$cr['cut_date'],
                    ];
                }
            }

            if (!empty($cutItemIds)) {
                $ciPlaceholders = implode(',', array_fill(0, count($cutItemIds), '?'));
                $stitchRows = DB::fetchAll(
                    "SELECT si.*, sl.log_no, sl.batch_no, sl.status AS stitch_status, sl.stitching_date, sl.created_at AS stitch_created,
                            sm.name AS tailor_name
                     FROM stitching_items si
                     JOIN stitching_logs sl ON sl.id = si.stitching_id
                     LEFT JOIN stitching_masters sm ON sm.id = sl.tailor_id
                     WHERE si.cutting_item_id IN ({$ciPlaceholders})
                     ORDER BY si.id ASC",
                    $cutItemIds
                );

                $stitchItemIds = [];
                $variantIds = [];
                $seenStitch = [];
                foreach ($stitchRows as $sr) {
                    $stitchItemIds[] = (int)$sr['id'];
                    if (!empty($sr['variant_id'])) {
                        $variantIds[(int)$sr['variant_id']] = true;
                    }
                    if (!isset($seenStitch[$sr['stitching_id']])) {
                        $seenStitch[$sr['stitching_id']] = true;
                        $pipeline[] = [
                            'stage'   => 'Stitching',
                            'ref_no'  => (string)($sr['batch_no'] ?: $sr['log_no']),
                            'details' => 'Tailor: ' . ($sr['tailor_name'] ?: '-'),
                            'qty'     => (int)($sr['stitching_qty'] ?? 0) . ' pcs',
                            'status'  => strtoupper((string)($sr['stitch_status'] ?: 'IN_PROGRESS')),
                            'date'    => (string)($sr['stitching_date'] ?: $sr['stitch_created']),
                        ];
                    }
                }

                if (!empty($stitchItemIds)) {
                    $siPlaceholders = implode(',', array_fill(0, count($stitchItemIds), '?'));
                    $qcRows = DB::fetchAll(
                        "SELECT qii.*, qi.qc_no, qi.status AS qc_status, qi.created_at AS qc_date
                         FROM qc_inspection_items qii
                         JOIN qc_inspections qi ON qi.id = qii.qc_id
                         WHERE qii.stitching_item_id IN ({$siPlaceholders})
                         ORDER BY qii.id ASC",
                        $stitchItemIds
                    );
                    $seenQc = [];
                    foreach ($qcRows as $qr) {
                        if (!empty($qr['variant_id'])) {
                            $variantIds[(int)$qr['variant_id']] = true;
                        }
                        if (!isset($seenQc[$qr['qc_id']])) {
                            $seenQc[$qr['qc_id']] = true;
                            $pipeline[] = [
                                'stage'   => 'QC Inspection',
                                'ref_no'  => (string)$qr['qc_no'],
                                'details' => 'Pass: ' . (int)$qr['passed_qty'] . ' / Rej: ' . (int)$qr['rejected_qty'] . ' / Rework: ' . (int)$qr['rework_qty'],
                                'qty'     => (int)($qr['inspected_qty'] ?? 0) . ' pcs',
                                'status'  => strtoupper((string)($qr['qc_status'] ?: 'PENDING')),
                                'date'    => (string)$qr['qc_date'],
                            ];
                        }
                    }
                }

                if (!empty($variantIds)) {
                    $vIds = array_keys($variantIds);
                    $vPlaceholders = implode(',', array_fill(0, count($vIds), '?'));
                    $vRows = DB::fetchAll(
                        "SELECT v.id, v.product_code, v.name, v.size, v.price, v.mrp, v.attributes,
                                COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.variant_id = v.id AND s.concern_id = v.concern_id), 0) AS live_qty
                         FROM variants v
                         WHERE v.id IN ({$vPlaceholders})
                         ORDER BY v.id ASC",
                        $vIds
                    );
                    foreach ($vRows as $vr) {
                        $attrs = json_decode((string)($vr['attributes'] ?? '{}'), true) ?: [];
                        $producedVariants[] = [
                            'code'       => (string)($vr['product_code'] ?: $vr['id']),
                            'name'       => (string)$vr['name'],
                            'size'       => (string)($vr['size'] ?: '-'),
                            'color'      => (string)($attrs['color'] ?? $row['color'] ?? '-'),
                            'price'      => self::fmtMoney((float)($vr['price'] ?? 0)),
                            'mrp'        => self::fmtMoney((float)($vr['mrp'] ?? 0)),
                            'live_stock' => self::fmtQty((float)($vr['live_qty'] ?? 0)),
                        ];
                    }
                }
            }
        }

        // Purchase Damage & Exchange for this roll
        $qDamages = DB::fetchAll(
            "SELECT q.*, pde.replacement_bill_id, rpb.bill_no AS replacement_bill_no
             FROM purchase_damage_quarantine q
             LEFT JOIN purchase_damage_exchanges pde ON pde.damage_id = q.id
             LEFT JOIN purchase_bills rpb ON rpb.id = pde.replacement_bill_id
             WHERE q.purchase_bill_item_id = ?
             ORDER BY q.id DESC",
            [$pbiId]
        );
        foreach ($qDamages as $qd) {
            $damageRows[] = [
                'damage_no' => $qd['damage_no'],
                'date'      => $qd['created_at'],
                'qty'       => self::fmtQty((float)($qd['qty'] ?? 0)),
                'reason'    => $qd['reason'] ?: '-',
                'action'    => $qd['replacement_bill_no'] ? ('Exchanged (' . $qd['replacement_bill_no'] . ')') : ($qd['status'] ?: 'Quarantined'),
                'status'    => strtoupper((string)($qd['status'] ?: 'QUARANTINED')),
            ];
            if (!empty($qd['replacement_bill_no'])) {
                $exchangeRows[] = [
                    'ref_no' => $qd['replacement_bill_no'],
                    'type'   => 'Supplier Roll Replacement',
                    'date'   => $qd['created_at'],
                    'qty'    => self::fmtQty((float)($qd['qty'] ?? 0)),
                    'detail' => 'Replaced damaged ' . $qd['damage_no'],
                ];
            }
        }

        return [
            'found'             => true,
            'entity_type'       => $isRollSection ? 'FABRIC_ROLL' : 'PURCHASE_ITEM',
            'badge_label'       => $isRollSection ? 'Fabric Roll (End-to-End Flow)' : 'Other Garments & Supplies',
            'status'            => strtoupper((string)($row['inward_status'] ?: 'IN_STOCK')),
            'status_tone'       => 'info',
            'code'              => (string)($row['item_code'] ?: $rollTag),
            'title'             => (string)($row['item_name'] ?: $row['item_code'] ?: $rollTag),
            'subtitle'          => 'Supplier: ' . ($row['supplier_name'] ?: '-') . ' • Bill: ' . ($row['bill_no'] ?: '-'),
            'concern'           => [
                'id'   => $cid,
                'name' => (string)($row['concern_name'] ?? 'Concern #' . $cid),
                'code' => (string)($row['concern_code'] ?? ''),
            ],
            'details' => [
                'Roll / Item Tag' => $row['item_code'] ?: $rollTag,
                'Bill No'         => $row['bill_no'] ?: '-',
                'Supplier'        => ($row['supplier_name'] ?: '-') . ($row['supplier_phone'] ? ' (' . $row['supplier_phone'] . ')' : ''),
                'Color / Design'  => ($row['color'] ?: '-') . ($resolvedDesign !== '' ? ' / ' . $resolvedDesign : ''),
                'Fabric / GSM / DIA' => trim(($row['fabric_type'] ?: '-') . ($row['gsm'] ? ' • ' . $row['gsm'] . ' GSM' : '') . ($row['dia'] ? ' • ' . $row['dia'] . ' DIA' : '')),
                'Qty / Rolls'     => self::fmtQty((float)($row['qty'] ?? 0)) . ($row['rolls_count'] ? " ({$row['rolls_count']} rolls)" : ''),
                'Net Weight'      => self::fmtQty((float)($row['net_weight'] ?? 0)) . ' kg',
                'Unit Price'      => self::fmtMoney((float)($row['unit_price'] ?? 0)),
                'HSN / GST'       => ($row['hsn_code'] ?: '-') . ' / ' . self::fmtQty((float)($row['gst_rate'] ?? 0)) . '%',
                'Purchase Date'   => (string)$purchaseDate,
                'Expiry Date'     => (string)($row['expiry_date'] ?: '-'),
            ],
            'pipeline'          => $pipeline,
            'produced_variants' => $producedVariants,
            'locations'         => $locations,
            'damage_rows'       => $damageRows,
            'exchange_rows'     => $exchangeRows,
            'journey'           => $journey,
            'quick_link'        => '/m/purchase_stocks',
        ];
    }

    private static function findVariant(string $code, ?int $scopeCid): ?array {
        $variantId = QrService::parseVariantId($code);
        if ($variantId === null) {
            $fg = QrService::parseFinishedGoodsCode($code);
            if ($fg) {
                $variantId = (int)$fg['variant_id'];
            }
        }
        if ($variantId === null) {
            $parsed = QrService::parsePayload($code);
            if ($parsed) {
                $variantId = (int)$parsed['variant_id'];
            }
        }

        $variant = null;
        if ($variantId !== null) {
            $sql = "SELECT id, concern_id FROM variants WHERE id = ?";
            $params = [$variantId];
            if ($scopeCid !== null) {
                $sql .= " AND concern_id = ?";
                $params[] = $scopeCid;
            }
            $variant = DB::fetch($sql . " LIMIT 1", $params);
        }

        if (!$variant) {
            $sql = "SELECT id, concern_id FROM variants WHERE UPPER(product_code) = UPPER(?)";
            $params = [$code];
            if ($scopeCid !== null) {
                $sql .= " AND concern_id = ?";
                $params[] = $scopeCid;
            }
            $variant = DB::fetch($sql . " ORDER BY id DESC LIMIT 1", $params);
        }

        if (!$variant) {
            return null;
        }

        return self::buildVariantSnapshot((int)$variant['id'], (int)$variant['concern_id']);
    }

    private static function buildVariantSnapshot(int $vid, int $vcid): ?array {
        $variant = DB::fetch(
            "SELECT v.*, con.name AS concern_name, con.code AS concern_code,
                    c.name AS category_name, sc.name AS subcategory_name, ssc.name AS sub_subcategory_name,
                    b.name AS brand_name, cat.name AS catalog_name, cat.source_module
             FROM variants v
             LEFT JOIN concerns con ON con.id = v.concern_id
             LEFT JOIN catalogs cat ON cat.id = v.catalog_id
             LEFT JOIN categories c ON c.id = COALESCE(v.category_id, cat.category_id)
             LEFT JOIN subcategories sc ON sc.id = COALESCE(v.subcategory_id, cat.subcategory_id)
             LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(v.sub_sub_category_id, cat.sub_sub_category_id)
             LEFT JOIN brands b ON b.id = v.brand_id
             WHERE v.id = ? AND v.concern_id = ?
             LIMIT 1",
            [$vid, $vcid]
        );
        if (!$variant) {
            return null;
        }

        $stitchRow = DB::fetch(
            "SELECT si.stitching_qty, si.purchase_cost, si.color AS item_color,
                    sl.batch_no AS stitch_batch, sl.stitching_date, sl.status AS stitch_status,
                    sm.name AS tailor_name, cl.batch_no AS cut_batch, cl.created_at AS cut_date, ci.cut_pieces,
                    pp.program_no, pp.program_name, pp.planned_qty,
                    pcat.name AS program_catalog_name, pcat.hsn_code AS program_catalog_hsn,
                    pr.allocated_qty, pr.unit AS roll_unit, pr.color AS roll_color,
                    pr.category_id AS roll_category_id, pr.subcategory_id AS roll_subcategory_id, pr.sub_sub_category_id AS roll_sub_subcategory_id,
                    pbi.item_code AS roll_code, pbi.qty AS roll_qty, pbi.net_weight AS roll_weight,
                    pbi.hsn_code AS roll_hsn, pbi.gst_rate AS roll_gst,
                    pb.bill_no AS roll_bill, s.name AS roll_supplier
             FROM stitching_items si
             JOIN stitching_logs sl ON sl.id = si.stitching_id
             LEFT JOIN stitching_masters sm ON sm.id = sl.tailor_id
             LEFT JOIN cutting_items ci ON ci.id = si.cutting_item_id
             LEFT JOIN cutting_logs cl ON cl.id = ci.cutting_id
             LEFT JOIN program_rolls pr ON pr.id = ci.program_roll_id
             LEFT JOIN production_programs pp ON pp.id = COALESCE(sl.program_id, pr.program_id)
             LEFT JOIN catalogs pcat ON pcat.id = COALESCE(NULLIF(si.catalog_id, 0), pr.catalog_id, pp.catalog_id)
             LEFT JOIN purchase_bill_items pbi ON pbi.id = pr.purchase_bill_item_id
             LEFT JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
             LEFT JOIN suppliers s ON s.id = pb.supplier_id
             WHERE si.variant_id = ?
             ORDER BY si.id DESC LIMIT 1",
            [$vid]
        );

        $attrs = json_decode((string)($variant['attributes'] ?? '{}'), true) ?: [];
        $color = trim((string)($attrs['color'] ?? ''));
        if ($color === '' && $stitchRow) {
            $color = trim((string)($stitchRow['item_color'] ?: $stitchRow['roll_color'] ?: ''));
        }
        $hsn = trim((string)($attrs['hsn'] ?? ''));
        if ($hsn === '' && $stitchRow) {
            $hsn = trim((string)($stitchRow['program_catalog_hsn'] ?: $stitchRow['roll_hsn'] ?: ''));
        }
        $gstRate = $hsn !== '' ? HsnLookupService::getGstRate($hsn, $vcid) : null;
        if ($gstRate === null && $stitchRow && $stitchRow['roll_gst'] !== null) {
            $gstRate = (float)$stitchRow['roll_gst'];
        }

        // Purchase origin (Supplier & Bill) if linked
        $purchaseOrigin = DB::fetch(
            "SELECT pbi.id, pbi.section_type, pbi.item_code, pbi.qty, pbi.net_weight, pbi.gst_rate, pbi.hsn_code, pbi.purchase_date,
                    pb.bill_no, pb.bill_date, s.name AS supplier_name, s.phone AS supplier_phone
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
             LEFT JOIN suppliers s ON s.id = pb.supplier_id
             WHERE pbi.variant_id = ? AND pb.concern_id = ?
             ORDER BY pbi.id DESC
             LIMIT 1",
            [$vid, $vcid]
        );
        if ($purchaseOrigin) {
            if ($hsn === '' && !empty($purchaseOrigin['hsn_code'])) {
                $hsn = (string)$purchaseOrigin['hsn_code'];
            }
            if ($gstRate === null && $purchaseOrigin['gst_rate'] !== null) {
                $gstRate = (float)$purchaseOrigin['gst_rate'];
            }
        }

        $locations = self::fetchVariantLocations($vid, $vcid);
        $totalStock = array_sum(array_map(static fn($l) => (float)$l['qty'], $locations));
        $catName = $variant['category_name'] ?? '';
        $subName = $variant['subcategory_name'] ?? '';
        $subSubName = $variant['sub_subcategory_name'] ?? '';
        if ($stitchRow && ($subName === '' || $subSubName === '')) {
            if ($subName === '' && !empty($stitchRow['roll_subcategory_id'])) {
                $subName = (string)(DB::fetchValue("SELECT name FROM subcategories WHERE id = ?", [(int)$stitchRow['roll_subcategory_id']]) ?? '');
            }
            if ($subSubName === '' && !empty($stitchRow['roll_sub_subcategory_id'])) {
                $subSubName = (string)(DB::fetchValue("SELECT name FROM sub_subcategories WHERE id = ?", [(int)$stitchRow['roll_sub_subcategory_id']]) ?? '');
            }
        }
        $hierarchy = implode(' / ', array_filter([$catName, $subName, $subSubName]));

        $selling = (float)($variant['price'] ?? 0);
        $mrp = (float)($variant['mrp'] ?? 0);
        $cost = (float)($variant['cost_price'] ?? 0);
        if ($cost <= 0 && $stitchRow && (float)($stitchRow['purchase_cost'] ?? 0) > 0) {
            $cost = (float)$stitchRow['purchase_cost'];
        }
        $catalogDisplay = (string)($variant['catalog_name']
            ?: ($stitchRow['program_catalog_name'] ?? '')
            ?: ($stitchRow['program_name'] ?? '')
            ?: '-');
        $discountAmt = max(0.0, $mrp - $selling);
        $discountPct = $mrp > 0 ? round(($discountAmt / $mrp) * 100, 1) : 0.0;
        $discountDisplay = $discountAmt > 0
            ? (self::fmtMoney($discountAmt) . " ({$discountPct}%)")
            : '₹0.00 (0%)';

        // Production origin pipeline (QC -> Stitching -> Cutting -> Program -> Roll)
        $pipeline = [];
        if ($purchaseOrigin) {
            $pipeline[] = [
                'stage'   => 'Purchase Bill',
                'ref_no'  => (string)($purchaseOrigin['bill_no'] ?: '-'),
                'details' => 'Supplier: ' . ($purchaseOrigin['supplier_name'] ?: '-'),
                'qty'     => self::fmtQty((float)($purchaseOrigin['qty'] ?? 0)),
                'status'  => 'PURCHASED',
                'date'    => (string)($purchaseOrigin['purchase_date'] ?: $purchaseOrigin['bill_date'] ?: '-'),
            ];
        } else {
            if ($stitchRow) {
                if (!empty($stitchRow['roll_bill']) || !empty($stitchRow['roll_supplier'])) {
                    $rollQtyStr = ((float)($stitchRow['roll_weight'] ?? 0) > 0)
                        ? (self::fmtQty((float)($stitchRow['roll_qty'] ?? 0)) . ' / ' . self::fmtQty((float)$stitchRow['roll_weight']) . ' kg')
                        : self::fmtQty((float)($stitchRow['roll_qty'] ?? 0));
                    $pipeline[] = [
                        'stage'   => 'Source Roll',
                        'ref_no'  => (string)($stitchRow['roll_code'] ?: $stitchRow['roll_bill'] ?: '-'),
                        'details' => 'Supplier: ' . ($stitchRow['roll_supplier'] ?: '-'),
                        'qty'     => $rollQtyStr,
                        'status'  => 'FABRIC ROLL',
                        'date'    => '-',
                    ];
                }
                if (!empty($stitchRow['program_no'])) {
                    $progQty = ((float)($stitchRow['allocated_qty'] ?? 0) > 0)
                        ? (self::fmtQty((float)$stitchRow['allocated_qty']) . ' ' . ($stitchRow['roll_unit'] ?: 'kg'))
                        : (((float)($stitchRow['planned_qty'] ?? 0) > 0) ? (self::fmtQty((float)$stitchRow['planned_qty']) . ' pcs') : '-');
                    $pipeline[] = [
                        'stage'   => 'Program',
                        'ref_no'  => (string)$stitchRow['program_no'],
                        'details' => (string)($stitchRow['program_name'] ?: '-'),
                        'qty'     => $progQty,
                        'status'  => 'ALLOCATED',
                        'date'    => '-',
                    ];
                }
                if (!empty($stitchRow['cut_batch'])) {
                    $pipeline[] = [
                        'stage'   => 'Cutting',
                        'ref_no'  => (string)$stitchRow['cut_batch'],
                        'details' => 'Cut Batch',
                        'qty'     => (int)($stitchRow['cut_pieces'] ?? 0) . ' pcs',
                        'status'  => 'COMPLETED',
                        'date'    => (string)($stitchRow['cut_date'] ?: '-'),
                    ];
                }
                $pipeline[] = [
                    'stage'   => 'Stitching',
                    'ref_no'  => (string)($stitchRow['stitch_batch'] ?: '-'),
                    'details' => 'Tailor: ' . ($stitchRow['tailor_name'] ?: '-'),
                    'qty'     => (int)($stitchRow['stitching_qty'] ?? 0) . ' pcs',
                    'status'  => strtoupper((string)($stitchRow['stitch_status'] ?: 'COMPLETED')),
                    'date'    => (string)($stitchRow['stitching_date'] ?: '-'),
                ];
            }
        }

        // POS Billing & Discounts for this variant
        $salesRows = DB::fetchAll(
            "SELECT si.invoice_no, si.invoice_date, si.payment_status, si.applied_coupon_code,
                    sii.qty, sii.unit_price, sii.mrp_price, sii.total_price, sii.scanned_codes
             FROM sales_invoice_items sii
             JOIN sales_invoices si ON si.id = sii.sales_invoice_id
             WHERE sii.variant_id = ? AND si.concern_id = ? AND si.voided_at IS NULL
             ORDER BY si.id DESC LIMIT 10",
            [$vid, $vcid]
        );
        $billingRows = [];
        $totalSoldQty = 0.0;
        foreach ($salesRows as $sr) {
            $q = (float)($sr['qty'] ?? 0);
            $totalSoldQty += $q;
            $u = (float)($sr['unit_price'] ?? 0);
            $m = (float)($sr['mrp_price'] ?? 0);
            $d = max(0.0, ($m - $u) * $q);
            $billingRows[] = [
                'invoice_no' => $sr['invoice_no'],
                'date'       => $sr['invoice_date'] ?: '-',
                'item'       => $sr['scanned_codes'] ?: '-',
                'qty'        => self::fmtQty($q),
                'price'      => self::fmtMoney($u),
                'discount'   => self::fmtMoney($d) . ($sr['applied_coupon_code'] ? ' (' . $sr['applied_coupon_code'] . ')' : ''),
                'total'      => self::fmtMoney((float)($sr['total_price'] ?? 0)),
                'status'     => strtoupper((string)($sr['payment_status'] ?? 'PAID')),
            ];
        }

        // Damages (Concern/Shop/Warehouse + Purchase Quarantine)
        $damageRows = [];
        foreach (DB::fetchAll(
            "SELECT damage_no, source_scope, qty, severity, status, resolution_action, reason, created_at
             FROM damages WHERE variant_id = ? AND concern_id = ? ORDER BY id DESC LIMIT 10",
            [$vid, $vcid]
        ) as $dm) {
            $damageRows[] = [
                'damage_no' => $dm['damage_no'] . ' (' . $dm['source_scope'] . ')',
                'date'      => $dm['created_at'],
                'qty'       => self::fmtQty((float)($dm['qty'] ?? 0)),
                'reason'    => $dm['reason'] ?: '-',
                'action'    => $dm['resolution_action'] ?: 'Pending',
                'status'    => strtoupper((string)($dm['status'] ?? 'LOGGED')),
            ];
        }
        foreach (DB::fetchAll(
            "SELECT q.damage_no, q.qty, q.reason, q.status, q.created_at, rpb.bill_no AS replacement_bill_no
             FROM purchase_damage_quarantine q
             LEFT JOIN purchase_damage_exchanges pde ON pde.damage_id = q.id
             LEFT JOIN purchase_bills rpb ON rpb.id = pde.replacement_bill_id
             WHERE q.variant_id = ? AND q.concern_id = ? ORDER BY q.id DESC LIMIT 10",
            [$vid, $vcid]
        ) as $qm) {
            $damageRows[] = [
                'damage_no' => $qm['damage_no'] . ' (PURCHASE)',
                'date'      => $qm['created_at'],
                'qty'       => self::fmtQty((float)($qm['qty'] ?? 0)),
                'reason'    => $qm['reason'] ?: '-',
                'action'    => $qm['replacement_bill_no'] ? ('Exchanged (' . $qm['replacement_bill_no'] . ')') : ($qm['status'] ?: 'Quarantined'),
                'status'    => strtoupper((string)($qm['status'] ?: 'QUARANTINED')),
            ];
        }

        // Returns & Exchanges (Shop + Production)
        $exchangeRows = [];
        foreach (DB::fetchAll(
            "SELECT return_no, type, return_date, returned_variant_id, returned_qty, exchange_variant_id, exchange_qty, reason
             FROM returns_exchanges
             WHERE concern_id = ? AND (returned_variant_id = ? OR exchange_variant_id = ?)
             ORDER BY id DESC LIMIT 10",
            [$vcid, $vid, $vid]
        ) as $rx) {
            $isRet = (int)$rx['returned_variant_id'] === $vid;
            $exchangeRows[] = [
                'ref_no' => $rx['return_no'],
                'type'   => $rx['type'] . ($isRet ? ' (Returned)' : ' (Exchange Out)'),
                'date'   => $rx['return_date'],
                'qty'    => self::fmtQty((float)($isRet ? $rx['returned_qty'] : $rx['exchange_qty'])),
                'detail' => $rx['reason'] ?: '-',
            ];
        }

        $sectionType = strtolower((string)($purchaseOrigin['section_type'] ?? ''));
        $badgeLabel = match (true) {
            $sectionType === 'other'  => 'Other Garments & Supplies',
            !empty($purchaseOrigin)   => 'Finished Goods (Purchase)',
            default                   => 'Finished Goods (Production)',
        };
        $isFinishedGoods = $sectionType !== 'other';
        $stockUnit = ($isFinishedGoods || (float)($variant['weight'] ?? 0) <= 0)
            ? 'pcs'
            : ((string)($variant['weight_unit'] ?: 'pcs'));

        $displayVariantCode = QrService::formatBrandVariantCode($vid)
            ?: (string)($variant['product_code'] ?: ('#' . $vid));

        return [
            'found'       => true,
            'entity_type' => 'VARIANT',
            'badge_label' => $badgeLabel,
            'status'      => $totalStock > 0 ? 'IN STOCK (' . self::fmtQty($totalStock) . ')' : 'OUT OF STOCK',
            'status_tone' => $totalStock > 0 ? 'success' : 'danger',
            'code'        => $displayVariantCode,
            'variant_id'  => $vid,
            'title'       => (string)$variant['name'],
            'subtitle'    => $hierarchy !== '' ? $hierarchy : ($variant['catalog_name'] ?: 'Inventory Product'),
            'concern'     => [
                'id'   => $vcid,
                'name' => (string)($variant['concern_name'] ?? 'Concern #' . $vcid),
                'code' => (string)($variant['concern_code'] ?? ''),
            ],
            'details' => [
                'Product Code'   => $displayVariantCode,
                'Supplier'       => $purchaseOrigin ? (($purchaseOrigin['supplier_name'] ?: '-') . ($purchaseOrigin['bill_no'] ? ' (Bill: ' . $purchaseOrigin['bill_no'] . ')' : '')) : 'In-House Production',
                'Catalog / Program' => $catalogDisplay,
                'Category Path'  => $hierarchy !== '' ? $hierarchy : '-',
                'Size'           => (string)($variant['size'] ?: '-'),
                'Color'          => $color !== '' ? $color : '-',
                'HSN / GST %'    => ($hsn !== '' ? $hsn : '-') . ($gstRate !== null ? ' / ' . self::fmtQty($gstRate) . '%' : ''),
                'Cost Price'     => self::fmtMoney($cost),
                'Selling Price'  => self::fmtMoney($selling),
                'MRP'            => self::fmtMoney($mrp),
                'Discount'       => $discountDisplay,
                'Current Stock'  => self::fmtQty($totalStock) . ' ' . $stockUnit,
                'Total Sold'     => self::fmtQty($totalSoldQty) . ' pcs',
                'Purchase/Mfg'   => (string)($variant['creation_date'] ?: '-'),
                'Expiry Date'    => (string)($variant['expiry_date'] ?: '-'),
            ],
            'pipeline'      => $pipeline,
            'locations'     => self::fetchVariantLocations($vid, $vcid, \App\Core\Auth::isSuperAdmin() ? \App\Core\Auth::concernId() : $vcid),
            'billing_rows'  => $billingRows,
            'damage_rows'   => $damageRows,
            'exchange_rows' => $exchangeRows,
            'journey'       => self::fetchVariantJourney($vid, $vcid),
            'quick_link'    => '/m/stocks',
        ];
    }

    private static function fetchVariantLocations(int $variantId, int $concernId, ?int $scopeConcernId = null): array {
        $sql = "SELECT COALESCE(NULLIF(TRIM(c.name), ''), CONCAT('Concern #', s.concern_id)) AS concern_name,
                       s.location AS raw_location,
                       CONCAT(COALESCE(NULLIF(TRIM(c.name), ''), CONCAT('Concern #', s.concern_id)), ' — ', s.location) AS location,
                       s.qty
                FROM stocks s
                LEFT JOIN concerns c ON c.id = s.concern_id
                WHERE s.variant_id = ? AND s.qty != 0";
        $params = [$variantId];
        if ($scopeConcernId !== null && $scopeConcernId > 0) {
            $sql .= " AND s.concern_id = ?";
            $params[] = $scopeConcernId;
        } elseif ($concernId > 0 && !\App\Core\Auth::isSuperAdmin()) {
            $sql .= " AND s.concern_id = ?";
            $params[] = $concernId;
        }
        $sql .= " ORDER BY s.qty DESC, c.name ASC, s.location ASC";
        return DB::fetchAll($sql, $params);
    }

    private static function fetchVariantJourney(int $variantId, int $concernId): array {
        $rows = DB::fetchAll(
            "SELECT created_at, ref_module, location, qty_in, qty_out, note
             FROM stock_ledger
             WHERE variant_id = ? AND concern_id = ?
             ORDER BY id DESC
             LIMIT 12",
            [$variantId, $concernId]
        );
        $journey = [];
        foreach ($rows as $r) {
            $in = (float)($r['qty_in'] ?? 0);
            $out = (float)($r['qty_out'] ?? 0);
            $delta = $in > 0 ? ('+' . self::fmtQty($in)) : ('-' . self::fmtQty($out));
            $journey[] = [
                'date'       => (string)$r['created_at'],
                'title'      => (string)($r['ref_module'] ?: 'Stock Movement'),
                'detail'     => trim((string)($r['location'] ?: '') . (!empty($r['note']) ? ' — ' . $r['note'] : '')),
                'qty_change' => $delta,
            ];
        }
        return $journey;
    }

    private static function fmtQty(float $val): string {
        $s = rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
        return $s === '' ? '0' : $s;
    }

    private static function fmtMoney(float $val): string {
        return '₹' . number_format($val, 2);
    }
}
