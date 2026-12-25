# 4. Sign-in and permissions

## 1. Who can sign in

Only Lumora staff. There is no self sign-up: an admin invites each person. Dental practices don't get their own logins in this version, though the role table leaves room for that later.

## 2. Signing in

```mermaid
sequenceDiagram
  actor E as Employee
  participant A as App
  E->>A: Email + password
  A->>A: Rate limit (5 tries / 15 min per email + IP)
  alt wrong password
    A-->>E: Generic error ("email or password is incorrect")
    A->>A: audit auth.login_failed
  else correct
    A-->>E: Ask for 6-digit authenticator code
    E->>A: Code (or a recovery code)
    A->>A: Check TOTP (30-second window, small clock drift allowed)
    A-->>E: Signed in, new session id
    A->>A: audit auth.login
  end
```

- **Invitation:** an admin enters the name, email, role and practices. The person gets an emailed link, valid for 48 hours, to set a password. At their first sign-in they set up an authenticator app (QR code) and save 8 one-time recovery codes. **No page loads until MFA is set up.**
- **Passwords:**
    - at least 12 characters
    - checked against known breached passwords through the k-anonymity "Have I Been Pwned" range check, so only the first five characters of a hash leave the server
    - stored as bcrypt or argon2id hashes
- **MFA:** required for every account and can't be turned off. `LUMORA_MFA_REQUIRED=false` makes it optional on a test server (anyone who sets it up is still asked for codes); it must be `true` wherever real patient data is stored. Codes work in Google Authenticator, Microsoft Authenticator and similar apps. An admin can reset someone's MFA (for a lost phone); the reset is audited and the person must set MFA up again at next sign-in.
- **Lockout:** after 5 failed attempts the email + IP pair is blocked for 15 minutes, and admins see a notice.
- **No "remember me", no passkeys:** "remember me" would keep someone signed in for years and bypass the idle timeout, so the app ignores it. Passkeys (part of the starter kit) are switched off, because they would let someone sign in without the password and authenticator-code steps.
- **Counting failures:** only wrong passwords count towards the lockout, and each counts once. A successful sign-in clears the count.
- **Password reset:** an emailed link valid for 30 minutes. The email holds no patient information.

## 3. Sessions

| Setting                        | Value                                                                                                               |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------- |
| Storage                        | Database (`sessions` table), so an admin can end someone's sessions                                                 |
| Idle timeout                   | 15 minutes, then the user must sign in again                                                                        |
| Maximum session length         | 12 hours, even when active                                                                                          |
| Cookie                         | `Secure`, `HttpOnly`, `SameSite=Lax`, encrypted                                                                     |
| On sign-in                     | Session id regenerated                                                                                              |
| On deactivation or role change | All of that user's sessions are deleted at once                                                                     |
| Idle warning                   | A dialog at 13 minutes offers "Stay signed in"; unsaved form data is kept as a browser-side draft only after asking |

## 4. Roles and what they can do

| Action                                                 | Admin                                                                              | Employee                                                        |
| ------------------------------------------------------ | ---------------------------------------------------------------------------------- | --------------------------------------------------------------- |
| See practices                                          | All                                                                                | Only those assigned                                             |
| Create a verification                                  | Any practice                                                                       | Assigned practices                                              |
| Edit a Draft or Pending verification                   | Yes                                                                                | Yes, in assigned practices                                      |
| Edit a Completed verification                          | Yes                                                                                | Only where the assignment has **Can edit completed**            |
| Change status (Pending, Completed, Failed)             | Yes                                                                                | Yes, in assigned practices                                      |
| Worklist: claim unassigned work, hand back your own    | Yes                                                                                | Yes, in assigned practices                                      |
| Worklist: assign work to someone                       | Yes, to active staff who can see that practice                                     | No                                                              |
| Delete a verification                                  | No one. Records are permanent; a wrong record is corrected and the change audited. | No                                                              |
| Preview, download or print PDFs                        | Yes                                                                                | Assigned practices                                              |
| Universal search and history                           | All practices                                                                      | Assigned practices                                              |
| Dashboard                                              | All practices, all employees                                                       | Assigned practices; the employee table shows only their own row |
| Reports                                                | All                                                                                | Their own productivity only                                     |
| Employees page (invite, assign, deactivate, reset MFA) | Yes                                                                                | No                                                              |
| Settings (practices, payers, history import, security) | Yes                                                                                | No                                                              |
| Import an appointment schedule                         | Any practice                                                                       | Assigned practices                                              |
| Export CSV                                             | Yes                                                                                | No (open question 11, answered)                                 |
| View the audit log                                     | Yes                                                                                | No                                                              |

How this is enforced:

- **Routes:** every route sits behind `auth`, `mfa`, `active` and session-timeout middleware.
- **Policies:** each controller action calls a policy (`VerificationPolicy::update` checks the practice assignment and, for Completed records, `can_edit_completed`).
- **Data:** practice-owned models are filtered by the `BelongsToClient` scope (see [schema § 4](02-database-schema.md#4-practice-level-data-separation)). A record from a practice the user can't see returns **404**, not 403, so its existence isn't revealed.
- **Screens:** the React pages hide buttons the user can't use, but the server never relies on that.

## 5. Audit log

Every one of these writes an `audit_logs` row:

| Area          | Events                                                                                                                                                               |
| ------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Sign-in       | login, failed login, logout, idle timeout, MFA set up, MFA reset, password changed, password reset                                                                   |
| Verifications | viewed, created, updated (with encrypted field changes), status changed, re-verified; patient history viewed                                                         |
| PDFs          | generated (version), previewed, downloaded, printed                                                                                                                  |
| Data out      | report downloaded (CSV or PDF), with the report, format, period and the filters used                                                                                 |
| Import        | uploaded, mapping confirmed, checked, insurance names matched, duplicate resolved, started, resumed, completed, cancelled, error report downloaded, raw data deleted |
| Admin         | user invited, role changed, practices assigned or removed, user deactivated or reactivated, setting changed                                                          |

- **Searches** are logged as "search performed" with the field searched, the names of the filters used and the number of results, never the search text, because the text often contains a patient name.
- **Retention:** the audit log is kept for at least 6 years; open question 12 asks Lumora to confirm.
- **Viewing:** admins can filter it by user, practice, record or date.
