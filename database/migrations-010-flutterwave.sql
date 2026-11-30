-- Online payments with Flutterwave (cards, bank transfer, USSD), seller subaccounts and automatic payouts.
-- New installs: already in schema.sql. A site that is already live: run this in cPanel > phpMyAdmin >
-- (your Rehohub database) > SQL, after migrations 001 to 009. Safe to run again (it only adds what is missing).

SET NAMES utf8mb4;

-- One row per online payment. The server works out every amount; the browser never sets a price.
CREATE TABLE IF NOT EXISTS payments (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tx_ref       VARCHAR(40)  NOT NULL,           -- our reference, sent to Flutterwave
  purpose      VARCHAR(20)  NOT NULL,           -- aipay_order, aipay_fee, aimove_topup, aimove_fare, greenfed_order
  ref_id       INT UNSIGNED NOT NULL DEFAULT 0, -- the order / job it pays for
  user_id      INT UNSIGNED NOT NULL,
  base         INT          NOT NULL,           -- naira: what is being paid for
  buyer_fee    INT          NOT NULL DEFAULT 0, -- the buyer's share of Flutterwave's fee (added to the total)
  total        INT          NOT NULL,           -- naira charged
  fee          INT          NOT NULL DEFAULT 0, -- Flutterwave's fee on the total (estimate)
  commission   INT          NOT NULL DEFAULT 0, -- Rehohub's commission (AiPay sales)
  subaccount   VARCHAR(40)  NULL,               -- who the rest is settled to (seller or GreenFed)
  main_share   INT          NOT NULL DEFAULT 0, -- what Rehohub keeps from a split payment
  status       ENUM('pending','successful','failed') NOT NULL DEFAULT 'pending',
  flw_id       BIGINT UNSIGNED NULL,
  method       VARCHAR(30)  NULL,               -- card, bank transfer, ussd...
  note         VARCHAR(300) NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at      DATETIME     NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payments_ref (tx_ref),
  KEY ix_payments_for (purpose, ref_id),
  KEY ix_payments_status (status, created_at),
  CONSTRAINT fk_payments_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Flutterwave subaccounts: sellers' (owner 'aipay:<user id>') and GreenFed's (owner 'greenfed') bank accounts.
CREATE TABLE IF NOT EXISTS flw_subaccounts (
  owner          VARCHAR(30)  NOT NULL,
  subaccount_id  VARCHAR(60)  NOT NULL,
  bank_code      VARCHAR(10)  NOT NULL,
  account_number VARCHAR(10)  NOT NULL,
  account_name   VARCHAR(120) NULL,             -- the name Flutterwave found on the account
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (owner)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Payouts sent through Flutterwave (AiMove rider earnings). ledger_id: the aimove_ledger payout row.
CREATE TABLE IF NOT EXISTS flw_transfers (
  ledger_id   INT UNSIGNED NOT NULL,
  reference   VARCHAR(60)  NOT NULL,
  flw_id      BIGINT UNSIGNED NULL,
  amount      INT          NOT NULL,
  status      VARCHAR(20)  NOT NULL DEFAULT 'sent',   -- sent, successful, failed, error
  note        VARCHAR(300) NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (ledger_id),
  UNIQUE KEY uq_flwtr_ref (reference),
  CONSTRAINT fk_flwtr_ledger FOREIGN KEY (ledger_id) REFERENCES aimove_ledger (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
