# BookMyTicket Web + Android + Admin Firebase Sync

All clients use Firebase project `book-my-ticket-35ee6`.

## Run the website locally on Windows

1. Install XAMPP, or install PHP CLI with the cURL extension.
2. Download the repository ZIP from GitHub and extract it to a folder.
3. Double-click `start-local.bat`. It starts PHP's built-in web server and opens the site, usually at `http://localhost:8000`; keep the command window open while presenting.

The launcher finds PHP from `PATH`, a nearby XAMPP installation, or `C:\xampp`; set `BMT_PHP_EXE` if PHP is installed elsewhere. It uses PHP's built-in server, so you do not need to copy the project into `htdocs` or start Apache/MySQL for normal website pages. Firebase sign-in, bookings, movie data, and location features require an internet connection. SQL reports and sync require the additional setup described below.

## Canonical collections
- `Users` — users/admin role
- `Movies` / `movies` — catalogue
- `theatres` / `Theatres` / `cinemas` — theatres
- `showtimes` / `Showtimes` / `shows` / `Shows` — show data
- `seatLocks` — shared real-time seat state
- `bookingticket_app_web` — shared booking history for Web + Android + Admin
- `Payments` / `payments` — payment records

## Booking status
- `CONFIRMED` — active paid booking
- `COMPLETED` — show finished
- `CANCELLED` — cancelled booking retained in history

## Seat status
- `locked` — temporary 5-minute selection lock
- `booked` — permanently reserved until cancellation
- `cancelled` — free/reusable seat marker

## Deploy rules + indexes
From this folder:

```bash
firebase login
firebase use book-my-ticket-35ee6
firebase deploy --only firestore:rules,firestore:indexes
```

The composite indexes are project-wide. Web and Android share them automatically because they use the same Firestore database.

## Local MySQL mirror (XAMPP)

BookMyTicket keeps Firebase as the live Web/Android backend and maintains a local MariaDB mirror for SQL reports and selected SQL edits. The sync worker copies Firestore documents into `bookmyticket_sync_v2.sync_documents`; SQL views expose common records as `sql_users`, `sql_movies`, `sql_theatres`, `sql_showtimes`, and `sql_bookings`. Firebase Authentication user metadata is copied into `firebase_auth_users` and included in `sql_users`.

### First-time setup

1. In phpMyAdmin, import `sync/schema.sql`. It creates a separate `bookmyticket_sync_v2` database and does not change the existing DataDoctor or other databases.
2. Run `npm install` inside the `sync` folder.
3. Copy `sync/.env.example` to `sync/.env`.
4. Create a Firebase service-account key for project `book-my-ticket-35ee6`. Save the JSON outside `htdocs`, for example `C:/xampp/secure/bookmyticket-firebase-service-account.json`, then set `FIREBASE_SERVICE_ACCOUNT_PATH` in `sync/.env` to that file.
5. If your XAMPP MariaDB login differs from the defaults, either change the `BMT_SQL_*` values in `sync/.env` and `config/sql.local.php`, or create `config/sql.local.php` from `config/sql.local.example.php` and set its local-only credentials.
6. Open the site through `http://localhost/Bookmyticket_web`. The sync dashboard is at `http://localhost/Bookmyticket_web/admin/sql-sync.php`; click **Start Sync Worker** there when you want to start or check the worker.

The worker does an initial catch-up scan, listens for Firestore changes, and polls the MySQL outbox for SQL edits. If MySQL is unavailable, the website continues using Firebase. The worker retries; when MySQL returns, it scans the current Firestore documents and reconciles missed changes. MySQL edits to movies, theatres, and showtimes are sent back only if the Firestore document has not changed since that SQL copy was read. On a conflict, Firebase's latest document is kept and the conflict is shown in the dashboard. Other Firestore collections, including profiles, bookings, seat locks, and any inbox collection, are mirrored into SQL for viewing; SQL write-back to those collections is disabled by default so it cannot bypass account, booking, or seat-lock rules.

Firebase Auth metadata such as UID, email, `emailVerified`, display name, disabled status, creation time, last sign-in time, and provider names is copied into SQL during catch-up scans. This Auth metadata is read-only from SQL and is refreshed during startup and periodic rescans (15 minutes by default). Passwords and Firebase Auth credentials are never copied. Verification and account changes must continue through Firebase Auth.

SQL edits to mirrored JSON documents are queued by MariaDB triggers. The dashboard's **Recent sync activity** report shows Firebase-to-MySQL additions, updates, and deletions; MySQL-to-Firebase sends; conflicts; protected edits; errors; and a summary of each scan. It refreshes while the dashboard is open without starting the worker automatically. The worker creates the activity table on startup, including for databases created before activity reporting was added; the Start button also upgrades an older already-running worker so it begins recording activity. The report retains at most 5,000 events for up to 30 days. You can inspect and edit mirrored JSON in the dashboard or query the SQL views in phpMyAdmin.

### Render deployment boundary

The Render web container can connect to MySQL when `BMT_SQL_HOST`, `BMT_SQL_PORT`, `BMT_SQL_DATABASE`, `BMT_SQL_USER`, and `BMT_SQL_PASSWORD` point to a reachable remote database. The XAMPP database on a development computer is not reachable from Render. The current SQL sync worker is Windows/PowerShell-based and its start endpoint only accepts local requests, so deploying the website does not deploy or run that worker; Firebase remains the live booking backend until a remote SQL host and a Render-compatible worker are configured.

### Latest-first booking queries

The SQL view exposes `booking_created_at` and `booking_created_at_ms`. Run this query in phpMyAdmin's SQL tab to return the newest bookings first:

```sql
SELECT booking_id, user_email, movie_title, theatre_name, booking_created_at,
       show_date, show_time, total_price, status
FROM sql_bookings
ORDER BY booking_created_at_ms DESC, updated_at DESC;
```

Firestore collections do not have a permanent document order. To query bookings newest-first with the Firebase Admin SDK:

```js
const snapshot = await db.collection('bookingticket_app_web')
  .orderBy('createdAt', 'desc')
  .get();
```

Firebase user/Auth report query:

```sql
SELECT firebase_uid, full_name, email, role, email_verified, disabled,
       auth_created_at, last_sign_in_time
FROM sql_users
ORDER BY auth_created_at DESC;
```

### Worker controls

- Start manually: `powershell -ExecutionPolicy Bypass -File sync/start-worker.ps1`
- Stop: `powershell -ExecutionPolicy Bypass -File sync/stop-worker.ps1`
- Run a one-time catch-up: `npm run sync:once` from `sync`
- View output: `sync/worker.log` and `sync/worker-error.log`

The private service-account key is never stored in the repository or served to the browser. The Admin SDK has privileged Firestore access, so keep the worker and its credential file on the local machine. The current design keeps booking and seat-lock code in Firebase; SQL edits to those records bypass the booking flow's seat transaction and can create inconsistent seat state. Use SQL edits for controlled data and reporting, and make booking changes through the existing site.

## Sign-in sessions and cookie choices

Verified Firebase sign-ins are exchanged for a server-side PHP session. The session identifier is HttpOnly, SameSite=Lax, scoped to this site, and expires after eight hours of inactivity; Firebase remains the source of truth for authentication and account verification. Sign out clears both Firebase Auth and the PHP session.

The shared footer presents a fixed cookie notice without a settings button. Visitors can accept all cookies or allow necessary cookies only; the selection is recorded for 180 days. Essential session and consent cookies remain active, while optional preference and analytics cookies are not currently used. See `cookie-policy.php` for details.

### Website password reset

The password reset email can open `reset_password.php`, where the user verifies the Firebase action code and chooses a new password. To use this page as the email link destination, set the Password reset template's custom action URL in Firebase Authentication to `https://<your-site-domain>/reset_password.php` and add that domain to Firebase Authentication's authorized domains. The site must be reachable over HTTPS from the device opening the email. For local desktop testing, use `http://localhost/Bookmyticket_web/reset_password.php`; `localhost` on a phone points to the phone itself, not the development computer. After a successful reset, the user is returned to the site's login page.
