-- Rehohub's own AiRise courses (the Employability Skills Series and The Hack) become editable by the AiRise
-- course owner (config 'airise' => ['course_owner_email' => 'rehohub@outlook.com']); a super administrator
-- approves each version before learners see it. New installs: already in schema.sql. A site that is already
-- live: run this in cPanel > phpMyAdmin > SQL after migrations 001 to 012. Safe to run again.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS airise_series (
  slug          VARCHAR(60)  NOT NULL,           -- e.g. adaptability, the-hack
  owner_id      INT UNSIGNED NOT NULL,           -- the course owner who last edited it
  data          MEDIUMTEXT   NOT NULL,           -- JSON draft, the same shape as a trainer course
  live          MEDIUMTEXT   NULL,               -- JSON version learners see (NULL: the built-in outline)
  status        VARCHAR(10)  NOT NULL DEFAULT 'draft', -- draft, review, changes, published
  review_note   VARCHAR(500) NULL,
  reviewed_by   INT UNSIGNED NULL,
  submitted_at  DATETIME     NULL,
  published_at  DATETIME     NULL,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (slug),
  CONSTRAINT fk_airseries_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
