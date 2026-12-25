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

> **Status (25 December 2026): built, and passing on GitHub on MariaDB 10.11 and MySQL 8.4.**
>
> - **Built:** items 1 to 7 below, attachments included. 140 tests passed at the end of Phase 2 (60 of them new), with clean code style, static analysis, front-end lint and TypeScript checks.
> - **Fixed in Phase 3:** a full form at its largest allowed size couldn't be saved, because its encrypted audit entry didn't fit the `audit_logs.changes` column. The column is now MEDIUMTEXT, and a test saves the largest form.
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

> **Status (25 December 2026): built and pushed; all 160 tests passed locally on MariaDB 10.11 and MySQL 8.4.** On GitHub the MySQL 8.4 job passed and the MariaDB job failed once. The likely cause is a Phase 2 test that could fail at random: it looked for "XZT" inside encrypted text, where those three letters can appear by chance. It is fixed in Phase 4.
>
> - **Built:** items 1 to 4 below. The 20 new tests cover what each PDF shows, versions, access and auditing, plus the largest-form fix above.
> - **Lumora's answers used:** the Lumora logo and the practice's name in the header (no practice logos); PDFs are written for the practice, so they show every field; only Completed and Failed verifications have PDFs.
> - **How versions work:** a new version is made only when something the PDF prints has changed: an edit, or a renamed practice or insurance company. Saving without changes doesn't make one. Each version keeps the exact data it printed, encrypted, and earlier versions stay downloadable even if the record goes back to Pending.
> - **Print** loads the PDF in a hidden frame and opens the browser's print dialog. If the browser won't print from a frame, the PDF opens in a new tab.
> - **One template** renders both forms from the stored data, so a PDF can never show anything that isn't in its version's data.
> - **Not built:** bulk PDFs for many records at once, which isn't in this phase.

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

> **Status (25 December 2026): built and pushed; all 189 tests passed on GitHub on MariaDB 10.11 and MySQL 8.4.** In Phase 5, name and patient searches were changed to look up the matching patients first. MySQL had picked a slow plan for them when its table statistics were out of date (see Phase 5).
>
> - **Built:** items 1 to 3 below. The 29 new tests cover every search field, practice separation, same-name patients, the audit log, filters, sorting and paging, patient history, and the 10,000-record speed check.
> - **Search** (Patient Search in the sidebar):
>     - Choose a field, then type the term.
>     - Patient and subscriber names: every word must be the start of the first or last name, in either order, so "Ave Sam" finds Avery Sample.
>     - Patient ID, group name and group number: match from the start.
>     - Insurance company: any part of its name or one of its other names.
>     - Member ID and date of birth: exact match, because they are encrypted.
>     - Verification ID: the full ID or just its last digits.
>     - Dates: typed as 12/24/2026 or 2026-12-24.
> - **Filters** on both the search page and All Verifications: practice, status, form, employee (who recorded the outcome), a verification date range, and sorting.
> - **Results** show each patient's date of birth and patient ID, so patients who share a name are separate rows. Each row has View, Edit (when allowed), PDF and Print (Completed and Failed only), and History.
> - **Patient history** lists every verification of one patient, newest first, with Re-verify from the latest one.
> - **Audit:** a search is logged with the field, the names of the filters and the number of results, never what was typed. Opening a patient's history is logged.
> - **Speed:** with 10,000 records, each search took 0.06 to 0.3 seconds on the development machine. New indexes cover first-name and group-name searches.
> - **Also fixed:** the test that could fail at random (see Phase 3). GitHub now shows each failing test's name and message on the run's summary page.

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

> **Status (25 December 2026): built and pushed; all 216 tests passed on GitHub on MariaDB 10.11 and MySQL 8.4.**
>
> - **Built:** items 1 to 3 below, plus a failure-reasons report that lists the failed verifications behind each reason, and a Reports tab in Settings for working days.
> - **Lumora's answers used:** the verification date decides the period; days and months follow US Central time; only admins download reports; working days are Monday to Saturday (changeable in Settings).
> - **Who sees what:** admins see every practice, employee and report. Employees see their assigned practices on the dashboard, only their own row in the employee table, and only their own productivity under Reports.
> - **Rules, as built:**
>     - Drafts are never counted.
>     - The success rate is Completed ÷ (Completed + Failed); with nothing finished it shows "—", not 0%.
>     - Failed attempts count every change into Failed, on the day it happened.
>     - "Per working day" divides by the working days so far in the period.
>     - Counts change as a percentage on the previous period; rates change in percentage points.
> - **Downloads:** CSV (spreadsheet formulas in names are neutralised) and US Letter PDF, each audited.
> - **Charts:** colours from the validated default palette (blue for Completed, orange for Failed). Every chart has a "Show table" view, hover and keyboard read-outs, and labelled values.
> - **Tests:** the 27 new tests check every figure against hand-counted numbers on a fixed fake data set. They also prove that the dashboard, report and CSV agree, and that employees see only their own productivity.
> - **Also fixed:** on MySQL, a patient-name search over 10,000 records could take 18 seconds when the table statistics were out of date. The matching patients are now looked up first, and every search takes well under a second on both databases.
> - **Demo data:** about four months of made-up history, saved as of each verification's own date, so the dashboard and reports show realistic figures in a demo.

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

> **Status (25 December 2026): built; all 233 tests pass locally on MariaDB 10.11 and MySQL 8.4.**
>
> - **Built:** items 1 to 4 below (Settings → Data import, admins only). Item 5, the migration plan, waits for the real sheets and the BAA.
> - **Lumora's answers used:**
>     - Column names are recognised generically. An admin confirms or changes each column's field, and the real headers (open question 15) can be added to the suggestions later.
>     - A row without a status is inferred: Failed with a failure reason, Completed with an eligibility result, otherwise Pending.
>     - Employee names are matched to staff accounts, ignoring case. An unknown name leaves the employee blank and is listed.
> - **Steps:**
>     1. Upload (the same file twice is caught).
>     2. Choose the sheet of a workbook.
>     3. Match the columns.
>     4. Check the rows.
>     5. Match unknown insurance company names to companies (remembered as other names).
>     6. Decide each possible duplicate patient: use the existing patient, keep as new, or leave out. Bulk actions cover exact matches and the rest.
>     7. Import.
> - **Safety:**
>     - Nothing is merged without a decision.
>     - Rows with the same name, date of birth and patient ID in one file are one person.
>     - Each batch is one transaction that also marks its rows imported, so an interrupted import resumes without duplicates.
>     - Imported records keep the sheet's employee, and their status history is dated to the verification day, so reports count them when they happened.
> - **Privacy:**
>     - The file and raw rows are stored encrypted, and deleted 30 days after the import finishes (`imports:purge-raw`, scheduled daily).
>     - Error messages and the error report name the field and problem, never the value.
> - **Queue:** checks and imports run as queued jobs in batches of 200 rows, processed by the cron-driven worker on the server.
> - **Also fixed:** `row_number` is a reserved word in MySQL 8; the one hand-written query using it now quotes it. The test run's memory limit is 512 MB, and the 10,000-record test writes its rows in chunks.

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

> **Status (25 December 2026): everything that doesn't need the server is built and tested; all 261 tests pass locally on MariaDB 10.11 and MySQL 8.4. Go-live waits on Lumora.**
>
> - **Security review** ([09](09-security-review.md)): a sweep of every route (sign-in, MFA, admin-only, CSRF, rate limits) and tests of the main flows (script and SQL injection, extra form fields, file names, error pages). Three fixes:
>     - Inertia DevTools is off unless switched on deliberately.
>     - "Forgot password" no longer reveals whether an account exists.
>     - Password recovery is limited per visitor.
> - **Backups:** `backup:run` writes the database and private files into one file encrypted with its own `BACKUP_KEY`, nightly at 2:00 a.m. Central, keeping 35 daily and 12 monthly copies. `backup:verify` checks it at 2:30. `backup:restore` restores into a separate database, never the live one, then compares row counts and checks the server's `APP_KEY` reads the copy. Failures are emailed to `LUMORA_OPS_EMAIL`. Pure PHP, so it needs no `mysqldump` on the host.
> - **Go-live tools:** `users:invite-admin` invites the first admin on a new server. The queue worker is now on the scheduler, so the server needs one cron line. Composer requires the `sodium`, `zlib` and `pdo_mysql` extensions, so a server missing one fails at deploy.
> - **Documents:** [UAT scenarios](10-uat-scenarios.md) for Lumora's testers, with a sign-off table, and the [go-live runbook](11-go-live-runbook.md): server setup, key handling, backups, the restore drill and its log, disaster recovery, monitoring, the sheets migration, the parallel run and rollback.
> - **Waiting on Lumora:**
>     1. Host details ([open question 1](08-open-questions.md)), then staging, its deploy workflow and the off-site backup copy.
>     2. Signed BAAs with the host and the backup storage provider.
>     3. UAT on staging and its written sign-off.
>     4. The restore drill on staging, then production set-up and go-live.

**Build and check**

1. **Security review:** headers, CSP, CSRF, access rules on every route, file access, dependency audit, and an OWASP-style test of the main flows.
2. **Backups:** the restore drill, a check of the encrypted backups, and the key-handling runbook.
3. **User acceptance testing:** Lumora staff run real-life scenarios on staging with fake data and sign them off.
4. **Production:** set up only after the hosting BAA is signed: production subdomain, database, cron, backups and monitoring.
5. **Go-live:** import historical data, a period running alongside the sheets, then the sheets are retired.

**Exit criteria:** Lumora's written sign-off on the UAT scenarios, a passed restore drill, and a signed BAA on file.

## Phase 8: Worklist

> **Status (26 December 2026): built; all 277 tests pass locally on MariaDB 10.11 and MySQL 8.4.**
>
> - **Lumora's answers used:**
>     - A verification is due **2 working days before its date of service**, changeable in Settings → Working days. Without a date of service it is due the next working day after it was created.
>     - **Admins assign; staff claim** unassigned work in their own practices, and hand it back.
>     - **A retry is a new linked record**, like Re-verify: the failed attempt stays in history and in the failure-reason reports.
>     - Saving as Failed **suggests a retry date** (the next working day for "Insurance company unavailable", none for the other reasons); staff can change or clear it.
> - **Built:**
>     1. **Worklist page** with tabs Mine, Unassigned, Everyone (admins) and Waiting for practice, grouped into Overdue, Due today, Due on the next working day, and Later. Filters by practice, and for admins by person.
>     2. **Due dates**, stored on open work and recalculated when the working days or the lead time change.
>     3. **Assigning:** new verifications go to whoever starts them (imports stay unassigned). Claiming is one conditional update, so two people can't both get the same item. Assigning never changes the record or its lock version. Every change is audited (`verification.assigned`).
>     4. **Retry:** a **Retry on** date on failed verifications; **Retry** starts a new verification with the patient, insurance and date of service, as attempt 2, 3 and so on. A failed verification leaves the worklist once a newer one follows it up.
>     5. A **"Your worklist"** strip on the dashboard, and a Worklist card on each open record.
> - **Waiting for practice** lists failed verifications from the last 30 days without a retry date, so history and imported sheets don't fill it.

**Tests that pass**

- Due dates count working days backwards from the date of service, skip non-working days, and move when Settings change.
- Each person sees their own and unassigned work from their practices only, most urgent first; employees don't get the Everyone tab.
- A second person claiming the same item is refused and told who has it; only the assignee or an admin can hand it back; only admins assign, and only to active staff with access to the practice; finished work can't be assigned.
- Assigning doesn't interrupt someone editing the record.
- A failed verification with a retry date comes back until a retry follows it up; the retry is the next attempt and keeps the date of service; a retry date is cleared when the record stops being Failed.

## Phase 9: Appointment schedule import

> **Status (26 December 2026): built; all 282 tests pass locally on MariaDB 10.11 and MySQL 8.4.**
>
> - **Lumora's answers used:**
>     - **Admins and staff** import schedules: staff for their own practices, from the Worklist (Import a schedule). History imports stay admin-only under Settings.
>     - An appointment is **left out when the patient already has a verification for that date of service**; every other appointment gets one.
>     - The new Pending verifications are **unassigned**, for staff to claim or an admin to assign.
>     - **Patient name, date of birth and appointment date** are required; insurance and member ID are optional and can be filled in later.
> - **Built:** an import `kind` (history or schedule) on the existing import steps, so schedules reuse the upload, column matching, row check, insurance name matching and duplicate-patient decisions (nothing merged without a decision).
>     - A schedule only offers patient, subscriber, insurance and appointment columns; nothing about an outcome.
>     - Each good row becomes a Pending verification, due before the appointment, on the worklist's Unassigned tab.
>     - Appointments in the past are errors.
>     - Schedules have their own pages (Schedules, Import a schedule) outside Settings, and each kind's routes only open their own kind of import.

**Tests that pass**

- A schedule's good rows become unassigned Pending verifications with the right date of service and due date; missing birth dates, past appointments and unknown insurance names are errors; insurance can be missing.
- An appointment that already has a verification for that date, or appears twice in the file, isn't created again, and is counted.
- Possible duplicate patients still need a decision.
- Outcome columns aren't offered for a schedule.
- Staff import only for their own practices; other practices' schedules are not found; history and schedule imports never open through each other's pages.

## What Phase 1 still needs

1. **Host details** (open question 1), so the staging deploy workflow can be written and tested against the real server.
2. **GitHub Actions secrets** for the staging deploy (SSH or FTP details), added to the `lumora-healthcare` repository.
3. **Lumora's review** of Phase 1 on staging with the demo accounts, before Phase 2 starts.
