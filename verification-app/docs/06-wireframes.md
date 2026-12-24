# 6. Wireframes

**Clickable mockup:** <https://claude.ai/artifact/3voDCc6GiXGQC8KGRBy4n3>

All 10 screens are on one canvas, plus the shared sidebar. Press **Play** on *Sign in* or *Dashboard* to click through: the sidebar, buttons and table links move between screens, and the filters and toggles work. Every name, ID and number is fake sample data.

The look follows Lumora's brand: a deep-teal sidebar, white work area, amber highlights and the Plus Jakarta Sans typeface. Buttons and form fields are at least 44 px tall, every field has a visible label, and status chips always carry text rather than colour alone.

| # | Screen | What to review |
|---|---|---|
| 1 | **Sign in + MFA** | A two-step sign-in (password, then a 6-digit authenticator code), lockout and recovery-code notes, and the PHI access notice. |
| 2 | **Dashboard** | The Day / Week / Month / Year buttons change the figure cards. A 6-month trend, failure reasons, December vs November, and practice, employee and payer tables. Drafts are excluded. |
| 3 | **New verification** | Pick the practice, then switch Short form / Full form: the full form adds family deductibles, the coverage table (8 categories × coverage %, waiting period, frequency, remaining, restrictions), frequency limitations, additional benefits and custom fields. A possible-duplicate notice shows that patients are never merged automatically. Choosing **Failed** status reveals the failure reason and comments. The employee name comes from the sign-in. The summary panel shows that the PDF is made from the saved record. |
| 4 | **All verifications** | Search plus practice, form, employee and date filters. The status tabs (All, Draft, Pending, Completed, Failed) filter the table. Each row shows status and eligibility separately, with View, Edit, PDF and Print. |
| 5 | **Patient search + history** | One search box with a "Search in" field list covering every field in the plan. The results show three patients with the same name and how to tell them apart (date of birth, patient ID, practice). Choosing one shows its verification history. |
| 6 | **Verification record** | The read-only record with status, eligibility and form chips. Edit, Re-verify (creates a new record) and Preview PDF. The PDF versions list, status history and audit log. |
| 7 | **PDF – US Letter** | Page 1 of the full-form PDF at actual Letter size: header with record number and PDF version, patient, insurance, eligibility and deductibles, coverage, footer with "Page 1 of 3", and the SAMPLE stamp used outside production. |
| 8 | **Reports** | Tabs for employee productivity (with failed attempts and per-working-day averages, plus a daily chart), the monthly summary, and insurance companies. CSV and PDF download. |
| 9 | **Employees** | The staff list with role, practices, status, MFA state and last sign-in. The edit panel ticks practice access per practice, with "Can edit completed verifications". Reset MFA and Deactivate. |
| 10 | **Settings – data import** | The three-step import: file, column matching with a check per column, and the "what we found" summary (ready, possible duplicates, errors). Import history. Tabs for practices, insurance companies and security settings. |

## Notes for reviewers

- **Comment on the canvas:** comments on the mockup can be left directly on any screen.
- **Not shown yet:** the attachment upload on a record, the audit-log page for admins, and the duplicate-resolution step of the import. They follow the same patterns and will be designed in their phases.
- **Mobile:** the layout works on a tablet; on a phone the sidebar stacks above the content. Day-to-day verification work is expected on desktop.
