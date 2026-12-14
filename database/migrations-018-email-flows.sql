-- Email flows: welcome, help and reminder emails for each role (api/lib/email_flows.php).
-- New installs: already in schema.sql. A site that is already live: run this in cPanel > phpMyAdmin > SQL
-- after migrations 001 to 017. Safe to run again. Nothing is emailed until 'email_flows' is switched on in api/config.php.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS email_flow_log (
  user_id    INT UNSIGNED NOT NULL,
  flow       VARCHAR(80)  NOT NULL,            -- e.g. aipay.merchant.welcome, launch, review.aipay
  ref        VARCHAR(40)  NOT NULL DEFAULT '', -- tells repeats apart (an order id, a decision time)
  outcome    ENUM('sent','failed','not_needed','too_late','unsubscribed') NOT NULL,
  at         DATETIME     NOT NULL,
  PRIMARY KEY (user_id, flow, ref),
  KEY efl_flow (flow, at),
  CONSTRAINT fk_eflog_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_prefs (
  user_id       INT UNSIGNED NOT NULL,
  token         CHAR(32)     NOT NULL,          -- the secret in the unsubscribe link
  marketing_off TINYINT(1)   NOT NULL DEFAULT 0, -- 1 = no tips, reminders or announcements
  updated_at    DATETIME     NULL,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_eprefs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_flow_meta (
  k  VARCHAR(40)  NOT NULL,
  v  VARCHAR(200) NOT NULL,
  PRIMARY KEY (k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
