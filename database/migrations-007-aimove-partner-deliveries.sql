-- AiPay and GreenFed deliveries carried by AiMove riders.
-- New installs: already in schema.sql. A site that is already live: run this once in
-- cPanel > phpMyAdmin > (your Rehohub database) > SQL, after migrations 002 to 006. It adds one table
-- and GreenFed's pickup address (change it in GreenFed > Prices and bank).

SET NAMES utf8mb4;

-- One AiMove delivery for one AiPay or GreenFed order. The buyer pays the AiMove fare to AiMove (from their
-- AiMove wallet, or by transfer to Rehohub that an administrator confirms). Once paid and the order is packed,
-- the delivery goes to AiMove riders; the order follows the rider (picked up, delivered with the PIN).
CREATE TABLE IF NOT EXISTS aimove_partner_jobs (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  source       ENUM('aipay','greenfed') NOT NULL,
  source_id    INT UNSIGNED NOT NULL,           -- aipay_orders.id or gf_orders.id
  customer_id  INT UNSIGNED NOT NULL,           -- the buyer (an AiMove customer on the same account)
  origin       TEXT         NOT NULL,           -- JSON: pickup (store or GreenFed hub)
  dest         TEXT         NOT NULL,           -- JSON: the buyer's address
  items        VARCHAR(160) NOT NULL,
  kg           DECIMAL(8,2) NOT NULL DEFAULT 3,
  fare         TEXT         NOT NULL,           -- JSON: AiMove's price, worked out by the server
  total        INT UNSIGNED NOT NULL,
  status       ENUM('awaiting_payment','payment_sent','paid','dispatched','cancelled') NOT NULL DEFAULT 'awaiting_payment',
  topup_id     INT UNSIGNED NULL,               -- aimove_ledger row when paid by transfer
  delivery_id  INT UNSIGNED NULL,               -- aimove_deliveries row once sent to riders
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY amp_source (source, source_id),
  KEY amp_delivery (delivery_id),
  KEY amp_customer (customer_id),
  CONSTRAINT fk_amp_user FOREIGN KEY (customer_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Where AiMove riders collect GreenFed groceries.
INSERT IGNORE INTO gf_settings (k, v) VALUES
  ('hub_address', 'GreenFed hub, Ikeja'),
  ('hub_state', 'Lagos'),
  ('hub_phone', '+2348000000000');
