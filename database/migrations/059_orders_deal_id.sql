-- Optional link from an order back to the CRM deal that produced it.
-- Existing orders stay unchanged; the column is nullable.
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS deal_id INT NULL;

ALTER TABLE orders
    ADD INDEX IF NOT EXISTS idx_orders_deal_id (deal_id);
