# Lumora Insurance Verification Management System

A secure web application for Lumora Healthcare LLP that replaces the Google Sheets used for dental insurance verification. It keeps every verification in one place, separated by dental practice, with short and full forms, PDFs, universal search, dashboards and employee productivity reports.

**Status: design review (first deliverable).** No application code has been written yet. Implementation starts with Phase 1 once this design is approved.

This folder is part of the `lumora-healthcare` repository, next to the public website in [`../website/`](../website/README.md). Nothing in this folder is ever uploaded to the website. **The repository is public**, so never commit secrets, `.env` files or any real patient data.

## Design documents

| # | Document | What it covers |
|---|----------|----------------|
| 1 | [Architecture](docs/01-architecture.md) | Technology stack, hosting, how requests, PDFs and imports flow, environments, deployment, and security and HIPAA |
| 2 | [Database schema](docs/02-database-schema.md) | Tables, relationships, indexes, per-practice data separation and encrypted fields |
| 3 | [Folder structure](docs/03-folder-structure.md) | How the code base is organised |
| 4 | [Sign-in and permissions](docs/04-auth-and-permissions.md) | Login, MFA, sessions, roles, practice assignments and the audit log |
| 5 | [Dashboard and reports](docs/05-dashboard-and-reports.md) | Every metric's definition, filters, charts and the queries behind them |
| 6 | [Wireframes](docs/06-wireframes.md) | Screen-by-screen notes for the clickable mockup |
| 7 | [Implementation plan](docs/07-implementation-plan.md) | The seven phases, their tasks and the tests each phase must pass |
| 8 | [Open questions](docs/08-open-questions.md) | Decisions needed from Lumora before or during Phase 1 |

**Clickable mockup** of all main screens, with fake sample data: <https://claude.ai/artifact/3voDCc6GiXGQC8KGRBy4n3>

## Key decisions so far

- **Stack:** Laravel (PHP 8.3+) and MySQL, with a React + TypeScript + Tailwind + shadcn/ui front end through Inertia. This replaces the Next.js + PostgreSQL stack in the original plan so the app can run on Lumora's cPanel hosting. Lumora approved this change on 24 December 2026. The reasons are in [Architecture § 2](docs/01-architecture.md#2-why-laravel-and-mysql-instead-of-nextjs-and-postgresql).
- **Access:** only Lumora staff sign in. Admins see every practice; each employee sees only the practices an admin assigns to them.
- **Sign-in:** email and password plus an authenticator-app code (MFA) for everyone, with a 15-minute idle timeout.
- **Go-live blocker:** real patient information must not be stored until the hosting provider (and any backup provider) has signed a HIPAA Business Associate Agreement. Shared cPanel hosting usually can't meet this. See [Architecture § 9](docs/01-architecture.md#9-hipaa-and-the-hosting-go-live-blocker).

## Rules for everyone working on this project

1. Never use real patient information in development, testing, screenshots or demos. Use the factories' fake data only.
2. Build one phase at a time, and don't start the next phase until the current one passes its tests.
3. Ask for approval before any major architecture change.
4. Dashboard numbers always come from the database. Never hard-code them.
5. The system records benefits exactly as the payer states them. It never calculates or assumes coverage.
