-- Kano State test hospitals for the Call for Donation module.
-- Apply with: mysql -u root blood_network_db < seed_kano.sql
--
-- BEFORE THE DEFENCE, replace the three placeholder rows below with verified
-- details taken from each hospital's registration certificate:
--   registration_number, email, phone, contact_name, contact_email, address.
-- They are NULL / example.com on purpose so that nothing here can send real
-- mail or be mistaken for a checked fact.
--
-- Idempotency is keyed on a normalised hospital name, not registration_number:
-- the Kano hospitals already in the database (id 1 and 3) have NULL
-- registration numbers, and NULL never matches a UNIQUE key, so an upsert on
-- that column would insert duplicates on every run.

SET NAMES utf8mb4;

INSERT INTO `hospitals`
  (`name`, `registration_number`, `address`, `state`, `city`, `email`, `phone`,
   `contact_name`, `contact_email`, `status`, `reviewed_at`)
SELECT
  'Aminu Kano Teaching Hospital', NULL, 'Zaria Road, Kano', 'Kano', 'Kano',
  'akth@example.com', '000-000-0001', 'Records Officer', 'records@akth.example.com',
  'Approved', NOW()
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `hospitals`
  WHERE LOWER(TRIM(`name`)) = 'aminu kano teaching hospital'
);

INSERT INTO `hospitals`
  (`name`, `registration_number`, `address`, `state`, `city`, `email`, `phone`,
   `contact_name`, `contact_email`, `status`, `reviewed_at`)
SELECT
  'Murtala Muhammad Specialist Hospital', NULL, 'Kofar Mazugal, Kano', 'Kano', 'Kano',
  'mmsh@example.com', '000-000-0002', 'Records Officer', 'records@mmsh.example.com',
  'Approved', NOW()
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `hospitals`
  WHERE LOWER(TRIM(`name`)) = 'murtala muhammad specialist hospital'
);

INSERT INTO `hospitals`
  (`name`, `registration_number`, `address`, `state`, `city`, `email`, `phone`,
   `contact_name`, `contact_email`, `status`, `reviewed_at`)
SELECT
  'Muhammad Abdullahi Wase Teaching Hospital', NULL, 'Katsina Road, Kano', 'Kano', 'Kano',
  'mawth@example.com', '000-000-0003', 'Records Officer', 'records@mawth.example.com',
  'Approved', NOW()
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `hospitals`
  WHERE LOWER(TRIM(`name`)) = 'muhammad abdullahi wase teaching hospital'
);

-- Existing Kano hospitals were created with a NULL city, which would keep them
-- out of the Kano-scoped city filter. Fill it in without touching other fields.
UPDATE `hospitals`
SET `city` = 'Kano'
WHERE `state` = 'Kano' AND (`city` IS NULL OR TRIM(`city`) = '');

UPDATE `hospitals`
SET `state` = 'Kano', `city` = 'Kano'
WHERE LOWER(TRIM(`name`)) = 'aminu kano teaching hospital';
