# 10. User acceptance testing

**For Lumora staff** testing the app on staging before it goes live. Each scenario is something you do in a normal day. Work through them with the demo accounts, mark each one Pass or Fail, and note anything that surprised you, even if it passed.

## Before you start

- **Use staging only:** the test address you're given once hosting is set up. Never the live address.
- **Use fake data only.** Every name, date of birth and member ID you type must be made up. Never use a real patient, even "just to try".
- **Demo accounts** (password `demo-password-123`; each sets up an authenticator app at first sign-in):
    - Admin: `demo.admin@example.com`
    - Employees: `a.patel@example.com` (Northside, Lakeview), `j.moreno@example.com` (Pine Ridge, Harbor), `s.iyer@example.com` (Northside, Harbor)
- **Note the time** for anything that felt slow.

Mark each step: ✅ Pass, ❌ Fail (with a note), or ⚠️ Passed but confusing.

## A. Signing in

| #   | Do this                                                                                 | You should see                                                                           | Result |
| --- | --------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- | ------ |
| A1  | Sign in as an employee for the first time                                               | You're asked to set up an authenticator app before anything else                         |        |
| A2  | Sign out, sign in again with the code from the app                                      | The dashboard                                                                            |        |
| A3  | As `s.iyer`, type the wrong password six times (do this last: the account stays locked) | From the sixth try you're told to wait 15 minutes; the admin dashboard lists the lockout |        |
| A4  | Leave the app untouched for 15 minutes                                                  | A warning 2 minutes before, then you're signed out                                       |        |
| A5  | Use "Forgot password" with your email, then with a made-up email                        | The same message both times; an email arrives only for your real demo account            |        |

## B. Recording a verification (employee)

| #   | Do this                                                                                               | You should see                                                                                      | Result |
| --- | ----------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- | ------ |
| B1  | New Verification → choose a practice → fill in a **short form** for a new made-up patient → Completed | It saves with a number like VER-2026-000123, and the record page shows everything you typed         |        |
| B2  | Start another verification for a patient with the **same name** as an existing one                    | The app shows the possible match and asks: this patient, or a different person? Nothing is merged   |        |
| B3  | Save one as **Failed**, choosing "Insurance company unavailable" and a comment                        | Saved as Failed with the reason; it shows in the status history                                     |        |
| B4  | Fill in a **full form**: deductibles, coverage percentages, frequency limits, extra fields            | Every value comes back exactly on the record page; blank amounts say "Not stated", not $0           |        |
| B5  | Save a verification as **Draft** with just a name, come back and finish it                            | The draft keeps what you typed; finishing it works                                                  |        |
| B6  | Open a Completed record and try **Edit** as `a.patel` (Northside) and as `j.moreno`                   | Patel can edit Northside completed records after giving a reason; Moreno can't see Northside at all |        |
| B7  | **Re-verify** an older record                                                                         | A new record starts with the patient and insurance filled in; the old record is unchanged           |        |
| B8  | Attach a PDF or photo to a record, then download it                                                   | It attaches and downloads; only staff of that practice can see it                                   |        |

## C. PDFs

| #   | Do this                                                     | You should see                                                                                            | Result |
| --- | ----------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- | ------ |
| C1  | On a Completed record, choose **Preview PDF**               | A US Letter PDF with the Lumora logo, the practice, every field, and "Page 1 of 1"; SAMPLE DATA across it |        |
| C2  | **Print** and **Download** the same record                  | The print dialog opens; the download is named like VER-2026-000123-v1.pdf                                 |        |
| C3  | Edit the record (with a reason), then preview the PDF again | Version 2 shows the change; version 1 is still listed and downloads unchanged                             |        |
| C4  | Look at a Pending record                                    | No PDF yet, with a note saying why                                                                        |        |

## D. Finding things

| #   | Do this                                                                       | You should see                                                      | Result |
| --- | ----------------------------------------------------------------------------- | ------------------------------------------------------------------- | ------ |
| D1  | Patient Search → Patient name → type the start of a first and last name       | Every matching verification, each with date of birth and patient ID |        |
| D2  | Search by member ID, by date of birth, and by verification ID                 | Exact matches only                                                  |        |
| D3  | Open a patient's **History**                                                  | Every verification for that patient, newest first                   |        |
| D4  | All Verifications → filter by employee and a date range, sort by patient name | Only the matching records, in that order                            |        |
| D5  | As `j.moreno`, search for a Northside patient                                 | Nothing: Moreno can't see Northside                                 |        |

## E. Dashboard and reports

| #   | Do this                                                                   | You should see                                     | Result |
| --- | ------------------------------------------------------------------------- | -------------------------------------------------- | ------ |
| E1  | Dashboard, this month: count by hand the verifications you made today     | The totals match your count; drafts aren't counted |        |
| E2  | Switch to Week, Year and a custom range; use the previous and next arrows | The figures change to match each period            |        |
| E3  | As an employee, open Reports                                              | Only your own productivity                         |        |
| E4  | As the admin, open the monthly summary and download it as CSV and as PDF  | The same numbers in the page, the CSV and the PDF  |        |
| E5  | As the admin, open Failure reasons and choose a reason                    | The failed verifications with that reason          |        |

## F. Admin tasks

| #   | Do this                                                           | You should see                                                                 | Result |
| --- | ----------------------------------------------------------------- | ------------------------------------------------------------------------------ | ------ |
| F1  | Invite a new employee, assign them one practice                   | The invitation email arrives; after signing in they see only that practice     |        |
| F2  | Deactivate that employee while they're signed in                  | They're signed out on their next click                                         |        |
| F3  | Add a practice and an insurance company with another name (alias) | Both appear in the new-verification form                                       |        |
| F4  | Change the working days in Settings → Working days                | "Per working day" in the productivity report changes, and open due dates move  |        |
| F5  | Open the audit log and filter by your own account                 | Your sign-ins, views, saves and downloads, with no patient details in the list |        |

## G. Importing a sheet (admin, fake data only)

| #   | Do this                                                                                           | You should see                                                                                     | Result |
| --- | ------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- | ------ |
| G1  | Make a copy of one real sheet's layout with **made-up rows**, download it as .xlsx, and upload it | The columns are matched to fields; correct any that are wrong                                      |        |
| G2  | Check the rows                                                                                    | Counts of ready rows, possible duplicates and errors; each error names the row and the problem     |        |
| G3  | Decide each possible duplicate, then import                                                       | The imported verifications appear under that practice, credited to the employee named in the sheet |        |
| G4  | Upload the same file again                                                                        | A warning that it was uploaded before                                                              |        |

## H. Worklist

| #   | Do this                                                                                                          | You should see                                                                                                                                               | Result |
| --- | ---------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------ |
| H1  | Create a Pending verification with a date of service next week, then open **Worklist**                           | It's under **Mine**, due 2 working days before that date; the dashboard strip counts it                                                                      |        |
| H2  | As an admin, assign it to a colleague from the Worklist; then, as the colleague, open their Worklist             | It has moved to them. Someone without access to that practice isn't offered in the list                                                                      |        |
| H3  | As the colleague, **Hand back** the verification; as someone else in that practice, **Claim** it from Unassigned | It moves to whoever claimed it. If two people claim at once, the second is told who has it                                                                   |        |
| H4  | Save a verification as Failed with "Insurance company unavailable"                                               | **Retry on** is filled in with the next working day; on that day it comes back to the worklist                                                               |        |
| H5  | Use **Retry** on it                                                                                              | A new verification opens with the patient, insurance and date of service filled in, marked attempt 2; the failed one stays as it was and leaves the worklist |        |
| H6  | Save a Failed verification with "Member ID mismatch" and no retry date                                           | It's listed under **Waiting for practice**, not under Mine                                                                                                   |        |
| H7  | As an employee, Worklist → **Import a schedule**: upload a made-up appointment list for one of your practices    | The columns are matched; rows without a birth date or with a past appointment are listed as errors                                                           |        |
| H8  | Decide any possible duplicate patients, then create the pending verifications                                    | Each appointment is a Pending verification under **Unassigned**, due 2 working days before it                                                                |        |
| H9  | Upload the next week's schedule, overlapping the first                                                           | Appointments that already have a verification for that date are left out and counted, not created again                                                      |        |

## Sign-off

When every scenario has passed, or each failure is fixed and retested, sign below. This is one of the conditions for going live, together with a passed restore drill and a signed BAA.

| Role                    | Name | Date | Signature |
| ----------------------- | ---- | ---- | --------- |
| Lumora operations lead  |      |      |           |
| Verification team lead  |      |      |           |
| Lumora admin (accounts) |      |      |           |

**Open issues found during testing:**

| #   | Scenario | What happened | Fixed? | Retested |
| --- | -------- | ------------- | ------ | -------- |
|     |          |               |        |          |
