# Wanna Park

### [Open the live demo: wanna-park.onrender.com](https://wanna-park.onrender.com)

*The free server sleeps when nobody is using it, so the first visit can take a minute or more.*

**Smart Parking Reservation & Management Platform** · Metropolitan University, Department of CSE

> *Book your parking before you arrive.* Customers reserve a specific parking space for a set time, parking partners run their car parks and gates, and administrators run the platform. Demo data is set in Sylhet, prices in ৳ BDT.

Built with **PHP 8 + MySQL (XAMPP)**, HTML, CSS and vanilla JavaScript. No Composer, npm or framework needed.

---

## Quick start (Windows + XAMPP)

1. Copy the `wanna-park` folder to `C:\xampp\htdocs\` so that `C:\xampp\htdocs\wanna-park\index.php` exists.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open <http://localhost/phpmyadmin> → **Import** → choose `sql/wanna_park.sql` → **Import**.
   *(Or open <http://localhost/wanna-park/setup-check.php> and click **Import database now**.)*
4. Open <http://localhost/wanna-park/>

Full illustrated steps, troubleshooting and the Git/GitHub commands are in **`docs/INSTALLATION_GUIDE.pdf`**.

Database settings are in `config/database.php` (defaults: `127.0.0.1:3306`, user `root`, empty password, database `wanna_park`). To override without editing it, create `config/database.local.php` that returns an array with the keys you want to change.

## Online demo

**Live site:** <https://wanna-park.onrender.com>

[![Deploy to Render](https://render.com/images/deploy-to-render-button.svg)](https://render.com/deploy?repo=https://github.com/syedtamzidakib/wanna-park)

The `deploy/` folder and `render.yaml` run the same code online on [Render](https://render.com)'s free plan: one container with Apache, PHP and MariaDB. **XAMPP does not use these files.**

* The free server sleeps after 15 minutes without visitors, so the first visit can take a minute or more.
* Demo data is reset whenever the server restarts and twice a day.
* Online, photo uploads are off and the shared demo logins cannot be changed or suspended.

## Demo accounts

| Role | Email | Password | Notes |
|---|---|---|---|
| Administrator | `admin@wannapark.test` | `Admin@123` | |
| Parking partner | `partner@wannapark.test` | `Partner@123` | Kamal Ahmed, Surma Parking Services: 4 approved car parks + 1 pending |
| Parking partner | `partner2@wannapark.test` | `Partner@123` | Second approved partner |
| Parking partner | `partner3@wannapark.test` | `Partner@123` | Partner application **pending** admin approval |
| Customer | `customer@wannapark.test` | `Customer@123` | Tanvir Ahmed, phone `01711000001`, has upcoming, active and past bookings |
| Customer | `nusrat@`, `fahim@`, `sadia@wannapark.test` | `Customer@123` | Ordinary customers |
| Customer | `rakib@wannapark.test` | `Customer@123` | 3 no-shows: blocked from booking until an admin resets |
| Customer | `arif@wannapark.test` | `Customer@123` | Suspended account (cannot log in) |

The login page also has one-click buttons that fill in the main demo accounts. Car parks are named after real places in Sylhet (locations from OpenStreetMap), but their spaces, prices, bookings and reviews, and all partners, people, plates and payments, are **fictional**.

## What it does

**Customer:** search car parks (list + map, "near me"), live availability, floor map of spaces, live price quote, book a space for a time window with a chosen vehicle, demo payment (bKash / Nagad / Card, clearly labelled DEMO), ticket with Booking ID + QR code, extend, cancel with refund policy, history, payments, reviews, complaints, saved places, notifications, and **Find my booking** without logging in (Booking ID + phone).

**Parking partner:** apply for an account, add car parks (sent for admin approval), bulk-create floors and spaces, prices per space type, maintenance status, check-in by **QR scan**, Booking ID or plate, plate verification, grace period, late arrivals, slot reassignment, check-out with automatic overstay charge, cash collection, incident log, **live occupancy board** with sensor discrepancies, bookings list + CSV, revenue reports with commission split.

**Administrator:** platform dashboard, approve/reject/suspend partners and car parks, manage users (suspend, reset no-shows), all bookings and payments (CSV), complaints with responses, sensor network health, reports, activity/audit log, and **policy settings** (grace period, refund rules, overstay multiplier, commission, no-show limit…).

### Core engineering points

* **No double booking:** each booking runs in a database transaction that locks the slot row (`SELECT … FOR UPDATE`) and re-checks overlaps before saving. The test-suite fires 10 parallel processes at one slot; exactly one wins.
* **Booking state ≠ physical occupancy:** the reservation status and the sensor's "car present" reading are stored separately; mismatches (unauthorised car, overstay, reserved space occupied) are shown as discrepancies.
* **Booking lifecycle:** Pending (10-minute payment hold) → Confirmed → Active → Completed, plus Cancelled, Expired and No-show, run automatically by `MaintenanceService` (once a minute, triggered by page traffic; also `php tools/maintenance.php`).
* **Simulated IoT / LoRa:** each space has a simulated sensor sending 4-byte LoRa-style frames to `api/iot/ingest.php` (the same endpoint real hardware could use with the gateway key). The sensor layer never changes bookings.
* **Security:** `password_hash`, PDO prepared statements everywhere, CSRF tokens on every form and API POST, output escaping, server-side role checks, ownership checks, login throttling, safe image uploads (size limit, real MIME check, image validation, random file names, script execution blocked in `uploads/`).

## Useful commands

Run from the project folder (on Windows use `C:\xampp\php\php.exe` instead of `php`):

```bash
php tests/run.php
```
Runs the automated tests (50 checks) against a temporary `wanna_park_test` database that is created and dropped automatically. Your demo data is not touched.

```bash
php tools/simulate.php 1
```
Sends one round of simulated sensor readings for car park 1. Options: `--hour=18` (jump to that time of day's occupancy), `--loop=10` (tick every 10 seconds until Ctrl+C), `--scenario=unauthorized|early_leave|sensor_offline|restore_sensors`, and `--send=70B3D5E750100025 --payload=115F012C` (push one raw LoRa frame through the ingest service).

```bash
php tools/maintenance.php
```
Runs the booking lifecycle jobs now (expire unpaid holds, mark no-shows, flag overstays).

```bash
php database/seed_generator.php > sql/wanna_park.sql
```
Rebuilds the SQL file with fresh demo data whose dates are relative to today (the import uses `CURDATE()`, so the demo always looks current).

## Folder map

```
admin/ customer/ partner/   Pages for each role (each page is its own controller)
api/                        JSON endpoints used by the JavaScript (availability, quote, occupancy, IoT)
services/                   Business logic (booking engine, pricing, payments, check-in, maintenance, IoT)
models/                     Database access (PDO)
includes/ helpers/ middleware/  Layout, shared pieces, auth + CSRF guards
assets/                     CSS, JS, fonts, bundled libraries
sql/wanna_park.sql          Import this in phpMyAdmin
database/                   schema.sql + demo-data generator
tests/ tools/               Test-suite and command-line tools
docs/                       Plan + installation, project and database documentation (PDF)
```

## Honest limitations

* **Payments are simulated.** No real bKash, Nagad or card gateway is connected; nothing is charged. Use card number `4000 0000 0000 0002` to see a failed payment.
* **IoT sensors are simulated.** No real LoRa hardware was used. The ingest API is ready for a real gateway but was only tested with simulated frames.
* **Map tiles need internet** (OpenStreetMap). Without it the map shows a notice; markers, lists and everything else still work.
* **Notifications are in-app only** (no real SMS or email).
* First developed on Linux (PHP 8.3, MariaDB 10.11), and since run on Windows 11 with XAMPP (Apache, PHP 8.2, MariaDB 10.4). The **camera QR scanner has not been tried with a real camera** (manual Booking ID entry always works), and the concurrency test needs the `pcntl` extension, so on Windows that one test is skipped.

## Third-party libraries (bundled, no internet needed)

| Library | Use | Licence |
|---|---|---|
| Leaflet 1.9 | Maps | BSD-2-Clause |
| qrcode-generator (Kazuhiko Arase) | Drawing QR codes | MIT |
| jsQR (cozmo) | Reading QR codes from the camera | Apache-2.0 |
| Inter (Rasmus Andersson) | Font | SIL Open Font License 1.1 |
| Lucide | Icon shapes (inline SVG) | ISC |

Map data © OpenStreetMap contributors.
