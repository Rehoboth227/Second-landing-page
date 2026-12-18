-- AiPay short store links: www.rehohub.com/aipay/<handle>, e.g. www.rehohub.com/aipay/funmis-closet.
-- Each store gets a handle (made from its business name; the seller can change it). Every handle a store has
-- ever had is kept in aipay_store_links, so links that were already shared keep working after a rename, and
-- nobody else can take them. New installs: already in schema.sql. A site that is already live: run this in
-- cPanel > phpMyAdmin > SQL after migrations 001 to 018. Safe to run again. Existing stores get their handle
-- automatically the next time their store is opened, so there is nothing else to do.

SET NAMES utf8mb4;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'aipay_stores' AND column_name = 'handle') = 0,
  'ALTER TABLE aipay_stores ADD COLUMN handle VARCHAR(40) NULL AFTER business_name, ADD UNIQUE KEY ux_store_handle (handle)', 'SELECT 1');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

CREATE TABLE IF NOT EXISTS aipay_store_links (
  handle      VARCHAR(40)  NOT NULL,             -- current and earlier handles of a store
  user_id     INT UNSIGNED NOT NULL,             -- the store (its owner's user id)
  created_at  DATETIME     NOT NULL,
  PRIMARY KEY (handle),
  KEY ix_storelink_user (user_id),
  CONSTRAINT fk_storelink_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
