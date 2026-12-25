# Lumora Insurance Verification Management System

A secure web application for Lumora Healthcare LLP that replaces the Google Sheets used for dental insurance verification. It keeps every verification in one place, separated by dental practice, with short and full forms, PDFs, universal search, dashboards and employee productivity reports.

**Status: Phases 1 to 6, 8 and 9 built and tested. Phase 7's security review, backups and go-live documents are done; going live waits on the host, the BAA and Lumora's acceptance testing.**

- **Phase 1:** sign-in with mandatory MFA, practice-level access, staff and practice management, insurance companies and the audit log.
- **Phase 2:** the short and full verification forms, patient matching, statuses with history, editing rules, re-verify and encrypted attachments.
- **Phase 3:** US Letter PDFs of Completed and Failed verifications, with preview, print and download, stored versions, and a SAMPLE DATA stamp outside production.
- **Phase 4:** the universal search over every field in the plan, filters and sorting, and each patient's verification history.
- **Phase 5:** the live dashboard, and the employee productivity, monthly summary, insurance company and failure reason reports, with CSV and PDF downloads for admins.
- **Phase 6:** importing verifications from spreadsheets (.xlsx or .csv): column matching, a row-by-row check, decisions for possible duplicate patients, batched imports that can be resumed, and an error report.
- **Phase 7:** a security review with three fixes, nightly encrypted backups with an automatic check and a restore drill, acceptance-test scenarios for Lumora's staff, and the go-live runbook.
- **Phase 8:** the worklist: due dates before each appointment, claiming and assigning work, and failed verifications coming back for a retry.
- **Phase 9:** importing a practice's appointment schedule: each appointment becomes a Pending verification on the worklist.

Staging, production and the staging deploy workflow wait for the host details in [open question 1](docs/08-open-questions.md). See the [implementation plan](docs/07-implementation-plan.md#phase-7-security-testing-user-acceptance-and-go-live).

This folder is part of the `lumora-healthcare` repository, next to the public website in [`../website/`](../website/README.md). Nothing in this folder is ever uploaded to the website. **The repository is public**, so never commit secrets, `.env` files or any real patient data.

## Design documents

| #   | Document                                                   | What it covers                                                                                                   |
| --- | ---------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| 1   | [Architecture](docs/01-architecture.md)                    | Technology stack, hosting, how requests, PDFs and imports flow, environments, deployment, and security and HIPAA |
| 2   | [Database schema](docs/02-database-schema.md)              | Tables, relationships, indexes, per-practice data separation and encrypted fields                                |
| 3   | [Folder structure](docs/03-folder-structure.md)            | How the code base is organised                                                                                   |
| 4   | [Sign-in and permissions](docs/04-auth-and-permissions.md) | Login, MFA, sessions, roles, practice assignments and the audit log                                              |
| 5   | [Dashboard and reports](docs/05-dashboard-and-reports.md)  | Every metric's definition, filters, charts and the queries behind them                                           |
| 6   | [Wireframes](docs/06-wireframes.md)                        | Screen-by-screen notes for the clickable mockup                                                                  |
| 7   | [Implementation plan](docs/07-implementation-plan.md)      | The phases, their tasks and the tests each phase must pass                                                       |
| 8   | [Open questions](docs/08-open-questions.md)                | Decisions needed from Lumora, and the answers so far                                                             |
| 9   | [Security review](docs/09-security-review.md)              | What was checked, the results, what was fixed, and the checks left for the server                                |
| 10  | [UAT scenarios](docs/10-uat-scenarios.md)                  | Acceptance tests for Lumora's staff on staging, with the sign-off table                                          |
| 11  | [Go-live runbook](docs/11-go-live-runbook.md)              | Server setup, keys, backups and the restore drill, recovery, monitoring, moving the sheets in, and rollback      |

**Clickable mockup** of all main screens, with fake sample data: <https://claude.ai/artifact/3voDCc6GiXGQC8KGRBy4n3>

## Key decisions so far

- **Stack:** Laravel (PHP 8.3+) and MySQL, with a React + TypeScript + Tailwind + shadcn/ui front end through Inertia. This replaces the Next.js + PostgreSQL stack in the original plan so the app can run on Lumora's cPanel hosting. Lumora approved this change on 24 December 2026. The reasons are in [Architecture § 2](docs/01-architecture.md#2-why-laravel-and-mysql-instead-of-nextjs-and-postgresql).
- **Access:** only Lumora staff sign in. Admins see every practice; each employee sees only the practices an admin assigns to them.
- **Sign-in:** email and password plus an authenticator-app code (MFA) for everyone, with a 15-minute idle timeout.
- **Verifications (25 December 2026):**
    - Record numbers look like `VER-2026-001234`.
    - A policy the payer confirms has ended is a _Completed_ verification with eligibility _Terminated_.
    - Changing a Completed record needs a reason.
    - Attachments are part of Phase 2.
- **PDFs (25 December 2026):**
    - The header shows the Lumora logo and the practice's name; there are no practice logos.
    - PDFs are written for the practice, so they show every field on the record.
    - Only Completed and Failed verifications have PDFs.
- **Reports (25 December 2026):**
    - A verification counts in the period of its verification date.
    - Days and months follow US Central time.
    - Only admins download reports. Employees see their own productivity on screen.
    - Working days are Monday to Saturday; admins can change them in Settings.
- **Imports (25 December 2026):**
    - Column names are recognised generically; the real sheets' headers can be added to the suggestions later.
    - A row without a status is Failed if it has a failure reason, Completed if it has an eligibility result, and otherwise Pending.
    - Employee names that match a staff account are credited; unknown names leave the employee blank and are listed.
- **Worklist (26 December 2026):**
    - A verification is due 2 working days before its date of service (Settings → Working days).
    - Admins assign work; staff claim unassigned work in their practices and hand it back.
    - Retrying a failed verification creates a new linked record, so the failure stays in history and reports.
    - Saving as Failed suggests a retry date (next working day for "Insurance company unavailable"), which staff can change.
- **Schedule import (26 December 2026):**
    - Admins and staff (for their own practices) import schedules; history imports stay admin-only.
    - An appointment that already has a verification for that patient and date isn't requested again.
    - New Pending verifications are unassigned; name, birth date and appointment date are required.
- **Go-live blocker:** real patient information must not be stored until the hosting provider (and any backup provider) has signed a HIPAA Business Associate Agreement. Shared cPanel hosting usually can't meet this. See [Architecture § 9](docs/01-architecture.md#9-hipaa-and-the-hosting-go-live-blocker).

## Running it locally

Only [Docker Desktop](https://www.docker.com/products/docker-desktop/) is needed. PHP, Composer, Node.js and the database all run in containers, and the PHP and JavaScript packages are kept in Docker volumes, not in this folder.

```sh
cd verification-app
cp .env.example .env
docker compose build
docker compose run --rm app composer install
docker compose run --rm app npm ci
docker compose run --rm app php artisan key:generate
# A second secret, for searching encrypted dates of birth and member IDs:
docker compose run --rm app php -r "echo 'BLIND_INDEX_KEY='.base64_encode(random_bytes(32)).PHP_EOL;" >> .env
# A third, for encrypting backups (only needed to try php artisan backup:run locally):
docker compose run --rm app php -r "echo 'BACKUP_KEY=base64:'.base64_encode(random_bytes(32)).PHP_EOL;" >> .env
docker compose up -d                                   # app, MariaDB, Mailpit
docker compose exec app php artisan migrate --seed     # tables + fake demo data
docker compose exec app npm run build                  # front-end assets
```

- **The app:** <http://localhost:8088>
- **Emails it sends (invitations, password resets):** <http://localhost:8025> (Mailpit)
- **Demo accounts:** `demo.admin@example.com` (admin), and `a.patel@example.com`, `j.moreno@example.com`, `s.iyer@example.com` (employees), all with the password `demo-password-123`. At first sign-in each one sets up an authenticator app.
- **Demo verifications:** six records in every status, plus about four months of earlier ones so the dashboard and reports have figures to show. All are for made-up patients whose last names are Sample, Example, Placeholder or Demo.
- **Live front-end reloading while editing:** `docker compose --profile frontend up -d vite`
- **Database created before Phase 7?** The backup tests need one more grant, which new databases get from `docker/db/init.sql`. Run once: `docker compose exec db mariadb -uroot -plocal-root-only -e "GRANT ALL PRIVILEGES ON verification_restore_drill.* TO 'verification'@'%';"`
- **Imports run on the queue.** Locally, process them with `docker compose exec app php artisan queue:work --stop-when-empty`. On the server, one cron job runs `php artisan schedule:run` every minute; the scheduler then works the queue for up to 50 seconds (see [Architecture § 8](docs/01-architecture.md#8-background-work-on-shared-hosting)).

### Checks

```sh
docker compose exec app php artisan test           # 282 tests, on the MariaDB test database
docker compose exec app vendor/bin/pint --test     # PHP code style
docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec app npm run check              # front-end lint and formatting
docker compose exec app npm run types:check        # TypeScript
```

The same checks, and the tests on both MariaDB 10.11 and MySQL 8.4, run on GitHub for every push that changes this folder ([workflow](../.github/workflows/verification-app.yml)).

## Rules for everyone working on this project

1. Never use real patient information in development, testing, screenshots or demos. Use the factories' and seeders' fake data only: demo practices end in "(Demo)" and demo emails use example.com.
2. Build one phase at a time, and don't start the next phase until the current one passes its tests.
3. Ask for approval before any major architecture change.
4. Dashboard numbers always come from the database. Never hard-code them.
5. The system records benefits exactly as the payer states them. It never calculates or assumes coverage.
