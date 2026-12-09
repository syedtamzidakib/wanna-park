-- =====================================================================
-- Wanna Park — Smart Parking Reservation & Management Platform
-- Database schema (MySQL 5.7+ / MariaDB 10.4+, InnoDB, utf8mb4)
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS login_attempts, activity_logs, notifications, favorites, complaints, reviews,
    slot_incidents, sensor_readings, sensors, cancellations, payments, bookings, parking_slots,
    facility_rates, facility_amenities, parking_facilities, parking_partners, vehicles, settings, users;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. USERS — every account. Role decides which dashboard a user can open.
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role             ENUM('customer','partner','admin') NOT NULL DEFAULT 'customer',
    full_name        VARCHAR(100) NOT NULL,
    email            VARCHAR(150) NOT NULL,
    phone            VARCHAR(20)  NOT NULL,
    password_hash    VARCHAR(255) NOT NULL,
    status           ENUM('active','suspended') NOT NULL DEFAULT 'active',
    suspended_reason VARCHAR(255) NULL,
    no_show_count    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_login_at    DATETIME NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_phone (phone),
    KEY idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. PARKING PARTNERS — the business behind a partner account.
-- ---------------------------------------------------------------------
CREATE TABLE parking_partners (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id               INT UNSIGNED NOT NULL,
    business_name         VARCHAR(150) NOT NULL,
    business_type         ENUM('shopping_complex','hospital','hotel','office','restaurant','university','airport','event_venue','private') NOT NULL DEFAULT 'private',
    trade_license_no      VARCHAR(60)  NULL,
    business_address      VARCHAR(255) NULL,
    revenue_share_percent DECIMAL(5,2) NOT NULL DEFAULT 85.00,
    status                ENUM('pending','approved','rejected','suspended') NOT NULL DEFAULT 'pending',
    review_note           VARCHAR(255) NULL,
    approved_by           INT UNSIGNED NULL,
    approved_at           DATETIME NULL,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_partner_user (user_id),
    KEY idx_partner_status (status),
    CONSTRAINT fk_partner_user     FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_partner_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. VEHICLES — a booking is always tied to one vehicle.
--    Soft-deleted (deleted_at) so old bookings keep their vehicle.
-- ---------------------------------------------------------------------
CREATE TABLE vehicles (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             INT UNSIGNED NOT NULL,
    registration_number VARCHAR(30)  NOT NULL,
    plate_normalized    VARCHAR(30)  NOT NULL,
    vehicle_type        ENUM('car','motorcycle','suv','microbus','other') NOT NULL DEFAULT 'car',
    brand               VARCHAR(50)  NULL,
    model               VARCHAR(50)  NULL,
    color               VARCHAR(30)  NULL,
    is_ev               TINYINT(1)   NOT NULL DEFAULT 0,
    is_default          TINYINT(1)   NOT NULL DEFAULT 0,
    deleted_at          DATETIME     NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_vehicle_user (user_id),
    KEY idx_vehicle_plate (plate_normalized),
    CONSTRAINT fk_vehicle_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. PARKING FACILITIES — a physical car park owned by a partner.
--    Capacity numbers are NOT stored: they are calculated from parking_slots
--    so they can never drift out of sync.
-- ---------------------------------------------------------------------
CREATE TABLE parking_facilities (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    partner_id       INT UNSIGNED NOT NULL,
    name             VARCHAR(150) NOT NULL,
    facility_type    ENUM('shopping_complex','hospital','hotel','office','restaurant','university','airport','event_venue','private') NOT NULL DEFAULT 'private',
    description      TEXT NULL,
    address          VARCHAR(255) NOT NULL,
    area             VARCHAR(80)  NOT NULL,
    city             VARCHAR(60)  NOT NULL DEFAULT 'Sylhet',
    latitude         DECIMAL(10,7) NULL,
    longitude        DECIMAL(10,7) NULL,
    contact_phone    VARCHAR(20)  NOT NULL,
    opening_time     TIME NOT NULL DEFAULT '08:00:00',
    closing_time     TIME NOT NULL DEFAULT '22:00:00',
    is_24h           TINYINT(1) NOT NULL DEFAULT 0,
    image_path       VARCHAR(255) NULL,
    status           ENUM('pending','approved','rejected','suspended','closed') NOT NULL DEFAULT 'pending',
    review_note      VARCHAR(255) NULL,
    approved_by      INT UNSIGNED NULL,
    approved_at      DATETIME NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_facility_partner (partner_id),
    KEY idx_facility_status_area (status, area),
    CONSTRAINT fk_facility_partner  FOREIGN KEY (partner_id)  REFERENCES parking_partners(id) ON DELETE CASCADE,
    CONSTRAINT fk_facility_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. FACILITY AMENITIES — CCTV, guard, covered, EV charging…
-- ---------------------------------------------------------------------
CREATE TABLE facility_amenities (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    facility_id INT UNSIGNED NOT NULL,
    amenity     VARCHAR(40) NOT NULL,
    UNIQUE KEY uq_facility_amenity (facility_id, amenity),
    CONSTRAINT fk_amenity_facility FOREIGN KEY (facility_id) REFERENCES parking_facilities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. FACILITY RATES — hourly price for each slot type in each facility.
-- ---------------------------------------------------------------------
CREATE TABLE facility_rates (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    facility_id INT UNSIGNED NOT NULL,
    slot_type   ENUM('normal','accessible','ev','motorcycle','family','vip','staff','emergency') NOT NULL,
    hourly_rate DECIMAL(10,2) NOT NULL,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rate_facility_type (facility_id, slot_type),
    CONSTRAINT fk_rate_facility FOREIGN KEY (facility_id) REFERENCES parking_facilities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. PARKING SLOTS — every physical space (F1-A01, B1-M03 …).
--    TWO separate realities:
--      status          → operational (active / maintenance / disabled)
--      occupancy_state → physical, reported by sensors (empty / occupied / unknown)
--    Booking state lives in `bookings` — never mixed with occupancy.
-- ---------------------------------------------------------------------
CREATE TABLE parking_slots (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    facility_id           INT UNSIGNED NOT NULL,
    slot_code             VARCHAR(20) NOT NULL,
    floor_label           VARCHAR(10) NOT NULL,
    zone                  VARCHAR(10) NOT NULL DEFAULT 'A',
    slot_type             ENUM('normal','accessible','ev','motorcycle','family','vip','staff','emergency') NOT NULL DEFAULT 'normal',
    is_reservable         TINYINT(1) NOT NULL DEFAULT 1,
    status                ENUM('active','maintenance','disabled') NOT NULL DEFAULT 'active',
    occupancy_state       ENUM('empty','occupied','unknown') NOT NULL DEFAULT 'unknown',
    occupancy_source      ENUM('sensor','manual','checkin') NULL,
    occupancy_updated_at  DATETIME NULL,
    sort_order            INT NOT NULL DEFAULT 0,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slot_code (facility_id, slot_code),
    KEY idx_slot_lookup (facility_id, status, is_reservable, slot_type),
    CONSTRAINT fk_slot_facility FOREIGN KEY (facility_id) REFERENCES parking_facilities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8. BOOKINGS — the heart of Wanna Park.
--    booking_code : human-friendly ID shown to customers (WP-7K3M9Q)
--    qr_token     : 128-bit random secret encoded in the QR code
--    Overlap rule : a slot may not have two pending/confirmed/active bookings
--                   whose [start_time, end_time) ranges intersect — enforced
--                   in BookingService with SELECT … FOR UPDATE on the slot row.
-- ---------------------------------------------------------------------
CREATE TABLE bookings (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_code      VARCHAR(12) NOT NULL,
    qr_token          CHAR(32)    NOT NULL,
    user_id           INT UNSIGNED NOT NULL,
    vehicle_id        INT UNSIGNED NOT NULL,
    facility_id       INT UNSIGNED NOT NULL,
    slot_id           INT UNSIGNED NOT NULL,
    start_time        DATETIME NOT NULL,
    end_time          DATETIME NOT NULL,
    duration_minutes  INT UNSIGNED NOT NULL,
    hourly_rate       DECIMAL(10,2) NOT NULL,
    base_amount       DECIMAL(10,2) NOT NULL,
    overstay_amount   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount      DECIMAL(10,2) NOT NULL,
    status            ENUM('pending','confirmed','active','completed','cancelled','expired','no_show') NOT NULL DEFAULT 'pending',
    payment_status    ENUM('unpaid','paid','overstay_due','refunded','partially_refunded','failed') NOT NULL DEFAULT 'unpaid',
    hold_expires_at   DATETIME NULL,
    checked_in_at     DATETIME NULL,
    checked_out_at    DATETIME NULL,
    checked_in_by     INT UNSIGNED NULL,
    checked_out_by    INT UNSIGNED NULL,
    actual_minutes    INT UNSIGNED NULL,
    overstay_minutes  INT UNSIGNED NULL,
    late_checkin      TINYINT(1) NOT NULL DEFAULT 0,
    overstay_notified TINYINT(1) NOT NULL DEFAULT 0,
    reminder_sent     TINYINT(1) NOT NULL DEFAULT 0,
    notes             VARCHAR(255) NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_booking_code (booking_code),
    UNIQUE KEY uq_booking_qr (qr_token),
    KEY idx_booking_slot_time (slot_id, status, start_time, end_time),
    KEY idx_booking_vehicle_time (vehicle_id, status, start_time),
    KEY idx_booking_user (user_id, status),
    KEY idx_booking_facility (facility_id, status, start_time),
    CONSTRAINT fk_booking_user     FOREIGN KEY (user_id)     REFERENCES users(id),
    CONSTRAINT fk_booking_vehicle  FOREIGN KEY (vehicle_id)  REFERENCES vehicles(id),
    CONSTRAINT fk_booking_facility FOREIGN KEY (facility_id) REFERENCES parking_facilities(id),
    CONSTRAINT fk_booking_slot     FOREIGN KEY (slot_id)     REFERENCES parking_slots(id),
    CONSTRAINT fk_booking_checkin  FOREIGN KEY (checked_in_by)  REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_checkout FOREIGN KEY (checked_out_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9. PAYMENTS — kept separate from bookings. One booking can have several
--    payment rows: the booking fee, failed attempts, an overstay charge, a refund.
--    ALL payments are SIMULATED (demo) — no real money moves.
-- ---------------------------------------------------------------------
CREATE TABLE payments (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id      INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    transaction_id  VARCHAR(40) NOT NULL,
    purpose         ENUM('booking','overstay','refund','extension') NOT NULL DEFAULT 'booking',
    method          ENUM('demo_bkash','demo_nagad','demo_card','cash','refund_original') NOT NULL,
    amount          DECIMAL(10,2) NOT NULL,
    status          ENUM('pending','success','failed') NOT NULL DEFAULT 'pending',
    payer_reference VARCHAR(40) NULL,
    failure_reason  VARCHAR(255) NULL,
    paid_at         DATETIME NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payment_txn (transaction_id),
    KEY idx_payment_booking (booking_id),
    KEY idx_payment_status_time (status, paid_at),
    CONSTRAINT fk_payment_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_payment_user    FOREIGN KEY (user_id)    REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 10. CANCELLATIONS — one row per cancelled booking with the refund decision.
-- ---------------------------------------------------------------------
CREATE TABLE cancellations (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id     INT UNSIGNED NOT NULL,
    cancelled_by   INT UNSIGNED NULL,
    reason         VARCHAR(255) NULL,
    refund_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    refund_amount  DECIMAL(10,2) NOT NULL DEFAULT 0,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cancel_booking (booking_id),
    CONSTRAINT fk_cancel_booking FOREIGN KEY (booking_id)   REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_cancel_user    FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 11. SENSORS — one (simulated) LoRa parking sensor per slot.
-- ---------------------------------------------------------------------
CREATE TABLE sensors (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    facility_id     INT UNSIGNED NOT NULL,
    slot_id         INT UNSIGNED NOT NULL,
    device_eui      CHAR(16) NOT NULL,
    status          ENUM('online','offline','fault') NOT NULL DEFAULT 'online',
    battery_percent TINYINT UNSIGNED NOT NULL DEFAULT 100,
    last_rssi       SMALLINT NULL,
    last_snr        DECIMAL(4,1) NULL,
    last_seen_at    DATETIME NULL,
    installed_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sensor_eui (device_eui),
    UNIQUE KEY uq_sensor_slot (slot_id),
    KEY idx_sensor_facility (facility_id),
    CONSTRAINT fk_sensor_facility FOREIGN KEY (facility_id) REFERENCES parking_facilities(id) ON DELETE CASCADE,
    CONSTRAINT fk_sensor_slot     FOREIGN KEY (slot_id)     REFERENCES parking_slots(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 12. SENSOR READINGS — every uplink received (simulated, hardware or manual).
-- ---------------------------------------------------------------------
CREATE TABLE sensor_readings (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sensor_id    INT UNSIGNED NULL,
    slot_id      INT UNSIGNED NOT NULL,
    is_occupied  TINYINT(1) NOT NULL,
    battery      TINYINT UNSIGNED NULL,
    rssi         SMALLINT NULL,
    snr          DECIMAL(4,1) NULL,
    source       ENUM('simulator','hardware','manual','checkin') NOT NULL DEFAULT 'simulator',
    raw_payload  VARCHAR(64) NULL,
    received_at  DATETIME NOT NULL,
    KEY idx_reading_slot_time (slot_id, received_at),
    KEY idx_reading_time (received_at),
    CONSTRAINT fk_reading_sensor FOREIGN KEY (sensor_id) REFERENCES sensors(id) ON DELETE SET NULL,
    CONSTRAINT fk_reading_slot   FOREIGN KEY (slot_id)   REFERENCES parking_slots(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 13. SLOT INCIDENTS — unauthorised parking, wrong vehicle, overstay, sensor fault.
-- ---------------------------------------------------------------------
CREATE TABLE slot_incidents (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    facility_id   INT UNSIGNED NOT NULL,
    slot_id       INT UNSIGNED NOT NULL,
    booking_id    INT UNSIGNED NULL,
    incident_type ENUM('unauthorized_parking','wrong_vehicle','overstay','occupied_reserved_slot','sensor_fault','other') NOT NULL,
    plate_seen    VARCHAR(30) NULL,
    notes         VARCHAR(500) NULL,
    status        ENUM('open','resolved') NOT NULL DEFAULT 'open',
    reported_by   INT UNSIGNED NULL,
    resolved_at   DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_incident_facility (facility_id, status),
    CONSTRAINT fk_incident_facility FOREIGN KEY (facility_id) REFERENCES parking_facilities(id) ON DELETE CASCADE,
    CONSTRAINT fk_incident_slot     FOREIGN KEY (slot_id)     REFERENCES parking_slots(id) ON DELETE CASCADE,
    CONSTRAINT fk_incident_booking  FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE SET NULL,
    CONSTRAINT fk_incident_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 14. REVIEWS — one review per completed booking.
-- ---------------------------------------------------------------------
CREATE TABLE reviews (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    facility_id INT UNSIGNED NOT NULL,
    rating      TINYINT UNSIGNED NOT NULL,
    comment     VARCHAR(1000) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_review_booking (booking_id),
    KEY idx_review_facility (facility_id),
    CONSTRAINT fk_review_booking  FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_review_user     FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_review_facility FOREIGN KEY (facility_id) REFERENCES parking_facilities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 15. COMPLAINTS — disputes handled by the admin.
-- ---------------------------------------------------------------------
CREATE TABLE complaints (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED NOT NULL,
    booking_id     INT UNSIGNED NULL,
    facility_id    INT UNSIGNED NULL,
    category       ENUM('slot_occupied','wrong_charge','refund','staff_behaviour','vehicle_damage','facility_issue','app_problem','other') NOT NULL DEFAULT 'other',
    subject        VARCHAR(150) NOT NULL,
    description    TEXT NOT NULL,
    status         ENUM('open','in_review','resolved','rejected') NOT NULL DEFAULT 'open',
    admin_response TEXT NULL,
    handled_by     INT UNSIGNED NULL,
    resolved_at    DATETIME NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_complaint_status (status),
    CONSTRAINT fk_complaint_user     FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_complaint_booking  FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE SET NULL,
    CONSTRAINT fk_complaint_facility FOREIGN KEY (facility_id) REFERENCES parking_facilities(id) ON DELETE SET NULL,
    CONSTRAINT fk_complaint_handler  FOREIGN KEY (handled_by)  REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 16. NOTIFICATIONS — in-app messages (bell icon).
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    type       VARCHAR(40) NOT NULL,
    title      VARCHAR(150) NOT NULL,
    message    VARCHAR(500) NOT NULL,
    link       VARCHAR(255) NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notification_user (user_id, is_read, created_at),
    CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 17. FAVORITES — customers' saved car parks.
-- ---------------------------------------------------------------------
CREATE TABLE favorites (
    user_id     INT UNSIGNED NOT NULL,
    facility_id INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, facility_id),
    CONSTRAINT fk_fav_user     FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_fav_facility FOREIGN KEY (facility_id) REFERENCES parking_facilities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 18. ACTIVITY LOGS — audit trail.
-- ---------------------------------------------------------------------
CREATE TABLE activity_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(60) NOT NULL,
    entity_type VARCHAR(40) NULL,
    entity_id   INT UNSIGNED NULL,
    details     VARCHAR(500) NULL,
    ip_address  VARCHAR(45) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_activity_time (created_at),
    KEY idx_activity_user (user_id),
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 19. SETTINGS — platform policies, editable by the admin.
-- ---------------------------------------------------------------------
CREATE TABLE settings (
    setting_key   VARCHAR(60) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    label         VARCHAR(120) NOT NULL,
    description   VARCHAR(255) NULL,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 20. LOGIN ATTEMPTS — brute-force protection.
-- ---------------------------------------------------------------------
CREATE TABLE login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(150) NOT NULL,
    ip_address   VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL,
    KEY idx_login_attempts (email, attempted_at),
    KEY idx_login_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
