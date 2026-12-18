-- AiPay product photos: up to 5 photos per product (at least 1). The photo ids are kept in order in
-- aipay_products.images ("12,15,18"); the first one is the main photo and is also kept in image_id, which the
-- store list, cart, orders and receipts use. Products saved before this change keep their one photo.
-- New installs: already in schema.sql. A site that is already live: run this in cPanel > phpMyAdmin > SQL
-- after migrations 001 to 019. Safe to run again.

SET NAMES utf8mb4;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'aipay_products' AND column_name = 'images') = 0,
  'ALTER TABLE aipay_products ADD COLUMN images VARCHAR(120) NULL AFTER image_id', 'SELECT 1');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;
