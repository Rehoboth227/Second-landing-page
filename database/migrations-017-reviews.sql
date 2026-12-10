-- Ratings and reviews: AiPay stores, AiRise courses, classes and trainers (api/lib/reviews.php).
-- New installs: already in schema.sql. A site that is already live: run this in cPanel > phpMyAdmin > SQL
-- after migrations 001 to 016. Safe to run again.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS reviews (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product       VARCHAR(12)  NOT NULL,
  subject_type  VARCHAR(20)  NOT NULL,
  subject_id    VARCHAR(40)  NOT NULL,
  owner_id      INT UNSIGNED NULL,
  user_id       INT UNSIGNED NOT NULL,
  stars         TINYINT UNSIGNED NOT NULL,
  note          VARCHAR(1000) NULL,
  reply         VARCHAR(1000) NULL,
  reply_at      DATETIME     NULL,
  hidden        TINYINT(1)   NOT NULL DEFAULT 0,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY rv_one (subject_type, subject_id, user_id),
  KEY rv_subject (subject_type, subject_id, hidden),
  KEY rv_owner (owner_id, product),
  CONSTRAINT fk_review_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_review_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
