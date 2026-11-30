-- Trainers can edit published AiRise courses; each edit goes back for approval while learners keep the approved
-- version (kept in airise_courses.live). New installs: already in schema.sql. A site that is already live: run
-- this in cPanel > phpMyAdmin > SQL after migrations 001 to 013. Safe to run again.

SET NAMES utf8mb4;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'airise_courses' AND column_name = 'live') = 0,
  'ALTER TABLE airise_courses ADD COLUMN live MEDIUMTEXT NULL AFTER data', 'SELECT 1');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

-- Courses already published: their current content is the approved version.
UPDATE airise_courses SET live = data WHERE status = 'published' AND live IS NULL;
