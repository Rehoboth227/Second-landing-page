-- GreenFed product pictures: the catalogue owner adds a picture to each grocery item; a super administrator
-- approves it with the rest of the item change. New installs: already in schema.sql. A site that is already
-- live: run this in cPanel > phpMyAdmin > SQL after migrations 001 to 015. Safe to run again.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS gf_images (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uploaded_by  INT UNSIGNED NULL,
  mime         VARCHAR(20)  NOT NULL,
  data         MEDIUMBLOB   NOT NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_gfimage_user FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'gf_items' AND column_name = 'image_id') = 0,
  'ALTER TABLE gf_items ADD COLUMN image_id INT UNSIGNED NULL AFTER sort', 'SELECT 1');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;
