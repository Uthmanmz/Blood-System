-- Call for Donation module — schema migration
-- Applies to: blood_network_db
-- Apply with: mysql -u root blood_network_db < migrations/2026_11_23_donation_calls.sql
--
-- MySQL DDL is not transactional: if a statement fails, fix it and re-run only
-- the statements below it. Each one is written to be safe on a fresh database
-- that already matches schema.sql as of 23 Nov 2026.

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- 1. New table: donation_calls
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `donation_calls` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `hospital_id` int(10) unsigned NOT NULL,
  `blood_group` enum('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
  `units_needed` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `units_fulfilled` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `urgency` enum('Routine','Urgent') NOT NULL DEFAULT 'Routine',
  `source` enum('Hospital','Request') NOT NULL DEFAULT 'Hospital',
  `blood_request_id` int(10) unsigned DEFAULT NULL,
  `status` enum('Open','Fulfilled','Expired','Cancelled') NOT NULL DEFAULT 'Open',
  `closes_at` datetime NOT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_call_hospital` (`hospital_id`),
  KEY `idx_call_status` (`status`),
  KEY `idx_call_group` (`blood_group`),
  KEY `idx_call_closes` (`closes_at`),
  KEY `fk_call_request` (`blood_request_id`),
  KEY `fk_call_created_by` (`created_by`),
  CONSTRAINT `fk_call_hospital` FOREIGN KEY (`hospital_id`) REFERENCES `hospitals` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_call_request` FOREIGN KEY (`blood_request_id`) REFERENCES `blood_requests` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_call_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 2. appointments — link a booking to the call that prompted it
-- ---------------------------------------------------------------------------
ALTER TABLE `appointments`
  ADD COLUMN `donation_call_id` int(10) unsigned DEFAULT NULL AFTER `donor_id`,
  ADD KEY `idx_appointment_call` (`donation_call_id`),
  ADD CONSTRAINT `fk_appointment_call`
      FOREIGN KEY (`donation_call_id`) REFERENCES `donation_calls` (`id`)
      ON DELETE SET NULL ON UPDATE CASCADE;

-- ---------------------------------------------------------------------------
-- 3. donor_profiles — registration hospital becomes an optional preference
--    Existing rows keep their hospital; nothing is backfilled.
-- ---------------------------------------------------------------------------
ALTER TABLE `donor_profiles`
  MODIFY `registration_hospital_id` int(10) unsigned DEFAULT NULL;

-- ---------------------------------------------------------------------------
-- 4. notifications — link an invitation to the call it advertises
-- ---------------------------------------------------------------------------
ALTER TABLE `notifications`
  ADD COLUMN `donation_call_id` int(10) unsigned DEFAULT NULL AFTER `blood_request_id`,
  ADD KEY `idx_notification_call` (`donation_call_id`),
  ADD CONSTRAINT `fk_notification_call`
      FOREIGN KEY (`donation_call_id`) REFERENCES `donation_calls` (`id`)
      ON DELETE CASCADE ON UPDATE CASCADE;

-- ---------------------------------------------------------------------------
-- Rollback (run in reverse order; not executed)
-- ---------------------------------------------------------------------------
-- ALTER TABLE `notifications` DROP FOREIGN KEY `fk_notification_call`,
--   DROP KEY `idx_notification_call`, DROP COLUMN `donation_call_id`;
--
-- -- Rows with a NULL registration_hospital_id would block this step. Give any
-- -- such donor a hospital first, or delete the row.
-- ALTER TABLE `donor_profiles`
--   MODIFY `registration_hospital_id` int(10) unsigned NOT NULL;
--
-- ALTER TABLE `appointments` DROP FOREIGN KEY `fk_appointment_call`,
--   DROP KEY `idx_appointment_call`, DROP COLUMN `donation_call_id`;
--
-- DROP TABLE IF EXISTS `donation_calls`;
