-- AiRise recruiting packs for employers (default NGN 50,000 for 10 candidates). New installs: already in
-- schema.sql. A site that is already live: run this in cPanel > phpMyAdmin > SQL after migrations 001 to 010.
-- Safe to run again.

SET NAMES utf8mb4;

-- Packs an employer has bought (online or by bank transfer that an administrator confirms).
CREATE TABLE IF NOT EXISTS airise_packs (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  employer_id  INT UNSIGNED NOT NULL,
  contacts     INT UNSIGNED NOT NULL,            -- candidates the pack covers
  amount       INT UNSIGNED NOT NULL,            -- naira
  status       ENUM('pending','paid','rejected') NOT NULL DEFAULT 'pending',
  method       VARCHAR(20)  NOT NULL,            -- online, transfer
  pay_sender   VARCHAR(120) NULL,
  pay_bank     VARCHAR(80)  NULL,
  payment_ref  VARCHAR(40)  NULL,                -- payments.tx_ref when paid online
  note         VARCHAR(300) NULL,
  reviewed_by  INT UNSIGNED NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at      DATETIME     NULL,
  PRIMARY KEY (id),
  KEY ix_airpack_emp (employer_id, status),
  CONSTRAINT fk_airpack_user FOREIGN KEY (employer_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Candidates an employer has contacted (each uses one place in a pack; contacting again is free).
CREATE TABLE IF NOT EXISTS airise_contacts (
  employer_id  INT UNSIGNED NOT NULL,
  learner_id   INT UNSIGNED NOT NULL,
  how          VARCHAR(20)  NOT NULL,            -- email, shortlist
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (employer_id, learner_id),
  CONSTRAINT fk_aircon_emp FOREIGN KEY (employer_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_aircon_learner FOREIGN KEY (learner_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
