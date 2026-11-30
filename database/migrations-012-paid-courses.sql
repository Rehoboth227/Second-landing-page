-- Paid AiRise trainer courses: trainers set a price and add a payout bank account; 85% of each sale is
-- settled to the trainer through Flutterwave. New installs: already in schema.sql. A site that is already
-- live: run this in cPanel > phpMyAdmin > SQL after migrations 001 to 011. Safe to run again.

SET NAMES utf8mb4;

-- Bank accounts people are paid into (AiRise trainers; other products can use it later).
CREATE TABLE IF NOT EXISTS payout_accounts (
  user_id        INT UNSIGNED NOT NULL,
  product        VARCHAR(20)  NOT NULL,          -- airise
  bank_name      VARCHAR(80)  NOT NULL,
  account_number VARCHAR(10)  NOT NULL,
  account_name   VARCHAR(120) NOT NULL,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, product),
  CONSTRAINT fk_payacct_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Learners who bought a paid trainer course.
CREATE TABLE IF NOT EXISTS airise_purchases (
  course_id     INT UNSIGNED NOT NULL,
  learner_id    INT UNSIGNED NOT NULL,
  price         INT UNSIGNED NOT NULL,           -- naira
  trainer_share INT UNSIGNED NOT NULL,           -- 85% of the price, settled to the trainer
  payment_ref   VARCHAR(40)  NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (course_id, learner_id),
  KEY ix_airbuy_learner (learner_id),
  CONSTRAINT fk_airbuy_course FOREIGN KEY (course_id) REFERENCES airise_courses (id) ON DELETE CASCADE,
  CONSTRAINT fk_airbuy_user FOREIGN KEY (learner_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
