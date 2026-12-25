# 5. Dashboard and reports

Every number is a live database query over saved records. Nothing is hard-coded or typed in, and the dashboard only shows practices the viewer can access.

## 1. Filters

| Filter   | Options                                                  | Default    |
| -------- | -------------------------------------------------------- | ---------- |
| Period   | Day, Week (Mon–Sun), Month, Year, or a custom date range | This month |
| Practice | All the viewer's practices, or one                       | All        |
| Employee | Admins only: everyone or one                             | Everyone   |
| Form     | Short, Full, both                                        | Both       |

- **Which date decides the period:** a verification's `verification_date`, the day the check was done. Open question 9 asks Lumora to confirm this rather than the save date.
- **Timezone:** periods and "today" are calculated in US Central time to match Lumora's working hours. That is open question 10.

## 2. Metric definitions

Drafts are never counted: they are unfinished work.

| Metric                        | Definition                                                                                                                                                             |
| ----------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Total verifications           | Records in the period with status Pending, Completed or Failed                                                                                                         |
| Short forms / Full forms      | Total split by `form_type`                                                                                                                                             |
| Completed (successful)        | Status = Completed                                                                                                                                                     |
| Failed                        | Status = Failed                                                                                                                                                        |
| Pending                       | Status = Pending                                                                                                                                                       |
| Success rate                  | Completed ÷ (Completed + Failed). Pending is left out because it isn't finished.                                                                                       |
| Failure rate                  | Failed ÷ (Completed + Failed)                                                                                                                                          |
| Employee-wise counts          | The above, grouped by `verified_by`                                                                                                                                    |
| Practice-wise counts          | The above, grouped by `client_id`                                                                                                                                      |
| Insurance company-wise counts | The above, grouped by `insurance_company_id`                                                                                                                           |
| Failure reasons               | Failed records grouped by `failure_reason`, with counts and share of all failed                                                                                        |
| Eligibility results           | Completed records grouped by `eligibility_status` (Active, Inactive, Terminated…). Shown separately, because an ineligible patient is still a successful verification. |
| Month-to-month comparison     | The same metrics for the previous period of the same length; the change is shown as a percentage, or as percentage points for rates                                    |
| Trend                         | Completed and Failed per day (Week or Month view), per week (custom range) or per month (Year view)                                                                    |

**Current status versus attempts.** The dashboard counts each record by its _current_ status, so a record that failed on Monday and was completed on Tuesday counts once, as Completed. Productivity reports also count **failed attempts**: every change into Failed in `verification_status_history`. That way an employee's retries are still visible.

## 3. Employee productivity report

For each employee, in the chosen period:

| Column             | Source                                                                                                  |
| ------------------ | ------------------------------------------------------------------------------------------------------- |
| Total, Short, Full | Records they verified, drafts excluded                                                                  |
| Completed          | Their records now Completed                                                                             |
| Failed attempts    | Changes into Failed that they made (status history)                                                     |
| Pending            | Their records now Pending                                                                               |
| Per working day    | Total ÷ working days in the period (Monday–Saturday, matching Lumora's hours; configurable in Settings) |
| Daily productivity | Chart of records saved per working day                                                                  |

Admins see everyone. Employees see only their own row and chart.

## 4. Other reports

- **Monthly summary:** one row per month, with all the dashboard metrics. Downloadable as CSV or PDF.
- **Insurance companies:** volume, failed, failure rate and most common failure reason per payer.
- **Failure reasons:** a breakdown with drill-down to the list of failed records, each linking to the record.

## 5. How the numbers are calculated

- **Query:** one SQL query per widget, grouped on indexed columns. For example, the status cards are `COUNT(*) ... WHERE client_id IN (…) AND verification_date BETWEEN ? AND ? AND status <> 'draft' GROUP BY status, form_type`, which is served by the `(client_id, status, verification_date)` index.
- **Scale:** about 1,200 verifications a month is around 15,000 a year, which MySQL aggregates in milliseconds. No caching or pre-computed tables are needed at this size. If volumes grow 50×, a nightly summary table can be added without changing the screens.
- **One source:** a single `DashboardMetrics` service holds the formulas. It is unit-tested with known fake data, for example "3 completed + 1 failed = 75.0% success". The dashboard, reports and CSV exports all call it, so they always agree.

## 6. As built (Phase 5)

- **Answers used:** verification date (question 9), US Central time (question 10), downloads for admins only (question 11).
- **Working days:** Monday to Saturday to start with, changeable by admins in Settings → Reports. "Per working day" divides by the working days so far in the period, so a month in progress isn't averaged over days still to come.
- **Failed attempts** are dated by when the change into Failed happened (US Central), not by the verification date.
- **Trend:** per day for a week or month, per month for a year, and per day, week or month for a custom range, depending on its length. A single day has no trend. The chart stops at today.
- **No rate yet:** with nothing completed or failed, the rates show "—" rather than 0%.
- **Downloads:** CSV and PDF of the productivity, monthly summary and insurance company reports. A cell starting with =, +, - or @ gets a leading apostrophe, so a spreadsheet can't run it as a formula. Every download is audited.
- **Charts:** hand-drawn SVG with no chart library. Colours are the validated default categorical slots: blue for Completed and single-series charts, orange for Failed. Orange is under 3:1 contrast on white, so every chart carries labelled values and a table view.

## 7. Dashboard layout

See the **Dashboard** screen in the [clickable mockup](06-wireframes.md):

1. A header with the period buttons, practice filter and **New verification** button.
2. Six figure cards: Total, Short, Full, Completed (with success rate), Failed (with failure rate), Pending.
3. A trend chart (Completed and Failed per period) and the failure-reasons breakdown.
4. A month-to-month comparison table and a "By practice" table.
5. "By employee" and "By insurance company" tables, linking to the full reports.
