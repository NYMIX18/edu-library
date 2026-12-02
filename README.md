# Edu Library

Edu Library is a PHP and MariaDB library-management app. Students can discover books, submit borrowing requests, get help with account issues, and (with an active premium subscription) use Gemini to study past papers. Library staff manage books, loans, and support tickets.

## Features

- Student registration and sign-in with hashed passwords
- Role-protected librarian dashboard
- Administrator-only librarian/admin registration with one-time password setup links
- Searchable book catalog with live availability, requests, loan history, and staff check-out/return and stock tracking
- Overdue-loan visibility for members and staff, plus scheduled due-soon and overdue email reminders
- Secure, one-time password-reset links delivered by Brevo
- Branded illustrated portal tour sent to new student accounts, with delivery tracking and administrator resend tools for existing students
- Clear book-request steps and 14-day loan guidance in the catalog
- Student support tickets, staff replies, and email notifications
- Gemini support chat for signed-in users, with automatic staff-ticket escalation
- Optional daily learning/promotion emails, AI-written with images, with opt-in and unsubscribe
- Paystack test-mode checkout for a 30-day premium subscription
- Administrator payment review queue with Paystack re-verification, internal notes, reviewed status, and audited three-day complimentary access grants for students
- Administrator reports for popular books, overdue loans, subscription totals, and recent staff activity
- Gemini PDF and pasted-text analysis for subscribed accounts
- A repeated, non-blocking premium reminder on student pages until their subscription is active
- CSRF checks, session protection, prepared queries, and server-side API credentials

## Requirements

- XAMPP with Apache and PHP 8.0+
- MariaDB/MySQL and PHP PDO MySQL
- PHP cURL and Fileinfo extensions
- HTTPS public URL/tunnel for Paystack callbacks/webhooks and email reset/image links
- Brevo sender/API key and Gemini API key to enable email/AI features
- Paystack test secret key and webhook signing secret for the payment demo

## Install locally

1. Copy the project folder into `C:\xampp\htdocs\php-login page`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`, select **Import**, and import `schema.sql`.
   - If you have the earlier Edu Library database but have not run its integrations migration, import `upgrade_existing.sql` once instead.
   - If you already ran the earlier M-Pesa-era integrations migration, import `paystack_upgrade.sql` once.
4. Copy `config.local.php.example` to `config.local.php`. Fill in the credentials described below. This file is excluded by `.gitignore` and denied by `.htaccess`; never commit it or share the keys.
5. Visit `http://localhost/php-login%20page/` and create a student account.

The database defaults in the example match a fresh local XAMPP installation. Change them if your MariaDB credentials differ.

## Make the first account an administrator

Student registration never grants staff privileges. In phpMyAdmin’s SQL tab, promote a trusted account:

```sql
USE edu_library;
UPDATE users SET role = 'administrator' WHERE username = 'your_username';
```

Sign out and back in. Administrators and librarians can open **Staff** in the navigation. Administrators can use **Staff accounts** on the staff dashboard to register librarians or other administrators; invitees receive a one-time email link to set their password. Librarians can manage the catalog, approve/reject loans, mark returns, and reply to account-support tickets, but cannot create or promote staff accounts.

## Borrow a book

Sign in, choose a catalog title marked available, and submit a request. It remains pending until staff approve or reject it; submitting does not reserve a copy, and staff confirm availability at approval time. Approval starts a 14-day loan, with the due date and overdue status shown in the student dashboard and staff circulation queue. A student can have only one pending request or active loan for the same title. Staff mark returned books in the system. Scheduled email reminders can be sent two days before a due date and once after a loan becomes overdue. The app has no self-service renewal or fine calculation; ask library staff about extensions or overdue questions.

Staff can update a title’s copy count, but cannot reduce it below the number already checked out. Administrators can use **Staff → Payments** to review Paystack transactions and grant a student three complimentary days of Gemini revision access. A grant extends an active subscription or starts access immediately for an inactive/expired account; it never creates or changes a Paystack payment. The administrator must enter a reason, and the student, administrator, reason, and access dates are recorded. Administrators can use **Reports** for popular titles, overdue loans, confirmed subscription totals, and the staff activity history.

## Database model and ERDs

The diagrams below describe the fresh-install schema in `schema.sql`. They show the foreign-key relationships and the fields most useful when understanding the application; refer to the SQL file for complete column definitions, indexes, defaults, and delete rules. GitHub renders these Mermaid diagrams in the README.

### Accounts, catalog, and circulation

```mermaid
erDiagram
    USERS {
        int id PK
        string full_name
        string username UK
        string email UK
        string role
    }
    BOOKS {
        int id PK
        string title
        string author
        string category
        int total_copies
    }
    LOANS {
        int id PK
        int user_id FK
        int book_id FK
        string status
        datetime requested_at
        datetime due_at
        datetime returned_at
    }
    LOAN_REMINDERS {
        int id PK
        int loan_id FK
        string reminder_type
        string status
        datetime sent_at
    }

    USERS ||--o{ LOANS : requests
    BOOKS ||--o{ LOANS : is_borrowed_in
    LOANS ||--o{ LOAN_REMINDERS : schedules
```

Each loan belongs to one student and one book. A loan can have due-soon and overdue reminder records; the database allows at most one record of each reminder type per loan.

### Support, subscriptions, and payments

```mermaid
erDiagram
    USERS {
        int id PK
        string role
        string email
    }
    SUPPORT_TICKETS {
        int id PK
        int user_id FK
        int handled_by FK
        string status
        string subject
        datetime created_at
    }
    SUPPORT_AI_USAGE {
        int id PK
        int user_id FK
        datetime created_at
    }
    SUBSCRIPTIONS {
        int user_id PK, FK
        string status
        string provider
        int amount_kes
        datetime starts_at
        datetime ends_at
    }
    SUBSCRIPTION_GRANTS {
        int id PK
        int student_id FK
        int granted_by FK
        int grace_days
        string reason
        datetime new_ends_at
    }
    PAYSTACK_TRANSACTIONS {
        int id PK
        int user_id FK
        string reference UK
        string gateway_transaction_id UK
        int amount_kes
        string status
    }
    PAYMENT_REVIEWS {
        int id PK
        int transaction_id FK
        int reviewed_by FK
        string status
        datetime reviewed_at
    }

    USERS ||--o{ SUPPORT_TICKETS : opens
    USERS o|--o{ SUPPORT_TICKETS : handles
    USERS ||--o{ SUPPORT_AI_USAGE : uses_support_ai
    USERS ||--o| SUBSCRIPTIONS : has_access
    USERS ||--o{ SUBSCRIPTION_GRANTS : receives
    USERS o|--o{ SUBSCRIPTION_GRANTS : grants
    USERS ||--o{ PAYSTACK_TRANSACTIONS : pays
    PAYSTACK_TRANSACTIONS ||--o| PAYMENT_REVIEWS : may_have
    USERS o|--o{ PAYMENT_REVIEWS : reviews
```

`subscriptions` stores each user’s current access window, while `paystack_transactions` keeps the payment record. A complimentary grant is separately audited in `subscription_grants`; it does not create a transaction. Payment reviews are internal review notes and do not alter payment status or issue refunds.

### Account delivery, study usage, and staff activity

```mermaid
erDiagram
    USERS {
        int id PK
        string role
        boolean marketing_opt_in
    }
    PASSWORD_RESETS {
        int id PK
        int user_id FK
        string token_hash UK
        datetime expires_at
        datetime used_at
    }
    WELCOME_GUIDE_DELIVERIES {
        int user_id PK, FK
        string status
        int attempts
        datetime attempted_at
        datetime sent_at
    }
    GEMINI_USAGE {
        int id PK
        int user_id FK
        datetime created_at
    }
    STAFF_ACTIVITY {
        int id PK
        int actor_id FK
        string action
        string summary
        datetime created_at
    }
    PROMO_CAMPAIGNS {
        int id PK
        date campaign_date UK
        string subject
    }
    PROMO_DELIVERIES {
        int id PK
        int campaign_id FK
        int user_id FK
        string status
        datetime sent_at
    }

    USERS ||--o{ PASSWORD_RESETS : requests
    USERS ||--o| WELCOME_GUIDE_DELIVERIES : tracks
    USERS ||--o{ GEMINI_USAGE : records
    USERS o|--o{ STAFF_ACTIVITY : performs
    PROMO_CAMPAIGNS ||--o{ PROMO_DELIVERIES : sends
    USERS ||--o{ PROMO_DELIVERIES : receives
```

Promotional deliveries are recorded per campaign and recipient, and only opted-in users are eligible. Support-chat limits are recorded separately in `support_ai_usage`; the diagram above shows `gemini_usage`, which tracks revision analyses.

## Images and visual assets

| File | Use |
| --- | --- |
| `library_assistant.jpg` | Landing-page hero photo and login-page artwork. |
| `logo.jpg` | Edu Library mark in the site header and browser favicon. |
| `student.jpg` | Hero image in welcome-guide and opted-in promotional emails. |
| `assets/welcome-catalog-preview.png` | Illustrative catalog mockup included in the welcome guide. |
| `assets/welcome-dashboard-preview.png` | Illustrative student-dashboard mockup included in the welcome guide. |
| `cat.jpg.png`, `mouse.jpg` | Present in the project root but not referenced by the current page or email templates. |

The welcome-guide images are mockups, not screenshots of a live student account or the current catalog data. Update them if the portal layout changes. Email images are linked using `APP_BASE_URL`, so recipients need a stable, publicly reachable HTTPS address to view them; localhost and temporary tunnels are unsuitable for production.

The repository does not currently record the source or license for each photograph or illustration. Before redistributing or deploying, confirm that you have permission to use every image, and add attribution where its license requires it. Do not include identifiable student photos without the necessary consent.

### Welcome-guide image previews

![Illustrative Edu Library catalog preview](assets/welcome-catalog-preview.png)

![Illustrative Edu Library student dashboard preview](assets/welcome-dashboard-preview.png)

## Configure Brevo email

1. Create a Brevo account and verify the sender/domain you intend to use.
2. Create an API key in Brevo.
3. Copy `config.local.php.example` to `config.local.php`, then set `BREVO_API_KEY`, `BREVO_SENDER_EMAIL`, `BREVO_SENDER_NAME`, `SUPPORT_EMAIL`, and `APP_BASE_URL` there.
4. Use a publicly reachable **HTTPS** `APP_BASE_URL` for password-reset URLs, email images, and staff links. Replace the example's `your-public-host` placeholder with the exact active tunnel/domain and project path; the tunnel must stay online. Localhost URLs cannot be opened by email recipients, and links already sent keep their original URL.

`BREVO_SENDER_EMAIL` must be a sender address verified in Brevo. Keep provider keys only in the private config or environment variables, never in PHP source. Revoke and replace any provider keys previously placed in source code.

Brevo sends account-recovery, welcome-guide, and support emails through its transactional email API. New student registrations receive a quick-start guide with catalog and dashboard preview images and borrowing instructions. Administrators can use **Staff → Welcome guides** to find existing students who have not received it, retry failed deliveries, or resend to an individual student. This is a transactional account guide, not a marketing opt-in. A user receives promotional emails only after explicitly checking the optional signup box or opting in from their dashboard. Each daily email includes Edu Library photos and an unsubscribe link. The app does not add non-consenting users to a marketing send.

Password-reset and support notifications use a shared responsive Edu Library email layout with inline styles and a plain-text alternative. Daily promotional emails keep their dedicated photo layout.

The support assistant is available to signed-in users and can answer general library questions. It sends support messages to Gemini; do not enter passwords, payment-card information, or reset links. Unresolved questions and requests for staff automatically create a support ticket containing the recent chat transcript. The assistant is limited to 10 AI questions per account per rolling 24 hours.

### Schedule daily AI promotional emails (Windows)

The campaign generator is a command-line script and refuses web requests. In Windows Task Scheduler, create a daily task that runs:

```text
Program: C:\xampp\php\php.exe
Arguments: "C:\xampp\htdocs\php-login page\scripts\send_daily_promo.php"
```

Set `GEMINI_API_KEY` and the Brevo settings first. The script creates at most one AI-written campaign each calendar day, sends only to opted-in accounts, records deliveries, and can retry failed sends without re-sending successful ones.

### Schedule loan reminders (Windows)

In Windows Task Scheduler, create a daily task that runs in the morning:

```text
Program: C:\xampp\php\php.exe
Arguments: "C:\xampp\htdocs\php-login page\scripts\send_loan_reminders.php"
```

The CLI-only script sends a reminder two days before a loan is due and one after it becomes overdue. It records each reminder, retries failed deliveries on later runs, and does not send duplicate reminders after a successful delivery. Configure Brevo before enabling the task. Test the task only when you are ready for it to send real transactional emails.

## Configure paid Gemini revision

Set `GEMINI_API_KEY` and optionally `GEMINI_MODEL` in the private config. The selected default is `gemini-3.5-flash-lite`, a low-cost model that supports PDF input and has a free tier; change it if it is unavailable for your Google AI Studio project.

- Gemini analysis is available only while a student's subscription is active.
- General support chat is available to all signed-in accounts and does not require a subscription.
- The Paystack test checkout activates a 30-day subscription only after server-side transaction verification.
- Each account is limited to five analyses per day; PDFs are capped at 10 MB.
- PDFs and pasted paper text are sent to Google Gemini for the request and are not stored by Edu Library. The page asks the student to confirm they have the right to submit the material.
- Google’s model availability, quota, billing, and data policies apply to the API key. Google currently states free-tier data may be used to improve its products; review its terms before accepting student documents. Free quotas can change and the key owner may need billing enabled.

## Configure Paystack test payments

1. Create a Paystack account and copy the **test-mode secret key** (`sk_test_...`) into `PAYSTACK_SECRET_KEY`. The app rejects live keys.
2. Set `PAYSTACK_WEBHOOK_SECRET` to the webhook signing secret (`whsec_...`) from the Paystack dashboard.
3. Configure the dashboard webhook URL as `https://your-public-host/paystack_webhook.php`. Configure `APP_BASE_URL` to the same public HTTPS site so checkout can return to `paystack_callback.php`. For local development, use a trusted HTTPS tunnel.
4. `SUBSCRIPTION_PRICE_KES` defaults to **KES 3,000 as a test/demo amount**, not a finalized commercial price. The app sends the amount in cents as required by Paystack.

The app uses Paystack-hosted checkout in test mode, then verifies each transaction directly with Paystack and checks its reference, amount, currency, and customer email before activating access. Signed `charge.success` webhooks provide a second confirmation path. Administrators can use **Staff → Payments** to review transaction records, add internal notes, mark a review complete, or ask Paystack to verify a pending/failed transaction. Payment status is never manually overwritten, and this review page does not issue refunds. No real payments are collected. Do not configure live keys until a separately reviewed production payment flow is ready.

## Database upgrade

When upgrading an older installation that has not yet had the integrations migration, import `upgrade_existing.sql` once. If you already ran the earlier M-Pesa-era `upgrade_existing.sql`, import `paystack_upgrade.sql` once instead; it adds Paystack transaction storage without deleting the old M-Pesa payment history. For an installation already using Paystack, import `support_ai_upgrade.sql` once to add support-assistant usage tracking, then import `operational_features_upgrade.sql` once to add loan reminder delivery records, payment review notes, complimentary subscription grants, welcome-guide delivery tracking, and staff activity history. Fresh databases created from `schema.sql` already include these tables. Do not rerun one-time migrations after they have succeeded.

## Main project files

```text
config.php                         Database and private configuration loader
config.local.php.example           Local settings template (copy privately)
schema.sql                         Fresh database setup and sample books
upgrade_existing.sql               One-time migration from the earlier schema
index.php                          Public landing page
login.php / register.php           Authentication and registration welcome guide
forgot_password.php                Brevo password reset request
reset_password.php                 One-time password reset
dashboard.php                      Student loans, subscription, email preferences
support.php                         Student account support
support-chat.js                     Chat suggestions, keyboard handling, and composer behavior
support_ai_upgrade.sql              One-time support assistant usage migration
catalog.php / borrow.php            Book search, borrowing rules, and loan requests
subscribe.php / paystack_callback.php Paystack test checkout and return verification
paystack_webhook.php                  Signed Paystack transaction confirmation
revision.php                        Paid-only Gemini past-paper assistant
admin/index.php                     Staff circulation dashboard and due-date queue
admin/users.php                     Administrator-only staff registration
admin/books.php                     Catalog management
admin/support.php                   Staff account-support inbox
admin/payments.php                  Administrator Paystack review queue
admin/reports.php                   Administrator reports and staff activity
admin/welcome_guides.php            Administrator welcome-guide delivery and resend list
assets/welcome-catalog-preview.png Illustrative catalog preview for welcome email
assets/welcome-dashboard-preview.png Illustrative account preview for welcome email
scripts/send_daily_promo.php         Daily AI email campaign (CLI only)
scripts/send_loan_reminders.php      Scheduled loan reminder emails (CLI only)
operational_features_upgrade.sql     One-time operations tables migration
includes/                            Shared auth, database, and integrations
app.css                              Responsive application styles
```

## Important production notes

This is a local learning project and the payment path is test-mode only. Before a public launch:

- Replace the temporary ngrok URL with a stable domain and deploy behind HTTPS; update `APP_BASE_URL` and the Paystack webhook URL.
- Apply the correct database migrations and verify that scheduled loan reminders run successfully without sending test messages to real members.
- Back up the database, use a restricted database account, configure server-side secrets and error logging, and test account recovery and support email delivery.
- Have the Paystack flow reviewed, choose and display final subscription terms/pricing, and do not enable live keys until a separate live-payment review is complete.
- Confirm email-marketing consent and unsubscribe practices meet your local requirements.

Never share credentials in source code or commit `config.local.php`.

## Provider documentation

- [Brevo transactional email API](https://developers.brevo.com/reference/send-transac-email)
- [Google Gemini document processing](https://ai.google.dev/gemini-api/docs/document-processing)
- [Paystack transaction API](https://paystack.com/docs/api/transaction/)
- [Paystack webhook documentation](https://paystack.com/docs/payments/webhooks/)
