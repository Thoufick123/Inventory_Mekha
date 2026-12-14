ALTER TABLE `sales_invoices`
    ADD COLUMN IF NOT EXISTS `round_off_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `net_amount`;
