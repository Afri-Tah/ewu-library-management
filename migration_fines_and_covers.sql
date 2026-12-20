-- ============================================================
-- Upgrade script for an EXISTING ewu_library database
-- (a fresh import of ewu_library.sql already includes these)
-- Run once:  mysql -u root -p ewu_library < migration_fines_and_covers.sql
-- ============================================================
USE ewu_library;

-- 1) Fines: remember the day a fine was paid so it stops growing there.
ALTER TABLE `fines` ADD COLUMN `paid_date` date DEFAULT NULL AFTER `status`;

-- Old fines that were already marked Paid before this column existed keep
-- their saved amount (the app falls back to it when paid_date is NULL).

-- 2) Books: optional cover image (URL or uploads/covers/<file>).
ALTER TABLE `books` ADD COLUMN `cover_image` varchar(255) DEFAULT NULL;
