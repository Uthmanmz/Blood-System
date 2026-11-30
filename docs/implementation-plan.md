# Implementation Plan — Call for Donation Module

**Project:** Web-Based Multi-Hospital Blood Bank Management System
**Repo root:** `C:\xampp\htdocs\Blood System`
**Backend:** `blood-network-api` (plain PHP, PDO, session auth, PHPMailer)
**Frontend:** `final year project/blood-donation-system` (React + Vite)
**Date:** 23 November 2026

---

## 1. Purpose

The supervisor approved the system and asked for five revisions. None of them requires a redesign: they add one new concept — the **Call for Donation** — and adjust the donor's relationship to the system. Everything else (hospital registration and approval, personnel inventory, expiry tracking, blood request lifecycle, seeker search, organisation oversight) stays exactly as it is.

This document is the implementation brief: what changes, in what order, with what data model, endpoints, screens and tests.

## 2. Confirmed decisions

| # | Question | Decision |
|---|----------|----------|
| 1 | When does a seeker's request become a public call? | Only when network stock cannot cover the requested quantity. If stock covers it, no call is posted. |
| 2 | Who receives the call-for-donation email? | Only donors of compatible blood groups — not every registered donor. |
| 3 | Free appointment booking outside a call? | Removed. Every donor appointment must originate from an open call for donation. |
| 4 | Donor hospital search? | Removed entirely from the donor experience. Seekers keep hospital search. |
| 5 | Geographic scope | Kano State only; three hospitals used for testing. |

## 3. Non-goals

Do not touch: hospital registration/approval flow, organisation admin modules, certificate handling, personnel permissions model, blood inventory and expiry engine, the blood request state machine (`Submitted → Under Review → Approved → Ready for Collection → Completed`), seeker search, feedback, or the existing notification delivery helper. The work is additive.

---

## 4. Data model

### 4.1 New table: `donation_calls`

```sql
CREATE TABLE `donation_calls` (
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
```

`closes_at` is mandatory — a call without an end date turns the public page into an archive.

### 4.2 Alterations

```sql
ALTER TABLE `appointments`
  ADD COLUMN `donation_call_id` int(10) unsigned DEFAULT NULL AFTER `donor_id`,
  ADD KEY `idx_appointment_call` (`donation_call_id`),
  ADD CONSTRAINT `fk_appointment_call`
      FOREIGN KEY (`donation_call_id`) REFERENCES `donation_calls` (`id`)
      ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE `donor_profiles`
  MODIFY `registration_hospital_id` int(10) unsigned DEFAULT NULL;

ALTER TABLE `notifications`
  ADD COLUMN `donation_call_id` int(10) unsigned DEFAULT NULL AFTER `blood_request_id`,
  ADD KEY `idx_notification_call` (`donation_call_id`),
  ADD CONSTRAINT `fk_notification_call`
      FOREIGN KEY (`donation_call_id`) REFERENCES `donation_calls` (`id`)
      ON DELETE CASCADE ON UPDATE CASCADE;
```

Existing donor rows keep their `registration_hospital_id`; it simply becomes an optional "preferred hospital" rather than a binding. Nothing needs backfilling.

### 4.3 Blood compatibility matrix

The email rule is **compatibility**, not equality. For red cells, a donor group can give to:

```php
const COMPATIBLE_DONORS = [
    'O-'  => ['O-'],
    'O+'  => ['O+', 'O-'],
    'A-'  => ['A-', 'O-'],
    'A+'  => ['A+', 'A-', 'O+', 'O-'],
    'B-'  => ['B-', 'O-'],
    'B+'  => ['B+', 'B-', 'O+', 'O-'],
    'AB-' => ['AB-', 'A-', 'B-', 'O-'],
    'AB+' => ['AB+', 'AB-', 'A+', 'A-', 'B+', 'B-', 'O+', 'O-'],
];
```

So a call for A+ emails A+, A−, O+ and O− donors. A call for AB+ reaches everyone. Without this, an AB+ call would reach only AB+ donors and miss the entire O− pool — the most useful donors in a shortage.

Same matrix is used to block a donor from booking a call he cannot serve.

### 4.4 Status machine

```
Open ──► Fulfilled   (units_fulfilled >= units_needed)
Open ──► Expired     (closes_at < NOW(), set lazily on read)
Open ──► Cancelled   (hospital closes it manually)
Fulfilled / Expired / Cancelled are terminal.
```

Only `Open` calls appear on the public page, in the donor list, or accept bookings.

### 4.5 Migration

Create `database/migrations/2026_11_23_donation_calls.sql` containing sections 4.1–4.2, plus a rollback block as comments. Add the same DDL to `database/schema.sql` so a fresh install matches.

---

## 5. Backend

### 5.1 New helpers

`helpers/compatibility.php`
- `compatibleDonorGroups(string $recipientGroup): array`
- `canDonateTo(string $donorGroup, string $recipientGroup): bool`

`helpers/eligibility.php`
- `lastCompletedDonation(PDO $pdo, int $donorProfileId): ?string`
- `nextEligibleDate(PDO $pdo, int $donorProfileId): ?string` — last donation + 180 days
- `isEligibleToDonate(PDO $pdo, int $donorProfileId): array` — `['eligible' => bool, 'next_eligible_date' => string|null, 'reason' => string]`

Eligibility is **derived** from `donations` where `status = 'Completed'`. Do not add a stored column; a stored date will drift the moment a donation is corrected.

`helpers/donationCalls.php`
- `expireStaleCalls(PDO $pdo): void` — `UPDATE donation_calls SET status='Expired', closed_at=NOW() WHERE status='Open' AND closes_at < NOW()`
- `openCallFor(PDO $pdo, int $hospitalId, string $bloodGroup): ?array`
- `refreshCallFulfilment(PDO $pdo, int $callId): void`
- `queueCallNotifications(PDO $pdo, array $call): int` — inserts one notification per recipient, returns count

### 5.2 Endpoints

Every endpoint follows the existing conventions: `require_once` the helpers, `jsonResponse(bool, string, array, int)`, `requireAuth()` / `requireRole([...])`, `Database` PDO connection.

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `api/donation-calls/public-list.php` | none | Open calls for the public page. Filters: `blood_group`, `city`, `limit`. Returns hospital name, city, group, units needed, units fulfilled, urgency, closes_at. **Never returns patient or seeker identity.** |
| GET | `api/donation-calls/detail.php?id=` | none | Single call plus hospital address/phone, for the public call page. Same privacy rule. |
| GET | `api/donation-calls/donor-list.php` | donor | Compatible open calls, each annotated `eligible`, `next_eligible_date`, `already_booked`. |
| GET | `api/donation-calls/list.php` | hospital_admin, personnel | The hospital's calls with booked/fulfilled counts and email stats. |
| POST | `api/donation-calls/create.php` | hospital_admin, personnel (with appointment permission) | Body: `blood_group`, `units_needed`, `urgency`, `closes_at`. Rejects a duplicate open call for the same hospital + group (returns the existing one instead). Queues notifications after insert. |
| POST | `api/donation-calls/close.php` | hospital_admin, personnel | Body: `call_id`, `status` (`Cancelled` or `Fulfilled`), `reason`. |
| GET | `api/donors/eligibility.php` | donor | `eligible`, `last_donation_date`, `next_eligible_date`. |
| POST | `api/appointments/book.php` | donor | **Extended** with optional `donation_call_id`. |

### 5.3 Booking rules (`appointments/book.php`)

When `donation_call_id` is present:

1. Call exists, `status = 'Open'`, `closes_at > NOW()`, hospital `Approved`.
2. `canDonateTo(donor.blood_group, call.blood_group)` — otherwise 422 "Your blood group cannot be used for this call".
3. `isEligibleToDonate()` — otherwise 422 with `next_eligible_date` in the message.
4. No existing `Scheduled` appointment for this donor on this call.
5. Capacity: count of `Scheduled` appointments on the call must be under `units_needed × OVERBOOK_FACTOR` (default 2). Reject with "This call is fully booked" when exceeded — overbooking absorbs no-shows without sending donors away.
6. `hospital_id` on the appointment is taken from the call, not from the request body.
7. Wrap the count + insert in one transaction with `SELECT ... FOR UPDATE` on the call row.

When `donation_call_id` is **absent**: return 422 "Appointments must be made from an open call for donation." Walk-in and manual donations continue to use `api/donations/record-manual.php`, which is unchanged.

### 5.4 Seeker request becomes a call (`blood-requests/create.php`)

After the request row is inserted:

1. Compute available compatible units across approved hospitals in Kano using the existing availability query.
2. `shortfall = max(0, requested_quantity − available_compatible_units)`.
3. If `shortfall = 0`, do nothing.
4. If an open call already exists for that hospital + blood group: `units_needed = units_needed + shortfall` (capped at 20), do not re-notify.
5. Otherwise create the call with `source = 'Request'`, `blood_request_id = <new request>`, `closes_at = NOW() + 7 days` (Urgent) or `+ 14 days` (Routine), and queue notifications.
6. Return `call_created` (bool) and `call_id` in the response so the seeker UI can say so.

Never copy `patient_name`, `additional_information` or seeker contact into the call.

### 5.5 Email fan-out

Reuse what exists: `notifications`, `helpers/notificationDelivery.php`, `helpers/response.php::afterResponse()`.

`queueCallNotifications()` selects donors where `role='donor'`, `account_status='Active'`, `email IS NOT NULL`, `blood_group IN compatibleDonorGroups(call.blood_group)`, and (default) `isEligibleToDonate() = true`. One row per donor with:

- `notification_type = 'Donation Invitation'`
- `delivery_channel = 'Email'`, `email_status = 'Pending'`
- `email_address` = donor email
- `donation_call_id` = call id
- subject: `Urgent: A+ blood needed at <Hospital>, <City>`
- message: group, units, hospital, address, urgency, closing date, and a link to `<FRONTEND_URL>/calls`

Then `afterResponse()` loops the pending ids calling `deliverNotification($pdo, $id)` with `usleep(200000)` between sends, wrapped in try/catch so one bad address cannot kill the batch. Failures are already recorded per row by the existing helper; surface a sent/failed count on the hospital's call card.

Add `FRONTEND_URL` and `OVERBOOK_FACTOR` to `config/app.php`. Cap a single call at 200 recipients (`MAX_NOTIFY_PER_CALL`) and log if exceeded — Gmail SMTP has a daily limit, and this is the first place it will bite.

**Testing:** point `config/mail.local.php` at Mailtrap (or keep `mail.php`'s log mode) for the demo build-up, and switch to the real Gmail credentials only for the final demonstration. Do not send test batches through the live account.

### 5.6 Donation recording hook

In `api/donations/record-from-appointment.php` and `record-manual.php`, after a donation becomes `Completed`:

- if the appointment has `donation_call_id`, call `refreshCallFulfilment()`: recount completed donations for the call, set `units_fulfilled`, and flip to `Fulfilled` with `closed_at` when the target is met.

A call is fulfilled by units **collected**, never by appointments booked. Otherwise the appeal closes while the shortage is still there.

---

## 6. Frontend

### 6.1 New screens

| Route | File | Role | Content |
|-------|------|------|---------|
| `/calls` | `src/pages/CallsForDonation.jsx` | public | Grid of open calls: hospital, city, group, units, urgency, days left. Filters by group and city. Logged-out visitors see a "Register as a donor to respond" CTA. |
| `/donor-calls` | `src/pages/DonorCalls.jsx` | donor | Same calls, annotated with eligibility: "Respond" button, or a disabled card reading "Eligible again on 12 May 2027". |
| `/hospital-calls` | `src/pages/HospitalCalls.jsx` | hospital_admin, personnel | Create call (group, units, urgency, closing date), list own calls, close/cancel, see booked vs fulfilled vs emails sent. |

Add `src/services/donationCallsApi.js` with `listPublicCalls`, `listDonorCalls`, `listHospitalCalls`, `createCall`, `closeCall`, `getCall`.

### 6.2 Changes to existing screens

- `ScheduleDonation.jsx` — accept `?call=<id>`; when present, hide the hospital selector, show the call summary at the top, and submit `donation_call_id`. Without it, show "Choose a call for donation to book" and link to `/donor-calls`. The hospital dropdown is removed from the donor's free-choice path.
- `DonorDashboard.jsx` — replace the hospital-search widget with a "Calls for You" strip (three most recent compatible calls) and an eligibility countdown card.
- `DonorSidebar.jsx` — add "Calls for Donation".
- `Navbar.jsx` — add a public "Calls" link.
- `Home.jsx` — add an active-calls strip below the hero; this is what makes the public-page story visible during the defence.
- `RequestBlood.jsx` — when the API returns `call_created: true`, show "We posted a call for donation — compatible donors have been notified."
- `DonorNotifications.jsx` — render `Donation Invitation` rows with a "View call" action.
- `HospitalDashboard.jsx` — add an "Open calls" stat card.

### 6.3 Removing donor hospital search

Remove from: `BecomeDonor.jsx` (hospital field), `DonorAvailability.jsx` (hospital listing), the donor dashboard hospital panel, and any `hospital-list` call in `donorApi.js` used outside booking. In `api/donors/register.php`, `hospital_id` becomes optional: drop it from `requiredFields`, remove the approval check when it is absent, and insert `NULL` into `registration_hospital_id`.

Do **not** delete `api/donors/hospital-list.php` or `hospital-availability.php` — booking still resolves a hospital through the call, and seeker search still uses the hospitals module.

---

## 7. Kano State scope

- Create `database/seed_kano.sql` with three approved hospitals (verify names, addresses and registration numbers against their certificates before seeding): Aminu Kano Teaching Hospital; Murtala Muhammad Specialist Hospital; Muhammad Abdullahi Wase Teaching Hospital. Make the script idempotent with `INSERT ... ON DUPLICATE KEY UPDATE` on `registration_number`.
- Public and donor call lists filter `hospitals.state = 'Kano'`.
- Registration forms default `state` to Kano and list only Kano LGAs in the city field.
- Update chapter copy from "Nigeria" to "Kano State" wherever the scope sentence appears, and state the three-hospital test sample explicitly in chapter 3.

---

## 8. Implementation order

1. **Migration + seeds** — run on the dev database, confirm the app still boots and existing screens work. *Checkpoint: login, inventory, request flow unchanged.*
2. **Helpers** — compatibility, eligibility, donation-call utilities with a small CLI test script.
3. **Hospital call CRUD** — create/list/close endpoints + `/hospital-calls` screen.
4. **Public listing** — `public-list`, `detail`, `/calls`, Home strip.
5. **Donor flow** — `donor-list`, eligibility endpoint, booking rules, `/donor-calls`, `ScheduleDonation` change.
6. **Seeker integration** — shortfall computation and auto-call.
7. **Email fan-out** — queue + deferred delivery, Mailtrap test, stats on the hospital card.
8. **Fulfilment hook** — donation recording updates the call.
9. **Removal of donor hospital search.**
10. **Documentation** — use case diagram (add "Post Call for Donation", "Respond to Call", "Receive Donation Alert"), ERD, chapter 3 requirements, chapter 4 screens, test table.

Do not begin step 5 before step 3 is visibly working; the donor UI needs calls to exist.

---

## 9. Test plan

| # | Scenario | Expected |
|---|----------|----------|
| 1 | Hospital posts A+ call | Appears on `/calls`; A+, A−, O+, O− eligible donors emailed; B+ and AB+ not emailed |
| 2 | AB+ call | Every eligible donor group emailed |
| 3 | Donor last donated 4 months ago | "Respond" disabled; API returns 422 with next eligible date |
| 4 | Donor last donated 7 months ago | Booking succeeds; appointment linked to the call; hospital sees it |
| 5 | Donor with incompatible group opens a call | Booking rejected by API even if the request is forged |
| 6 | Call for 2 units, 6 donors book | Bookings stop at 4 (overbook factor 2); fifth rejected |
| 7 | Seeker requests 5 units, network holds 2 compatible | Call for 3 units posted, source `Request`; patient name absent |
| 8 | Seeker requests 5 units, network holds 8 | No call posted |
| 9 | Second request, same hospital + group, existing open call | Units added to the existing call; no second call |
| 10 | Hospital records donations against booked appointments | `units_fulfilled` rises; call flips to `Fulfilled` at target, leaves public page |
| 11 | Call passes `closes_at` | Disappears from public and donor lists, status `Expired` |
| 12 | Logged-out visitor clicks Respond | Redirected to donor login, returned to the call afterwards |
| 13 | Hospital in another state posts a call | Not shown in Kano listings |
| 14 | Donor books without `donation_call_id` | 422 "Appointments must be made from an open call" |

---

## 10. Acceptance criteria

- A call can be created, seen publicly, responded to, and fulfilled without touching any existing module's behaviour.
- No donor screen offers hospital search; no donor can book without a call.
- Eligibility and compatibility are enforced server-side, not just hidden in the UI.
- Emails go only to compatible, eligible donors, and each send's outcome is recorded.
- Public payloads contain no patient, seeker or donor personal data.
- Three Kano hospitals are seeded and every list is scoped to Kano.
- The use case diagram, ERD and chapter text reflect the call module.

## 11. Risks

| Risk | Mitigation |
|------|------------|
| Gmail daily cap during testing | Mailtrap in development; batch cap of 200 per call; send only to compatible donors |
| Stale calls make the page look abandoned | Mandatory `closes_at`; lazy expiry on every list read |
| Duplicate calls flood the page | One open call per hospital + group; requests merge into the existing call |
| Donors book and don't attend | Overbook factor 2; hospital can cancel bookings; `units_fulfilled` tracks reality |
| Willing donor, no open call for his group | See open item below |
| Emails land in spam | Use a proper sender name and reply-to; mention in the defence that production would use a transactional provider |

## 12. Open item for the supervisor

Removing free booking means a willing B− donor has nowhere to go when no B− call is open. The cheapest fix is a second call type — a **general donation drive** (`urgency = 'Routine'`, `units_needed` high, `source = 'Hospital'`) that hospitals post when they simply want walk-ins. It reuses the same table, page and email path, and closes the gap without restoring hospital search. Worth putting to him before the defence.
