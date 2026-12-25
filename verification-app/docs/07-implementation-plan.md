# 7. Implementation plan

One phase at a time. Each phase ends with its tests passing in CI and a short demo on staging with fake data. The next phase starts only after Lumora approves the demo.

## Phase 1: Project setup, sign-in, database, layout, practices and employees

> **Status (24 December 2026): built and passing locally, except the staging deploy.**
>
> - **Built:** items 1 to 8 below; all 80 tests pass on MariaDB and MySQL 8.4, with clean code style, static analysis, front-end lint and TypeScript checks.
> - **Waiting:** item 9, the staging deploy. It needs the host details in open question 1 (PHP version, SSH or Terminal, cron).
> - **Defaults used until Lumora answers:** the open questions about the web address (`verify.lumora-healthcare.com`) and the reporting timezone (US Central).

**Build**

1. **Project:** a new Laravel project with the React starter kit (Inertia, TypeScript, Tailwind, shadcn/ui) and Docker Compose for local work. CI in GitHub Actions: tests, `composer audit`, `npm audit`, type check, lint.
2. **Base tables:** migrations for `roles`, `users`, `clients`, `client_user`, `insurance_companies`, `insurance_company_aliases`, `settings`, `audit_logs` and Laravel's own tables.
3. **Sign-in:** Fortify with mandatory TOTP MFA, recovery codes, lockout, invitations, password reset, the 15-minute idle and 12-hour maximum session, and deactivation that ends sessions.
4. **Access rules:** the `BelongsToClient` scope, the `ClientAccess` service, policies, and the 404-for-other-practices rule.
5. **Layout:** the AppShell and sidebar from the mockup, plus an empty dashboard frame.
6. **Admin screens:** the Employees page (invite, role, practice assignment, can-edit-completed, deactivate, reset MFA) and Settings → Practices and Insurance companies.
7. **Audit:** the AuditLogger, wired to every sign-in and admin event.
8. **Seeders:** roles, demo practices, demo payers and demo users, all obviously fake.
9. **Deploy:** the deploy workflow to a **staging** subdomain on cPanel, and a written deployment guide.

**Tests that must pass**

- **Sign-in:** without MFA no page loads; a wrong code fails; a recovery code works only once; the 6th failed attempt is locked out.
- **Sessions:** sessions expire after 15 idle minutes; a deactivated user is signed out at once.
- **Access:** an employee sees only assigned practices; another practice's URL returns 404; an employee can't open Employees or Settings.
- **Audit:** every admin action writes an audit row.

## Phase 2: Short and full forms, records and statuses

> **Status (25 December 2026): built and passing locally.**
>
> - **Built:** items 1 to 7 below, attachments included. All 140 tests pass on MariaDB (60 of them new for Phase 2), with clean code style, static analysis, front-end lint and TypeScript checks. MySQL 8.4 is covered by CI on GitHub.
> - **Lumora's answers used:** record numbers like `VER-2026-001234`; a confirmed termination is Completed with eligibility Terminated; editing a Completed record needs a reason.
> - **Rules the app enforces:**
>     - Patients are never merged: a possible match must be chosen, or confirmed as a different person.
>     - A saved record never goes back to Draft.
>     - The form type is fixed after the first save; Re-verify starts a new record with the other form.
>     - Attaching or removing files follows the edit rule. Anyone who can see the practice can download.
> - **Dashboard figures** stay empty until Phase 5, rather than showing sample numbers.

**Build**

1. **Tables:** migrations for `patients`, `subscribers`, `verification_records`, `verification_full_details`, `verification_benefits`, `verification_frequency_limits`, `verification_custom_fields`, `verification_status_history`, `verification_number_sequences` and `verification_documents`.
2. **Encryption:** encrypted date of birth and member ID, with blind indexes.
3. **New verification:** a short/full switch, patient matching that never merges automatically, and an insurance company picker.
4. **Validation:** server-side Form Requests for both forms, with matching messages in the form.
5. **Saving:** save as Draft, Pending, Completed or Failed; failure reason required when failed; status history written; optimistic locking so two people can't overwrite each other.
6. **Screens:** the record view, Edit (with the can-edit-completed rule), and Re-verify, which creates a new record.
7. **Attachments** (optional): file upload on a record, stored encrypted.

**Tests that must pass**

- Every field of both forms saves and reloads exactly. Blank amounts stay blank, not 0.
- A new verification for the same patient never changes an earlier one.
- The failure reason is required only for Failed; eligibility status and verification status are stored separately.
- An employee without can-edit-completed can't edit a Completed record, from the screen or by a direct request.
- Two people editing the same record: the second save is refused with a clear message.
- Record numbers are unique, even when saved at the same moment.

## Phase 3: PDFs

**Build**

1. **PDF files:** mPDF templates for the short and full forms (US Letter, headers, "Page X of Y", employee and dates).
2. **Viewing:** preview in the browser, download, and print through the browser's PDF viewer.
3. **Versions:** the `pdf_versions` table, with a new version only when the record changed, a data snapshot, and the version list on the record.
4. **Protection:** a SAMPLE stamp outside production, and a permission-checked download route.

**Tests that must pass**

- The text of each PDF matches the saved record field by field, for both forms.
- Editing a record and regenerating creates v2, and v1 can still be downloaded unchanged.
- Another practice's PDF URL returns 404; every download is audited.
- Page numbers are correct on a long full form.

## Phase 4: Universal search and patient history

**Build**

1. **Search:** the universal search over every field listed in the plan: prefix search on names, exact search on member ID, date of birth and record number.
2. **Filters:** practice, status, form, employee and date ranges, plus sorting and pagination.
3. **Patient history:** the history panel, and View, Edit, PDF and Print from search results.

**Tests that must pass**

- Each search field finds the right records and nothing from other practices.
- Same-name patients appear as separate rows.
- Search terms are not written to the audit log.
- 10,000 fake records return in under 1 second.

## Phase 5: Dashboard, reports and productivity

**Build**

1. **One formula source:** the `DashboardMetrics` service.
2. **Dashboard:** the figure cards, trend chart, failure reasons, eligibility results, month-to-month comparison, and the practice, employee and payer tables.
3. **Reports:** employee productivity (including failed attempts from status history), the monthly summary and the insurance-company report, each downloadable as CSV or PDF.

**Tests that must pass**

- Each metric equals a hand-counted result on a fixed fake data set (the expected numbers are written in the test).
- Drafts are excluded; success rate ignores Pending.
- The dashboard, report and CSV agree.
- An employee sees only their own productivity.

## Phase 6: Google Sheets migration and import

**Build**

1. **Upload:** `.xlsx` and `.csv` files, read with OpenSpout.
2. **Column mapping:** suggestions plus aliases.
3. **Checks:** row validation, a possible-duplicate review (link or keep as new, never auto-merge), and an error report.
4. **Running the import:** batches on the queue, import history, and a 30-day clean-up of raw rows.
5. **Migration plan:** a dry run of each real sheet on staging with **de-identified copies**, then the real import on production after the BAA.

**Tests that must pass**

- A sample file with known errors produces exactly those errors.
- A possible duplicate is never merged without a decision.
- Re-uploading the same file is detected.
- An interrupted import can be resumed without creating duplicate records.

## Phase 7: Security testing, user acceptance and go-live

**Build and check**

1. **Security review:** headers, CSP, CSRF, access rules on every route, file access, dependency audit, and an OWASP-style test of the main flows.
2. **Backups:** the restore drill, a check of the encrypted backups, and the key-handling runbook.
3. **User acceptance testing:** Lumora staff run real-life scenarios on staging with fake data and sign them off.
4. **Production:** set up only after the hosting BAA is signed: production subdomain, database, cron, backups and monitoring.
5. **Go-live:** import historical data, a period running alongside the sheets, then the sheets are retired.

**Exit criteria:** Lumora's written sign-off on the UAT scenarios, a passed restore drill, and a signed BAA on file.

## What Phase 1 still needs

1. **Host details** (open question 1), so the staging deploy workflow can be written and tested against the real server.
2. **GitHub Actions secrets** for the staging deploy (SSH or FTP details), added to the `lumora-healthcare` repository.
3. **Lumora's review** of Phase 1 on staging with the demo accounts, before Phase 2 starts.
