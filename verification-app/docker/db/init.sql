-- Runs once, when the local database volume is first created.
-- A separate database for the automated tests, so test runs never touch the dev data.
CREATE DATABASE IF NOT EXISTS verification_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON verification_testing.* TO 'verification'@'%';
-- The backup restore-drill test creates, restores into and drops this database.
GRANT ALL PRIVILEGES ON verification_restore_drill.* TO 'verification'@'%';
FLUSH PRIVILEGES;
