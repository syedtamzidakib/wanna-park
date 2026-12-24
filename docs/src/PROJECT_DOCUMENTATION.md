---
title: "Wanna Park — Project Documentation"
subtitle: "Smart Parking Reservation & Management Platform · Metropolitan University, Department of CSE"
---

# 1. Abstract

Wanna Park is a web platform that lets drivers **reserve a specific parking space for a specific time before they arrive**, the way ride-hailing apps let people book a ride. Parking businesses (shopping complexes, hospitals, hotels, offices, the airport) list their car parks, manage floors, spaces and prices, and check cars in and out at the gate. The Wanna Park team approves partners and car parks, monitors bookings and payments, resolves complaints and sets platform policy.

The system is built with **PHP 8, MySQL (MariaDB), HTML, CSS and vanilla JavaScript**, and runs on a standard **XAMPP** installation without Composer, npm or any framework. Its core is a **transaction-safe booking engine** that makes double booking impossible, a booking life-cycle that runs by itself (payment holds, no-shows, overstays), and a **simulated IoT/LoRa sensor layer** that reports whether each space is physically occupied. Booking state and physical occupancy are kept strictly separate, so the system can detect real-world mismatches such as an unbooked car in a reserved space.

Payments (bKash, Nagad, card) and sensors are **simulated** for this university project and are labelled as such everywhere in the application. The demo data is set in Sylhet, with prices in Bangladeshi Taka (৳).

# 2. Problem and objectives

## 2.1 The problem

In busy areas such as Zindabazar or Amberkhana in Sylhet, drivers arrive without knowing whether a car park has space, which floor to try, or what it costs. They circle, block traffic and waste fuel and time. Car park operators, meanwhile, have no way to sell their spaces in advance or see how their spaces are really used.

## 2.2 Objectives

1. Let a customer find a car park, see **live** availability, pick a **specific space** on a floor map, book it for a time window and pay, receiving a Booking ID and QR code.
2. Guarantee that **one space can never be booked twice** for overlapping times, even when many people book at the same moment.
3. Give partners tools to run the gate: check-in by QR or Booking ID, plate verification, grace period, late arrivals, check-out with overstay charges, and slot reassignment.
4. Track **physical occupancy** through (simulated) sensors, separately from bookings, and flag discrepancies.
5. Give the platform administrator full oversight and configurable business rules.
6. Be secure (hashed passwords, prepared statements, CSRF protection, escaping, role checks) and easy to install on XAMPP.

## 2.3 Scope

| In scope (built and tested) | Out of scope (documented as future work) |
|---|---|
| Three roles with their own dashboards | Real bKash / Nagad / card gateway |
| Booking engine, payment simulation, refunds | Real LoRa hardware and gateway |
| Check-in/out, overstay, no-show, grace period | ANPR (automatic number-plate recognition) cameras |
| Simulated LoRa sensors + a real ingest API | SMS / email delivery |
| Reports, CSV export, notifications, reviews, complaints | Native mobile apps |
| Admin-editable policies | Insurance, theft and damage handling |

# 3. Users and their features

## 3.1 Customer (driver)

* Register, log in, manage profile and password.
* Add, edit and remove vehicles (car, motorcycle, microbus, EV flag); choose a default vehicle.
* Search car parks by area or name, as a list or on a map; "near me" sorting using the browser's location.
* Car park page: photos/illustration, address and hours, amenities, rating, **live capacity** (total, bookable online, occupied, free), price list per space type, reviews.
* Interactive **floor map**: choose date, arrival time and duration; free spaces are green; incompatible spaces (e.g. motorcycle spaces for a car) are greyed out with the reason. A **live price quote** updates as the time changes.
* Book → **10-minute payment hold** → demo payment → **ticket with Booking ID and QR code** (printable).
* Extend a booking (if the space is free afterwards), cancel with the refund policy shown in advance, review after the visit, raise a complaint about a booking.
* Bookings (upcoming / active / history), payments and refunds, saved car parks, notifications.
* **Find my booking** without logging in, using the Booking ID and phone number (lost phone or QR).

![Car park page with live capacity and the booking panel](img/facility.png)

![Booking ticket with QR code](img/ticket.png)

## 3.2 Parking partner

* Apply for a partner account (approved by the admin before car parks go live).
* Add and edit car parks: type, address, map position, opening hours or 24 h, contact, photo, amenities, **hourly rate per space type**. New car parks wait for admin approval.
* **Bulk-create spaces** by floor, zone, type and count (e.g. "Basement 1, Zone A, 20 normal spaces"), each with a simulated sensor. Mark spaces bookable or walk-in only, put them under maintenance, or disable them. Spaces with future bookings are protected from unsafe changes.
* **Check-in / out** screen: look up by QR scan (camera), Booking ID, QR link or plate; a verification checklist (time window, plate, payment, space status); check in; accept a late arrival; **reassign** to another compatible free space if the reserved one is blocked; check out with automatic overstay charge; collect cash for overstays; log an incident. Lists of cars arriving soon, cars parked now and unpaid overstays.
* **Live occupancy** board: every space colour-coded by combining booking and sensor states, with a detail panel; the **sensor simulator** controls (one tick, auto-tick, time-of-day replay, problem scenarios).
* Bookings list with filters and CSV export, operator cancellation (always 100 % refund), incidents, revenue reports (gross, commission, partner share), profile.

![Partner dashboard](img/partner-dashboard.png)

![Partner check-in screen](img/checkin.png)

## 3.3 Administrator

* Dashboard: users, partners, car parks, bookings today, revenue, occupancy, pending approvals, open complaints — all from the database.
* Users: search, approve or reject partner applications, suspend or reactivate accounts, reset a customer's no-show count.
* Car parks: approve, reject (with a note), suspend (which cancels future bookings with full refunds) or reopen.
* All bookings and payments, with filters and CSV export.
* Complaints: respond, change status and notify the customer.
* **IoT monitor**: sensor health (online, stale, offline, low battery), problem sensors, latest uplinks, and the occupancy board for any car park.
* Reports (30-day charts and CSV), activity log, and **Settings** for every business rule.

![Admin dashboard](img/admin-dashboard.png)

# 4. System design

## 4.1 Architecture

Wanna Park uses a simple layered structure that suits plain PHP:

```
Browser (HTML + CSS + vanilla JS)
   │  normal page requests            │  fetch() JSON calls (availability, quote, occupancy, simulator)
   ▼                                  ▼
Page controllers (customer/*.php, partner/*.php, admin/*.php, api/*.php)
   │  role + CSRF checks (middleware/), input validation (helpers/validation.php)
   ▼
Services (services/*.php)  ← all business rules live here
   BookingService · PricingService · PaymentService · CheckinService · AvailabilityService
   SlotStateService · MaintenanceService · NotificationService · ReportService · AuthService · UploadService
   iot/: LoraCodec · SensorIngestService · SensorSimulator
   ▼
Models (models/*.php) → Database (PDO, prepared statements, transactions)
   ▼
MySQL / MariaDB  (database `wanna_park`, 20 InnoDB tables)
```

Each page includes `includes/bootstrap.php`, which loads the configuration, starts a secure session, connects to the database, registers an autoloader for `models/`, `services/` and `services/iot/`, and runs the maintenance jobs if they are due. The page then checks the user's role, calls a service, and renders HTML with the shared layout (`includes/header.php`, `includes/app_header.php`, `includes/footer.php`). **Business rules never live in HTML or JavaScript**: the browser only displays what the server decides.

## 4.2 Folder structure

| Folder | Contents |
|---|---|
| `/` | Public pages: home, search, car park, find booking, login, register, partner register, setup check |
| `customer/`, `partner/`, `admin/` | Pages for each role |
| `api/` | JSON endpoints; `api/iot/ingest.php` is the gateway endpoint for sensors |
| `services/`, `services/iot/` | Business logic |
| `models/` | Database access |
| `includes/`, `helpers/`, `middleware/` | Layout and shared components, helper functions, authentication and CSRF |
| `assets/` | CSS design system, JavaScript, Inter font, bundled Leaflet / qrcode-generator / jsQR |
| `config/` | `app.php`, `database.php` |
| `sql/`, `database/` | Import file; schema and demo-data generator |
| `tests/`, `tools/` | Automated tests; command-line simulator and maintenance |
| `uploads/`, `storage/` | Car park photos (script execution blocked); error log |
| `docs/` | Plan, installation guide, this document, database documentation |

## 4.3 Database

20 tables in four groups: people (`users`, `parking_partners`, `vehicles`), car parks (`parking_facilities`, `facility_amenities`, `facility_rates`, `parking_slots`), reservations (`bookings`, `payments`, `cancellations`) and IoT (`sensors`, `sensor_readings`, `slot_incidents`), plus feedback and platform tables. Every table, column, index and foreign key is described in **DATABASE_DOCUMENTATION.pdf**, with an entity–relationship diagram.

## 4.4 User interface

The design takes direction from Uber (black and white, very bold headlines, a search card front and centre, pill buttons), Pathao (local, friendly, mobile-first, prices in ৳) and Chargetrip (a dark map-centred technology panel). Wanna Park's own identity is **ink black with yellow**: `#FACC15` in dark mode and a darker gold `#946800` in light mode, so text stays readable. The logo is a W drawn as parking bay lines with a car parked in it. The same colour language is used everywhere: green available, amber reserved, red occupied, grey unavailable, violet discrepancy. The CSS is a hand-written design system (`assets/css/app.css`) with no framework, and every page was checked at desktop (1366 px) and phone (390 px) widths.

**Dark mode** covers every page. It follows the device setting until the user picks a mode with the sun/moon button in the top bar, and the choice is remembered. Tickets and reports always print on white.

![Home page in light mode](img/home.png)

![Home page in dark mode](img/home-dark.png)

# 5. Core logic

## 5.1 Booking life-cycle

```
Pending ──pay──► Confirmed ──check-in──► Active ──check-out──► Completed
   │                 │
   │ hold expires    ├── cancel ──► Cancelled (refund by policy)
   ▼                 └── grace period passes, no arrival ──► No-show
Expired
```

* **Pending** holds the space for 10 minutes while the customer pays. If the hold expires, the booking becomes **Expired** and the space is free again.
* **Confirmed** after a successful (demo) payment. The customer can check in from 15 minutes before the start until the end of the 15-minute grace period. After that, staff may still accept a **late arrival** explicitly; otherwise the booking becomes a **No-show**. Three no-shows block new bookings until an admin resets the count.
* **Active** after check-in; **Completed** after check-out.

All these times are **settings** the admin can change.

## 5.2 Double-booking prevention

`BookingService::create()` runs inside a database transaction:

1. `SELECT … FROM parking_slots WHERE id = ? FOR UPDATE` puts an exclusive lock on the space's row. Any other request for the same space waits at this line.
2. While holding the lock, it re-checks the space's status, the vehicle compatibility and the time rules, then looks for **any blocking booking that overlaps** `[start, end)`. A booking blocks if it is confirmed, active (an active car that overstays keeps blocking until it leaves), or pending with an unexpired hold.
3. It also locks the vehicle row and checks that the same vehicle isn't booked somewhere else at that time.
4. The price is calculated on the server from the car park's rate card. Only then is the booking inserted and the transaction committed.

The second request is released only after the first commits, so its overlap check always sees the first booking and is refused. The availability shown in the browser is only a convenience. The automated test-suite proves the guarantee by forking 10 processes that book the same space at the same instant: exactly one succeeds.

## 5.3 Pricing and refunds

| Rule | Default |
|---|---|
| Price | Hourly rate for the space type × billed hours |
| Billing | 30-minute blocks, rounded up, minimum 1 hour; maximum 12 hours per booking; up to 14 days ahead |
| Overstay | Free 10-minute buffer, then 1.5 × hourly rate per started 30-minute block |
| Cancellation | 100 % refund ≥ 2 hours before start; 50 % within 2 hours; none after the start |
| Operator cancellation | Always 100 % |
| Early departure | 0 % refund of unused time (configurable) |
| Platform commission | 15 % (the partner receives 85 %) |

## 5.4 Payments (simulated)

The payment page offers **bKash (DEMO)**, **Nagad (DEMO)** and **Card (DEMO)**. Wallet numbers are validated as Bangladeshi mobile numbers and card numbers by length; only a masked version is stored (e.g. `017****5678`). A transaction ID is generated and the result is stored in `payments`. The test card `4000 0000 0000 0002` always fails, so the failure path can be demonstrated; the admin can also set a random failure percentage. Refunds are stored as separate `refund` payment rows and subtracted in all revenue reports. **No real money moves and no real payment provider is contacted.**

## 5.5 Check-in, check-out and reassignment

Check-in verifies, inside a transaction: the booking belongs to one of the partner's car parks, it is confirmed and paid, the time is within the allowed window, the **plate entered by staff matches** the booked vehicle (compared after normalising spaces and dashes), and the space isn't physically occupied. If the space is blocked by someone else, staff can **reassign** the booking to another free space of a compatible type, with the same locking and overlap checks. Check-out records the real duration and overstay, creates an overstay charge if needed (paid online or in cash at the gate) and frees the space.

The QR code contains a link with a **random 32-character secret token** (`qr_token`), not the Booking ID, so a QR can't be guessed. Staff can always type the Booking ID instead.

## 5.6 Simulated IoT / LoRa layer

Each space has a simulated sensor with a LoRaWAN-style device EUI. A real parking sensor sends a few bytes, not JSON, so the simulator produces the same **4-byte frame** a real device could:

| Byte | Meaning |
|---|---|
| 0 | Flags: bits 4–7 frame type (1 = status), bit 0 vehicle present, bit 1 sensor fault |
| 1 | Battery percentage |
| 2–3 | Magnetic field change in µT (unsigned 16-bit, big-endian) |

For example `115F012C` means a status frame, occupied, battery 95 %, field change 300 µT. Frames go through `SensorIngestService`, which decodes them (`LoraCodec`), stores the reading, updates the sensor's health and sets the space's **physical** occupancy. The same service is behind `api/iot/ingest.php`, which a real LoRa network server could call with the gateway key in the `X-Gateway-Key` header.

The simulator follows a realistic daily curve (about 25 % full at 10 AM, 45 % at noon, 60 % at 2 PM, 87 % at 6 PM, 40 % at 9 PM), respects bookings (checked-in cars are present; it never puts a car in a space reserved for the next hour), and has scenarios for the problems a real car park sees: a car in a reserved space, a car that left without checking out, a sensor going offline. It runs on demand from the occupancy board, from `tools/simulate.php`, and in the background every 5 minutes (setting `simulator_autorun`).

**The sensor layer never changes bookings.** `SlotStateService` combines the two states into a verdict for staff:

| Booking | Sensor | Verdict |
|---|---|---|
| Active | Occupied | In use (OK) |
| Active, past end + buffer | Occupied | Overstay |
| Active | Empty | Left without check-out |
| Confirmed, not checked in | Occupied | **Reserved space occupied (critical)** |
| Confirmed, not checked in | Empty | Reserved |
| None | Occupied | Unbooked vehicle |
| None | Empty | Free |
| — | No recent reading | No data |

![Live occupancy board with the sensor simulator](img/occupancy.png)

## 5.7 Automatic maintenance

`MaintenanceService` runs at most once a minute, triggered by normal page traffic (no cron job needed on XAMPP), or manually with `php tools/maintenance.php`. It expires unpaid holds, marks no-shows, sends overstay alerts and arrival reminders, ticks the background simulator, and deletes sensor readings older than 7 days. Each update checks the expected old status in its `WHERE` clause, so two overlapping runs can't process the same booking twice.

# 6. Security

| Threat | Protection |
|---|---|
| Password theft | `password_hash()` (bcrypt) and `password_verify()`; passwords are never stored or logged in plain text |
| SQL injection | Every query uses PDO **prepared statements** with native (not emulated) prepares |
| Cross-site scripting (XSS) | All output passes through `e()` (`htmlspecialchars`); JavaScript builds HTML only through an escape helper; `X-Content-Type-Options`, `X-Frame-Options` and `Referrer-Policy` headers are sent on every page |
| Cross-site request forgery (CSRF) | A per-session token on every form and every state-changing API call (`X-CSRF-Token` header), checked with `hash_equals` |
| Unauthorised access | `require_role()` on every page; ownership checks (`can_manage_facility`, booking owner) so a partner only sees their own car parks and a customer only their own bookings |
| Brute-force login | 5 failed attempts per email or IP lock login for 15 minutes; rate limits on *Find my booking* and complaints |
| Session hijacking | HttpOnly, SameSite=Lax cookies; session ID regenerated at login |
| Malicious uploads | Size limit (2 MB), real MIME detection with `finfo`, image validation, random file names, script execution denied in `uploads/` by `.htaccess` |
| Guessable tickets | QR codes carry a 128-bit random token; booking codes avoid confusable characters |
| Spreadsheet injection | CSV exports neutralise cells that start with `=`, `+`, `-` or `@` |
| Information leaks | Errors are logged to `storage/logs/app.log`; users see a friendly message (set `debug` in `config/app.php` for development) |
| Audit | Important actions (approvals, suspensions, cancellations, check-ins, settings changes) are written to `activity_logs` |

# 7. Testing

## 7.1 Automated tests

`php tests/run.php` creates a temporary database `wanna_park_test` from `sql/wanna_park.sql`, adds its own private test car park, runs the checks below against the real services, and drops the test database at the end. The demo data is never touched.

**Result of the final run (Linux, PHP 8.3, MariaDB 10.11): 48 passed, 0 failed, 0 skipped.** On Windows 11 with XAMPP (PHP 8.2, MariaDB 10.4): 47 passed, 0 failed, 1 skipped (the concurrency test needs `pcntl`).

| Area | What is checked |
|---|---|
| Helpers & security | HTML escaping; plate normalisation; booking-code format; password hashing; login throttling; CSV formula neutralising |
| Pricing | 30-minute blocks with 60-minute minimum; price calculation; overstay buffer and multiplier; refund percentages; commission split |
| Booking engine | Valid booking is pending with a hold and a server-side price; **overlapping booking rejected**; back-to-back allowed; same vehicle can't be in two places; vehicle–space compatibility; staff spaces not bookable; time rules (past, zero length, 12 h max, 14 days ahead); can't use another customer's vehicle; availability reflects holds and restrictions |
| Payments | Failing test card; invalid wallet numbers; successful payment confirms; paying after the hold expired releases the space |
| Life-cycle | Unpaid holds expire; no-shows; customers over the no-show limit can't book |
| Cancellations | 100 % / 50 % refunds; cancelled space bookable again; operator cancellation 100 % |
| Check-in / out | Plate, time and space verification; too early refused; late arrival needs staff approval; overstay charge on check-out; cash collection; lookup by QR link, code and plate restricted to the owning partner; reassignment only to free compatible spaces; extension checks and charges |
| Sensors & slot state | LoRa frame round-trip; malformed frames rejected; reserved-space-occupied flagged critical; left-without-check-out flagged; simulator respects reservations; unknown sensors and bad gateway keys rejected |
| Concurrency | 10 processes book the same space at the same moment: exactly one succeeds (needs `pcntl`; skipped on Windows) |
| Data integrity | No overlapping blocking bookings in the demo data; every payment belongs to a booking; every active booking is paid |

## 7.2 Manual and browser testing

Every page of all three roles was opened in Chromium (via Playwright) at **1366 px** and **390 px** widths, checking for server errors, JavaScript console errors and horizontal overflow on phones. End-to-end flows tested by hand and by script:

* Customer: register → add vehicle → search → choose space → book → double-book attempt rejected → pay (success and failing card) → ticket with QR → extend → cancel with refund → review → complaint → find booking without login.
* Partner: create car park with photo → bulk-create spaces → admin approval → check-in with wrong plate (refused) and right plate → reassign → check-out with overstay → cash collection → incident → reports and CSV.
* Admin: approve/reject partners and car parks, suspend a car park (future bookings cancelled and refunded), complaints, settings changes (validated and logged), IoT monitor.
* IoT: simulator ticks, auto-tick, time-of-day replay, every scenario, the gateway endpoint with a valid key, a wrong key and a malformed payload.

![Phone view of the booking ticket](img/mobile-ticket.png){width=40%}

## 7.3 What was not tested

To be clear about the limits of this testing:

* The project was first developed on **Linux** and has since been run on **Windows 11 with XAMPP** (Apache, PHP 8.2, MariaDB 10.4), where the automated tests pass and the main pages of all three roles were opened in Microsoft Edge. Other Windows or XAMPP versions were not tried.
* The **camera QR scanner** was not tried with a real camera (no camera was available). Manual entry of the Booking ID always works as a fallback.
* The concurrency test needs PHP's `pcntl` extension and is skipped on Windows; the row lock is still exercised by the other booking tests.
* Map tiles come from OpenStreetMap (free, no API key; the dark home-page map is the same tiles darkened with CSS) and need internet. Without it the maps show a "tiles need internet" notice and the markers still work.
* No real payment gateway or LoRa hardware was involved, by design.

# 8. Limitations and future work

* **Real payments:** integrate the bKash / Nagad merchant APIs or a gateway such as SSLCommerz, with server-to-server verification and webhooks.
* **Real sensors:** connect LoRaWAN parking sensors through a network server (e.g. The Things Network or ChirpStack) that forwards uplinks to `api/iot/ingest.php`, and turn off `simulator_autorun`.
* **ANPR cameras** at the gate for automatic plate reading.
* **SMS and email** notifications (booking confirmation, reminders, overstay alerts).
* **Time-rotating QR codes** and an offline check-in mode for gates with poor internet.
* **Dynamic pricing** by demand, monthly passes and corporate accounts.
* **Mobile apps** using the existing JSON endpoints.
* Real-world issues such as insurance, theft or damage disputes, and legal agreements with partners need business processes, not only software.

# 9. Conclusion

Wanna Park delivers the full reservation cycle from search to check-out for three kinds of users, on a stack that any student PC with XAMPP can run. Its most important technical properties are proved by automated tests: a space can't be double-booked even under simultaneous requests; the booking life-cycle enforces holds, grace periods, no-shows, refunds and overstay charges according to admin-configurable rules; and physical occupancy from the (simulated) sensors is kept separate from bookings, so the system can tell staff when reality and reservations disagree. The IoT layer uses a realistic LoRa frame and a real ingest endpoint, so moving from simulation to hardware is an integration step rather than a redesign.

# Appendix A — Demo accounts

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@wannapark.test` | `Admin@123` |
| Partner (4 approved car parks + 1 pending) | `partner@wannapark.test` | `Partner@123` |
| Partner | `partner2@wannapark.test` | `Partner@123` |
| Partner (application pending) | `partner3@wannapark.test` | `Partner@123` |
| Customer | `customer@wannapark.test` | `Customer@123` |
| Customer (blocked by no-shows) | `rakib@wannapark.test` | `Customer@123` |
| Customer (suspended) | `arif@wannapark.test` | `Customer@123` |

# Appendix B — Third-party components

| Component | Licence | Use |
|---|---|---|
| Leaflet 1.9.4 | BSD-2-Clause | Maps |
| qrcode-generator | MIT | Drawing QR codes |
| jsQR | Apache-2.0 | Reading QR codes from a camera |
| Inter font | SIL OFL 1.1 | Typography |
| Lucide icons | ISC | Icon shapes |
| OpenStreetMap tiles | ODbL, OSM tile usage policy | Map background (online only, no API key) |
