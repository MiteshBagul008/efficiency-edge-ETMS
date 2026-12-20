# Efficiency Edge — Employee Task Management System

PHP 8.2+ · MySQL/MariaDB · PDO · HTML5 · CSS3 · vanilla JavaScript. No frameworks, no external libraries.

## Features
- **Roles:** Administrator, Manager, Employee — enforced on the server for every page and action.
- **Employees & departments** (admin): add, edit, search, filter, disable/reactivate (history is kept, nothing is deleted).
- **Projects:** manager, team members, dates, status, progress bar (completed tasks ÷ all tasks).
- **Tasks:** Low/Medium/High priority; Pending → In Progress → Submitted for Review → Completed (or On Hold); manager approves or requests corrections with feedback; comments; full activity log; overdue detection; search and filters.
- **Notifications:** new task, reassignment, submitted work, approval, corrections, deadline approaching (today to 2 days ahead), overdue. Stored in MySQL, unread badge, mark read / mark all read, no duplicates.
- **Reports (admin/manager):** totals, employee progress, project progress; filter by deadline range, project, employee; CSV export with spreadsheet-formula protection.
- **Security:** `password_hash`, PDO prepared statements, CSRF tokens on every POST, session ID regeneration at login, idle timeout (30 min), login lockout after repeated failures, output escaping, security headers, errors logged not shown.

## Install on XAMPP (Windows)
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy this folder to `C:\xampp\htdocs\efficiency-edge`.
3. Open http://localhost/phpmyadmin/ → **Import** → choose `sql/efficiency_edge.sql` → Go. (The file creates the database `efficiency_edge_db` and all tables; it is safe to re-run.)
4. Open `config/database.php` and check host, port, user, password. XAMPP default is user `root` with an **empty** password, port 3306 — but verify yours.
5. Open http://localhost/efficiency-edge/db_test.php — it should say *Connected* and *All 9 required tables exist*. Delete `db_test.php` when you are done (it is only a setup check).
6. Open http://localhost/efficiency-edge/setup.php and create the **first administrator**. This page works only once (only while no admin exists) and only from the same computer. There is no public admin registration.
7. Log in at http://localhost/efficiency-edge/ , then add a manager and an employee (Employees), create a project (Projects) with team members, and create tasks.

## Try the whole workflow
Admin creates a manager + employee → admin creates a project (manager + employee as members) → manager creates a task for the employee → employee logs in, opens it, **Start work** → **Submit for review** → manager gets a notification, opens it, **Approve** or **Request corrections** → employee sees the result and feedback → dashboards and **Reports** update.

## Optional: reminders without anyone logged in
Reminders are generated automatically whenever someone opens a page. To also run them daily, schedule (Windows Task Scheduler):
`C:\xampp\php\php.exe C:\xampp\htdocs\efficiency-edge\tools\send_reminders.php`

## Definitions used
- **Overdue:** deadline has passed and the task is not Completed and not Submitted for Review.
- **Project progress / completion %:** completed ÷ total tasks (0 when there are none).
- **Report date range:** filters by task *deadline*.

## Automated tests
`php tests/e2e.php` creates a throw-away database (`efficiency_edge_test`), imports the SQL file into it, starts PHP's built-in server and drives the real application over HTTP with separate admin, manager and employee sessions. Your real database is not touched. Set `EE_DB_USER` / `EE_DB_PASS` / `EE_DB_HOST` / `EE_DB_PORT` if your MySQL differs. `php tests/e2e.php phase8` runs one phase's file but phases build on each other, so run the whole suite normally.

### Actual results (last run)
Environment: Linux, PHP 8.3.6, MariaDB 10.11, PHP built-in web server.
**326 checks passed, 0 failed.** Per phase: DB/home 17 · auth/sessions/CSRF 28 · dashboard 15 · employees/departments 49 · projects 43 · tasks 85 · notifications 36 · reports/CSV 53. All 39 PHP files pass `php -l`; the JavaScript passes `node --check`; the server log contained no PHP warnings or errors.
Also checked in a real headless Chromium at 1280px and 390px wide: every main page for admin and employee loads without console errors or failed requests, and no page scrolls horizontally on mobile (one overflow on the project page was found and fixed).

## Known limitations / not tested
- **Not run on XAMPP itself** (Windows, Apache, phpMyAdmin import). Tested with PHP's built-in server and MariaDB on Linux. The SQL uses only standard InnoDB features, but please perform steps 1–7 above yourself and report anything that differs.
- Not tested with MySQL 8 specifically, nor with HTTPS.
- Not built (beyond the 10 phases): file attachments, internal chat/messaging, sub-tasks, tags, email/SMS notifications, charts, password-reset by email, mobile apps. Passwords are changed by an administrator (Edit employee).
- Screen-reader and keyboard-only accessibility were not formally tested.
- Not claimed to be bug-free: the automated tests cover the listed behaviours, not every possible input.

## Troubleshooting
- **"Something went wrong" page / blank page:** the real error is in `C:\xampp\apache\logs\error.log` (errors are hidden from users on purpose).
- **Access denied for user 'root'** — wrong password in `config/database.php`.
- **Unknown database** — the SQL file was not imported yet (step 3).
- **Port 3306/80 already in use** — stop the other program, or change the port in XAMPP and in `config/database.php`.
- **Links go to the wrong place** — the folder must be inside `htdocs`; the app detects its own URL.
- **Setup page says "not available"** — open it from the same computer using `localhost`.
- **Locked out after failed logins** — wait 15 minutes, or in phpMyAdmin empty the `login_attempts` table.
- **Wrong time/dates** — change `date_default_timezone_set` in `includes/bootstrap.php` (default Asia/Kolkata).
