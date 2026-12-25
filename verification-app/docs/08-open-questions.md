# 8. Open questions for Lumora

Each question shows the phase that needs its answer. Answered questions say so in **bold**, with the date.

## Hosting and setup

1. **Host details (Phase 1).** Please check in cPanel, or ask the host:
    - the PHP versions offered (8.3 or newer is needed)
    - MySQL or MariaDB, and which version
    - whether SSH or the cPanel Terminal is available
    - whether cron jobs are allowed
    - the disk space, `memory_limit` and maximum upload size
    - whether the host will sign a HIPAA BAA, which most shared hosts won't
2. **App address (Phase 1).** Is `verify.lumora-healthcare.com` fine, with `verify-staging.lumora-healthcare.com` for testing?
3. **Record number format (Phase 1).** `VER-2026-001234` (one sequence for all practices, restarting each year), or a per-practice prefix such as `NS-2026-0001`?
    - **Answered 25 December 2026:** `VER-2026-001234`. The year follows US Central time.
4. **Size (Phase 1).** Roughly how many employees, practices and verifications a month? The design assumes about 10 employees, 10 practices and 1,500 verifications a month.

## Forms and rules

5. **"Policy terminated" (Phase 2).** The plan lists it as a _failure_ reason, but it also says eligibility and verification outcome must be tracked separately. If the payer confirms the policy is terminated, is that a **Completed** verification with eligibility **Terminated**? Or should it stay a failure reason, for cases where the call couldn't confirm anything?
    - **Answered 25 December 2026:** a confirmed termination is a Completed verification with eligibility Terminated.
    - The failure reason stays, labelled "Policy terminated (not confirmed)", for calls that couldn't confirm the details.
6. **Eligibility status values (Phase 2).** Is the list Active, Inactive, Terminated, Not yet effective and Unknown right? Anything to add?
    - **Built with this list.** A value can be added later without changing the database.
7. **Patient name (Phase 2).** The mockup splits it into first and last name, which makes search and duplicate checks reliable. Is that fine for your team?
    - **Built with first and last name.** Please confirm during the Phase 2 review.
8. **Editing completed records (Phase 2).** Should a change to a Completed record require a short reason? The reason would be stored in the audit log.
    - **Answered 25 December 2026:** yes. The reason is required, stored encrypted in the audit log, and shown in the record's status history.

## Reports

9. **Which date counts (Phase 5).** Should dashboard periods use the _verification date_ (the day the check was done, as designed), or the date the record was saved?
    - **Answered 25 December 2026:** the verification date.
10. **Timezone (Phase 5).** Should reports use US Central time (Lumora's published hours), or India time for the Vasai team?
    - **Answered 25 December 2026:** US Central time. Working days are Monday to Saturday, and admins can change them in Settings.
11. **CSV export (Phase 5).** Should employees be able to export CSV files of their own practices' records, or admins only (as designed)?
    - **Answered 25 December 2026:** admins only. Employees see their own productivity on screen.

## Data and retention

12. **Retention (Phase 2).** How long must verification records, PDFs and the audit log be kept? Client contracts or state rules may decide this. The design keeps everything, with the audit log for at least 6 years.
13. **Name search and encryption (Phase 2).** The design encrypts date of birth and member ID but keeps names searchable by their first letters. Encrypting names too would allow only exact-name search. Keep the design as it is?

## PDFs and migration

14. **PDF branding (Phase 3).** Is the Lumora header plus the practice name right? Who receives the PDFs (the practice, the patient, internal only), and should the practice's logo appear?
    - **Answered 25 December 2026:** the Lumora logo and the practice's name, with no practice logos. PDFs go to the practice, so they show every field on the record. Only Completed and Failed verifications have PDFs.
15. **Google Sheets samples (Phase 6).** Please share the **column headers** of each sheet type, with fake or blank rows only, and list the sheets to migrate. The column mapping and validation are built from these.
    - **Built generically, 25 December 2026:** common header names are recognised and an admin can match any column by hand. The real headers are still welcome, to add to the suggestions.
16. **Practice users later (no phase yet).** Will practices ever need their own login to view their records? The design leaves room for it, but it isn't planned.

## Go-live

17. **Password manager (Phase 7).** Which password manager does Lumora use, and which two people can open the entry holding the app's keys? Losing `APP_KEY` makes encrypted patient data unreadable for good, backups included ([runbook § 3](11-go-live-runbook.md#3-keys-and-secrets)).
18. **Alerts (Phase 7).** Which email address should be told when a nightly backup fails or the app goes down? It receives error messages only, never patient information.
19. **Acceptance testing (Phase 7).** Who tests on staging, and who signs the UAT sign-off ([UAT scenarios](10-uat-scenarios.md#sign-off))? The table suggests the operations lead, the verification team lead and the admin who manages accounts.
20. **Off-site backup storage (Phase 7).** Where should the nightly encrypted backups be copied? The provider needs a BAA. It may be the host's own off-site backup, or cloud storage such as Amazon S3 under the AWS BAA.
21. **The old sheets (Phase 7).** After the two-week parallel run, how long should the archived Google Sheets be kept, and is Lumora's Google Workspace covered by Google's BAA meanwhile?
