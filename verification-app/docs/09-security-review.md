# 9. Security review (Phase 7)

**Done 25 December 2026** on the code in this repository, before staging exists. The checks that need the live server are listed at the end; they are part of go-live.

## How it was checked

- **Automated tests that check by rule.** `tests/Feature/Security/RouteSecurityTest.php` walks every route in the app:
    - each one needs sign-in with two-factor, unless it's on a short public list
    - every admin route refuses an employee
    - every signed-in route sends a visitor to sign in
    - everything runs through the web middleware (CSRF protection, the encrypted session, security headers)
    - actions that send email, read files or run heavy work are rate limited

    A new route fails the test until someone puts it on the right list on purpose.

- **Attacks on the main flows.** `tests/Feature/Security/MainFlowsSecurityTest.php`:
    - script and SQL injection
    - extra fields slipped into a form
    - path tricks in file names
    - guessing at password recovery
    - error pages that give details away
- **The feature tests from every phase:**
    - practice isolation on each screen, PDF and file
    - encryption at rest
    - the audit log
    - sessions and MFA
- **Dependency audits** on every push: `composer audit` and `npm audit`. Both are clean.
- **Static analysis** (Larastan level 7) and code style on every push.

## Results

| Area                   | How it's protected                                                                                                                                                                                           | Checked by                                  | Result |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------- | ------ |
| Sign-in                | Email and password, then an authenticator code for everyone. Lockout after repeated failures. Breached passwords refused in production                                                                       | Auth tests, route sweep                     | Pass   |
| Access to routes       | Every signed-in page needs two-factor sign-in; admin pages are admin-only; a record from another practice is "not found"                                                                                     | Route sweep, isolation tests in every phase | Pass   |
| CSRF                   | Every form goes through the web middleware's CSRF check                                                                                                                                                      | Route sweep                                 | Pass   |
| Security headers       | Content-Security-Policy with a nonce, no framing (PDFs: own site only), nosniff, Referrer-Policy, Permissions-Policy, HSTS over HTTPS, no caching of signed-in pages                                         | Session security tests, PDF tests           | Pass   |
| Script injection (XSS) | React escapes everything shown; the page data in the HTML has `<` and `>` escaped; PDF values are escaped before mPDF reads them                                                                             | Main flows test                             | Pass   |
| SQL injection          | All queries are parameterised; search terms are escaped for LIKE; sort columns are a fixed list                                                                                                              | Main flows test, search tests               | Pass   |
| Mass assignment        | Record numbers, lock versions, who created and verified, and source are set by the app only. A lock version on a new record is refused                                                                       | Main flows test                             | Pass   |
| Files                  | Stored encrypted under random names on disks that are never served; downloads only through permission-checked routes; file names stripped of paths; type checked by content                                  | Document, PDF, import and main flows tests  | Pass   |
| Spreadsheet formulas   | CSV cells starting with `=`, `+`, `-` or `@` are neutralised                                                                                                                                                 | Report tests                                | Pass   |
| Patient data at rest   | Dates of birth, member IDs, two-factor secrets, audit-log changes, PDF snapshots and import rows are encrypted in the database; files are encrypted on disk; backups are encrypted again with a separate key | Encryption tests, backup tests              | Pass   |
| Patient data in logs   | The audit log's plain columns never hold patient details or search text; error reports and messages name fields, not values                                                                                  | Audit, search, import tests                 | Pass   |
| Sessions               | 15 minutes idle, 12 hours at most, encrypted, ended when an account is deactivated, no "remember me"                                                                                                         | Session security tests                      | Pass   |
| Rate limits            | Sign-in and two-factor (Fortify), invitations, password recovery, password changes, search, uploads, PDFs, report downloads, imports                                                                         | Route sweep, main flows test                | Pass   |
| Backups                | Nightly encrypted backup, nightly check that it reads back, failures emailed; restore drill into a separate database that also checks the server's `APP_KEY` reads the copy                                  | Backup tests                                | Pass   |
| Dependencies           | `composer audit` and `npm audit` on every push                                                                                                                                                               | CI                                          | Pass   |

## Fixed during this review

1. **Inertia DevTools could fail open.** The package records every page's data, which includes patient details, to disk and serves it over HTTP whenever `APP_ENV` is `local`. A server set up with the wrong `APP_ENV` would have exposed it. It is now off unless `INERTIA_DEVTOOLS_ENABLED=true` is set on purpose, and a test checks its routes don't exist.
2. **Password recovery said who had an account.** "Forgot password" answered differently for unknown emails. It now gives the same answer whether or not the account exists, and when it was just asked.
3. **Password recovery had no per-visitor limit.** Fortify limits each email address but not each visitor, so the form could be used to flood inboxes. It is now five requests a minute from one address.

## Before go-live (needs the server)

These can't be checked until the host is chosen and staging exists; each is in the [go-live runbook](11-go-live-runbook.md).

- [ ] **HIPAA BAA signed** with the host and with the off-site backup storage. Until then, fake data only.
- [ ] **HTTPS everywhere** (AutoSSL or similar), with `SESSION_SECURE_COOKIE=true` so cookies only travel over HTTPS. HSTS is sent automatically over HTTPS.
- [ ] **`APP_ENV=production` and `APP_DEBUG=false`**, so error pages show nothing of the code or data.
- [ ] **`LUMORA_MFA_REQUIRED=true`** (or left out), so everyone must use an authenticator app.
- [ ] **A database user with only the privileges the app needs** on its own database (no global privileges, no access to other databases).
- [ ] **MFA on the cPanel account**, and on the GitHub accounts with access to the repository.
- [ ] **A dynamic scan of staging**, for example an OWASP ZAP baseline scan, with any findings fixed or recorded.
- [ ] **Keys stored safely:** `APP_KEY`, `BLIND_INDEX_KEY` and `BACKUP_KEY` in Lumora's password manager, never in the repository.
- [ ] **Staging locked down.** The demo accounts' password is in this public repository, so the staging subdomain sits behind cPanel Directory Privacy and every demo account has its authenticator set up straight after seeding.
- [ ] **Nightly job failures reach someone:** `LUMORA_OPS_EMAIL` is set, and an uptime monitor watches `/up`.
- [ ] **A first restore drill on staging**, recorded in the runbook.
- [ ] **Consider making the repository private.** It is public by Lumora's choice. Secrets and patient data are never in it, but a private repository also keeps the code out of view, at no cost.
