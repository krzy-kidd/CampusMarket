# RECREO — Campus Marketplace System Documentation

**Course:** CC104 — Information Management (Individual Project Final Defense)  
**System Name:** RECREO (WMSU Campus Marketplace)  
**Target Community:** Western Mindanao State University (WMSU)  
**Database Engine:** MySQL 8.0+ / MariaDB 10.4+ (`recreo`)  
**Stack:** React 19 + Vite 8 (Frontend) · Laravel 13 / PHP 8.4 (REST API) · MySQL / InnoDB (Database)

---

## 1. Project Overview

**RECREO** is a student-exclusive, fixed-price online buying and selling marketplace built for the **Western Mindanao State University (WMSU)** community. It enables verified WMSU students to list items at fixed PHP prices, discover campus essentials, communicate privately with buyers and sellers, coordinate meetups at approved campus locations, confirm handoffs and peer-to-peer payments, and submit reviews or moderation reports.

### Core Scope & Boundaries

- **Fixed-price buying and selling only:** Every listing carries a fixed PHP price (`price > 0`). Trading, bartering, counteroffers, and bidding are explicitly excluded from the database schema, API, and UI.
- **WMSU student exclusivity:** Registration enforces the configured institutional email domain (`@wmsu.edu.ph`), 6-digit email verification, and annual **Certificate of Registration (COR)** approval for the current academic year before students can create listings, start conversations, or initiate purchases.
- **Peer-to-peer campus meetup workflow:** Payment is handled directly between students (cash, bank transfer, or e-wallet) during or after a campus meetup. RECREO coordinates the transaction state, records mutual confirmations, and handles disputes, without acting as an escrow or payment processor.
- **Privacy and moderation:** COR documents and report/dispute evidence are stored on Laravel's private `local` disk and served strictly through authorized, role-checked endpoints.

### System Architecture

| Layer | Technology | Responsibility |
| --- | --- | --- |
| Presentation | React 19, React Router 7, Vite 8, CSS | Responsive student storefront, messaging, transaction tracker, and role-scoped admin dashboard |
| Application / API | PHP 8.4, Laravel 13, Sanctum (cookie sessions) | Validation, RBAC middleware, atomic DB transactions, private file streaming, scheduled tasks |
| Persistence | MySQL / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`) | 35 normalized tables (27 domain + 8 framework), 4 reporting views, 12 integrity triggers, `CHECK` & `FK` constraints |

---

## 2. Business Rules

1. **BR-01 (Institutional Membership):** Every user registers with a unique institutional email ending in `@wmsu.edu.ph` and a BCrypt-hashed password (`8+` alphanumeric characters).
2. **BR-02 (Annual COR Verification):** A student may submit one COR verification record per `academic_year`, tracked across one or more `verification_attempts`. Publishing listings, starting new conversations, and initiating purchases require an active account, verified email, and an `approved` verification for the single `is_current = 1` academic year.
3. **BR-03 (Non-Overlapping Single Current Academic Year):** Academic years cannot have reversed (`start_date > end_date`) or overlapping date ranges, and at most one academic year may have `is_current = 1` at a time (enforced via generated unique guard column `current_year_guard` and triggers).
4. **BR-04 (Role-Based Access Control & Single Active Super Admin):** Users may hold an optional `admins` subtype record with role `verification_admin` or `super_admin`. Only one active `super_admin` is permitted at any time (enforced via `active_super_admin_guard`). Verification Admins review COR submissions, reports, disputes, reviews, and listings; only the Super Admin manages admins, students, categories, academic years, campus meetup locations, platform settings, and audit logs.
5. **BR-05 (Fixed-Price Listings & Stock Integrity):** Listings belong to one seller, one category, and an optional subcategory, have `price > 0`, `condition_rating` between `1` (Very good) and `4` (Poor), and `1–12` photos. Available or reserved listings require `quantity_available > 0` (unless `sold` or `archived`).
6. **BR-06 (Single Active Transaction Claim per Listing):** At most one active transaction (`pending_agreement`, `meetup_arranged`, or `disputed`) may claim a listing at a time, enforced by `transactions.active_listing_id UNIQUE` and database triggers. Completed or cancelled transactions release `active_listing_id` (`NULL`).
7. **BR-07 (Mutual Meetup, Payment & Completion Confirmation):** Moving a transaction to `meetup_arranged` requires both buyer and seller to confirm the same future meetup date, time, and location (referencing an approved `campus_locations` spot or custom campus note). Completing a transaction requires mutual confirmation of `payment_method`, payment status, and handoff completion.
8. **BR-08 (Seller Unlock & Cancellation Rules):** Once a meetup is arranged, a seller cannot unilaterally cancel; they must submit an unlock request (`seller_unlock_requested_at`) with a configurable response window (`platform_settings.seller_unlock_response_hours`, default `24`). Unanswered requests auto-expire via the Laravel scheduler (`ExpireSellerUnlockRequests`).
9. **BR-09 (Disputes, Reports & Evidence Privacy):** Either participant may dispute an arranged meetup (`disputed` status), pausing completion while preserving the listing claim until a Super Admin resumes or cancels the transaction. Students may also report listings or users with whom they share a transaction; report evidence is private to authorized participants and admins.
10. **BR-10 (Post-Completion Reviews & Account Risk Indicators):** After a transaction reaches `completed`, each participant may submit one `1–5` star review of the other participant (`reviewer_id <> reviewed_user_id`). Public profiles and listing cards compute an objective account risk indicator (`clear`, `caution`, `high`) without exposing reporter identities.
11. **BR-11 (User Blocking & Private Messaging):** Conversations link a distinct `buyer_id` and `seller_id` for a listing (`buyer_id <> seller_id`). Only conversation participants may send messages. Users in a `user_blocks` relationship cannot message each other or see each other's public marketplace listings, while active transactions remain visible to participants.

---

## 3. Conceptual Data Model (EERD)

The Extended Entity-Relationship Diagram (EERD) captures:
- **Supertype / Subtype Hierarchy:** `users` acts as the account supertype; `admins` is an optional specialization/subtype (`1:0..1` via `admins.user_id UNIQUE`) distinguishing `verification_admin` and `super_admin` privileges.
- **Associative (Junction) Entities:** `listing_favorites` (`users` M:N `listings`), `user_blocks` (recursive `users` M:N `users`), and `transaction_history_hides` (`users` M:N `transactions`).
- **Audit & History Entities:** `verification_attempts`, `transaction_events`, `listing_moderation_history`, `review_moderation_history`, and `audit_logs`.

```mermaid
erDiagram
    users ||--o| admins : "specializes as (1:0..1)"
    users ||--o{ verifications : "submits"
    academic_years ||--o{ verifications : "governs"
    verifications ||--o{ verification_attempts : "tracks attempts"
    users ||--o{ listings : "sells"
    categories ||--o{ subcategories : "contains"
    categories ||--o{ listings : "classifies"
    subcategories ||--o{ listings : "sub-classifies"
    listings ||--o{ listing_images : "has photos"
    users ||--o{ listing_favorites : "bookmarks"
    listings ||--o{ listing_favorites : "bookmarked in"
    users ||--o{ saved_searches : "saves"
    users ||--o{ user_blocks : "blocks (blocker)"
    users ||--o{ user_blocks : "blocked by"
    listings ||--o{ conversations : "discusses"
    users ||--o{ conversations : "buys in"
    users ||--o{ conversations : "sells in"
    conversations ||--o{ messages : "contains"
    transactions |o--o| conversations : "linked to"
    listings ||--o{ transactions : "traded in"
    campus_locations ||--o{ transactions : "meetup spot"
    transactions ||--o{ transaction_events : "logs"
    transactions ||--o{ transaction_history_hides : "hidden in"
    users ||--o{ transaction_history_hides : "hides"
    transactions ||--o{ reviews : "receives"
    users ||--o{ reports : "files / reported"
    listings ||--o{ reports : "reported in"
    transactions ||--o{ reports : "disputed in"
    users ||--o{ notifications : "receives"
    users ||--o{ admin_notices : "sends / receives"
    admins ||--o{ audit_logs : "records"
    admins ||--o{ listing_moderation_history : "moderates"
    admins ||--o{ review_moderation_history : "moderates"
    admins ||--o{ platform_settings : "updates"
```

Rendered EER diagram (printable deliverable): ![RECREO Extended ER Diagram](recreo_eerd.svg)

### Cardinality Summary

- `users (1) — (0..1) admins`: Optional subtype for administrative accounts.
- `users (1) — (0..*) verifications` and `academic_years (1) — (0..*) verifications`: Compound uniqueness `(user_id, academic_year_id)` ensures one verification record per student per academic year, while `verifications (1) — (1..*) verification_attempts` preserves resubmission history.
- `categories (1) — (0..*) subcategories` and `categories (1) — (0..*) listings`: Hierarchical product classification.
- `listings (1) — (0..*) transactions`: Historical transactions are retained; `active_listing_id UNIQUE` enforces `0..1` active transaction per listing.
- `users (M) — (N) listings` via `listing_favorites`, `users (M) — (N) users` via `user_blocks`, and `users (M) — (N) transactions` via `transaction_history_hides`.

---

## 4. Logical Design & Normalization (3NF)

### Relational Schema (Domain Tables)

Primary keys are **bolded** (`PK`), foreign keys are marked `(FK)`, and unique keys are marked `(UQ)`.

1. **users**(**id**, first_name, last_name, email `(UQ)`, email_verified_at, profile_photo_path, email_verification_code_hash, email_verification_code_expires_at, email_verification_code_attempts, password, college, course, year_level, section, account_status, remember_token, notification_preferences, single_device_session, created_at, updated_at)
2. **admins**(**id**, user_id `(FK, UQ)`, role, account_status, mfa_secret, mfa_recovery_codes, mfa_enabled_at, active_super_admin_guard `(UQ)`, created_at, updated_at)
3. **academic_years**(**id**, academic_year `(UQ)`, start_date, end_date, is_current, current_year_guard `(UQ)`, created_at, updated_at)
4. **verifications**(**id**, user_id `(FK)`, academic_year_id `(FK)`, cor_file_path, submission_status, submitted_at, reviewed_at, reviewed_by `(FK)`, current_attempt_id `(FK, UQ)`, rejection_reason, admin_notes, created_at, updated_at) — `UQ(user_id, academic_year_id)`
5. **verification_attempts**(**id**, verification_id `(FK)`, user_id `(FK)`, academic_year_id `(FK)`, attempt_number, cor_file_path, submission_status, submitted_at, reviewed_at, reviewed_by `(FK)`, rejection_reason, admin_notes, created_at, updated_at) — `UQ(verification_id, attempt_number)`
6. **categories**(**id**, category_name `(UQ)`, description, created_at, updated_at)
7. **subcategories**(**id**, category_id `(FK)`, subcategory_name, description, created_at, updated_at) — `UQ(category_id, subcategory_name)`
8. **listings**(**id**, seller_id `(FK)`, category_id `(FK)`, subcategory_id `(FK)`, title, description, price, quantity_available, condition_rating, listing_status, admin_moderation_reason, admin_moderated_at, admin_moderated_by `(FK)`, admin_content_deleted_at, admin_content_deletion_started_at, admin_report_review_hidden_at, created_at, updated_at)
9. **listing_images**(**id**, listing_id `(FK)`, image_url, position, created_at)
10. **listing_moderation_history**(**id**, listing_id `(FK)`, admin_id `(FK)`, action, reason, created_at)
11. **listing_favorites**(**user_id** `(FK)`, **listing_id** `(FK)`, created_at)
12. **saved_searches**(**id**, user_id `(FK)`, name, search_term, category_id `(FK)`, subcategory_id `(FK)`, min_price, max_price, condition_rating, sort, created_at, updated_at) — `UQ(user_id, name)`
13. **campus_locations**(**id**, name `(UQ)`, zone, description, is_active, created_at, updated_at)
14. **transactions**(**id**, listing_id `(FK)`, active_listing_id `(FK, UQ)`, buyer_id `(FK)`, seller_id `(FK)`, agreed_price, idempotency_key `(UQ)`, transaction_status, meetup_date, meetup_time, meetup_location, meetup_location_id `(FK)`, meetup_reminder_24h_sent_at, meetup_reminder_2h_sent_at, buyer_meetup_confirmed_at, seller_meetup_confirmed_at, buyer_completion_confirmed_at, seller_completion_confirmed_at, payment_method, buyer_payment_method_confirmed_at, seller_payment_method_confirmed_at, buyer_payment_confirmed_at, seller_payment_confirmed_at, seller_unlock_requested_at, buyer_unlock_response_deadline, cancellation_reason, cancellation_requested_by `(FK)`, cancellation_requested_at, cancellation_request_reason, cancelled_at, disputed_at, completed_at, created_at, updated_at)
15. **transaction_events**(**id**, transaction_id `(FK)`, actor_id `(FK)`, event_type, event_description, created_at)
16. **transaction_history_hides**(**id**, user_id `(FK)`, transaction_id `(FK)`, created_at, updated_at) — `UQ(user_id, transaction_id)`
17. **user_blocks**(**blocker_id** `(FK)`, **blocked_user_id** `(FK)`, created_at)
18. **conversations**(**id**, listing_id `(FK)`, buyer_id `(FK)`, seller_id `(FK)`, transaction_id `(FK, UQ)`, created_at, updated_at) — `UQ(listing_id, buyer_id, seller_id)`
19. **messages**(**id**, conversation_id `(FK)`, sender_id `(FK)`, message_text, sent_at, read_at)
20. **message_reminder_sends**(**id**, user_id `(FK)`, conversation_id `(FK)`, message_id `(FK)`, sent_at) — `UQ(user_id, conversation_id, message_id)`
21. **reviews**(**id**, transaction_id `(FK)`, reviewer_id `(FK)`, reviewed_user_id `(FK)`, rating, comment, moderation_status, moderated_by `(FK)`, moderation_reason, moderated_at, created_at) — `UQ(transaction_id, reviewer_id)`
22. **review_moderation_history**(**id**, review_id `(FK)`, admin_id `(FK)`, action, reason, created_at)
23. **reports**(**id**, reporter_id `(FK)`, reported_user_id `(FK)`, listing_id `(FK)`, transaction_id `(FK)`, reason, description, evidence_path, is_transaction_dispute, report_status, resolution_notes, created_at, updated_at)
24. **notifications**(**id**, user_id `(FK)`, notification_type, message, action_url, is_read, read_at, created_at)
25. **admin_notices**(**id**, sender_id `(FK)`, recipient_id `(FK)`, subject, body, created_at)
26. **audit_logs**(**id**, admin_id `(FK)`, action, target_type, target_id, created_at)
27. **platform_settings**(**id**, setting_key `(UQ)`, setting_value, updated_by `(FK)`, created_at, updated_at)

*(Framework infrastructure tables in `mysql_schema.sql`: `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens`.)*

### Normalization Verification (1NF → 2NF → 3NF)

- **First Normal Form (1NF):** Every table has a declared primary key and atomic column values. Multi-valued attributes are decomposed into dedicated child/associative tables: `listing_images` (ordered photos per listing), `verification_attempts` (repeated COR submissions), `transaction_events` (audit timeline), `listing_favorites`, `user_blocks`, and `transaction_history_hides`.
- **Second Normal Form (2NF):** All non-key attributes in tables with composite primary keys (`listing_favorites(user_id, listing_id)` and `user_blocks(blocker_id, blocked_user_id)`) depend on the entire composite key (`created_at` describes when that specific user-listing favorite or user-user block was created). All other tables use single-column surrogate keys (`id`).
- **Third Normal Form (3NF):** Transitive dependencies are eliminated:
  - Category and subcategory names live in `categories` and `subcategories`, referenced via foreign keys from `listings` and `saved_searches`.
  - Campus meetup location metadata (`name`, `zone`, `description`) lives in `campus_locations`, referenced by `transactions.meetup_location_id` (while `transactions.meetup_location` stores a point-in-time snapshot string or custom campus spot so historical records remain accurate if a location is renamed).
  - Administrative role attributes (`role`, `account_status`) live in `admins`, separated from student attributes in `users`.
  - Moderation history (`listing_moderation_history`, `review_moderation_history`) and seller reputation aggregates (`v_seller_reputation_summary`) are separated rather than storing redundant derived totals inside `users` or `listings`.

---

## 5. Complete Data Dictionary

All column definitions below match [backend/database/mysql_schema.sql](file:///c:/Users/Joshua%20Patricio/Documents/CampusTrade/backend/database/mysql_schema.sql) exactly.

### 5.1 `users`
Stores all registered WMSU student and administrator base accounts.

| Column | Type & Size | Null | Default | Constraints | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `BIGINT UNSIGNED` | NO | `AUTO_INCREMENT` | `PK` | Surrogate user ID |
| `first_name` | `VARCHAR(100)` | NO | — | — | User given name |
| `last_name` | `VARCHAR(100)` | NO | — | — | User family name |
| `email` | `VARCHAR(255)` | NO | — | `UNIQUE` | Institutional WMSU email address |
| `email_verified_at` | `TIMESTAMP` | YES | `NULL` | — | Timestamp when email code was verified |
| `profile_photo_path` | `VARCHAR(500)` | YES | `NULL` | — | Relative storage path to avatar photo |
| `email_verification_code_hash` | `VARCHAR(255)` | YES | `NULL` | — | Hashed 6-digit verification code |
| `email_verification_code_expires_at` | `TIMESTAMP` | YES | `NULL` | — | Expiration time of verification code |
| `email_verification_code_attempts` | `TINYINT UNSIGNED` | NO | `0` | — | Failed verification code attempts counter |
| `password` | `VARCHAR(255)` | NO | — | — | BCrypt password hash |
| `college` | `VARCHAR(150)` | YES | `NULL` | — | WMSU college name |
| `course` | `VARCHAR(150)` | YES | `NULL` | — | Degree program / course |
| `year_level` | `VARCHAR(25)` | YES | `NULL` | — | Student year level |
| `section` | `VARCHAR(50)` | YES | `NULL` | — | Student section |
| `account_status` | `ENUM('active','restricted','suspended','deactivated')` | NO | `'active'` | — | Account standing |
| `remember_token` | `VARCHAR(100)` | YES | `NULL` | — | Sanctum/Laravel remember token |
| `notification_preferences` | `JSON` | YES | `NULL` | — | Email/in-app notification toggles |
| `single_device_session` | `TINYINT(1)` | NO | `0` | — | Restricts concurrent sessions when `1` |
| `created_at` | `TIMESTAMP` | YES | `NULL` | `INDEX` | Record creation timestamp |
| `updated_at` | `TIMESTAMP` | YES | `NULL` | — | Record update timestamp |

### 5.2 `admins`
Subtype table identifying Verification Admins and the single active Super Admin.

| Column | Type & Size | Null | Default | Constraints | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `BIGINT UNSIGNED` | NO | `AUTO_INCREMENT` | `PK` | Admin ID |
| `user_id` | `BIGINT UNSIGNED` | NO | — | `UNIQUE`, `FK -> users.id` (`RESTRICT`) | Linked user account |
| `role` | `ENUM('verification_admin','super_admin')` | NO | — | — | Administrative role |
| `account_status` | `ENUM('active','deactivated')` | NO | `'active'` | — | Admin privilege status |
| `mfa_secret` | `TEXT` | YES | `NULL` | — | Reserved encrypted MFA secret |
| `mfa_recovery_codes` | `JSON` | YES | `NULL` | — | Reserved hashed recovery codes |
| `mfa_enabled_at` | `TIMESTAMP` | YES | `NULL` | — | Reserved MFA activation time |
| `active_super_admin_guard` | `TINYINT UNSIGNED` | YES | GENERATED | `UNIQUE` | Evaluates to `1` only for active `super_admin`, enforcing single active Super Admin |
| `created_at` / `updated_at` | `TIMESTAMP` | YES | `NULL` | — | Audit timestamps |

### 5.3 `academic_years`
Stores university academic terms for annual COR verification.

| Column | Type & Size | Null | Default | Constraints | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `BIGINT UNSIGNED` | NO | `AUTO_INCREMENT` | `PK` | Academic year ID |
| `academic_year` | `VARCHAR(20)` | NO | — | `UNIQUE` | Label (e.g., `2026-2027`) |
| `start_date` | `DATE` | NO | — | `CHECK (start_date <= end_date)` | Term start date |
| `end_date` | `DATE` | NO | — | `CHECK (start_date <= end_date)` | Term end date |
| `is_current` | `TINYINT(1)` | NO | `0` | — | Active verification term flag |
| `current_year_guard` | `TINYINT UNSIGNED` | YES | GENERATED | `UNIQUE` | Evaluates to `1` when `is_current = 1`, permitting at most one current year |
| `created_at` / `updated_at` | `TIMESTAMP` | YES | `NULL` | — | Audit timestamps |

### 5.4 `verifications` and `verification_attempts`
Stores one COR verification status record per student per academic year (`verifications`) and full submission attempt history (`verification_attempts`).

- `verifications`: `id` (`PK`), `user_id` (`FK -> users.id`), `academic_year_id` (`FK -> academic_years.id`), `cor_file_path` (`VARCHAR(1024)`), `submission_status` (`ENUM('pending','approved','rejected')`, default `'pending'`), `submitted_at` (`TIMESTAMP`), `reviewed_at` (`TIMESTAMP NULL`), `reviewed_by` (`FK -> users.id NULL`), `current_attempt_id` (`FK -> verification_attempts.id UNIQUE NULL`), `rejection_reason` (`TEXT NULL`), `admin_notes` (`TEXT NULL`), `created_at`, `updated_at`. Unique `(user_id, academic_year_id)`.
- `verification_attempts`: `id` (`PK`), `verification_id` (`FK -> verifications.id`), `user_id` (`FK -> users.id`), `academic_year_id` (`FK -> academic_years.id`), `attempt_number` (`SMALLINT UNSIGNED`), `cor_file_path` (`VARCHAR(1024)`), `submission_status` (`ENUM('pending','approved','rejected')`), `submitted_at`, `reviewed_at`, `reviewed_by` (`FK -> users.id NULL`), `rejection_reason`, `admin_notes`, `created_at`, `updated_at`. Unique `(verification_id, attempt_number)`.

### 5.5 `categories` and `subcategories`
- `categories`: `id` (`PK`), `category_name` (`VARCHAR(150) UNIQUE`), `description` (`TEXT NULL`), `created_at`, `updated_at`.
- `subcategories`: `id` (`PK`), `category_id` (`FK -> categories.id`), `subcategory_name` (`VARCHAR(150)`), `description` (`TEXT NULL`), `created_at`, `updated_at`. Unique `(category_id, subcategory_name)`.

### 5.6 `listings`, `listing_images`, `listing_moderation_history`
- `listings`: `id` (`PK`), `seller_id` (`FK -> users.id`), `category_id` (`FK -> categories.id`), `subcategory_id` (`FK -> subcategories.id NULL`), `title` (`VARCHAR(200)`), `description` (`TEXT`), `price` (`DECIMAL(10,2) UNSIGNED`, `CHECK price > 0`), `quantity_available` (`SMALLINT UNSIGNED`, default `1`), `condition_rating` (`TINYINT UNSIGNED`, `CHECK BETWEEN 1 AND 4`), `listing_status` (`ENUM('available','pending_agreement','locked','sold','archived')`, default `'available'`), `admin_moderation_reason` (`TEXT NULL`), `admin_moderated_at` (`TIMESTAMP NULL`), `admin_moderated_by` (`FK -> admins.id NULL`), `admin_content_deleted_at` (`TIMESTAMP NULL`), `admin_content_deletion_started_at` (`TIMESTAMP NULL`), `admin_report_review_hidden_at` (`TIMESTAMP NULL`), `created_at`, `updated_at`. Includes `CHECK (quantity_available > 0 OR listing_status IN ('sold', 'archived'))`.
- `listing_images`: `id` (`PK`), `listing_id` (`FK -> listings.id CASCADE`), `image_url` (`VARCHAR(2048)`), `position` (`SMALLINT UNSIGNED`, default `0`), `created_at`.
- `listing_moderation_history`: `id` (`PK`), `listing_id` (`FK -> listings.id`), `admin_id` (`FK -> admins.id`), `action` (`ENUM('archived','restored')`), `reason` (`TEXT`), `created_at`.

### 5.7 `listing_favorites`, `saved_searches`, `campus_locations`
- `listing_favorites`: Composite `PK (user_id, listing_id)` with `FK -> users.id` and `FK -> listings.id` (`CASCADE`), `created_at`.
- `saved_searches`: `id` (`PK`), `user_id` (`FK -> users.id CASCADE`), `name` (`VARCHAR(100)`), `search_term` (`VARCHAR(100) NULL`), `category_id` (`FK NULL`), `subcategory_id` (`FK NULL`), `min_price` (`DECIMAL(10,2) UNSIGNED NULL`), `max_price` (`DECIMAL(10,2) UNSIGNED NULL`), `condition_rating` (`TINYINT UNSIGNED NULL`), `sort` (`ENUM('newest','price_asc','price_desc')`), `created_at`, `updated_at`. Unique `(user_id, name)`.
- `campus_locations`: `id` (`PK`), `name` (`VARCHAR(150) UNIQUE`), `zone` (`VARCHAR(100)`), `description` (`VARCHAR(500) NULL`), `is_active` (`BOOLEAN`, default `TRUE`), `created_at`, `updated_at`.

### 5.8 `transactions`, `transaction_events`, `transaction_history_hides`
- `transactions`: `id` (`PK`), `listing_id` (`FK -> listings.id`), `active_listing_id` (`FK -> listings.id UNIQUE NULL`), `buyer_id` (`FK -> users.id`), `seller_id` (`FK -> users.id`, `CHECK buyer_id <> seller_id`), `agreed_price` (`DECIMAL(10,2) UNSIGNED`, `CHECK agreed_price > 0`), `idempotency_key` (`VARCHAR(100) UNIQUE NULL`), `transaction_status` (`ENUM('pending_agreement','meetup_arranged','completed','cancelled','disputed')`, default `'pending_agreement'`), `meetup_date` (`DATE NULL`), `meetup_time` (`TIME NULL`), `meetup_location` (`VARCHAR(255) NULL`), `meetup_location_id` (`FK -> campus_locations.id NULL`), `meetup_reminder_24h_sent_at`, `meetup_reminder_2h_sent_at`, `buyer_meetup_confirmed_at`, `seller_meetup_confirmed_at`, `buyer_completion_confirmed_at`, `seller_completion_confirmed_at`, `payment_method` (`ENUM('cash','bank_transfer','e_wallet') NULL`), `buyer_payment_method_confirmed_at`, `seller_payment_method_confirmed_at`, `buyer_payment_confirmed_at`, `seller_payment_confirmed_at`, `seller_unlock_requested_at`, `buyer_unlock_response_deadline`, `cancellation_reason` (`TEXT NULL`), `cancellation_requested_by` (`FK -> users.id NULL`), `cancellation_requested_at`, `cancellation_request_reason` (`TEXT NULL`), `cancelled_at`, `disputed_at`, `completed_at`, `created_at`, `updated_at`.
- `transaction_events`: `id` (`PK`), `transaction_id` (`FK -> transactions.id`), `actor_id` (`FK -> users.id NULL`), `event_type` (`VARCHAR(100)`), `event_description` (`TEXT`), `created_at`.
- `transaction_history_hides`: `id` (`PK`), `user_id` (`FK -> users.id CASCADE`), `transaction_id` (`FK -> transactions.id CASCADE`), `created_at`, `updated_at`. Unique `(user_id, transaction_id)`.

### 5.9 `user_blocks`, `conversations`, `messages`, `message_reminder_sends`
- `user_blocks`: Composite `PK (blocker_id, blocked_user_id)`, both `FK -> users.id CASCADE`, `CHECK (blocker_id <> blocked_user_id)`, `created_at`.
- `conversations`: `id` (`PK`), `listing_id` (`FK -> listings.id`), `buyer_id` (`FK -> users.id`), `seller_id` (`FK -> users.id`), `transaction_id` (`FK -> transactions.id UNIQUE NULL`), `created_at`, `updated_at`. Unique `(listing_id, buyer_id, seller_id)`.
- `messages`: `id` (`PK`), `conversation_id` (`FK -> conversations.id`), `sender_id` (`FK -> users.id`), `message_text` (`TEXT`), `sent_at`, `read_at`.
- `message_reminder_sends`: `id` (`PK`), `user_id` (`FK -> users.id CASCADE`), `conversation_id` (`FK -> conversations.id CASCADE`), `message_id` (`FK -> messages.id CASCADE`), `sent_at`. Unique `(user_id, conversation_id, message_id)`.

### 5.10 `reviews`, `review_moderation_history`, `reports`, `notifications`, `admin_notices`, `audit_logs`, `platform_settings`
- `reviews`: `id` (`PK`), `transaction_id` (`FK -> transactions.id`), `reviewer_id` (`FK -> users.id`), `reviewed_user_id` (`FK -> users.id`, `CHECK reviewer_id <> reviewed_user_id`), `rating` (`TINYINT UNSIGNED`, `CHECK BETWEEN 1 AND 5`), `comment` (`TEXT NULL`), `moderation_status` (`ENUM('visible','hidden','removed')`), `moderated_by` (`FK -> admins.id NULL`), `moderation_reason` (`TEXT NULL`), `moderated_at`, `created_at`. Unique `(transaction_id, reviewer_id)`.
- `review_moderation_history`: `id` (`PK`), `review_id` (`FK -> reviews.id`), `admin_id` (`FK -> admins.id`), `action` (`ENUM('hidden','removed','restored')`), `reason` (`TEXT`), `created_at`.
- `reports`: `id` (`PK`), `reporter_id` (`FK -> users.id`), `reported_user_id` (`FK -> users.id NULL`), `listing_id` (`FK -> listings.id NULL`), `transaction_id` (`FK -> transactions.id NULL`), `reason` (`VARCHAR(150)`), `description` (`TEXT`), `evidence_path` (`VARCHAR(500) NULL`), `is_transaction_dispute` (`BOOLEAN`, default `FALSE`), `report_status` (`ENUM('pending','in_review','resolved','dismissed')`), `resolution_notes` (`TEXT NULL`), `created_at`, `updated_at`.
- `notifications`: `id` (`PK`), `user_id` (`FK -> users.id`), `notification_type` (`VARCHAR(100)`), `message` (`TEXT`), `action_url` (`VARCHAR(255) NULL`), `is_read` (`TINYINT(1)`), `read_at`, `created_at`.
- `admin_notices`: `id` (`PK`), `sender_id` (`FK -> users.id`), `recipient_id` (`FK -> users.id`), `subject` (`VARCHAR(150)`), `body` (`TEXT`), `created_at`.
- `audit_logs`: `id` (`PK`), `admin_id` (`FK -> admins.id`), `action` (`VARCHAR(150)`), `target_type` (`VARCHAR(100)`), `target_id` (`BIGINT UNSIGNED NULL`), `created_at`.
- `platform_settings`: `id` (`PK`), `setting_key` (`VARCHAR(100) UNIQUE`), `setting_value` (`TEXT`), `updated_by` (`FK -> admins.id NULL`), `created_at`, `updated_at`.

### 5.11 Framework Tables & Reporting Views
- **Framework tables:** `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens`.
- **SQL Views (`CREATE OR REPLACE VIEW`):**
  - `v_verified_available_listings`: Joins `listings`, `users`, `categories`, `subcategories`, `verifications`, `academic_years`, and primary `listing_images` for currently eligible campus listings.
  - `v_seller_reputation_summary`: Joins `users` with grouped `transactions`, `reviews`, and `reports` aggregates for trust and seller reputation summaries.
  - `v_transaction_overview`: Joins `transactions`, `listings`, buyer & seller `users`, and `campus_locations` for readable transaction & meetup reporting.
  - `v_open_moderation_queue`: Joins `reports`, reporter/reported `users`, `listings`, and `transactions` for active (`pending` / `in_review`) reports and disputes.

---

## 6. Physical Database Implementation, SQL Queries & Security

### 6.1 Integrity Constraints, Triggers, Indexes & Views
- **DDL Constraints:** Every table defines `PRIMARY KEY`, explicit `FOREIGN KEY` constraints (`RESTRICT`, `CASCADE`, or `SET NULL` as domain-appropriate) — including the composite FK `listings_subcategory_category_foreign (subcategory_id, category_id)` that guarantees a listing's subcategory belongs to its category at the database level — `UNIQUE` constraints, `NOT NULL`, `DEFAULT`, and `CHECK` constraints (`academic_years_date_order_check`, `listings_price_positive_check`, `listings_condition_rating_check`, `listings_quantity_status_check`, `transactions_agreed_price_positive_check`, `transactions_distinct_participants_check`, `user_blocks_no_self_check`, `reviews_rating_range_check`, `reviews_distinct_participants_check`).
- **Database Triggers (12 triggers):** Enforce academic year non-overlap (`academic_years_no_overlap_insert/update`), conversation participant integrity, message sender membership, listing bounds, review bounds, and strict transaction state-machine transitions (`transactions_validate_claim_insert/update`).
- **Composite Indexes:** Added across hot filter and cursor-pagination paths (e.g., `listings_category_id_listing_status_index`, `transactions_buyer_updated_id_index`, `notifications_user_id_created_at_id_index`, `messages_conversation_unread_idx`).

### 6.2 SQL Queries & Atomic Transactions
- **INSERT, UPDATE, DELETE & Multi-Table JOINs:** Implemented via Eloquent ORM and parameterized SQL templates in `backend/database/sql/` executed through [SqlFile.php](file:///c:/Users/Joshua%20Patricio/Documents/CampusTrade/backend/app/Support/SqlFile.php) using PDO prepared statements (preventing SQL injection).
- **GROUP BY / HAVING Summaries:**
  - [list_popular_categories.sql](file:///c:/Users/Joshua%20Patricio/Documents/CampusTrade/backend/database/sql/discovery/list_popular_categories.sql) joins `categories`, `listings`, `users`, `verifications`, and `academic_years` with `GROUP BY category.id, category.category_name HAVING COUNT(listing.id) > 0` to rank popular active campus categories.
  - [AdminDashboardController.php](file:///c:/Users/Joshua%20Patricio/Documents/CampusTrade/backend/app/Http/Controllers/Api/AdminDashboardController.php) and [UserRiskAssessor.php](file:///c:/Users/Joshua%20Patricio/Documents/CampusTrade/backend/app/Support/UserRiskAssessor.php) compute grouped monthly growth and account trust summaries.
- **Transactions (COMMIT / ROLLBACK):** Multi-step state changes (purchase initiation, meetup confirmation, payment confirmation, handoff completion, dispute resolution, listing creation/update with image storage, COR review, and scheduled unlock expiry) run inside `DB::transaction(...)` with `lockForUpdate()` row locks so any exception triggers an automatic `ROLLBACK` and clean completion triggers `COMMIT`.

### 6.3 Database Security & Least-Privilege Access Control
- **Least-Privilege SQL Script:** [mysql_least_privilege_users.sql](file:///c:/Users/Joshua%20Patricio/Documents/CampusTrade/backend/database/sql/security/mysql_least_privilege_users.sql) provisions:
  - `recreo_app` (`@localhost` and `@127.0.0.1`) with only `SELECT, INSERT, UPDATE, DELETE ON recreo.*` (no `CREATE`, `ALTER`, `DROP`, `INDEX`, `GRANT OPTION`, or global privileges).
  - `recreo_reporter` (`@localhost`) demonstrating `GRANT` followed by `REVOKE INSERT, UPDATE, DELETE` on reporting views so only `SELECT` remains.
- **Application Security:** BCrypt password hashing (`BCRYPT_ROUNDS=12`), Laravel Sanctum stateful session cookies with CSRF protection, rate limiting on authentication/messaging/purchase/report endpoints, and server-side RBAC middleware (`student.account`, `verified.student`, `verification.admin`, `super.admin`).

---

## 7. User Manual & Live Demo Guide

### 7.1 Student Workflow
1. **Register & Verify Email (`/register`, `/verify-email`):** Sign up with a `@wmsu.edu.ph` email address, select level/college/course/year/section, and enter the 6-digit verification code sent to your email.
2. **Submit Annual COR (`/account`):** Upload your Certificate of Registration (PDF/JPG/PNG) for the current academic year and wait for Verification Admin approval.
3. **Browse, Save & Search (`/marketplace`, `/favorites`):** Filter by keyword, category, subcategory, price range, or condition; bookmark favorite listings and save custom searches.
4. **Create & Manage Listings (`/my-listings`, `/listings/new`):** Verified students upload 1–12 product photos, set a fixed PHP price, choose condition (`1–4`), and manage stock or archive unsold items.
5. **Private Messaging & Purchase (`/messages`, `/transactions/:id`):** Message a seller from a listing, start a purchase request (reserving the listing), propose/confirm a campus meetup location, date, and time, record the agreed peer-to-peer payment method, confirm payment, and confirm handoff completion.
6. **Reviews & Reports (`/transactions/:id`, `/reports`, `/users/:id`):** Rate the other participant (`1–5` stars) after completion, or file a report/dispute with optional private evidence for admin review.

### 7.2 Administrator Workflow (`/admin`)
- **Verification Admin:** View dashboard KPIs and 6-month analytics, inspect private COR files, approve/reject submissions with reasons, handle reports and disputes, moderate reviews and listings, and send notices to students.
- **Super Admin:** Everything a Verification Admin can do, plus manage student statuses, create/deactivate Verification Admins or transfer the Super Admin role, configure academic years, categories/subcategories, campus meetup locations, platform unlock/cancellation windows, and review audit logs.

### 7.3 Live Demo Setup Checklist
1. Import [mysql_schema.sql](file:///c:/Users/Joshua%20Patricio/Documents/CampusTrade/backend/database/mysql_schema.sql) into MySQL/MariaDB.
2. Apply [mysql_least_privilege_users.sql](file:///c:/Users/Joshua%20Patricio/Documents/CampusTrade/backend/database/sql/security/mysql_least_privilege_users.sql) (after replacing placeholder passwords) and configure `backend/.env` with `DB_USERNAME=recreo_app`.
3. Run `composer install`, `php artisan key:generate`, `php artisan storage:link`, and `php artisan recreo:bootstrap-super-admin` in `backend/`.
4. Start backend API (`.\serve.ps1`), scheduler (`php artisan schedule:work`), and frontend (`npm run dev -- --host 127.0.0.1`), then verify `/health`.
