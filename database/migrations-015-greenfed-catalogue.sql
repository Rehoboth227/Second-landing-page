-- GreenFed's grocery catalogue belongs to the catalogue owner (config 'greenfed' => ['catalogue_owner_email' =>
-- 'rehohub@outlook.com']); each change waits for a super administrator's approval. New installs: already in
-- schema.sql. A site that is already live: run this in cPanel > phpMyAdmin > SQL after migrations 001 to 014.
-- Safe to run again; the items already on sale stay exactly as they are.

SET NAMES utf8mb4;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'gf_items' AND column_name = 'approved') = 0,
  'ALTER TABLE gf_items
     ADD COLUMN approved     TINYINT(1)   NOT NULL DEFAULT 1 AFTER sort,
     ADD COLUMN draft        TEXT         NULL AFTER approved,
     ADD COLUMN draft_status VARCHAR(10)  NULL AFTER draft,
     ADD COLUMN draft_note   VARCHAR(300) NULL AFTER draft_status,
     ADD COLUMN draft_by     INT UNSIGNED NULL AFTER draft_note,
     ADD COLUMN draft_at     DATETIME     NULL AFTER draft_by', 'SELECT 1');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;
