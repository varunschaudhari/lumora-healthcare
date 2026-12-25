# 2. Database schema (proposal)

MySQL 8.0+ or MariaDB 10.6+, InnoDB, `utf8mb4`. Every table here is built as a Laravel migration (the import tables in Phase 6).

## 1. Conventions

- **Primary keys:** ULIDs (`CHAR(26)`) for every business table, so record URLs can't be guessed or counted. Lookup tables such as `roles` use small integers.
- **Human-readable record number:** `VER-2026-001234`, unique, from a per-year sequence. It is shown on screens and PDFs; the ULID is used in URLs.
- **Practice ownership:** every practice-owned table has `client_id NOT NULL`. See § 4.
- **Status values** are `VARCHAR` columns backed by PHP enums, not MySQL `ENUM`, so adding a value needs no table rebuild.
- **Money** is `DECIMAL(10,2)` and percentages `DECIMAL(5,2)`, all nullable. Blank means "not stated by the payer", never zero. Nothing is calculated.
- **Timestamps** are stored in UTC. Dates the user enters (date of birth, date of service, verification date) are `DATE`.
- **No hard deletes** of verifications, patients or PDFs. Users are deactivated, not deleted.
- **Encrypted columns** end in `_enc` and hold Laravel-encrypted text. Where exact-match search is needed, a matching `_bidx` column holds a keyed hash. See § 5.

## 2. Entity relationships

```mermaid
erDiagram
  roles ||--o{ users : has
  users ||--o{ client_user : "assigned to"
  clients ||--o{ client_user : "has staff"
  clients ||--o{ patients : owns
  clients ||--o{ subscribers : owns
  clients ||--o{ verification_records : owns
  patients ||--o{ verification_records : "verified in"
  subscribers ||--o{ verification_records : "insured via"
  insurance_companies ||--o{ verification_records : "payer of"
  insurance_companies ||--o{ insurance_company_aliases : "known as"
  verification_records ||--o| verification_full_details : "full form"
  verification_records ||--o{ verification_benefits : coverage
  verification_records ||--o{ verification_frequency_limits : frequencies
  verification_records ||--o{ verification_custom_fields : extras
  verification_records ||--o{ verification_status_history : "status changes"
  verification_records ||--o{ verification_documents : attachments
  verification_records ||--o{ pdf_versions : PDFs
  users ||--o{ verification_records : "verified by"
  clients ||--o{ imports : "imported into"
  imports ||--o{ import_rows : rows
  users ||--o{ audit_logs : "acted"
```

How this maps to the entities suggested in the plan:

- **ShortVerificationDetails:** every short-form field is also on the full form, so the short-form fields live in `verification_records` itself. A separate table would only duplicate them. The full form adds `verification_full_details` plus the three child tables.
- **VerificationDocuments:** this holds files attached to a verification, such as a payer-portal screenshot. Generated PDFs have their own `pdf_versions` table.

## 3. Tables

### Users and access

**`roles`**: `id` (tinyint), `key` (`admin` | `employee`, unique), `name`. A third role, such as a practice user, can be added later without schema changes.

**`users`**

| Column                                            | Type                | Notes                                 |
| ------------------------------------------------- | ------------------- | ------------------------------------- |
| id                                                | ULID                |                                       |
| name                                              | varchar(120)        |                                       |
| email                                             | varchar(190) unique | Sign-in name                          |
| password                                          | varchar(255)        | bcrypt or argon2id hash               |
| role_id                                           | tinyint FK → roles  |                                       |
| is_active                                         | bool                | false = cannot sign in                |
| two_factor_secret                                 | text, encrypted     | Fortify                               |
| two_factor_recovery_codes                         | text, encrypted     | Fortify                               |
| two_factor_confirmed_at                           | timestamp null      | MFA is required before any page loads |
| password_changed_at, last_login_at, last_login_ip |                     |                                       |
| invited_by, deactivated_at, deactivated_by        |                     |                                       |
| created_at, updated_at                            |                     |                                       |

**`client_user`** (the employee ↔ practice assignment)

| Column                   | Type                | Notes                                           |
| ------------------------ | ------------------- | ----------------------------------------------- |
| client_id                | FK → clients        | PK part                                         |
| user_id                  | FK → users          | PK part                                         |
| can_edit_completed       | bool, default false | May change a verification after it is Completed |
| assigned_by, assigned_at |                     |                                                 |

Admins don't need rows here: they see all practices.

### Practices, patients and payers

**`clients`** (dental practices): `id`, `name`, `code` (short prefix such as `NS`, unique), `legal_name`, `phone`, `email`, `address_line1`, `address_line2`, `city`, `state`, `zip`, `timezone`, `is_active`, timestamps. Practices are deactivated, never deleted.

**`patients`**

| Column                 | Type             | Notes                                                                         |
| ---------------------- | ---------------- | ----------------------------------------------------------------------------- |
| id                     | ULID             |                                                                               |
| client_id              | FK → clients     |                                                                               |
| practice_patient_id    | varchar(50) null | The practice's own patient or chart number. Unique per practice when present. |
| first_name, last_name  | varchar(80)      | Plain text so they can be searched by prefix; see § 5                         |
| dob_enc                | text             | Encrypted date of birth                                                       |
| dob_bidx               | char(64)         | Keyed hash for exact search                                                   |
| created_by, timestamps |                  |                                                                               |

Indexes: unique `(client_id, practice_patient_id)`, `(client_id, last_name, first_name)`, `(client_id, dob_bidx)`, unique `(client_id, id)`.

Patients are **never merged automatically**. When a new verification or import row looks like an existing patient, the user picks the match or creates a new patient.

**`subscribers`**: `id`, `client_id`, `first_name`, `last_name`, `dob_enc`, `dob_bidx`, timestamps. One subscriber can cover several patients, for example a parent and children. When the relationship is "Self", the form copies the patient's details into the subscriber.

**`insurance_companies`** (shared by all practices, no PHI): `id`, `name`, `normalized_name` (unique), `default_payer_id`, `phone`, `website`, `claims_address`, `notes`, `is_active`.

**`insurance_company_aliases`**: `id`, `insurance_company_id`, `alias` (unique). For example, "Delta Dental of ST" → Delta Dental. Used by the import column mapping and kept when an admin confirms a mapping.

### Verifications

**`verification_records`**: one row per verification, never overwritten by a later verification.

| Group        | Columns                                                                                                                                                                                                                                                                                               |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Identity     | `id` (ULID), `record_number` (unique, `VER-YYYY-NNNNNN`), `client_id`, `form_type` (`short` \| `full`, fixed after the first save), `previous_verification_id` (set by Re-verify)                                                                                                                     |
| Patient      | `patient_id`, `subscriber_id`, `relationship_to_subscriber` (`self` \| `spouse` \| `child` \| `other`), `date_of_service`                                                                                                                                                                             |
| Insurance    | `insurance_company_id`, `plan_name`, `member_id_enc`, `member_id_bidx`, `group_name`, `group_number`, `payer_id`                                                                                                                                                                                      |
| Eligibility  | `verification_date`, `eligibility_status` (`active` \| `inactive` \| `terminated` \| `not_yet_effective` \| `unknown`, null while a draft), `effective_date`, `termination_date`, `individual_deductible`, `remaining_individual_deductible`, `annual_maximum`, `remaining_annual_maximum`            |
| Outcome      | `status` (`draft` \| `pending` \| `completed` \| `failed`), `failure_reason` (`payer_unavailable` \| `patient_not_found` \| `member_id_mismatch` \| `policy_terminated` \| `eligibility_not_found` \| `other`, required when failed), `failure_comment`, `completed_at`                               |
| Call notes   | `reference_number`, `rep_name`, `call_reference_number`, `remarks` (text)                                                                                                                                                                                                                             |
| People       | `verified_by` (the employee, set from the sign-in), `created_by`, `updated_by`                                                                                                                                                                                                                        |
| Housekeeping | `lock_version` (optimistic locking, stops two people overwriting each other), `source` (`manual` \| `import`), `import_id` null, timestamps                                                                                                                                                           |
| Worklist     | Added in Phase 8. `assigned_to`, `assigned_at` (who is working on it; null = unassigned), `due_on` (open work only, set by the app from `date_of_service` and the working days), `retry_on` (failed only: the day it comes back), `attempt` (1, or a failed verification's attempt + 1 for its retry) |

Two separate things are tracked:

- **`status`** is how the verification went.
- **`eligibility_status`** is what the payer said about coverage.

A patient found to be terminated is a _Completed_ verification with eligibility _Terminated_. See open question 5 about the "Policy terminated" failure reason.

Indexes:

- `(client_id, verification_date)`
- `(client_id, status, verification_date)`
- `(client_id, patient_id, verification_date)`
- `(verified_by, verification_date)`
- `(insurance_company_id, verification_date)`
- `(client_id, member_id_bidx)`
- `(client_id, group_number)`
- `(client_id, date_of_service)`
- unique `(client_id, id)`

Check constraints:

- `failure_reason` is required when `status = 'failed'`
- `termination_date >= effective_date`
- amounts are 0 or more

**`verification_full_details`** (one row per full-form verification): `verification_id` (PK, FK), `client_id`, `family_deductible`, `remaining_family_deductible`, `missing_tooth_clause` (`applies` \| `does_not_apply` \| `not_stated`), `missing_tooth_notes`, `replacement_limitations`, `downgrade_provisions`, `alternate_benefits`, `age_limitations`, `exclusions`, `coordination_of_benefits`, `out_of_network_benefits`, `claim_submission_address`, `payer_contact_details`. All of these are text, entered as stated.

**`verification_benefits`** (one row per coverage category): `id`, `verification_id`, `client_id`, `category` (`preventive` \| `basic` \| `major` \| `endodontics` \| `periodontics` \| `oral_surgery` \| `prosthodontics` \| `orthodontics`), `coverage_percent` (decimal, null), `coverage_text` (for answers like "Not covered"), `waiting_period`, `frequency_limits`, `remaining_benefits`, `restrictions`, `notes`. Unique `(verification_id, category)`.

**`verification_frequency_limits`**: `id`, `verification_id`, `client_id`, `procedure_key` (`prophylaxis` \| `bitewings` \| `full_mouth_xrays` \| `periodic_exam` \| `comprehensive_exam` \| `perio_maintenance` \| `scaling_root_planing` \| `other`), `procedure_label` (for "other"), `limit_text`, `last_service_date`, `notes`, `sort_order`.

**`verification_custom_fields`**: `id`, `verification_id`, `client_id`, `label`, `value`, `sort_order`. These hold the extra fields a payer or practice needs.

**`verification_status_history`**: `id`, `verification_id`, `client_id`, `from_status`, `to_status`, `failure_reason`, `comment`, `changed_by`, `changed_at`. It is written in the same transaction as every status change, and it powers the "failed attempts" productivity figure.

**`verification_documents`**: `id`, `verification_id`, `client_id`, `original_name`, `storage_path` (random name, encrypted file), `mime_type`, `size_bytes`, `sha256`, `uploaded_by`, `created_at`, `removed_at`, `removed_by`. Removing an attachment deletes the file and clears `storage_path`, but keeps the row.

**`pdf_versions`** (built in Phase 3): `id`, `verification_id`, `client_id`, `version_no`, `record_lock_version`, `form_type`, `storage_path`, `sha256`, `size_bytes`, `data_snapshot_enc` (encrypted: exactly what the PDF printed, already formatted), `reason` (`first` \| `changed`), `generated_by`, `generated_at`. Unique `(verification_id, version_no)`; `(client_id, verification_id)` must match the verification's practice. A new version is created only when what the PDF prints has changed since the latest version: an edit, or a renamed practice or insurance company. Comparing the printed data, rather than only `lock_version`, means a save without changes doesn't make a new version. Rows are never updated or deleted.

**`verification_number_sequences`**: `year` (PK), `last_number`. Incremented by one `INSERT … ON DUPLICATE KEY UPDATE` statement, which locks the row straight away, so two saves never get the same number and can't deadlock. The year follows the reporting timezone.

### Import, audit and settings

**`imports`**: `id`, `client_id`, `kind` (`history` \| `schedule`, added in Phase 9: past verifications, or a practice's appointments as Pending verifications), `uploaded_by`, `original_filename`, `storage_path`, `file_sha256` (warns when the same file is uploaded twice), `sheet_name`, `form_type`, `status` (`uploaded` \| `mapped` \| `validated` \| `importing` \| `completed` \| `failed` \| `cancelled`), `column_mapping` (JSON), `total_rows`, `valid_rows`, `duplicate_rows`, `error_rows`, `imported_rows`, `started_at`, `finished_at`, timestamps.

As built, an import's `status` is `uploaded` \| `checking` \| `checked` \| `importing` \| `completed` \| `failed` \| `cancelled`. It also has `started_by`, `sheets` (the workbook's sheet names), `problem` (why a check failed, never patient data), `headers`, `findings` (unknown employee and insurance company names, with counts), `skipped_rows`, `checked_at` and `raw_purged_at`. `verification_records (client_id, import_id)` references `imports (client_id, id)`.

**`import_rows`**: `id`, `import_id`, `client_id`, `row_number`, `status` (`valid` \| `error` \| `possible_duplicate` \| `imported` \| `skipped`), `raw_data_enc` (deleted 30 days after the import finishes), `errors` (JSON, field and message, no PHI), `candidate_patient_ids` (JSON), `resolution` (`link_existing` \| `create_new` \| `skip`), `patient_key` (a keyed hash of name, date of birth and patient ID: rows with the same key are one person and share a decision), `resolved_patient_id`, `verification_id`.

**`audit_logs`** (append-only: the app never updates or deletes rows):

| Column                   | Notes                                                                                                                                                                                                                                                                    |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| id                       | bigint auto-increment                                                                                                                                                                                                                                                    |
| occurred_at              | UTC                                                                                                                                                                                                                                                                      |
| user_id                  | null for failed sign-ins with an unknown email                                                                                                                                                                                                                           |
| client_id                | null for actions not tied to a practice                                                                                                                                                                                                                                  |
| action                   | e.g. `auth.login`, `auth.login_failed`, `auth.mfa_reset`, `verification.viewed`, `verification.created`, `verification.updated`, `verification.status_changed`, `pdf.generated`, `pdf.downloaded`, `export.csv`, `import.completed`, `user.assigned`, `user.deactivated` |
| subject_type, subject_id | the record acted on                                                                                                                                                                                                                                                      |
| changes                  | encrypted JSON of changed fields, old → new (MEDIUMTEXT: a large full form exceeds 64 KB once encrypted)                                                                                                                                                                 |
| reason                   | encrypted text: why the change was made, such as the required reason for editing a Completed verification                                                                                                                                                                |
| meta                     | JSON without PHI, e.g. the PDF version number                                                                                                                                                                                                                            |
| ip_address, user_agent   |                                                                                                                                                                                                                                                                          |

Indexes: `(client_id, occurred_at)`, `(subject_type, subject_id)`, `(user_id, occurred_at)`, `(action, occurred_at)`.

**`settings`**: `key` (PK), `value` (JSON), `updated_by`, `updated_at`. Holds app-wide options such as the session timeout shown on the Security tab.

Laravel's own tables: `sessions` (database driver, so sessions can be ended per user), `cache`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens`.

## 4. Practice-level data separation

Three layers, so a bug in one is caught by another:

1. **Query scope.** A `BelongsToClient` trait on every practice-owned model adds `WHERE client_id IN (...)` with the signed-in user's assigned practices. Admins skip the filter. Raw queries for reports go through one `ClientAccess` service that applies the same rule.
2. **Database constraints.** Child rows carry `client_id`, and their foreign keys include it. For example, `verification_records (client_id, patient_id)` references `patients (client_id, id)`, so a verification can't point at another practice's patient, even through a bug or a bad import.
3. **Tests.** Every list, search, report, export, PDF and file route has a test proving that a user assigned only to practice A gets nothing, or a 404, for practice B's data.

## 5. Encrypted fields and search

| Data                                                                                      | Stored as                                                            | Searchable how               |
| ----------------------------------------------------------------------------------------- | -------------------------------------------------------------------- | ---------------------------- |
| Date of birth (patient, subscriber)                                                       | Encrypted + keyed hash                                               | Exact date                   |
| Member ID                                                                                 | Encrypted + keyed hash (normalised: upper case, no spaces or dashes) | Exact                        |
| Two-factor secret and recovery codes                                                      | Encrypted                                                            | Not searched                 |
| Audit-log changes, import raw rows, PDF data snapshots                                    | Encrypted                                                            | Not searched                 |
| Patient and subscriber names                                                              | Plain text                                                           | Prefix of first or last name |
| Patient ID, group name or number, payer, record number, dates of service and verification | Plain text                                                           | Exact or prefix              |

- Encryption uses Laravel's encrypter: AES-256 with `APP_KEY`, rotated through `APP_PREVIOUS_KEYS`.
- The keyed hashes use a separate secret, `BLIND_INDEX_KEY`, so the hash can't be reversed without it.
- **Settings** (Phase 5): the `settings` table holds `reports.working_days`, a list of ISO weekday numbers (1 = Monday). Every change is audited.
- Search indexes (Phase 4): `(client_id, last_name, first_name)` and `(client_id, first_name)` on patients and subscribers, `(client_id, group_name)`, `(client_id, group_number)`, `(client_id, member_id_bidx)` and `(client_id, date_of_service)` on verification records.
- Names stay plain text because staff search by partial names. Encrypting them would mean exact-only name search. That trade-off is open question 13.

## 6. History and "never overwrite"

- **A new verification for the same patient** always creates a new `verification_records` row. The patient's history screen lists them all.
- **Editing a record** updates that row. The old and new values go to `audit_logs`, and the status change, if any, to `verification_status_history`.
- **PDFs** are immutable files. Each one keeps the exact data it was made from, so any past PDF can be explained.
