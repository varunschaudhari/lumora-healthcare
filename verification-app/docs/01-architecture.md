# 1. Architecture

## 1. Overview

One web application, used in the browser by Lumora staff. It runs as a single Laravel application on PHP hosting, with one MySQL database and a private file store for PDFs and uploaded spreadsheets.

```mermaid
flowchart LR
  U[Staff browser] -- HTTPS only --> W[Web server on cPanel<br/>Apache or LiteSpeed + PHP 8.3]
  W --> A[Laravel app<br/>controllers · policies · services]
  A --> D[(MySQL / MariaDB<br/>records, users, audit log)]
  A --> F[(Private storage<br/>outside public_html<br/>encrypted PDFs and uploads)]
  C[cPanel cron, every minute] --> S[Laravel scheduler] --> Q[Queue worker<br/>imports, bulk PDFs, clean-up]
  Q --> D
  Q --> F
  G[GitHub Actions] -- deploy built release --> W
```

- The browser receives pages built with React. Inertia connects them to Laravel, so there is no separate public API and no second server.
- Every request goes through sign-in, MFA, practice-access and permission checks on the server.
- PDFs and uploaded files are stored outside the web folder, encrypted, and only served through a permission-checked download route.

## 2. Why Laravel and MySQL instead of Next.js and PostgreSQL

The original plan recommended Next.js, PostgreSQL and Prisma. Lumora's hosting is shared cPanel, and on 24 December 2026 Lumora chose to build for it.

| Need                         | Next.js + PostgreSQL on shared cPanel                                                                      | Laravel + MySQL on shared cPanel                                                                          |
| ---------------------------- | ---------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Runs on the hosting          | Needs a long-running Node.js process. Most shared cPanel plans either don't offer one or limit it heavily. | PHP runs on every cPanel plan.                                                                            |
| Database                     | PostgreSQL is often missing on shared cPanel.                                                              | MySQL or MariaDB is always available.                                                                     |
| Background jobs              | Needs a process manager.                                                                                   | Works with cPanel cron.                                                                                   |
| Front end the plan asked for | React, TypeScript, Tailwind, shadcn/ui                                                                     | **The same:** Laravel's React starter kit uses React, TypeScript, Tailwind and shadcn/ui through Inertia. |
| Moving to a HIPAA host later | Possible                                                                                                   | Possible, with no code changes: any PHP host or container platform runs it.                               |

What we keep from the plan: React, TypeScript, Tailwind and shadcn/ui on the front end, server-side validation, a normalised relational schema, role-based access and practice-level data separation. What changes: PHP/Laravel on the server instead of Next.js, MySQL instead of PostgreSQL, and Laravel's migrations and Eloquent ORM instead of Prisma.

## 3. Technology stack

| Layer                  | Choice                                                                                                                                                                       | Notes                                                                                                                      |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Language and framework | PHP 8.3+, Laravel 13 (13.49 at Phase 1)                                                                                                                                      | Requires the host's MultiPHP manager to offer PHP 8.3 or newer                                                             |
| Front end              | Inertia + React + TypeScript, Tailwind CSS, shadcn/ui                                                                                                                        | Built into static files at deploy time, so the server never needs Node.js                                                  |
| Charts                 | Recharts                                                                                                                                                                     | Dashboard and report charts                                                                                                |
| Database               | MySQL 8.0+ or MariaDB 10.6+ (InnoDB, utf8mb4)                                                                                                                                | Whichever the host offers. The schema avoids features only one of them has.                                                |
| ORM and migrations     | Eloquent, Laravel migrations                                                                                                                                                 | Every schema change is a versioned migration                                                                               |
| Validation             | Laravel Form Requests on the server; the same rules shown in the form                                                                                                        | Never trust the browser                                                                                                    |
| Sign-in and MFA        | Laravel Fortify: login, password reset, TOTP two-factor with recovery codes. Its sign-up, email verification and passkey features are switched off, and so is "remember me". | See [Sign-in and permissions](04-auth-and-permissions.md)                                                                  |
| Permissions            | Laravel policies and gates, plus a practice-access scope on every query                                                                                                      |                                                                                                                            |
| PDF                    | mPDF (pure PHP)                                                                                                                                                              | US Letter, running headers and footers, "Page X of Y". Needs no browser or system binaries, so it works on shared hosting. |
| Spreadsheet import     | OpenSpout (streams .xlsx and .csv)                                                                                                                                           | Reads large files row by row within shared-hosting memory limits                                                           |
| Queue and scheduler    | Laravel database queue, run from cPanel cron                                                                                                                                 | No Redis needed                                                                                                            |
| Tests                  | PHPUnit with Laravel feature tests on a real MariaDB/MySQL test database; a PDF text parser for the Phase 3 PDF checks                                                       | Run in Docker and in GitHub Actions                                                                                        |
| Local development      | Docker Compose: a PHP 8.3 + Node 22 container, MariaDB 10.11 and Mailpit (see the README)                                                                                    | Nothing to install on the laptop except Docker                                                                             |

## 4. Hosting layout on cPanel

- **Address:** a subdomain such as `verify.lumora-healthcare.com`, with its own document root. The public website stays as it is.
- **Folders:** the app lives outside `public_html`, for example `/home/<account>/lumora-verification/`. The subdomain's document root points at its `public/` folder only, so `.env`, `storage/` and the source code can't be reached from the web.
- **Secrets:** only in `.env` on the server, readable by the account alone (permissions `600`). Never in the repository, the built JavaScript or a log.
- **HTTPS:** cPanel AutoSSL certificate. The app forces HTTPS and sends HSTS, so a browser never falls back to plain HTTP.
- **Host requirements to confirm** (see [Open questions](08-open-questions.md)):
    - PHP 8.3+ with the `pdo_mysql`, `mbstring`, `openssl`, `intl`, `gd`, `zip`, `fileinfo`, `xml`, `bcmath` and `sodium` extensions
    - cron jobs
    - SSH or cPanel Terminal access, which the deploy needs for migrations
    - about 2 GB of disk to start
    - `memory_limit` of 256 MB or more
    - an upload limit of 20 MB or more

## 5. How a request is handled

1. The web server passes the request to Laravel.
2. Middleware checks the session, the 15-minute idle timeout, that MFA is complete, and that the account is active.
3. The practice-access scope adds `client_id IN (practices this user may see)` to every query on practice-owned data. Admins see all practices.
4. A policy decides whether this user may do this action on this record, such as editing a completed verification.
5. A Form Request validates the input on the server. Records are saved in a database transaction, and the change and the audit-log entry are written together.
6. Inertia returns the React page with only the data that page needs.

Practice data is protected twice:

- **In code:** a global scope applies on every practice-owned model, and tests prove that one practice's records never appear for another.
- **In the database:** composite foreign keys, `(client_id, patient_id)` → `patients(client_id, id)`, make it impossible to attach one practice's patient to another practice's verification. See the [schema](02-database-schema.md#4-practice-level-data-separation).

## 6. PDF pipeline

1. A user clicks **Preview PDF** or **Download**. The app reloads the verification from the database; nothing is taken from the open form.
2. The app collects exactly what the PDF will print, already formatted, from the saved record. One Blade template renders it to HTML for either form, and mPDF turns that into a US Letter PDF. The PDF has:
    - the Lumora logo and the practice name on every page
    - the record number, status, eligibility and PDF version
    - who made it and when (US Central time), and "Page X of Y", in the footer
3. If nothing the PDF prints has changed since the latest version, that version is served again. Otherwise a new version is stored: version number, hash, who made it, and the exact data it printed (encrypted). Older versions stay downloadable.
4. **Print** loads the PDF in a hidden frame and opens the browser's print dialog; if the browser won't print from a frame, the PDF opens in a new tab.
5. In development and staging every PDF is stamped "SAMPLE DATA".
6. PDFs are made only for Completed and Failed verifications.

Tests extract the text of each generated PDF and compare it field by field with the saved record, so a PDF can never drift from the data.

## 7. Spreadsheet import pipeline

1. An admin downloads a Google Sheet as `.xlsx` or `.csv` and uploads it, choosing the practice and the form type.
2. The app reads the header row and suggests a mapping for each column, using known names and payer aliases. The admin confirms or changes each mapping.
3. A validation run checks every row (dates, amounts, required fields, known payer) and looks for possible duplicate patients in that practice: same patient ID, or the same name and date of birth. **Nothing is merged automatically.** The admin chooses "link to existing patient" or "keep as new" for each possible duplicate.
4. The confirmed import runs on the queue in batches of 200 rows, each batch in one transaction. Rows with errors are skipped and listed in a downloadable error report with the row number and reason.
5. Every import is kept in the import history: file hash, mapping, counts, who ran it and when. Imported verifications are marked with their source import.

## 8. Background work on shared hosting

cPanel cron runs `php artisan schedule:run` every minute. The scheduler then:

- processes queued jobs for up to 50 seconds (`queue:work --stop-when-empty --max-time=50`), which covers imports and large exports
- deletes the raw data kept from finished imports after 30 days (expired sessions are cleared by Laravel as it goes)
- runs the nightly backup and its check (see § 13)

Everyday actions, such as saving a record or making a single PDF, run straight away without the queue.

## 9. HIPAA and the hosting go-live blocker

The app will hold protected health information (PHI): patient names, dates of birth, member IDs and coverage. As a business associate of its client practices, Lumora must use hosting, backup and email providers that sign a **Business Associate Agreement (BAA)** before any real PHI is stored there.

- **Standard shared cPanel hosting usually can't sign a BAA.** The server is shared with other customers, and the host controls patching, disk encryption and access logs. Building and demonstrating the app there with fake data is fine. **Loading real patient data is not, until a BAA is signed.**
- **The way out stays open:** because the app is plain Laravel and MySQL, it can move without code changes to a provider that signs a BAA. Options include a HIPAA hosting company that offers cPanel on a private server, or AWS, Azure or Google Cloud.
- **Before go-live, Lumora needs:**
    1. a signed BAA with the hosting provider
    2. a BAA with the off-site backup provider
    3. confirmation that no PHI is ever sent by email; sign-in emails carry only links

## 10. Security controls

| Requirement in the plan    | How it is met                                                                                                                                                                                                                                                      | Depends on the host?         |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------- |
| Secure authentication      | Fortify, strong passwords checked against known breaches, TOTP MFA for everyone, lockout after 5 failures                                                                                                                                                          | No                           |
| Role-based access          | Admin and Employee roles, policies on every action                                                                                                                                                                                                                 | No                           |
| Practice-level isolation   | Assignment table, global query scope, composite foreign keys, isolation tests                                                                                                                                                                                      | No                           |
| Encryption in transit      | HTTPS only, HSTS, secure cookies                                                                                                                                                                                                                                   | AutoSSL needed               |
| Encryption at rest         | **App-level:** date of birth, member ID, two-factor secrets, audit-log changes and import raw data are encrypted in the database. PDFs and uploads are encrypted on disk. Backups are encrypted before they leave the server. **Disk-level:** depends on the host. | Partly                       |
| Audit logging              | Append-only `audit_logs`: sign-ins, views, edits, status changes, PDF generate, view and download, exports, imports, user changes                                                                                                                                  | No                           |
| Session expiration         | 15 minutes idle, 12 hours maximum, sessions deleted when a user is deactivated                                                                                                                                                                                     | No                           |
| Secure document access     | Files outside the web root, served only by a permission-checked route, never by a public URL                                                                                                                                                                       | No                           |
| Backup and recovery        | Nightly encrypted database dump and file backup, kept off-site, plus a tested restore procedure                                                                                                                                                                    | Off-site storage needs a BAA |
| Secure file storage        | Private disk, random file names, size and type checks on upload                                                                                                                                                                                                    | No                           |
| No real PHI in development | Seeders and factories make obviously fake data; non-production PDFs are stamped SAMPLE                                                                                                                                                                             | No                           |

Other hardening:

- a Content-Security-Policy header
- CSRF protection on every form
- limits on how often each client can call the app
- a database user with only the privileges the app needs
- MFA on the cPanel account itself
- dependency checks in CI (`composer audit`, `npm audit`)
- **The repository is public** (Lumora's choice). Secrets live only in GitHub Actions secrets and the server's `.env`. Test data is always fake, and `.gitignore` blocks `.env` files and spreadsheets. Making the repository private would also keep the code itself out of view; it costs nothing on GitHub.

## 11. Environments

| Environment | Where                                                                                                       | Data                                              |
| ----------- | ----------------------------------------------------------------------------------------------------------- | ------------------------------------------------- |
| Local       | Docker on a developer laptop                                                                                | Fake data from seeders                            |
| Staging     | A separate subdomain and database on the cPanel account, for example `verify-staging.lumora-healthcare.com` | Fake data only. Used for user acceptance testing. |
| Production  | `verify.lumora-healthcare.com`                                                                              | Real data only after the BAA is signed            |

## 12. Deployment

The app shares the `lumora-healthcare` repository with the public website, but the two deploy separately. The app's workflows run only when files under `verification-app/` change, and the website's workflow uploads only `website/`.

1. A push to `main` that changes `verification-app/` runs GitHub Actions:
    - tests and static checks
    - `composer install --no-dev` and `npm ci && npm run build`
    - packing a release
2. The release is uploaded to a new folder on the server over SSH (FTP if SSH isn't available). Then a symlink switches to it, so a failed upload never leaves a half-updated site.
3. `php artisan migrate --force` and the cache commands run over SSH. If the host offers no SSH, migrations need cPanel Terminal, which is one of the open questions.
4. The last three releases are kept for quick rollback.

## 13. Backups and recovery

- **Nightly, as built (Phase 7):** `backup:run` writes the database and the private files (attachments, PDFs, imports) into one file, compressed and encrypted with `BACKUP_KEY` (libsodium XChaCha20-Poly1305), at 2:00 a.m. Central. The database dump is written in PHP inside one transaction, so it needs no `mysqldump` on the host and is a consistent snapshot. `backup:verify` checks the file reads back complete at 2:30. Kept 35 days, plus the first backup of each of the last 12 months. Failures are emailed to `LUMORA_OPS_EMAIL`.
- **Off-site:** each file is also copied to BAA-covered storage; how depends on the host ([runbook § 7.2](11-go-live-runbook.md#72-the-off-site-copy-host-blocked)).
- **Encryption keys:** `APP_KEY` and the backup key are stored separately from the backups, in Lumora's password manager.
- **Restore drill:** `backup:restore` into a separate database on the same server (never the live one, never staging), one week after go-live and then every quarter, logged in the [runbook](11-go-live-runbook.md#8-restore-drill).
- **The host's own cPanel backups** are a second layer, not the only one.
