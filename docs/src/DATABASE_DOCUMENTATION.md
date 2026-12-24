---
title: "Wanna Park — Database Documentation"
subtitle: "MySQL / MariaDB schema `wanna_park` · 20 tables"
---

# 1. Overview

Wanna Park stores everything in one MySQL (MariaDB in XAMPP) database called **`wanna_park`**. All tables use the **InnoDB** engine, which is needed for transactions, row locks and foreign keys, and the **utf8mb4** character set, so ৳, Bangla text and any name are stored correctly.

| File | What it is |
|---|---|
| `sql/wanna_park.sql` | **The file to import.** Creates the database and all 20 tables, then inserts the demo data |
| `database/schema.sql` | The schema only (tables, keys and comments), no data |
| `database/seed_generator.php` | Rebuilds `sql/wanna_park.sql` with fresh demo data: `php database/seed_generator.php > sql/wanna_park.sql` |

## 1.1 The tables at a glance

| Group | Tables | Purpose |
|---|---|---|
| People | `users`, `parking_partners`, `vehicles` | Accounts for all three roles, partner business profiles, customer vehicles |
| Car parks | `parking_facilities`, `facility_amenities`, `facility_rates`, `parking_slots` | Car parks, their features, prices per space type, and every physical space |
| Reservations | `bookings`, `payments`, `cancellations` | The booking engine and its (simulated) money movements |
| IoT | `sensors`, `sensor_readings`, `slot_incidents` | Simulated LoRa sensors, every reading received, gate incidents |
| Feedback | `reviews`, `complaints`, `notifications`, `favorites` | Ratings, disputes, in-app messages, saved car parks |
| Platform | `activity_logs`, `settings`, `login_attempts` | Audit trail, admin-editable policies, brute-force protection |

## 1.2 Design principles

1. **Booking state and physical occupancy are separate.** `bookings.status` says what was *reserved*; `parking_slots.occupancy_state` says what a sensor *sees*. They are never merged, so the system can detect mismatches (overstay, unauthorised car, reserved space taken).
2. **Capacity is never stored, always calculated.** Total, reservable, occupied and available counts come from `COUNT(*)` over `parking_slots` and `bookings`, so they can never drift out of sync.
3. **Money is kept separately from bookings.** One booking can have several `payments` rows: the booking fee, failed attempts, an extension, an overstay charge and refunds. All amounts are `DECIMAL(10,2)` in ৳ BDT. All payments are **simulated**.
4. **History is never destroyed.** Vehicles are soft-deleted (`deleted_at`). Slots with booking history can't be deleted, only disabled. Bookings are never deleted; they change status.
5. **Every foreign key is declared**, with `ON DELETE` rules chosen per relationship (cascade for child details such as rates and readings; restrict for bookings and payments; set null for "who approved / who checked in" columns).
6. **Indexes follow the queries.** For example `bookings (slot_id, status, start_time, end_time)` serves the overlap check, and `sensor_readings (slot_id, received_at)` serves "latest reading for a space".

# 2. Entity–relationship diagram

Every table is described in full in Section 3. *PK* = primary key, *FK* = foreign key, *UK* = unique key. Crow's-foot notation: `||` exactly one, `o|` zero or one, `o{` zero or many.

Figure 1 (next page) shows **all 20 tables and how they connect**. Figure 2 shows the **core booking and sensor tables with their key columns**.

::: {.landscape}
![Figure 1: all tables and relationships](er-overview.svg){.er}
:::

::: {.erpage}
![Figure 2: core tables with key columns](er-core.svg){.er}
:::

**Relationships in words**

* A **user** with role *partner* has one **parking_partners** profile; a partner owns many **parking_facilities**.
* A facility has many **parking_slots**, one **facility_rates** row per slot type, and many **facility_amenities**.
* A **customer** has many **vehicles** and many **bookings**. Each booking is for exactly one vehicle, one slot and one facility (the facility is stored as well as the slot so reports don't need an extra join).
* A booking has many **payments**, at most one **cancellations** row and at most one **reviews** row.
* Each slot can have one **sensor**; each sensor sends many **sensor_readings**. **slot_incidents** are logged against a slot (and optionally a booking).
* **complaints**, **notifications**, **favorites** and **activity_logs** belong to a user.

# 3. Table reference

Generated from the live database after import, so the types, defaults and keys match exactly what MySQL creates. *Demo rows* is the number of rows in the shipped demo data.

## 3.1 `users`

Every account. Role decides which dashboard a user can open.

*Demo rows:* 40

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `role` | enum(customer, partner, admin) | no | customer | index |
| `full_name` | varchar(100) | no |  |  |
| `email` | varchar(150) | no |  | unique |
| `phone` | varchar(20) | no |  | unique |
| `password_hash` | varchar(255) | no |  |  |
| `status` | enum(active, suspended) | no | active |  |
| `suspended_reason` | varchar(255) | yes | NULL |  |
| `no_show_count` | smallint(5) unsigned | no | 0 |  |
| `last_login_at` | datetime | yes | NULL |  |
| `created_at` | datetime | no | now |  |
| `updated_at` | datetime | no | now (auto-updated) |  |

**Indexes:** UNIQUE `uq_users_email` (email); UNIQUE `uq_users_phone` (phone); `idx_users_role_status` (role, status)

## 3.2 `parking_partners`

The business behind a partner account.

*Demo rows:* 3

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `user_id` | int(10) unsigned | no |  | unique |
| `business_name` | varchar(150) | no |  |  |
| `business_type` | enum(shopping_complex, hospital, hotel, office, restaurant, university, airport, event_venue, private) | no | private |  |
| `trade_license_no` | varchar(60) | yes | NULL |  |
| `business_address` | varchar(255) | yes | NULL |  |
| `revenue_share_percent` | decimal(5,2) | no | 85.00 |  |
| `status` | enum(pending, approved, rejected, suspended) | no | pending | index |
| `review_note` | varchar(255) | yes | NULL |  |
| `approved_by` | int(10) unsigned | yes | NULL | index |
| `approved_at` | datetime | yes | NULL |  |
| `created_at` | datetime | no | now |  |
| `updated_at` | datetime | no | now (auto-updated) |  |

**Indexes:** UNIQUE `uq_partner_user` (user_id); `fk_partner_approver` (approved_by); `idx_partner_status` (status)

**Foreign keys:** `approved_by` → `users.id` (on delete set null); `user_id` → `users.id` (on delete cascade)

## 3.3 `vehicles`

A booking is always tied to one vehicle. Soft-deleted (`deleted_at`) so old bookings keep their vehicle.

*Demo rows:* 38

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `user_id` | int(10) unsigned | no |  | index |
| `registration_number` | varchar(30) | no |  |  |
| `plate_normalized` | varchar(30) | no |  | index |
| `vehicle_type` | enum(car, motorcycle, suv, microbus, other) | no | car |  |
| `brand` | varchar(50) | yes | NULL |  |
| `model` | varchar(50) | yes | NULL |  |
| `color` | varchar(30) | yes | NULL |  |
| `is_ev` | tinyint(1) | no | 0 |  |
| `is_default` | tinyint(1) | no | 0 |  |
| `deleted_at` | datetime | yes | NULL |  |
| `created_at` | datetime | no | now |  |
| `updated_at` | datetime | no | now (auto-updated) |  |

**Indexes:** `idx_vehicle_plate` (plate_normalized); `idx_vehicle_user` (user_id)

**Foreign keys:** `user_id` → `users.id` (on delete cascade)

## 3.4 `parking_facilities`

A physical car park owned by a partner. Capacity numbers are NOT stored: they are calculated from `parking_slots` so they can never drift out of sync.

*Demo rows:* 9

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `partner_id` | int(10) unsigned | no |  | index |
| `name` | varchar(150) | no |  |  |
| `facility_type` | enum(shopping_complex, hospital, hotel, office, restaurant, university, airport, event_venue, private) | no | private |  |
| `description` | text | yes | NULL |  |
| `address` | varchar(255) | no |  |  |
| `area` | varchar(80) | no |  |  |
| `city` | varchar(60) | no | Sylhet |  |
| `latitude` | decimal(10,7) | yes | NULL |  |
| `longitude` | decimal(10,7) | yes | NULL |  |
| `contact_phone` | varchar(20) | no |  |  |
| `opening_time` | time | no | 08:00:00 |  |
| `closing_time` | time | no | 22:00:00 |  |
| `is_24h` | tinyint(1) | no | 0 |  |
| `image_path` | varchar(255) | yes | NULL |  |
| `status` | enum(pending, approved, rejected, suspended, closed) | no | pending | index |
| `review_note` | varchar(255) | yes | NULL |  |
| `approved_by` | int(10) unsigned | yes | NULL | index |
| `approved_at` | datetime | yes | NULL |  |
| `created_at` | datetime | no | now |  |
| `updated_at` | datetime | no | now (auto-updated) |  |

**Indexes:** `fk_facility_approver` (approved_by); `idx_facility_partner` (partner_id); `idx_facility_status_area` (status, area)

**Foreign keys:** `approved_by` → `users.id` (on delete set null); `partner_id` → `parking_partners.id` (on delete cascade)

## 3.5 `facility_amenities`

CCTV, guard, covered, EV charging…

*Demo rows:* 40

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `facility_id` | int(10) unsigned | no |  | index |
| `amenity` | varchar(40) | no |  |  |

**Indexes:** UNIQUE `uq_facility_amenity` (facility_id, amenity)

**Foreign keys:** `facility_id` → `parking_facilities.id` (on delete cascade)

## 3.6 `facility_rates`

Hourly price for each slot type in each facility.

*Demo rows:* 42

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `facility_id` | int(10) unsigned | no |  | index |
| `slot_type` | enum(normal, accessible, ev, motorcycle, family, vip, staff, emergency) | no |  |  |
| `hourly_rate` | decimal(10,2) | no |  |  |
| `updated_at` | datetime | no | now (auto-updated) |  |

**Indexes:** UNIQUE `uq_rate_facility_type` (facility_id, slot_type)

**Foreign keys:** `facility_id` → `parking_facilities.id` (on delete cascade)

## 3.7 `parking_slots`

Every physical space (`F1-A01`, `B1-M03`…). It holds **two separate realities**: `status` is operational (active / maintenance / disabled), and `occupancy_state` is physical, reported by sensors (empty / occupied / unknown). Booking state lives in `bookings` and is never mixed with occupancy.

*Demo rows:* 388

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `facility_id` | int(10) unsigned | no |  | index |
| `slot_code` | varchar(20) | no |  |  |
| `floor_label` | varchar(10) | no |  |  |
| `zone` | varchar(10) | no | A |  |
| `slot_type` | enum(normal, accessible, ev, motorcycle, family, vip, staff, emergency) | no | normal |  |
| `is_reservable` | tinyint(1) | no | 1 |  |
| `status` | enum(active, maintenance, disabled) | no | active |  |
| `occupancy_state` | enum(empty, occupied, unknown) | no | unknown |  |
| `occupancy_source` | enum(sensor, manual, checkin) | yes | NULL |  |
| `occupancy_updated_at` | datetime | yes | NULL |  |
| `sort_order` | int(11) | no | 0 |  |
| `created_at` | datetime | no | now |  |
| `updated_at` | datetime | no | now (auto-updated) |  |

**Indexes:** UNIQUE `uq_slot_code` (facility_id, slot_code); `idx_slot_lookup` (facility_id, status, is_reservable, slot_type)

**Foreign keys:** `facility_id` → `parking_facilities.id` (on delete cascade)

## 3.8 `bookings`

The heart of Wanna Park. `booking_code` is the human-friendly ID shown to customers (`WP-7K3M9Q`); `qr_token` is a 128-bit random secret encoded in the QR code. **Overlap rule:** a slot may not have two pending/confirmed/active bookings whose `[start_time, end_time)` ranges intersect. This is enforced in `BookingService` with `SELECT … FOR UPDATE` on the slot row.

*Demo rows:* 1047

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `booking_code` | varchar(12) | no |  | unique |
| `qr_token` | char(32) | no |  | unique |
| `user_id` | int(10) unsigned | no |  | index |
| `vehicle_id` | int(10) unsigned | no |  | index |
| `facility_id` | int(10) unsigned | no |  | index |
| `slot_id` | int(10) unsigned | no |  | index |
| `start_time` | datetime | no |  |  |
| `end_time` | datetime | no |  |  |
| `duration_minutes` | int(10) unsigned | no |  |  |
| `hourly_rate` | decimal(10,2) | no |  |  |
| `base_amount` | decimal(10,2) | no |  |  |
| `overstay_amount` | decimal(10,2) | no | 0.00 |  |
| `total_amount` | decimal(10,2) | no |  |  |
| `status` | enum(pending, confirmed, active, completed, cancelled, expired, no_show) | no | pending |  |
| `payment_status` | enum(unpaid, paid, overstay_due, refunded, partially_refunded, failed) | no | unpaid |  |
| `hold_expires_at` | datetime | yes | NULL |  |
| `checked_in_at` | datetime | yes | NULL |  |
| `checked_out_at` | datetime | yes | NULL |  |
| `checked_in_by` | int(10) unsigned | yes | NULL | index |
| `checked_out_by` | int(10) unsigned | yes | NULL | index |
| `actual_minutes` | int(10) unsigned | yes | NULL |  |
| `overstay_minutes` | int(10) unsigned | yes | NULL |  |
| `late_checkin` | tinyint(1) | no | 0 |  |
| `overstay_notified` | tinyint(1) | no | 0 |  |
| `reminder_sent` | tinyint(1) | no | 0 |  |
| `notes` | varchar(255) | yes | NULL |  |
| `created_at` | datetime | no | now |  |
| `updated_at` | datetime | no | now (auto-updated) |  |

**Indexes:** UNIQUE `uq_booking_code` (booking_code); UNIQUE `uq_booking_qr` (qr_token); `fk_booking_checkin` (checked_in_by); `fk_booking_checkout` (checked_out_by); `idx_booking_facility` (facility_id, status, start_time); `idx_booking_slot_time` (slot_id, status, start_time, end_time); `idx_booking_user` (user_id, status); `idx_booking_vehicle_time` (vehicle_id, status, start_time)

**Foreign keys:** `checked_in_by` → `users.id` (on delete set null); `checked_out_by` → `users.id` (on delete set null); `facility_id` → `parking_facilities.id`; `slot_id` → `parking_slots.id`; `user_id` → `users.id`; `vehicle_id` → `vehicles.id`

## 3.9 `payments`

Kept separate from bookings. One booking can have several payment rows: the booking fee, failed attempts, an overstay charge, a refund. ALL payments are SIMULATED (demo) — no real money moves.

*Demo rows:* 1104

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `booking_id` | int(10) unsigned | no |  | index |
| `user_id` | int(10) unsigned | no |  | index |
| `transaction_id` | varchar(40) | no |  | unique |
| `purpose` | enum(booking, overstay, refund, extension) | no | booking |  |
| `method` | enum(demo_bkash, demo_nagad, demo_card, cash, refund_original) | no |  |  |
| `amount` | decimal(10,2) | no |  |  |
| `status` | enum(pending, success, failed) | no | pending | index |
| `payer_reference` | varchar(40) | yes | NULL |  |
| `failure_reason` | varchar(255) | yes | NULL |  |
| `paid_at` | datetime | yes | NULL |  |
| `created_at` | datetime | no | now |  |

**Indexes:** UNIQUE `uq_payment_txn` (transaction_id); `fk_payment_user` (user_id); `idx_payment_booking` (booking_id); `idx_payment_status_time` (status, paid_at)

**Foreign keys:** `booking_id` → `bookings.id` (on delete cascade); `user_id` → `users.id`

## 3.10 `cancellations`

One row per cancelled booking with the refund decision.

*Demo rows:* 92

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `booking_id` | int(10) unsigned | no |  | unique |
| `cancelled_by` | int(10) unsigned | yes | NULL | index |
| `reason` | varchar(255) | yes | NULL |  |
| `refund_percent` | decimal(5,2) | no | 0.00 |  |
| `refund_amount` | decimal(10,2) | no | 0.00 |  |
| `created_at` | datetime | no | now |  |

**Indexes:** UNIQUE `uq_cancel_booking` (booking_id); `fk_cancel_user` (cancelled_by)

**Foreign keys:** `booking_id` → `bookings.id` (on delete cascade); `cancelled_by` → `users.id` (on delete set null)

## 3.11 `sensors`

One (simulated) LoRa parking sensor per slot.

*Demo rows:* 354

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `facility_id` | int(10) unsigned | no |  | index |
| `slot_id` | int(10) unsigned | no |  | unique |
| `device_eui` | char(16) | no |  | unique |
| `status` | enum(online, offline, fault) | no | online |  |
| `battery_percent` | tinyint(3) unsigned | no | 100 |  |
| `last_rssi` | smallint(6) | yes | NULL |  |
| `last_snr` | decimal(4,1) | yes | NULL |  |
| `last_seen_at` | datetime | yes | NULL |  |
| `installed_at` | datetime | no | now |  |

**Indexes:** UNIQUE `uq_sensor_eui` (device_eui); UNIQUE `uq_sensor_slot` (slot_id); `idx_sensor_facility` (facility_id)

**Foreign keys:** `facility_id` → `parking_facilities.id` (on delete cascade); `slot_id` → `parking_slots.id` (on delete cascade)

## 3.12 `sensor_readings`

Every uplink received (simulated, hardware or manual).

*Demo rows:* 334

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint(20) unsigned | no | auto | PK |
| `sensor_id` | int(10) unsigned | yes | NULL | index |
| `slot_id` | int(10) unsigned | no |  | index |
| `is_occupied` | tinyint(1) | no |  |  |
| `battery` | tinyint(3) unsigned | yes | NULL |  |
| `rssi` | smallint(6) | yes | NULL |  |
| `snr` | decimal(4,1) | yes | NULL |  |
| `source` | enum(simulator, hardware, manual, checkin) | no | simulator |  |
| `raw_payload` | varchar(64) | yes | NULL |  |
| `received_at` | datetime | no |  | index |

**Indexes:** `fk_reading_sensor` (sensor_id); `idx_reading_slot_time` (slot_id, received_at); `idx_reading_time` (received_at)

**Foreign keys:** `sensor_id` → `sensors.id` (on delete set null); `slot_id` → `parking_slots.id` (on delete cascade)

## 3.13 `slot_incidents`

Unauthorised parking, wrong vehicle, overstay, sensor fault.

*Demo rows:* 2

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `facility_id` | int(10) unsigned | no |  | index |
| `slot_id` | int(10) unsigned | no |  | index |
| `booking_id` | int(10) unsigned | yes | NULL | index |
| `incident_type` | enum(unauthorized_parking, wrong_vehicle, overstay, occupied_reserved_slot, sensor_fault, other) | no |  |  |
| `plate_seen` | varchar(30) | yes | NULL |  |
| `notes` | varchar(500) | yes | NULL |  |
| `status` | enum(open, resolved) | no | open |  |
| `reported_by` | int(10) unsigned | yes | NULL | index |
| `resolved_at` | datetime | yes | NULL |  |
| `created_at` | datetime | no | now |  |

**Indexes:** `fk_incident_booking` (booking_id); `fk_incident_reporter` (reported_by); `fk_incident_slot` (slot_id); `idx_incident_facility` (facility_id, status)

**Foreign keys:** `booking_id` → `bookings.id` (on delete set null); `facility_id` → `parking_facilities.id` (on delete cascade); `reported_by` → `users.id` (on delete set null); `slot_id` → `parking_slots.id` (on delete cascade)

## 3.14 `reviews`

One review per completed booking.

*Demo rows:* 330

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `booking_id` | int(10) unsigned | no |  | unique |
| `user_id` | int(10) unsigned | no |  | index |
| `facility_id` | int(10) unsigned | no |  | index |
| `rating` | tinyint(3) unsigned | no |  |  |
| `comment` | varchar(1000) | yes | NULL |  |
| `created_at` | datetime | no | now |  |

**Indexes:** UNIQUE `uq_review_booking` (booking_id); `fk_review_user` (user_id); `idx_review_facility` (facility_id)

**Foreign keys:** `booking_id` → `bookings.id` (on delete cascade); `facility_id` → `parking_facilities.id` (on delete cascade); `user_id` → `users.id` (on delete cascade)

## 3.15 `complaints`

Disputes handled by the admin.

*Demo rows:* 4

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `user_id` | int(10) unsigned | no |  | index |
| `booking_id` | int(10) unsigned | yes | NULL | index |
| `facility_id` | int(10) unsigned | yes | NULL | index |
| `category` | enum(slot_occupied, wrong_charge, refund, staff_behaviour, vehicle_damage, facility_issue, app_problem, other) | no | other |  |
| `subject` | varchar(150) | no |  |  |
| `description` | text | no |  |  |
| `status` | enum(open, in_review, resolved, rejected) | no | open | index |
| `admin_response` | text | yes | NULL |  |
| `handled_by` | int(10) unsigned | yes | NULL | index |
| `resolved_at` | datetime | yes | NULL |  |
| `created_at` | datetime | no | now |  |
| `updated_at` | datetime | no | now (auto-updated) |  |

**Indexes:** `fk_complaint_booking` (booking_id); `fk_complaint_facility` (facility_id); `fk_complaint_handler` (handled_by); `fk_complaint_user` (user_id); `idx_complaint_status` (status)

**Foreign keys:** `booking_id` → `bookings.id` (on delete set null); `facility_id` → `parking_facilities.id` (on delete set null); `handled_by` → `users.id` (on delete set null); `user_id` → `users.id` (on delete cascade)

## 3.16 `notifications`

In-app messages (bell icon).

*Demo rows:* 9

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `user_id` | int(10) unsigned | no |  | index |
| `type` | varchar(40) | no |  |  |
| `title` | varchar(150) | no |  |  |
| `message` | varchar(500) | no |  |  |
| `link` | varchar(255) | yes | NULL |  |
| `is_read` | tinyint(1) | no | 0 |  |
| `created_at` | datetime | no | now |  |

**Indexes:** `idx_notification_user` (user_id, is_read, created_at)

**Foreign keys:** `user_id` → `users.id` (on delete cascade)

## 3.17 `favorites`

Customers' saved car parks.

*Demo rows:* 2

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `user_id` | int(10) unsigned | no |  | PK |
| `facility_id` | int(10) unsigned | no |  | PK |
| `created_at` | datetime | no | now |  |

**Indexes:** `fk_fav_facility` (facility_id)

**Foreign keys:** `facility_id` → `parking_facilities.id` (on delete cascade); `user_id` → `users.id` (on delete cascade)

## 3.18 `activity_logs`

Audit trail.

*Demo rows:* 6

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint(20) unsigned | no | auto | PK |
| `user_id` | int(10) unsigned | yes | NULL | index |
| `action` | varchar(60) | no |  |  |
| `entity_type` | varchar(40) | yes | NULL |  |
| `entity_id` | int(10) unsigned | yes | NULL |  |
| `details` | varchar(500) | yes | NULL |  |
| `ip_address` | varchar(45) | yes | NULL |  |
| `created_at` | datetime | no | now | index |

**Indexes:** `idx_activity_time` (created_at); `idx_activity_user` (user_id)

**Foreign keys:** `user_id` → `users.id` (on delete set null)

## 3.19 `settings`

Platform policies, editable by the admin.

*Demo rows:* 18

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `setting_key` | varchar(60) | no |  | PK |
| `setting_value` | varchar(255) | no |  |  |
| `label` | varchar(120) | no |  |  |
| `description` | varchar(255) | yes | NULL |  |
| `updated_at` | datetime | no | now (auto-updated) |  |

## 3.20 `login_attempts`

Brute-force protection.

*Demo rows:* 0

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | int(10) unsigned | no | auto | PK |
| `email` | varchar(150) | no |  | index |
| `ip_address` | varchar(45) | no |  | index |
| `attempted_at` | datetime | no |  |  |

**Indexes:** `idx_login_attempts` (email, attempted_at); `idx_login_ip` (ip_address, attempted_at)

# 4. Status values (enums)

| Column | Values | Meaning |
|---|---|---|
| `bookings.status` | `pending` | Created, waiting for payment; holds the slot until `hold_expires_at` (10 min default) |
| | `confirmed` | Paid; waiting for the customer to arrive |
| | `active` | Checked in; car is parked |
| | `completed` | Checked out |
| | `cancelled` | Cancelled by customer, partner or admin (refund in `cancellations` + `payments`) |
| | `expired` | Never paid before the hold ran out |
| | `no_show` | Paid but did not arrive within the grace period |
| `bookings.payment_status` | `unpaid`, `paid`, `overstay_due`, `partially_refunded`, `refunded`, `failed` | Money state of the booking, separate from its life-cycle |
| `parking_slots.status` | `active`, `maintenance`, `disabled` | Operational state set by the partner |
| `parking_slots.occupancy_state` | `empty`, `occupied`, `unknown` | Physical state from the sensor (or manual check-in) |
| `parking_slots.slot_type` | `normal`, `accessible`, `ev`, `motorcycle`, `family`, `vip`, `staff`, `emergency` | Staff and emergency are never bookable online |
| `payments.purpose` | `booking`, `extension`, `overstay`, `refund` | Why money moved |
| `payments.method` | `demo_bkash`, `demo_nagad`, `demo_card`, `cash`, `refund_original` | All demo methods are simulated; `cash` is recorded by gate staff |
| `sensor_readings.source` | `simulator`, `hardware`, `manual`, `checkin` | Where the reading came from; the ingest API marks real gateway uplinks as `hardware` |
| `sensors.status` | `online`, `offline`, `fault` | Sensor health; a sensor silent for longer than `sensor_stale_minutes` is shown as stale |

# 5. How the important rules use the database

## 5.1 Preventing double booking

When a customer confirms, `BookingService::create()` runs one transaction:

```sql
START TRANSACTION;
-- 1. Lock the slot row. A second request for the same slot waits here.
SELECT * FROM parking_slots WHERE id = :slot FOR UPDATE;

-- 2. Re-check for any booking that still blocks this time window.
SELECT b.booking_code FROM bookings b
WHERE b.slot_id = :slot
  AND b.start_time < :new_end
  AND (CASE WHEN b.status = 'active'
            THEN GREATEST(b.end_time, NOW())   -- an overstaying car still blocks
            ELSE b.end_time END) > :new_start
  AND (b.status IN ('confirmed','active')
       OR (b.status = 'pending' AND b.hold_expires_at > NOW()));

-- 3. Lock the vehicle and check it isn't booked elsewhere at the same time.
SELECT id FROM vehicles WHERE id = :vehicle FOR UPDATE;

-- 4. Only if nothing was found:
INSERT INTO bookings (...) VALUES (...);
COMMIT;
```

The second request is released only after the first one commits, so its overlap check in step 2 always sees the first booking and fails. The test-suite proves this by starting 10 processes at the same moment against one slot: exactly one booking is created. Ranges are half-open, `[start, end)`, so a booking ending at 14:00 and another starting at 14:00 don't conflict.

## 5.2 Availability for a time window

A slot is **available** for `[start, end)` when `status = 'active'`, `is_reservable = 1`, its type is compatible with the vehicle, and no row in `bookings` matches the condition in step 2 above. The index `idx_booking_slot_time (slot_id, status, start_time, end_time)` makes this fast.

## 5.3 Automatic life-cycle jobs

`MaintenanceService` runs at most once a minute (triggered by normal page traffic, or by `php tools/maintenance.php`):

| Job | SQL effect |
|---|---|
| Expire unpaid holds | `pending` → `expired` when `hold_expires_at` has passed |
| Mark no-shows | `confirmed` → `no_show` when `start_time + grace period` has passed; the user's `no_show_count` goes up |
| Overstay alerts | Sets `overstay_notified = 1` and notifies the customer and partner when an `active` booking passes `end_time + buffer` |
| Reminders | Sets `reminder_sent = 1` and notifies the customer shortly before the start |
| Sensor simulation | If `settings.simulator_autorun = 1`, sends a simulated reading round every 5 minutes; keeps 7 days of `sensor_readings` |

Each update repeats the expected old status in its `WHERE` clause (for example `WHERE id = :id AND status = 'pending'`), so two jobs running at once can't change the same booking twice.

## 5.4 Check-in and check-out

Check-in (partner or admin) locks the booking row, checks the time window (`early_checkin_minutes` before start up to `grace_period_minutes` after), compares the plate using `vehicles.plate_normalized`, then sets `status = 'active'`, `checked_in_at`, `checked_in_by` and the slot's `occupancy_state = 'occupied'` with `occupancy_source = 'checkin'`. Check-out stores `checked_out_at`, `actual_minutes` and `overstay_minutes`, adds a pending `overstay` payment (settled online by the customer or in cash at the gate) if needed, and frees the slot.

## 5.5 Sensor data path

Sensor frames (simulated, or from a real gateway calling `api/iot/ingest.php`) are decoded by `LoraCodec`, stored in `sensor_readings` (with `raw_payload`), and update `sensors.last_seen_at`, battery and signal, plus `parking_slots.occupancy_state` with `occupancy_source = 'sensor'`. **They never change `bookings`.** Mismatches are computed when the occupancy board is displayed, by comparing the two states.

# 6. Demo data

The demo data is set in Sylhet. Dates are written relative to the import day (`CURDATE()`), so the demo always shows *today's* bookings, current occupancy and the last 30 days of history whenever it is imported.

| Data | Amount |
|---|---|
| Users | 40 (1 admin, 3 partners, 36 customers) |
| Car parks | 9 (7 approved, 2 pending approval) with 388 spaces and 354 simulated sensors (spaces in car parks that are not yet approved have none) |
| Bookings | 1,047, covering the last 30 days, today and the next few days, in every status |
| Payments | 1,104 rows (bookings, extensions, overstays, refunds and some failed attempts) |
| Reviews / cancellations | 330 / 92 |
| Settings | 18 policy values |

All names, phone numbers, plates, licences and transactions are **fictional**. Passwords are stored as bcrypt hashes (`password_hash()`).

# 7. Maintenance tips

* **Reset to clean demo data:** import `sql/wanna_park.sql` again in phpMyAdmin (it drops and recreates the Wanna Park tables).
* **Fresh dates:** if you imported weeks ago, re-import to move the demo bookings back to "today", or regenerate the file first with `php database/seed_generator.php > sql/wanna_park.sql`.
* **Backup:** phpMyAdmin → select `wanna_park` → **Export** → *Quick* → **Export**.
* **Unblock a locked login:** `DELETE FROM login_attempts;`
* **Different database name:** set `'database'` in `config/database.php` (or `config/database.local.php`). The setup checker's one-click import uses that name.
