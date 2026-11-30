-- Application documents (ID, licence, vehicle papers, CAC / SMEDAN certificates, CVs), a grade on AiRise
-- portfolio documents, and sign-in with Google or Facebook. New installs: already in schema.sql.
-- A site that is already live: run this in cPanel > phpMyAdmin > (your Rehohub database) > SQL, after
-- migrations 001 to 008. It is SAFE TO RUN AGAIN: it only adds what is missing, so if an earlier attempt
-- stopped with an error, simply run the whole file again. The last result shows a check: every value 1.

SET NAMES utf8mb4;

-- Documents people upload with an application. Kept in the private storage folder, never served
-- directly; only the owner and administrators of that product can open them.
CREATE TABLE IF NOT EXISTS application_docs (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id       INT UNSIGNED NOT NULL,
  membership_id  INT UNSIGNED NULL,
  kind           VARCHAR(20)  NOT NULL DEFAULT '',          -- id, licence, vehicle, business, cac, cv
  name           VARCHAR(160) NOT NULL,
  mime           VARCHAR(100) NOT NULL,
  size           BIGINT UNSIGNED NOT NULL,
  received       BIGINT UNSIGNED NOT NULL DEFAULT 0,
  stored_as      VARCHAR(64)  NOT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY appdocs_owner (owner_id),
  KEY appdocs_membership (membership_id, kind),
  CONSTRAINT fk_appdoc_user FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_appdoc_membership FOREIGN KEY (membership_id) REFERENCES memberships (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Google and Facebook accounts linked to a Rehohub account.
CREATE TABLE IF NOT EXISTS social_logins (
  provider    VARCHAR(20)  NOT NULL,            -- google, facebook
  subject     VARCHAR(100) NOT NULL,            -- the provider's id for the person
  user_id     INT UNSIGNED NOT NULL,
  email       VARCHAR(190) NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at DATETIME    NULL,
  PRIMARY KEY (provider, subject),
  UNIQUE KEY social_user_provider (user_id, provider),
  CONSTRAINT fk_social_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Accounts made with Google or Facebook have no password until the person chooses one
-- ("Forgot password" sets it). Added only if it is not there yet.
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'password_set') = 0,
  'ALTER TABLE users ADD COLUMN password_set TINYINT(1) NOT NULL DEFAULT 1 AFTER password_hash', 'SELECT 1');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

-- AiRise learners can give each portfolio document a grade (e.g. "First Class", "B+", "4.52 / 5").
-- Added only if the AiRise portfolio table exists and has no grade yet.
SET @sql = IF((SELECT COUNT(*) FROM information_schema.tables
               WHERE table_schema = DATABASE() AND table_name = 'airise_docs') = 1
          AND (SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'airise_docs' AND column_name = 'grade') = 0,
  'ALTER TABLE airise_docs ADD COLUMN grade VARCHAR(40) NULL AFTER title', 'SELECT 1');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

-- Check: every value should be 1. (airise_docs_grade is 0 only if AiRise migration 004/005 was never run.)
SELECT
  (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'application_docs') AS application_docs,
  (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'social_logins') AS social_logins,
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'password_set') AS users_password_set,
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'airise_docs' AND column_name = 'grade') AS airise_docs_grade;
