---
title: "Wanna Park — Installation Guide"
subtitle: "Smart Parking Reservation & Management Platform · Windows + XAMPP"
---

# Before you start

This guide takes you from an empty Windows PC to a running Wanna Park, then shows every Git command needed to put the project on GitHub from VS Code. Follow the steps in order. Each step says what you should see when it worked.

**What you need**

| Item | Version | Where to get it |
|---|---|---|
| XAMPP (Apache + MySQL/MariaDB + PHP) | PHP **8.0 or newer** | <https://www.apachefriends.org> |
| A web browser | Chrome, Edge or Firefox (current) | already installed |
| Visual Studio Code | any current version | <https://code.visualstudio.com> |
| Git for Windows | any current version | <https://git-scm.com/download/win> |
| The project | `Wanna-Park-Complete-Project.zip` | provided |

About 1 GB of free disk space is plenty. Internet is only needed to download the tools and to show the background map tiles; everything else works offline.

# Part A — Install and run the project

## Step 1 — Install XAMPP

1. Run the XAMPP installer. If Windows warns about *User Account Control*, click **OK**.
2. On the components screen, **Apache**, **MySQL**, **PHP** and **phpMyAdmin** must be ticked (they are by default).
3. Install to the default folder **`C:\xampp`**. Avoid `C:\Program Files`, because Windows protects that folder.
4. Finish and open the **XAMPP Control Panel**.

*Check:* the Control Panel window shows rows for Apache, MySQL, FileZilla, Mercury and Tomcat.

## Step 2 — Unzip the project into `htdocs`

1. Right-click `Wanna-Park-Complete-Project.zip` → **Extract All…** → **Extract**.
2. Open the extracted folder. Inside is a folder named **`wanna-park`**.
3. Copy that `wanna-park` folder into **`C:\xampp\htdocs\`**.

*Check:* the file **`C:\xampp\htdocs\wanna-park\index.php`** exists.

> **Common mistake:** a doubled folder such as `C:\xampp\htdocs\wanna-park\wanna-park\index.php`. If you see that, move the inner `wanna-park` folder up one level so the path matches the check above.

## Step 3 — Start Apache and MySQL

1. In the XAMPP Control Panel click **Start** next to **Apache**, then **Start** next to **MySQL**.
2. Both module names turn **green** and show port numbers (Apache 80, 443; MySQL 3306).

If either one does not turn green, see *Troubleshooting* at the end of Part A.

## Step 4 — Check the installation (recommended)

Open **<http://localhost/wanna-park/setup-check.php>** in the browser.

This page checks the PHP version, the required PHP extensions (`pdo_mysql`, `mbstring`, `fileinfo`, `json`, `session`), whether the `uploads` and `storage` folders are writable, and whether the database server and database can be reached. Green ticks mean OK. Before you import the database, the *database* lines are expected to show a warning.

## Step 5 — Create the database

You only need **one** of these two options.

### Option A — phpMyAdmin (recommended, good to learn)

1. Open **<http://localhost/phpmyadmin>**.
2. Click the **Import** tab at the top of the page. You don't need to create a database first: the SQL file creates `wanna_park` itself.
3. Click **Choose File** and pick **`C:\xampp\htdocs\wanna-park\sql\wanna_park.sql`**.
4. Leave every other option as it is, scroll down and click **Import** (in older versions the button is **Go**).
5. Wait a few seconds. The file is about 0.9 MB.

*Check:* a green message says *"Import has been successfully finished"*, and the left panel shows a database **`wanna_park`** with **20 tables**.

> If you import again later, the file drops and recreates every Wanna Park table, so you get a clean copy of the demo data. Anything you added yourself is lost.

### Option B — one click from the setup checker

On **<http://localhost/wanna-park/setup-check.php>**, when the database server is reachable but the tables are missing, an **Import demo database now** button appears. Click it. This button only works when the page is opened from the same PC (`localhost`).

## Step 6 — Database settings (usually nothing to change)

Open `C:\xampp\htdocs\wanna-park\config\database.php` in VS Code. The defaults match a fresh XAMPP:

```php
'host'     => '127.0.0.1',
'port'     => 3306,
'database' => 'wanna_park',
'username' => 'root',
'password' => '',
```

Change these only if you gave MySQL's `root` user a password or moved MySQL to another port (for example `3307`). The website address is detected automatically, so the project also works if you rename the folder (for example `htdocs\parking`).

## Step 7 — Open the website

* Website: **<http://localhost/wanna-park/>**
* Login page: <http://localhost/wanna-park/login.php>

## Step 8 — Log in with the demo accounts

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@wannapark.test` | `Admin@123` |
| Parking partner | `partner@wannapark.test` | `Partner@123` |
| Customer | `customer@wannapark.test` | `Customer@123` |

The login page has buttons that fill these in for you. More accounts (a pending partner, a customer blocked for no-shows, a suspended customer) are listed in `README.md`. All demo people, businesses and payments are fictional.

## Step 9 — A 5-minute tour

1. **Customer:** log in as the customer. On the home page search *Zindabazar*, open **Blue Water Shopping City Parking**, choose a date, time and duration, tap a **green** space on the floor map and click **Continue to payment**. On the payment page choose bKash, Nagad or Card (all **DEMO**) and pay. You get a ticket with a **Booking ID** (like `WP-7K3M9Q`) and a **QR code**.
2. **Partner:** log out and log in as the partner. Open **Check-in**, type the Booking ID (or use **Scan QR** with a webcam), check the number plate and click **Check in**.
3. **Live occupancy:** open **Live occupancy**, press **Run one sensor tick** or tick **Auto-tick every 6 seconds** to watch the simulated sensors. Try a scenario such as *Car in reserved space* and watch the discrepancy appear in violet.
4. **Check-out:** back on **Check-in**, find the booking and click **Check out**. If the stay ran past the end time plus the free buffer, the overstay charge is calculated automatically.
5. **Admin:** log in as the admin. Look at the dashboard, approve the pending car park in **Car parks**, approve the pending partner in **Users**, and change a policy in **Settings**.

## Step 10 — (Optional) Run the automated tests

In VS Code open **Terminal → New Terminal** (it opens in the project folder) and run:

```bash
C:\xampp\php\php.exe tests\run.php
```

The tests create their own temporary database `wanna_park_test`, run 48 checks (pricing, booking engine, double-booking, payments, cancellations, check-in/out, sensors…) and delete the test database at the end. Your demo data is not touched. On Windows the parallel *concurrency* test is reported as **skipped**, because PHP's `pcntl` extension only exists on Linux and macOS. That's expected.

Other command-line tools:

```bash
C:\xampp\php\php.exe tools\simulate.php 1 --loop=10
C:\xampp\php\php.exe tools\maintenance.php
```

The first keeps sending simulated sensor readings for car park 1 every 10 seconds (stop with **Ctrl + C**). The second runs the booking clean-up jobs immediately (expire unpaid bookings, mark no-shows, flag overstays). The website also runs these jobs by itself, at most once a minute, whenever pages are opened.

## Troubleshooting

| Problem | Cause | Fix |
|---|---|---|
| Apache won't start, log says *port 80 in use* | Skype, IIS, VMware or another web server uses port 80 | Close that program, or in XAMPP click Apache **Config → httpd.conf**, change `Listen 80` to `Listen 8080`, restart Apache and use <http://localhost:8080/wanna-park/> |
| MySQL won't start, *port 3306 in use* | Another MySQL is installed | Stop the other MySQL service (Windows **Services**), or change XAMPP's MySQL port in `my.ini` and the `port` in `config/database.php` |
| MySQL stopped unexpectedly | Damaged XAMPP data files (often after a power cut) | Search "XAMPP MySQL shutdown unexpectedly fix" for the standard `mysql\backup` restore steps |
| **Database connection failed** page | MySQL not running, or wrong settings | Start MySQL; check `config/database.php`; open `setup-check.php` |
| *Table … doesn't exist* | SQL file not imported | Do Step 5 |
| `404 Not Found` | Wrong folder name or doubled folder | Check `C:\xampp\htdocs\wanna-park\index.php` exists (Step 2) |
| Import fails: file too large | Very old phpMyAdmin upload limit | Use Option B, or raise `upload_max_filesize` and `post_max_size` to `16M` in `C:\xampp\php\php.ini`, then restart Apache |
| Map is grey with a note *"Map tiles need internet"* | No internet connection | Expected. Markers, lists and all features still work |
| Camera scanner says *camera not available* | Browser blocks the camera, or no webcam | Allow camera access, or just type the Booking ID. Browsers allow the camera on `localhost` and HTTPS only |
| Photo upload fails | `uploads/facilities` not writable, or image over the limit | Check `setup-check.php`; use a JPG, PNG or WebP under 2 MB |
| Times look wrong | PC clock/time zone wrong | The app uses Bangladesh time (Asia/Dhaka). Set the Windows clock correctly |
| "Too many failed attempts" at login | Login throttling after 5 failed tries | Wait 15 minutes, or empty the `login_attempts` table in phpMyAdmin |

# Part B — Git and GitHub from VS Code

> **Note:** the project was delivered as a ZIP only. **Nothing was pushed to any GitHub repository.** These commands are for the project owner to run on their own PC when ready.

Run every command in **VS Code's terminal** (**Terminal → New Terminal**). The terminal must be inside the project folder: the prompt should end with `C:\xampp\htdocs\wanna-park>`. If it doesn't, type:

```bash
cd C:\xampp\htdocs\wanna-park
```

## B1 — Install Git and tell it who you are (once per PC)

Install Git for Windows with the default options. On the *default editor* screen you can choose **Visual Studio Code**. Restart VS Code afterwards, then check:

```bash
git --version
```

It should print something like `git version 2.47.0.windows.1`. If it says *not recognized*, restart VS Code (or the PC) so it picks up the new program.

```bash
git config --global user.name "Your Name"
git config --global user.email "the-email-on-your-github-account@example.com"
git config --global init.defaultBranch main
git config --global core.autocrlf true
```

* `user.name` and `user.email` are written into every commit. Use the email registered on GitHub so commits are linked to your profile.
* `init.defaultBranch main` names the first branch `main`, matching GitHub.
* `core.autocrlf true` handles Windows line endings so files don't all look "changed".

Check the settings with:

```bash
git config --global --list
```

## B2 — Connect VS Code to your GitHub account

1. In VS Code click the **Accounts** icon (person icon, bottom-left) → **Sign in with GitHub**. A browser opens; log in and click **Authorize**.
2. The first time you `git push`, **Git Credential Manager** (installed with Git for Windows) may open a browser window to sign in again. Approve it. It stores the login securely in Windows, so you never put a password or token in a file.

## B3 — Open the project in VS Code

**File → Open Folder…** → `C:\xampp\htdocs\wanna-park` → **Select Folder**. If asked *"Do you trust the authors of the files in this folder?"*, click **Yes, I trust the authors**.

## B4 — Case 1: the repository already exists on GitHub

Use this if a `wanna-park` repository already exists (the vision document mentions one with a single commit, *"Initial project setup"*). This keeps its history.

**On a PC where the repository is not cloned yet**, clone it first, then put the project files into it:

```bash
cd C:\xampp\htdocs
git clone https://github.com/<owner>/wanna-park.git wanna-park-repo
```

Copy **everything inside** the ZIP's `wanna-park` folder into `C:\xampp\htdocs\wanna-park-repo` (choose **Replace the files in the destination**). Keep the hidden `.git` folder that the clone created. Then either use `wanna-park-repo` as your project folder, or delete the old `wanna-park` folder and rename `wanna-park-repo` to `wanna-park`. Open that folder in VS Code and continue below.

**If your project folder already contains the hidden `.git` folder** (it was cloned before), copy the new files over it in the same way (back up the folder first).

Then, in the project folder:

```bash
git status
```

Shows the changed and new files in red (not staged yet).

```bash
git pull origin main
```

Downloads anything on GitHub that you don't have yet. *"Already up to date."* is fine.

```bash
git add .
```

Stages all new and changed files. The project's `.gitignore` keeps out uploaded photos, log files and `config/database.local.php`.

```bash
git status
```

The files are now green: ready to commit.

```bash
git commit -m "Build Wanna Park platform: booking engine, dashboards, IoT simulator"
```

Saves a snapshot locally with a message.

```bash
git push origin main
```

Uploads the commit to GitHub. The first time, sign in if asked.

## B5 — Case 2: a brand-new repository

1. On <https://github.com> click **+ → New repository**. Name it `wanna-park`, choose Public or Private, and **don't** tick *Add a README* (the repository must be empty). Click **Create repository**.
2. In VS Code's terminal, inside the project folder:

```bash
git init
git add .
git commit -m "Initial commit: Wanna Park smart parking platform"
git branch -M main
git remote add origin https://github.com/<your-username>/wanna-park.git
git push -u origin main
```

`git init` turns the folder into a repository, `git remote add origin` links it to GitHub, and `-u` remembers the link so later you only need `git push`.

## B6 — Everyday workflow

After each piece of work: check, stage, commit, push.

```bash
git status
git add .
git commit -m "Describe what you changed"
git push
```

Working on a feature in its own branch (good practice in a team):

```bash
git switch -c feature/booking-reminders
git add .
git commit -m "Add booking reminders"
git push -u origin feature/booking-reminders
```

Then open a *Pull Request* on GitHub to merge it into `main`. To bring your copy up to date with your teammates' work:

```bash
git switch main
git pull
```

Useful extras:

```bash
git log --oneline -10
git diff
git remote -v
git restore index.php
```

* `git log --oneline -10` lists the last 10 commits.
* `git diff` shows exactly what changed but isn't committed yet.
* `git remote -v` shows which GitHub repository the folder is connected to.
* `git restore index.php` throws away uncommitted changes to that one file (be careful).

Everything above can also be done with buttons: click the **Source Control** icon on the left bar, type a message, click **✓ Commit**, then **Sync Changes**.

## B7 — Check the result on GitHub

Open `https://github.com/<owner>/wanna-park`. You should see the folders (`admin`, `customer`, `partner`, `sql`…), the README shown below them, and your commit message at the top. Click **Commits** to see the history.

## B8 — When Git complains

| Message | Meaning | Fix |
|---|---|---|
| `! [rejected] main -> main (fetch first)` | GitHub has commits you don't have | `git pull origin main`, then `git push origin main` |
| `fatal: refusing to merge unrelated histories` | The folder was `git init`-ed separately from the GitHub repository | `git pull origin main --allow-unrelated-histories`, fix any conflicts, `git add .`, `git commit -m "Merge GitHub history"`, `git push origin main` |
| `CONFLICT (content): Merge conflict in README.md` | The same lines changed in both places | Open the file in VS Code, choose **Accept Current / Incoming / Both**, save, `git add README.md`, `git commit`, `git push` |
| `error: remote origin already exists` | Already linked | `git remote set-url origin https://github.com/<owner>/wanna-park.git` |
| `Authentication failed` / `403` | Wrong account, or no permission | Windows **Credential Manager → Windows Credentials** → remove `git:https://github.com`, push again and sign in with the right account. If it isn't your repository, the owner must add you as a collaborator |
| `fatal: not a git repository` | Terminal isn't in the project folder | `cd C:\xampp\htdocs\wanna-park` |
| `src refspec main does not match any` | Nothing committed yet | `git add .` then `git commit -m "..."` first |
| `warning: LF will be replaced by CRLF` | Line-ending notice | Safe to ignore |

**Never** run `git push --force` on a shared repository: it can erase other people's commits.
