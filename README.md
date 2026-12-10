# RECREO

RECREO is a fixed-price buying and selling marketplace for the Western
Mindanao State University community. The application is split into a React
frontend and a Laravel REST API.

For complete academic project documentation—including overview, business rules,
EERD, 3NF relational schema, data dictionary, SQL views, least-privilege DB
setup, and user manual—see [docs/FINAL_DOCUMENTATION.md](docs/FINAL_DOCUMENTATION.md).

## Requirements

- Node.js 20.19+ or 22.12+
- XAMPP with PHP 8.3+, MySQL-compatible database service, and PDO MySQL enabled
- Composer 2

## Local setup

1. Start XAMPP Control Panel and start its database service. Open
   `http://localhost/phpmyadmin`, import `backend/database/mysql_schema.sql`,
   and use the local XAMPP MySQL-compatible service. The script creates the
   `recreo` database and is for a fresh database; do not import it over an
   existing database. For production or least-privilege local setups, apply
   `backend/database/sql/security/mysql_least_privilege_users.sql` (after
   updating the placeholder passwords) so the application connects as the
   restricted `recreo_app` user (`SELECT, INSERT, UPDATE, DELETE` on
   `recreo.*` only) instead of `root`. Copy `backend/.env.example` to
   `backend/.env`; default XAMPP installations use `127.0.0.1:3306` (default
   `root` with blank password for quick local setup, or `recreo_app` for
   least privilege). Do not commit `backend/.env`.
2. Add XAMPP's `php` directory (usually `C:\xampp\php`) to your terminal's
   PATH, then from `backend` run:
   ```powershell
   composer install
   php artisan key:generate
   ```
3. From `frontend`, run `npm install`. For local development, copy
   `.env.example` to `.env.local` and change `VITE_API_PROXY_TARGET` only if
   Laravel is not running at `http://127.0.0.1:8000`.
4. In a PowerShell backend terminal, start the API with `.\serve.ps1`.
   This enables PHP CLI OPcache for the Laravel development server when the
   active PHP installation includes `php_opcache.dll`, avoiding repeated PHP
   compilation on API requests. `composer run dev` uses this optimized server
   on Windows as well. Restart the server after changing `.env` values.
5. In another terminal, start the frontend with
   `npm run dev -- --host 127.0.0.1`.
6. In another backend terminal, run `php artisan schedule:work` so expired
   seller unlock requests are processed automatically.
7. Open the Vite URL and visit `/health` to check the API and MySQL connection.
   That frontend status page calls `/api/health`, which checks MySQL. The
   backend `/health` URL is a lightweight application liveness probe for
   monitors and does not open a database connection. In production, run
   `php artisan optimize` during deployment and configure Laravel's scheduler
   to run `schedule:run` every minute.

## Production configuration (Phase 12, Step 1)

`backend/.env.example` is for local development; its debug, database, mail, and
storage settings are not production defaults. Set production values through the
hosting platform's environment or secret manager, and never commit real
credentials.

- Set `APP_ENV=production`, `APP_DEBUG=false`, a persistent `APP_KEY`, and
  `APP_URL` to the HTTPS API origin. Generate the key once for the deployment
  and preserve it; replacing it can invalidate encrypted sessions and data.
- For the Sanctum session-based SPA, serve the frontend and API from the same
  registrable domain. Set `FRONTEND_URL` to the exact allowed HTTPS frontend
  origin or comma-separated origins, and list the matching frontend hostnames
  in `SANCTUM_STATEFUL_DOMAINS` without schemes. The first `FRONTEND_URL` origin
  receives email verification and password-reset links. Set
  `SESSION_SECURE_COOKIE=true`; configure `SESSION_DOMAIN` for the shared
  parent domain only when the frontend and API use different subdomains.
- Set `VITE_API_BASE_URL` to the HTTPS API origin before building the frontend.
  Vite embeds this value in the client bundle, so it must not contain secrets.
- Use a dedicated production database and a restricted database account.
  Configure a real mail transport and sender address; `MAIL_MAILER=log` only
  writes email contents to application logs.
- Configure `LISTING_IMAGE_DISK` to use persistent storage that can serve
  listing images. COR files are stored separately on Laravel's private `local`
  disk and are served through authorized endpoints; keep that storage private
  and persistent as well.

The application does not choose a hosting provider or production domains.
After setting deployment environment variables, cache Laravel's configuration
for production and rebuild the frontend with its production API URL.

## Storage, backups, and operations (Phase 12, Step 2)

- Persist both listing images and private COR documents outside ephemeral
  application storage. `LISTING_IMAGE_DISK` selects the listing-image disk;
  COR documents always use Laravel's private `local` disk and must remain
  inaccessible through public URLs. If deploying multiple application
  instances, use shared persistent storage for COR documents and ensure every
  instance can serve the configured listing-image URLs.
- Back up the production database and both file stores on a schedule suited to
  the data-loss tolerance. Database records reference uploaded files, so retain
  a coordinated backup or a recoverable storage history. Encrypt backups,
  restrict access, set retention, and periodically test a restore into an
  isolated environment. Verify restored COR documents remain private and
  accessible to authorized users.
- The scheduler expires unanswered seller unlock requests every minute and
  checks meetup and unread-message reminders every 15 minutes. Configure one
  reliable scheduler invocation per minute using
  `php artisan schedule:run` (or a persistent `php artisan schedule:work`
  process). The task uses `withoutOverlapping`; if multiple instances may run
  the scheduler, configure a shared cache/lock store for all of them. The
  application includes database cache and lock tables; a single instance can
  also use a persistent local cache store. For multiple application instances,
  use a shared session store (the database `sessions` table is included) or
  otherwise ensure sessions are available to every instance.
- Current mail notifications run synchronously; the application does not
  currently require a queue worker for mail or in-app notifications. If queued
  jobs are introduced or `QUEUE_CONNECTION` is changed from `sync`, configure
  and monitor a worker, provision the selected queue tables/backend, and
  monitor failed jobs.
- Configure logs to be writable and retained or shipped to the hosting
  platform's log service. Use rotation/retention appropriate to the
  deployment, restrict log access, and avoid logging credentials or COR
  contents. The `/health` endpoint checks database connectivity only; it does
  not verify mail delivery, file storage, backups, or scheduler execution.

## Release smoke tests (Phase 12, Step 3)

Before a release, run the PHP formatter check from `backend`, plus
`npm run lint` and `npm run build` from `frontend`. On the
deployment's allowed frontend origin, smoke-test `/health`, public marketplace
loading, sign-in and registration form labels, the guest redirect from
`/notifications`, and the marketplace at a mobile viewport. Confirm there are
no CORS or uncaught browser errors.

Use dedicated staging accounts to check email verification, COR submission and
admin review, listing photo upload and serving, messaging, a completed
buyer/seller transaction and reviews, notification read actions, and
transaction-dispute resolution. Confirm the scheduled unlock-expiry task runs
and that file/database backups can be restored. Do not use real student
accounts or COR documents for release testing.

Authenticated browser checks and restore tests require a provisioned staging
environment; complete them before a production launch. The backend PHPUnit
suite loads `database/mysql_schema.sql` into the isolated `recreo_test` database
and does not use Laravel migrations. Never point the test harness at the real
`recreo` database.

## Database schema (Phase 2)

The schema includes students and admins, academic years and COR verifications,
categories, listings and images, private conversations and messages, purchase
transactions and event history, reviews, reports, notifications, and audit
logs. It stores only fixed-price listings; there are no trading or offer
tables. Active transactions have a unique listing claim, academic year dates
are protected against overlap, and completed/cancelled history is retained
through restrictive foreign keys.
The configured seller unlock-response window is stored in
`platform_settings` and defaults to 24 hours.

`backend/database/mysql_schema.sql` is the MySQL schema. It creates the tables,
indexes, foreign keys, `CHECK` constraints, integrity triggers, reporting views,
and default platform settings.
Import it into MySQL, then configure the `DB_*` values in `backend/.env`. PHP
migrations are not used; database changes use SQL files. The default seeder
does not create sample users.

For an existing database using a single hierarchical `categories` table, run
`backend/database/sql/migrations/split_categories_and_subcategories.sql` once
to move subcategories to their own table while preserving listing references.
For an existing listings table, back it up and run
`backend/database/sql/migrations/add_listing_quantity.sql` once to add stock
counts; existing sold listings are set to zero remaining units.
For an existing listings table, back it up and run
`backend/database/sql/migrations/add_listing_subcategory_category_fk.sql`
once to enforce that each listing's subcategory belongs to its category
(fresh installs already include this in `mysql_schema.sql`).

## Authentication and student verification (Phase 3)

The SQL setup file already includes the student email-verification columns.
For an existing database with earlier schema, back it up and run
`backend/database/mysql_remove_student_id_number.sql` once to remove the old
student ID column. Student
registration currently accepts the `WMSU_EMAIL_DOMAIN` value from `backend/.env` (default
`wmsu.edu.ph`). Confirm the official student email domain before production.
COR uploads are limited by `COR_MAX_FILE_SIZE_KILOBYTES` (default 10 MB) and
are stored on Laravel's private `local` disk, not in the public web directory.
Set the PHP `upload_max_filesize` to at least `10M` and `post_max_size` to at
least `12M` so PHP accepts uploads within the application limit.
New account and reset passwords must be at least 8 characters and contain
letters and numbers only.

Browser authentication uses Sanctum's session cookies. Frontend requests first
fetch `/sanctum/csrf-cookie`, then send credentialed requests to the API. New
accounts receive a six-digit email verification code that expires after 10
minutes. Codes are stored hashed, allow up to five attempts, and can be resent
from the verification screen. Password resets also use email.

To send codes to Gmail, set the backend mail settings in `backend/.env`:
`MAIL_MAILER=smtp`, `MAIL_SCHEME=smtp`, `MAIL_HOST=smtp.gmail.com`,
`MAIL_PORT=587`, `MAIL_USERNAME` to the sending Gmail address,
`MAIL_PASSWORD` to its Google app password, and `MAIL_FROM_ADDRESS` to the same
address. Keep the app password private and out of Git. Google requires an app
password for this SMTP sign-in; create one from the sending account's Google
Account security settings. `MAIL_MAILER=log` writes message contents to the
Laravel log instead of delivering them.

Create the initial administrator from the backend terminal with
`php artisan recreo:bootstrap-super-admin`. The command prompts for
the account email and password; it cannot be called through the public API.
Verification review endpoints require an active verification administrator or
Super Admin session. COR submission is unavailable until an academic year is
marked current; a Super Admin configures academic years from the Phase 4
dashboard.

The API registration/login, email verification, password reset, COR upload and
history, private document access, and admin review endpoints are under
`/api/auth`. Review outcomes are recorded in verification history, notifications,
and audit logs.

## Admin dashboard (Phase 4)

After signing in with an active administrator account, open `/admin` (also
linked from the account page). Verification Admins can view the admin overview
and review pending COR submissions. Super Admins can also configure academic
years and categories, manage student account statuses and administrators,
resolve reports, and inspect audit logs. Super Admin operations are enforced
by server-side role middleware, not only hidden in the interface.

Create the initial Super Admin with
`php artisan recreo:bootstrap-super-admin` when no active Super Admin
exists. Existing Super Admins can create Verification Admin accounts and
transfer the Super Admin role; transfer keeps a single active Super Admin.
Academic-year date overlaps and deleting categories/years with dependent data
are rejected.

## Marketplace and listings (Phase 5)

Open `/marketplace` to browse available fixed-price listings. Verified students
can create and manage listings from `/my-listings`; publishing and relisting
require an active account, a verified WMSU email, and an approved COR for the
current academic year. Listings require a leaf category, a positive PHP price,
a condition rating from 1 (Very good) to 4 (Poor), and 1–12 actual product photos
(JPG, PNG, or WebP; up to 5 MB each). Sellers can edit or archive available
listings. Archiving preserves the listing and transaction history; active or
sold listings cannot be edited or removed.
For local PHP uploads, set `upload_max_filesize` to at least `5M` and
`post_max_size` to at least `65M` so a listing with twelve 5 MB photos plus
multipart form data fits within PHP's request limit.

Marketplace categories and subcategories are loaded from SQL in
`mysql_schema.sql`; no PHP database seeder is required. For local development,
create the public image URL link once with `php artisan storage:link`. Listing photos
use `LISTING_IMAGE_DISK=public` by default; production can point this setting at
a configured S3-compatible disk. COR documents continue to use Laravel's
private local disk and are not exposed through listing image storage.

Public listing routes are `GET /api/categories`, `GET /api/listings`, and
`GET /api/listings/{id}`. Session-authenticated listing management is under
`/api/auth/listings`; Super Admins can inspect listings and archive prohibited
items in the dashboard.

## Search and discovery (Phase 6)

The `/marketplace` page supports keyword search, category and subcategory
filters, minimum and maximum PHP price, condition, sorting, and pagination.
`GET /api/listings` accepts `search`, `category_id`, `subcategory_id`,
`min_price`, `max_price`, `condition_rating`, `sort` (`newest`, `price_asc`,
or `price_desc`), and `page`. Selecting a parent category includes its
subcategories; selecting a subcategory narrows the results further. Results
are limited to 12 per page and include pagination metadata alongside the
`listings` array. Available listings are returned, with a completed sale
visible for up to 10 minutes after completion.

Signed-in students can save available listings and named searches. The
marketplace displays popular categories, public campus meetup locations, and
recommendations ranked from saved-search matches, saved-item categories,
selected program, and campus listing popularity. Program matching uses the
program selected at signup; COR review does not independently verify the
student's program. Recommendations exclude the student's own saved items and
listings from users involved in a block.

## Private messaging (Phase 7)

Signed-in students can start a private conversation from an available listing,
view their inbox at `/messages`, and exchange text messages in the thread.
Conversations are shared only with the buyer and listing seller; users cannot
message themselves or access another student's conversation. Starting a
conversation requires an active account and an available listing. Messages are
limited to 2,000 characters, unread messages are marked when opened, and older
history and inbox conversations are cursor-paginated. Students can block a
conversation participant, use quick replies, and receive an unread-message
reminder. When signed in, students do not see listings from users involved in
a block in the marketplace, listing details, favorites, recommendations, or
another seller's public listing section. Blocking disables messaging but does
not cancel or hide an active transaction from its participants.
Sign-in is required to send or read private messages.

## Transaction and meetup coordination (Phase 8)

Buyers can start a fixed-price purchase request from a listing conversation.
The listing is reserved while the request is active. Buyer and seller propose
or confirm the same future meetup date, time, and public location before the
listing is locked for handoff. Both participants must confirm completion before
the listing is marked sold; either can cancel before completion, which releases
the listing. Transaction activity is retained for participants. Meetup
reminders are sent 24 hours and 2 hours before the scheduled time. Participants
can record a payment method and each confirm payment status. RECREO coordinates
the exchange but does not process or guarantee payment. Disputes and the
configurable seller-unlock response workflow are handled in Phase 9.

## Disputes and seller unlock requests (Phase 9)

After a meetup is arranged, a seller can request to release the listing. The
buyer can decline and keep the meetup, or accept to cancel and release the
listing. If the buyer does not respond before the configured deadline, the
scheduled task cancels the transaction and releases the listing. Sellers
cannot bypass this response window by directly cancelling an arranged meetup;
buyers can still cancel before completion.

Either participant can report a problem with an arranged meetup. The transaction
and listing remain reserved while it is under Super Admin review. A Super Admin
can resume the meetup arrangement or cancel the transaction and release the
listing; dismissed disputes resume the meetup. Dispute activity is retained in
the transaction history and the report queue.

The seller unlock response window defaults to 24 hours. Super Admins can update
it in `/admin` under Platform settings; valid values are 1-168 hours. Changing
the setting affects new requests only. The Laravel scheduler must run every
minute for unanswered requests to expire automatically.

## Reviews and ratings (Phase 10)

After a transaction is completed, each participant can submit one 1–5 star
review of the other participant, with an optional comment up to 1,000
characters. Reviews cannot be edited or submitted for cancelled, disputed, or
active transactions. Participants can view both reviews on the completed
transaction. Marketplace listings display the seller's average rating and
review count; sellers with no reviews are identified as not yet rated. Public
seller profiles also show current student verification, completed sales and
purchases, cancellations, repeat-seller status, and visible reviews.

## Student notifications (Phase 11)

Signed-in students can view their in-app notifications at `/notifications`,
open related messages, transactions, or account details, mark items read, and
mark all notifications read. The inbox is cursor-paginated and displays the
unread count. New messages, transaction updates, received reviews, and COR
review decisions create notifications. The notification APIs require an active
account and only expose or update that account's notifications. Transaction
events, new reports, and COR submissions also send email alerts to the
appropriate transaction participant or active admins. Email content avoids
including COR documents, report evidence, private notes, or MFA secrets.

## Security and operations

Admin MFA is deferred to the final phase and is not required for sign-in.
Nullable MFA schema fields are present but no enrollment or verification flow
is active. Enable the PHP GD extension in backend runtimes: uploaded
listing photos are decoded and re-encoded as JPEG, which strips metadata and
enforces an 8,192-pixel side limit and a 16-megapixel limit. Keep the `local`
storage disk private; COR documents and report evidence are available only
through authorized API endpoints. Meetup-dispute evidence is available to both
transaction participants and authorized admins; unrelated students cannot
retrieve it.

GitHub Actions runs the backend suite against an isolated MySQL `recreo_test`
service, checks PHP formatting, and runs frontend lint and production build.
It also runs the Playwright public landing-page smoke test. The test schema
loader refuses to connect to any database other than `recreo_test`.

For an existing database, back it up and compare its schema with
`backend/database/mysql_schema.sql` before deploying. SQL upgrade files are
provided for security and moderation, meetup safety, payment and handoff,
communication safety, trust moderation, campus discovery, and reported listing
content removal in
`backend/database/mysql_phase_*_upgrade.sql`. Apply only the upgrades the
database needs, in that order. Some upgrades overlap intentionally and check
for existing schema objects. Fresh installs should use
`backend/database/mysql_schema.sql`; do not import it over an existing database.

Run the release smoke checks from PowerShell after deploying the frontend and
API:

```powershell
$env:FRONTEND_URL = 'https://market.example.edu'
$env:API_URL = 'https://api.example.edu'
./scripts/smoke-test.ps1
```

The scheduler must run every minute for seller unlock expirations and meetup
reminders. Check both commands in staging with test data; do not use production
records for a manual smoke test.

## Tests

- Frontend: `npm run lint` and `npm run build` (from `frontend`)
- Backend PHPUnit: `php artisan test --compact` from `backend` after configuring
  a MySQL `recreo_test` database and enabling GD.
