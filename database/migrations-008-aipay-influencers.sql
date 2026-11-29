-- AiPay influencers: people who share their own link to the AiPay store and earn points on purchases made
-- through it. New installs: already in schema.sql. A site that is already live: run this once in
-- cPanel > phpMyAdmin > (your Rehohub database) > SQL, after migrations 001 to 007.

SET NAMES utf8mb4;

-- "influencer" is a new AiPay role (no approval needed, like shoppers).
ALTER TABLE memberships MODIFY role ENUM('customer','rider','merchant','employee','trainer','employer','influencer','admin') NOT NULL;

-- Orders placed through an influencer's link. Points: 1 per NGN 100 of goods, once the seller confirms payment.
CREATE TABLE IF NOT EXISTS aipay_referrals (
  order_id       INT UNSIGNED NOT NULL,
  influencer_id  INT UNSIGNED NOT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (order_id),
  KEY aipay_ref_influencer (influencer_id),
  CONSTRAINT fk_apref_order FOREIGN KEY (order_id) REFERENCES aipay_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_apref_user FOREIGN KEY (influencer_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- How many people opened each influencer's link, per day.
CREATE TABLE IF NOT EXISTS aipay_ref_visits (
  influencer_id  INT UNSIGNED NOT NULL,
  day            DATE         NOT NULL,
  visits         INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (influencer_id, day),
  CONSTRAINT fk_apvis_user FOREIGN KEY (influencer_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
