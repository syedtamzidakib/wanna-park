# Wanna Park — Project Plan

**Smart Parking Reservation & Management Platform**
Metropolitan University · Department of CSE

> **The idea in one line:** *Book your parking before you arrive.* Uber and Pathao let you book a ride. Wanna Park lets you book a **parking space** for a set time.

This plan explains, in plain language:

1. What Wanna Park is and how it works
2. Who uses it (the three actors)
3. How it is built (technology, folders, database)
4. Every feature, including features **added beyond the original vision**
5. The important business rules (booking engine, double booking, check-in, overstay and so on)
6. How it was built and tested, phase by phase
7. **A step-by-step guide to install it on a Windows PC with XAMPP**
8. **Every Git command, from connecting Git to VS Code through to pushing to GitHub**

---

## Part 1 — What is Wanna Park? (the simple explanation)

Imagine you are driving to a busy shopping complex in **Zindabazar, Sylhet**. Usually you get there and then start hunting for a space. You don't know if the car park is full, which floor has free spaces, or how much it costs.

With Wanna Park you:

```
Open Wanna Park → search "Zindabazar" → see 18 spaces free at ৳50/hour
→ pick slot F1-A07 on the floor map → choose 5:00 PM – 7:00 PM → pick your car
→ pay (demo payment) → get a Booking ID (e.g. WP-7K3M9Q) and a QR code
→ drive there → staff scan your QR → you park → you leave → staff check you out
```

Behind the scenes:

* The **parking partner** (the shopping complex) manages its floors, slots and prices, and checks cars in and out.
* The **administrator** (the Wanna Park team) approves new car parks, watches payments, handles complaints and can suspend bad accounts.
* **Sensors** in each space report whether a car is physically there. In this university version the sensors are **simulated in software**, using a simulated LoRa radio layer. No real hardware is connected, and the app always says so.

### The single most important idea: *booking state ≠ physical occupancy*

A slot has **two independent truths**:

| What the software says (booking) | What the sensor sees (physical) | What it means |
|---|---|---|
| No booking | Empty | Available |
| Booked | Empty | Reserved, waiting for the customer |
| Booked / checked in | Occupied | Correct |
| No booking | Occupied | Walk-in / unauthorised vehicle |
| Booking time ended, not checked out | Occupied | Overstay |
| Booked, not checked in, window started | Occupied | Someone else may be in the reserved slot |

Wanna Park stores these as **two separate fields** and shows any mismatch on the partner dashboard as a **discrepancy**.

---

## Part 2 — The three actors

| Actor | Who they are | What they can do |
|---|---|---|
| **Customer** | A driver | Register, log in, manage profile, add/edit/remove vehicles, search car parks (list and map), see live availability, pick a slot on a floor map, choose a date and time, book, pay (demo), get a Booking ID and QR code, cancel (with a refund policy), extend a booking, see history and payments, review a car park, raise a complaint, save favourite car parks, find a booking without logging in (dead-phone case) |
| **Parking Partner** | A business that owns a car park (mall, hospital, hotel, office…) | Apply for a partner account, add and manage car parks (sent to the admin for approval), create floors and slots in bulk, set slot types and hourly prices per type, mark slots under maintenance, see bookings, scan QR codes or type a Booking ID to check in and check out, verify vehicle plates, reassign a slot if the reserved one is blocked, watch live occupancy and discrepancies, run the sensor simulator, log incidents, see revenue reports, export CSV |
| **Administrator** | The Wanna Park team | Dashboard with platform statistics, manage customers and partners (approve, suspend, re-activate), approve or reject car parks, manage any car park's slots, monitor all bookings and payments, resolve complaints, see the activity log, run reports, change platform policies (grace period, refund rules, overstay rate, commission…), monitor the sensor network |

Every page checks the user's **role** on the server. A customer can never open a partner or admin page, and a partner can only see **their own** car parks and bookings.

---

## Part 3 — How it is built

### 3.1 Technology (kept XAMPP-friendly on purpose)

| Layer | Technology | Why |
|---|---|---|
| Frontend | HTML5, CSS3 (hand-written design system), vanilla JavaScript | No build step; works when you open the browser |
| Backend | PHP 8 (works on XAMPP's PHP 8.0, 8.1 and 8.2) | Required by the course; easy to run |
| Database | MySQL / MariaDB (XAMPP) via **PDO prepared statements** | Safe from SQL injection; supports transactions and row locks |
| Server | Apache from XAMPP | Standard |
| Maps | Leaflet 1.9 (bundled locally) + OpenStreetMap tiles | Free; the map tiles need internet, but the rest of the app works offline |
| QR codes | `qrcode-generator` (MIT, bundled) to draw them, `jsQR` (Apache-2.0, bundled) to scan them with a webcam or phone camera | No Composer and no internet needed |
| Font | Inter (OFL, bundled) | Clean, Uber-like look |

**No Composer, no npm and no framework are needed to run the project.** Unzip it, import the SQL file and open the browser.

### 3.2 Design direction (UI)

The UI takes ideas from three real products without copying them:

* **Uber**: confident black-and-white base, very large bold headlines, a search card at the top of the home page ("Where do you want to park?"), pill buttons, a black navigation bar.
* **Pathao**: friendly, local and service-focused. Prices in **৳ BDT**, Sylhet areas, simple steps, mobile-first cards.
* **Chargetrip**: a dark, map-centred "technology" panel. The home page and the partner live-occupancy screen use a dark map and sensor-style read-outs.

Wanna Park's own identity:

* Ink black `#0B0B0C` + white, with **yellow** as the brand colour (`#FACC15` in dark mode, darker gold `#946800` in light mode).
* Slot colours used everywhere: **green** = available, **amber** = reserved, **red** = occupied, **grey** = unavailable or maintenance, **violet** = discrepancy.
* A logo mark shaped like a W made of parking bay lines, with a car parked in it, in a rounded square.
* It avoids the usual "AI website" look: no purple gradients, no glassmorphism and no fake numbers. **Every number on every dashboard comes from the database.**

### 3.3 Folder structure

```
wanna-park/
├── index.php                 Home page (hero search, live map, live stats, how it works)
├── search.php                Search results: list + map, filters, "near me" sorting
├── facility.php              Car park details: floor map of slots, prices, amenities, reviews, booking widget
├── find-booking.php          Look up a booking with Booking ID + phone (lost QR / dead phone)
├── login.php / register.php / partner-register.php / logout.php
├── setup-check.php           Installation checker (PHP version, extensions, DB connection, tables)
├── 404.php
├── config/                   app.php (site settings), database.php (DB credentials)
├── includes/                 bootstrap.php (loads everything), layout header/footer, sidebar, icons
├── helpers/                  Small reusable functions: escaping, URLs, money, dates, flash messages, charts
├── middleware/               auth.php (login + role guards), csrf.php
├── models/                   One class per table group: User, Vehicle, Facility, Slot, Booking, Payment…
├── services/                 Business logic: BookingService, PricingService, PaymentService,
│   │                         CheckinService, AvailabilityService, SlotStateService, MaintenanceService,
│   │                         NotificationService, ReportService, AuthService, UploadService
│   └── iot/                  LoraCodec (encode/decode radio payloads), SensorIngestService, SensorSimulator
├── customer/                 Customer pages (dashboard, vehicles, book, pay, booking, bookings, payments…)
├── partner/                  Partner pages (dashboard, facilities, slots, bookings, check-in, occupancy, reports…)
├── admin/                    Admin pages (dashboard, users, facilities, bookings, payments, complaints…)
├── api/                      JSON endpoints used by JavaScript (availability, quote, verify, occupancy…)
│   └── iot/                  ingest.php (the "LoRa gateway" endpoint), simulate.php
├── assets/                   css/, js/, fonts/, images/, vendor/ (Leaflet, QR libraries)
├── uploads/facilities/       Car park photos uploaded by partners (PHP execution blocked)
├── sql/wanna_park.sql        THE file to import in phpMyAdmin (schema + demo data)
├── database/                 schema.sql + seed_generator.php (rebuilds the SQL file)
├── tools/                    simulate.php (run the sensor simulator from the terminal), maintenance.php
├── tests/                    Automated test-suite (php tests/run.php)
└── docs/                     This plan + INSTALLATION_GUIDE.pdf, PROJECT_DOCUMENTATION.pdf, DATABASE_DOCUMENTATION.pdf
```

**How a request flows:** each page file (for example `customer/book.php`) acts as the **controller**. It includes `bootstrap.php`, checks the role, reads input, calls a **service** (for example `BookingService::create()`), which uses **models** to talk to the database, then renders HTML with the shared layout. Business rules never live in the HTML.

### 3.4 Database (MySQL)

20 tables, each with a clear purpose:

| Table | Purpose |
|---|---|
| `users` | Every account (customer / partner / admin), with password hash, status and no-show count |
| `parking_partners` | The business profile behind a partner account (name, type, trade licence, revenue share) |
| `vehicles` | Customer vehicles (plate, type, brand, model, colour, EV flag) |
| `parking_facilities` | Car parks (address, GPS, hours, status, approval) |
| `facility_amenities` | CCTV, guard, covered, EV charging, wheelchair access… |
| `facility_rates` | Hourly price **per slot type** per car park |
| `parking_slots` | Each physical space (`F1-A01`…): type, reservable?, operational status, **physical occupancy** |
| `bookings` | The reservation: who, which vehicle, which slot, start/end, amounts, **booking status**, payment status, check-in/out |
| `payments` | Every money movement: booking payment, overstay charge, refund (demo) |
| `cancellations` | Who cancelled, why, the refund % and refund amount |
| `sensors` | One simulated LoRa sensor per slot (device EUI, battery, signal, last seen) |
| `sensor_readings` | Every reading received (occupied?, battery, RSSI, SNR, source = simulator / hardware / manual) |
| `slot_incidents` | Unauthorised parking, wrong vehicle, overstay, sensor fault (logged by partners) |
| `reviews` | 1–5 star ratings after a completed booking |
| `complaints` | Customer complaints and disputes, plus the admin's response |
| `notifications` | In-app notifications (bell icon) |
| `favorites` | Saved car parks |
| `activity_logs` | Audit trail of important actions |
| `settings` | Platform policies the admin can change |
| `login_attempts` | Brute-force protection for the login form |

Relationships (simplified):

```
users ─┬─< vehicles
       ├─< bookings >── parking_slots >── parking_facilities >── parking_partners ── users
       │      ├─< payments
       │      ├── cancellations
       │      └── reviews
       ├─< complaints, notifications, favorites, activity_logs
parking_slots ── sensors ─< sensor_readings
```

---

## Part 4 — Feature list

### 4.1 Features from the vision document (all implemented)

* Registration and login for all three roles, logout, profile, password change
* Vehicle management (add, edit, remove, default vehicle)
* Car park search, details, live availability
* Slot categories: Normal, Accessible, EV, Motorcycle, Family, VIP, Staff, Emergency
* **Total capacity vs reservable capacity vs occupied vs available**, all calculated live
* Floor-by-floor interactive slot map
* Booking engine with 7 statuses: Pending, Confirmed, Active, Completed, Cancelled, Expired, No-show
* **Double-booking prevention** using a database transaction plus a row lock (`SELECT … FOR UPDATE`) and an overlap re-check just before saving
* Simulated payment (bKash / Nagad / Card, all clearly labelled **DEMO**), transaction IDs, failed payments, refunds
* Booking ID + QR code. The QR contains a **random 32-character secret token**, not the guessable ID
* Check-in (verifies the booking, vehicle plate, time window and grace period) and check-out (actual duration, overstay charge)
* Late arrival grace period, no-show handling, cancellation refund rules, early departure, overstay charges
* Partner dashboard, admin dashboard and customer dashboard, all with real database statistics
* Simulated IoT / LoRa sensor layer, separate from booking logic, so it can be swapped for real hardware
* Time-of-day occupancy simulation (10 AM 25%, 12 PM 45%, 2 PM 60%, 6 PM 87%, 9 PM 40%)
* Reviews, complaints, notifications, reports

### 4.2 Extra features added (beyond the PDF)

| # | Feature | Why it helps |
|---|---|---|
| 1 | **Map view + "Parking near me"** (browser location, distance in km) | Directly delivers the long-term "Where can I park near me?" vision |
| 2 | **Live price quote** while choosing times | The customer sees the exact ৳ total before booking |
| 3 | **Payment hold timer** (10 minutes) | A slot isn't blocked forever by someone who never pays |
| 4 | **Extend booking** | Lets the customer avoid an overstay charge if the slot is free afterwards |
| 5 | **Slot reassignment at check-in** | If the reserved slot is physically occupied, staff move the customer to a free slot of the same type, with the same transaction-safe checks |
| 6 | **Vehicle–slot compatibility** | Motorcycles only in motorcycle slots, EV slots only for EVs, Staff and Emergency slots never bookable |
| 7 | **One vehicle can't be in two places** | Stops overlapping bookings for the same vehicle |
| 8 | **Find my booking** (Booking ID + phone, no login) | The "dead phone / lost QR" case from the vision |
| 9 | **Camera QR scanner** for partners, plus manual ID or plate search | Real-world check-in |
| 10 | **Discrepancy detector** | Shows the booking-vs-physical mismatches from the table in Part 1 |
| 11 | **Incident log** | Records unauthorised parking, wrong vehicle and sensor faults |
| 12 | **Sensor health**: battery, signal, stale readings, offline sensors | Realistic IoT monitoring |
| 13 | **Admin policy settings** | Grace period, refund windows, overstay multiplier and commission are configurable, not hard-coded |
| 14 | **Platform commission and partner earnings** in reports | Delivers the business model from the vision (revenue sharing) |
| 15 | **CSV export** of bookings and payments | Easy reporting |
| 16 | **Favourites** and **one-click re-book** | Convenience |
| 17 | **Printable e-ticket** | Works without a phone |
| 18 | **Login throttling** (5 failed tries locks for 15 minutes) | Security |
| 19 | **Activity / audit log** | Accountability (and the vision's "staff abuse" concern) |
| 20 | **Setup checker page** with optional one-click database import (localhost only) | Makes installation easier for beginners |
| 21 | **Automatic maintenance**: expires unpaid holds, marks no-shows, flags overstays | The booking lifecycle runs by itself |
| 22 | **Automated test-suite** (48 checks), including a real **concurrency test** where 10 processes try to book the same slot at the same moment and exactly one wins | Proves double booking can't happen |
| 23 | **Background sensor simulation**: simulated sensors report every 5 minutes on their own (admin can switch it off) | The live map never looks frozen in a demo |
| 24 | **Overstay & unpaid list, arriving-soon list** on the partner check-in screen | Gate staff see what needs attention at a glance |
| 25 | **30 days of realistic demo history** (≈940 bookings) | Reports and charts show real trends from the database |

### 4.3 Things documented as real-world considerations (not claimed as solved)

Vehicle theft or damage, insurance, internet outages (offline fallback), real payment gateways, real LoRa hardware, ANPR cameras, time-rotating QR tokens and SMS/email delivery. These appear in the project documentation as **future work**. The app never pretends to do them.

---

## Part 5 — Business rules (defaults the admin can change)

| Rule | Default |
|---|---|
| Billing unit | 30-minute blocks, minimum 1 hour |
| Maximum booking length | 12 hours |
| Book up to | 14 days ahead |
| Payment hold | 10 minutes, then the booking becomes **Expired** |
| Early check-in allowed | 15 minutes before start |
| Grace period (late arrival) | 15 minutes after start. After that the booking becomes **No-show** |
| Cancellation ≥ 2 h before start | 100% refund |
| Cancellation < 2 h before start | 50% refund |
| After start time | No cancellation (0% refund) |
| Early departure | No refund (configurable %) |
| Overstay | Free 10-minute buffer, then 1.5 × hourly rate per started 30 minutes |
| Platform commission | 15% (partner keeps 85%) |
| Repeated no-shows | After 3 no-shows the account is flagged and booking is blocked (admin can reset this) |

**Booking status flow**

```
Pending ──pay──► Confirmed ──check-in──► Active ──check-out──► Completed
   │                 │
   │ (10 min unpaid) ├─cancel──► Cancelled (refund by policy)
   ▼                 └─grace passed, no arrival──► No-show
Expired
```

**How double booking is prevented (in plain words):** when you press *Confirm*, the server opens a database transaction and **locks the slot's row**. Anyone else trying to book that slot at the same moment has to wait. While holding the lock, the server checks again whether any Pending, Confirmed or Active booking overlaps your time. If one does, your booking is refused. If not, it is saved and the lock is released. The second person's check then sees your booking and is refused. The browser's availability view is only a convenience; **the server decides**.

---

## Part 6 — Development phases (how it is built and tested)

| Phase | Work | Output |
|---|---|---|
| 0 | Read the vision + master prompt; this plan | `docs/PROJECT_PLAN.md` |
| 1 | Folder structure, config, bootstrap, design system (CSS), layout | App shell |
| 2 | Database schema, demo-data generator | `sql/wanna_park.sql` |
| 3 | Authentication, roles, CSRF, sessions, throttling | Login/register for 3 roles |
| 4 | Car parks, slots, rates, amenities (partner) + approval (admin) | Facility management |
| 5 | Search, map, car park page, floor map | Customer discovery |
| 6 | Booking engine, pricing, payment, QR | End-to-end booking |
| 7 | Check-in / check-out, overstay, reassignment, incidents | Gate operations |
| 8 | IoT/LoRa simulator, ingest API, discrepancies | Live occupancy |
| 9 | Dashboards, reports, CSV, notifications, reviews, complaints, settings | Management features |
| 10 | Automated tests + browser testing of every flow on desktop and mobile | Test report |
| 11 | Documentation PDFs + ZIP | `Wanna-Park-Complete-Project.zip` |

---

## Part 7 — Step-by-step installation on a Windows PC (XAMPP)

> The full version, with troubleshooting, is in **docs/INSTALLATION_GUIDE.pdf**. This is the quick version.

### Step 1 — Install the tools (one time only)

1. **XAMPP**: download from <https://www.apachefriends.org> and install it to `C:\xampp` (the default). Choose a version with PHP 8.0 or newer.
2. **Visual Studio Code**: <https://code.visualstudio.com>
3. **Git for Windows**: <https://git-scm.com/download/win>. During setup, keep the defaults. On the "default editor" screen you can choose *Visual Studio Code*.

### Step 2 — Put the project in the right folder

1. Right-click `Wanna-Park-Complete-Project.zip` and choose **Extract All…**
2. Inside you'll find a folder called `wanna-park`.
3. Copy that folder into `C:\xampp\htdocs\`.
4. The final path must be **`C:\xampp\htdocs\wanna-park\index.php`**. Watch out for a doubled folder such as `htdocs\wanna-park\wanna-park\index.php`. If you see one, move the inner folder up one level.

### Step 3 — Start Apache and MySQL

1. Open the **XAMPP Control Panel** (Start menu, search "XAMPP"). Right-click it and choose *Run as administrator* the first time.
2. Click **Start** next to **Apache**. It should turn green.
3. Click **Start** next to **MySQL**. It should turn green.
4. If Apache won't start, port 80 is probably in use (often Skype, IIS or another web server). See the Troubleshooting section of the installation guide.

### Step 4 — Create the database (two ways)

**Option A — phpMyAdmin (recommended to learn)**

1. Open <http://localhost/phpmyadmin>
2. Click the **Import** tab at the top. You don't need to create the database first, because the SQL file creates `wanna_park` for you.
3. Click **Choose File** and select `C:\xampp\htdocs\wanna-park\sql\wanna_park.sql`.
4. Scroll down and click **Import** (called **Go** in older versions).
5. You should see "Import has been successfully finished". On the left a new database `wanna_park` appears with 20 tables.

**Option B — one-click**

Open <http://localhost/wanna-park/setup-check.php>. If every line is green and the database is empty, click **Import database now**.

### Step 5 — Check the configuration

Open `C:\xampp\htdocs\wanna-park\config\database.php`. The defaults match a fresh XAMPP install:

```php
'host' => '127.0.0.1', 'port' => 3306, 'database' => 'wanna_park', 'username' => 'root', 'password' => '',
```

Only change these if you have set a MySQL root password or changed the port. The site URL is detected automatically. To force it, set `'base_url' => '/wanna-park'` in `config/app.php`.

### Step 6 — Open the app

* Website: **<http://localhost/wanna-park/>**
* Installation check: <http://localhost/wanna-park/setup-check.php>

### Step 7 — Log in with the demo accounts

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@wannapark.test` | `Admin@123` |
| Parking Partner | `partner@wannapark.test` | `Partner@123` |
| Customer | `customer@wannapark.test` | `Customer@123` |

(More demo accounts are listed in the README.) All car parks, people and payments in the demo data are **fictional sample data**.

### Step 8 — Try the full journey (5 minutes)

1. Log in as the **customer**. Search "Zindabazar", open the car park, pick a green slot, choose a time and vehicle, click **Continue**, then **Pay (Demo)**. You get a Booking ID and QR code.
2. Log out, then log in as the **partner**. Open **Check-in**, type the Booking ID (or scan the QR with your webcam), confirm the plate number and click **Check in**.
3. Open **Live occupancy** and turn on the **sensor simulator** to watch slots change.
4. Back in **Check-in**, click **Check out**. Any overstay charge is calculated automatically.
5. Log in as the **admin** to see the statistics, approve the pending car park, and change policies in **Settings**.

### Step 9 — (Optional) run the automated tests

Open a terminal in VS Code (**Terminal → New Terminal**) and run:

```bash
C:\xampp\php\php.exe tests\run.php
```

The tests use a separate database (`wanna_park_test`), which they create and delete themselves, so your demo data is never touched.

---

## Part 8 — Git and GitHub: every command, step by step

> **Important:** *I (Claude) did not push anything to any GitHub repository.* The project is delivered only as a ZIP. The commands below are for **the project owner** to run on their own PC when they are ready.
>
> Run every command in **VS Code's terminal** (**Terminal → New Terminal**). The terminal must be **inside the project folder**: the prompt should end with `C:\xampp\htdocs\wanna-park>`. If it doesn't, type `cd C:\xampp\htdocs\wanna-park` first.

### 8.1 One-time setup: connect Git to your identity

```bash
git --version
```

This should print something like `git version 2.4x`. If it says "not recognized", reinstall Git for Windows and restart VS Code.

```bash
git config --global user.name "Your Name"
git config --global user.email "the-email-you-use-on-github@example.com"
git config --global init.defaultBranch main
git config --global core.autocrlf true
```

* `user.name` / `user.email` are written into every commit. Use the email registered on GitHub.
* `core.autocrlf true` stops Windows line endings from making every file look "changed".

### 8.2 Connect VS Code to GitHub

1. Open VS Code. Click the **Accounts** icon (person icon, bottom-left) and choose **Sign in with GitHub to use GitHub Pull Requests…**, or just carry on: the first `git push` opens a browser window asking you to sign in.
2. Approve **Git Credential Manager** in the browser. It stores your login securely, so you **never** type a password or token into a file.

### 8.3 Open the project in VS Code

**File → Open Folder… →** `C:\xampp\htdocs\wanna-park` **→ Select Folder**. If asked "Do you trust the authors?", click **Yes**.

### 8.4 Case A — the repository already exists on GitHub (the vision document mentions `wanna-park` with one commit, *"Initial project setup"*)

This keeps the existing GitHub history. Never delete the existing `.git` folder.

**If the old folder `C:\xampp\htdocs\wanna-park` already has Git (it contains a hidden `.git` folder):**

1. Make a backup copy of the old folder first (copy and paste it, renamed to `wanna-park-backup`).
2. Copy **the contents** of the new `wanna-park` folder from the ZIP into the old folder and choose **Replace the files in the destination**. The hidden `.git` folder stays, so history is kept.
3. Then run:

```bash
git status
```

This shows the files changed (red = not yet staged).

```bash
git pull origin main
```

This downloads anything on GitHub you don't have locally yet. "Already up to date" is fine.

```bash
git add .
```

This stages every new and changed file. The `.gitignore` in the project keeps out uploads, logs and local config overrides.

```bash
git status
```

Files are now green, meaning ready to commit.

```bash
git commit -m "Build complete Wanna Park platform: booking engine, partner and admin dashboards, IoT simulator"
```

```bash
git push origin main
```

**If you are on a different PC (no `.git` folder yet), clone first:**

```bash
cd C:\xampp\htdocs
git clone https://github.com/<owner>/wanna-park.git wanna-park
cd wanna-park
```

Then copy the ZIP's `wanna-park` contents into this folder (replace files) and run `git add .`, `git commit -m "..."` and `git push origin main` as above.

### 8.5 Case B — brand-new repository (nothing on GitHub yet)

1. On github.com click **New repository**, name it `wanna-park` and **don't** tick "Add a README". This keeps it empty.
2. In the VS Code terminal, inside the project folder:

```bash
git init
git add .
git commit -m "Initial commit: Wanna Park smart parking platform"
git branch -M main
git remote add origin https://github.com/<your-username>/wanna-park.git
git push -u origin main
```

`-u` remembers the link, so next time `git push` is enough.

### 8.6 Daily workflow after that (Build → Test → Commit → Push)

```bash
git status
git add .
git commit -m "Describe what you changed"
git push
```

Useful extras:

```bash
git log --oneline -10
git diff
git remote -v
git restore <file>
```

* `git log --oneline -10` lists the last 10 commits.
* `git diff` shows exactly what changed but isn't committed yet.
* `git remote -v` shows which GitHub repository you are connected to.
* `git restore <file>` throws away uncommitted changes to one file (careful).

You can also do all of this with buttons: the **Source Control** icon (third icon on the left bar) lets you type a message, click ✓ **Commit**, then **Sync Changes**.

### 8.7 Verify on GitHub

Open `https://github.com/<owner>/wanna-park` in the browser. You should see the folders (`admin`, `customer`, `partner`, `sql`…), the README and your new commit message at the top. Click **Commits** to see both the old *Initial project setup* and your new commit.

### 8.8 When Git complains — fixes

| Message | What it means | Fix |
|---|---|---|
| `! [rejected] main -> main (fetch first)` | GitHub has commits you don't have | `git pull origin main` then `git push origin main` |
| `fatal: refusing to merge unrelated histories` | The local folder was `git init`-ed separately from the GitHub repo | `git pull origin main --allow-unrelated-histories`, fix any conflicts, `git add .`, `git commit -m "Merge GitHub history"`, `git push origin main` |
| `CONFLICT (content): Merge conflict in index.php` | The same file changed in both places | Open the file in VS Code, click **Accept Incoming / Accept Current / Accept Both**, save, `git add index.php`, `git commit`, `git push` |
| `error: remote origin already exists` | Already connected | `git remote set-url origin https://github.com/<owner>/wanna-park.git` |
| `Authentication failed` / `403` | Wrong account or no permission | Sign out and in: Windows **Credential Manager → Windows Credentials →** remove `git:https://github.com`, then push again and log in with the correct account (the repo owner must add you as a collaborator if it isn't your repo) |
| `fatal: not a git repository` | The terminal isn't inside the project folder | `cd C:\xampp\htdocs\wanna-park` |
| `src refspec main does not match any` | Nothing has been committed yet | `git add .` and `git commit -m "..."` first |
| `LF will be replaced by CRLF` | Just a warning about line endings | Safe to ignore |

**Never** run `git push --force` on the shared repository. It can erase other people's commits.

---

## Part 9 — Delivery checklist

* [x] `Wanna-Park-Complete-Project.zip` containing the `wanna-park/` folder
* [x] `sql/wanna_park.sql` (schema + demo data, imports in phpMyAdmin)
* [x] `docs/PROJECT_PLAN.pdf` (this document)
* [x] `docs/INSTALLATION_GUIDE.pdf`
* [x] `docs/PROJECT_DOCUMENTATION.pdf`
* [x] `docs/DATABASE_DOCUMENTATION.pdf`
* [x] `README.md` with demo accounts
* [x] `tests/` automated test-suite and the test results
* [x] Nothing pushed to GitHub
