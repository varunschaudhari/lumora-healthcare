# 11. Go-live runbook

**For whoever sets up the servers and runs them:** setting up staging and production, keeping the keys safe, backups and restore drills, moving the Google Sheets data in, and what to do when something goes wrong. Commands run in the app's folder on the server, over SSH or cPanel Terminal.

Some details depend on the host, which isn't chosen yet ([open question 1](08-open-questions.md)). They're marked **(host)**. Fill them in when it is.

## 1. Conditions for going live

Real patient data goes into the app only when all of these are true:

- [ ] A **Business Associate Agreement (BAA)** is signed with the hosting provider.
- [ ] A BAA is signed with the provider that stores the off-site backup copies (§ 7.2). Encrypted backups still count as patient data, so this is needed even though the provider can't read them.
- [ ] If the old Google Sheets stay in Google Drive after the move, Lumora's Google Workspace BAA is in place.
- [ ] Lumora has signed off acceptance testing ([UAT scenarios](10-uat-scenarios.md)).
- [ ] A restore drill has passed on staging and is in the drill log (§ 8).
- [ ] Every item in the [security review's pre-go-live checklist](09-security-review.md#before-go-live-needs-the-server) is done.

## 2. Server requirements

| Need           | Value                                                                                                                                                                                |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| PHP            | 8.3 or later, run as the account's own user                                                                                                                                          |
| PHP extensions | `pdo_mysql`, `sodium`, `zlib`, `mbstring`, `openssl`, `intl`, `gd`, `zip`, `fileinfo`, `xmlreader`, `dom`, `bcmath`. `composer check-platform-reqs --no-dev` lists anything missing. |
| PHP settings   | `memory_limit` 256M or more, `upload_max_filesize` 20M, `post_max_size` 25M, `max_execution_time` 120, `display_errors` Off, `expose_php` Off                                        |
| Database       | MariaDB 10.6+ or MySQL 8.0+                                                                                                                                                          |
| Other          | cron jobs, SSH or cPanel Terminal, HTTPS certificate (AutoSSL), about 2 GB of disk to start                                                                                          |

## 3. Keys and secrets

The app has three keys of its own. **Losing one can't be undone**, so they're handled with more care than passwords.

| Key               | What it protects                                                                                  | If it's lost                                                                                                | If it leaks                                                                                            |
| ----------------- | ------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| `APP_KEY`         | Dates of birth, member IDs, attachments, PDFs, authenticator secrets, audit-log changes, sessions | **That data can't be read again, in the live database and in every backup.** There is no recovery.          | Anyone who also has a copy of the database or a backup can read that data. Treat as a possible breach. |
| `BLIND_INDEX_KEY` | Searching by date of birth and member ID                                                          | Those searches stop finding records until a developer rebuilds the search index                             | Rotate it and have a developer rebuild the index                                                       |
| `BACKUP_KEY`      | The backup files                                                                                  | Backups made with it can't be opened. The live data is fine: set a new key and make a fresh backup at once. | Set a new key. The data inside old backups is still protected by `APP_KEY`.                            |

**Rules**

1. **Generate new keys for each environment.** Staging and production never share a key.
2. **Store them in Lumora's password manager** before the app holds any data, in one entry per environment (for example "Lumora Verification: production keys"). At least two named people can open it.
3. **Never** put a key in email, chat, a document, a ticket, a screenshot or the repository. The repository is public.
4. **Keep keys away from backups.** Whoever or whatever holds the backup files shouldn't hold the keys in the same place.
5. **Record each key's fingerprint** in the same password manager entry, so anyone can check later that the server and the password manager agree without showing the keys:

    ```sh
    php artisan tinker --execute="foreach (['app.key', 'lumora.blind_index_key', 'lumora.backups.key'] as \$k) { echo \$k, ': ', substr(hash('sha256', (string) config(\$k)), 0, 12), PHP_EOL; }"
    ```

    A fingerprint of `e3b0c44298fc` means that key is empty.

**Generating them (once per environment)**

```sh
php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"    # APP_KEY
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"              # BLIND_INDEX_KEY
php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"    # BACKUP_KEY
```

Run each line separately and copy each value straight into the password manager.

**Changing keys**

- `BACKUP_KEY` can be changed at any time. Keep the old one in the password manager, labelled with its dates, until the last backup made with it is deleted (up to 12 months, because monthly copies are kept a year).
- Don't change `APP_KEY` or `BLIND_INDEX_KEY` unless one has leaked. Both need a developer: existing data has to be re-encrypted or re-indexed, and old backups still need the old `APP_KEY`.
- When someone with access to the keys leaves, change the database, cPanel and mail passwords and `BACKUP_KEY`. Change `APP_KEY` only if they may have kept a copy outside the password manager.

## 4. The production `.env`

The file lives at `shared/.env` (§ 5) with permissions `600`. Values in angle brackets come from the host or the password manager.

```ini
APP_NAME="Lumora Verification"
APP_ENV=production
APP_KEY=<password manager>
APP_DEBUG=false
APP_URL=https://verify.lumora-healthcare.com

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning

DB_CONNECTION=<mariadb or mysql>
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=<account>_verification
DB_USERNAME=<account>_verifyapp
DB_PASSWORD=<password manager>

SESSION_DRIVER=database
SESSION_LIFETIME=15
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
LUMORA_SESSION_MAX_HOURS=12
LUMORA_MFA_REQUIRED=true

QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=local

# Emails carry links only, never patient information.
MAIL_MAILER=smtp
MAIL_HOST=<host>
MAIL_PORT=<host>
MAIL_USERNAME=<host>
MAIL_PASSWORD=<password manager>
MAIL_FROM_ADDRESS="no-reply@lumora-healthcare.com"
MAIL_FROM_NAME="${APP_NAME}"

BLIND_INDEX_KEY=<password manager>
BACKUP_KEY=<password manager>
BACKUP_DISK=backups
LUMORA_OPS_EMAIL=<who is told when a nightly backup fails>
LUMORA_REPORT_TIMEZONE=America/Chicago
```

Leave `INERTIA_DEVTOOLS_ENABLED` out: it would record pages, patient details included, to disk.

## 5. Setting up a server

The same steps set up staging and production. Staging differences are in § 6.

### 5.1 Database **(host)**

1. In cPanel → MySQL Databases, create the database (`<account>_verification`) and a user (`<account>_verifyapp`) with a long random password.
2. Give the user these privileges **on that database only**: SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES. Nothing on any other database, and no global privileges.

### 5.2 Folders

```
/home/<account>/lumora-verification/
├── releases/2027-01-15-1200/   one folder per release; the last three are kept
├── shared/.env                 permissions 600
├── shared/storage/             attachments, PDFs, imports, backups, logs
└── current -> releases/…       the release being served
```

Point the subdomain's document root at `/home/<account>/lumora-verification/current/public`, so `.env`, `storage/` and the code can't be reached from the web. In cPanel → Domains, turn on **Force HTTPS Redirect**.

### 5.3 Building a release

On a computer with PHP 8.3, Composer and Node 22, in a clean checkout of `main` in `verification-app/`:

```sh
composer install --no-dev --optimize-autoloader --classmap-authoritative
npm ci && npm run build
tar --anchored --exclude=./node_modules --exclude=./tests --exclude=./docs --exclude=./docker \
    --exclude='./.env*' --exclude=./storage -czf ../release.tar.gz .
```

A GitHub Actions workflow will do this and the upload automatically once the host is known (it needs SSH details).

### 5.4 Deploying a release

```sh
cd /home/<account>/lumora-verification
R=releases/$(date +%Y-%m-%d-%H%M)
mkdir -p "$R" && tar -xzf ~/release.tar.gz -C "$R"
ln -s ../../shared/.env "$R/.env"
ln -s ../../shared/storage "$R/storage"

cd "$R"
php artisan migrate --force
php artisan optimize
cd ../..
ln -sfn "$R" current
ls -1d releases/* | head -n -3 | xargs -r rm -rf        # keep the last three
```

If the old version still shows after the switch, restart PHP in cPanel → MultiPHP Manager, or wait a few minutes for its cache to clear.

### 5.5 The first time only

1. Create `shared/storage` with the folders the app expects:

    ```sh
    mkdir -p shared/storage/{app/private,app/backups,framework/{cache,sessions,views},logs}
    chmod -R 750 shared/storage
    ```

2. Generate the keys (§ 3), put them in the password manager, then write `shared/.env` (§ 4) and `chmod 600 shared/.env`.
3. Deploy the release (§ 5.4). The migrations create the tables and the two roles. Production needs no seeding.
4. Add **one** cron job in cPanel → Cron Jobs, every minute:

    ```
    * * * * * cd /home/<account>/lumora-verification/current && php artisan schedule:run >> /dev/null 2>&1
    ```

    It runs the queue (imports, large exports) for up to 50 seconds a minute, the backup at 2:00 a.m. Central, the backup check at 2:30, and the import clean-up at 3:00. `php artisan schedule:list` shows them (in UTC).

5. Invite the first admin. They get an email with a link that works for 48 hours, and set up their authenticator at first sign-in:

    ```sh
    php artisan users:invite-admin ops.lead@lumora-healthcare.com "Full Name"
    ```

    Every other account is invited from **Staff** in the app.

6. Record the key fingerprints (§ 3, rule 5).

### 5.6 Checks after every deploy

| Check                                                             | Expected                                                                                                                              |
| ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `curl -s -o /dev/null -w "%{http_code}\n" https://<address>/up`   | `200`                                                                                                                                 |
| `curl -sI https://<address>/login`                                | `Strict-Transport-Security`, `Content-Security-Policy` and `X-Frame-Options: DENY` headers; the session cookie has `secure; httponly` |
| `curl -s -o /dev/null -w "%{http_code}\n" https://<address>/.env` | `404`                                                                                                                                 |
| `curl -s -o /dev/null -w "%{http_code}\n" http://<address>/login` | `301` or `302`: a redirect to HTTPS                                                                                                   |
| `php artisan about --only=environment`                            | Environment `production`, Debug Mode `OFF`, URL `https://…`                                                                           |
| Sign in as an admin                                               | The dashboard loads. The browser console shows no errors.                                                                             |

After the first deploy, also run `php artisan backup:run` and then `php artisan backup:verify`. Both should succeed.

## 6. Staging

- **Its own** subdomain, database, keys and `.env`, with `APP_ENV=staging` and `APP_URL` set to the staging address. Never production's keys, never a production backup.
- **Fake data only.** Load the demo data with `php artisan db:seed`. It refuses to run in production.
- **Lock it down**, because the demo accounts' password is published in this repository:
    - protect the whole staging subdomain with cPanel → Directory Privacy (a shared username and password for testers)
    - straight after seeding, sign in to every demo account and set up its authenticator, so the password alone isn't enough
- PDFs made on staging are stamped SAMPLE DATA.

## 7. Backups

### 7.1 What happens each night

| Time (Central) | Job             | What it does                                                                                                                                                                                                                                                                                                                |
| -------------- | --------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 2:00 a.m.      | `backup:run`    | Writes the database (except sessions, cache and queue tables) and every attachment, PDF and import file into one encrypted file, `lumora-backup-YYYY-MM-DD-HHMMSS.lbk` (time in UTC), in `storage/app/backups`. Deletes copies past the keep period: the last 35 days, plus the first backup of each of the last 12 months. |
| 2:30 a.m.      | `backup:verify` | Opens the newest backup with `BACKUP_KEY` and checks it is complete and unchanged.                                                                                                                                                                                                                                          |

Both write to the audit log (`backup.created`, `backup.verified`, or `backup.failed` and `backup.verify_failed`). If either fails, the error message is emailed to `LUMORA_OPS_EMAIL`. The email never contains patient information.

### 7.2 The off-site copy **(host, blocked)**

A backup on the same server is lost with the server, so each night's file must also go somewhere else, to a provider under a BAA. Which way depends on the host:

- **The host's own off-site backup**, if it's covered by the BAA and includes `shared/storage/app/backups`. Nothing changes in the app.
- **Cloud storage under a BAA** (for example Amazon S3 under the AWS BAA). A developer adds the storage driver and an `s3` disk, then `BACKUP_DISK` points at it. It's a small change, made once the provider is chosen.

Whichever it is, check after the first night that the file arrived at the destination.

### 7.3 Weekly glance

- An admin opens **Audit log**, filters on "backup", and sees a `backup.created` and a `backup.verified` for each night.
- Disk use in cPanel isn't creeping towards the account's limit.

## 8. Restore drill

A backup counts only if it can be restored. Do the drill:

- **before go-live**, on staging, with staging's own backup (this is one of the go-live conditions)
- **one week after go-live**, on production
- **then every quarter**, on production; put a recurring reminder in the calendar

Production backups are restored only on the production server, into a separate drill database. Never onto staging or a laptop.

**Steps (about 20 minutes)**

1. In cPanel → MySQL Databases, create an empty database `<account>_drill`. Give the app's database user ALL PRIVILEGES on it.
2. Check the newest backup and note its name:

    ```sh
    php artisan backup:verify
    ```

3. Restore it into the drill database, and its files into a drill folder:

    ```sh
    php artisan backup:restore lumora-backup-2027-04-01-080004.lbk --database=<account>_drill --files-to=storage/app/restore-drill
    ```

    In production it asks you to confirm.

4. Read what it prints:
    - **Every table** appears in both columns. The copy never has more rows than live, and differs only by what was added since 2 a.m. The sessions, cache and jobs tables say "structure only".
    - **"Encrypted data in the copy reads with this server's APP_KEY."** If it says the opposite, stop: the server's `APP_KEY` isn't the one the data was encrypted with. Find out why before anything else.
    - The last line gives the number of **files**. Check they're on disk: `find storage/app/restore-drill -type f | wc -l` should print the same number.
5. Check the keys: run the fingerprint command (§ 3) and compare with the password manager entry.
6. Clean up: delete `<account>_drill` in cPanel, then `rm -rf storage/app/restore-drill`.
7. Fill in a row of the log below.

**Drill log**

| Date | Where | Backup file | Tables match | Files match | APP_KEY reads | Fingerprints match | Time taken | Done by |
| ---- | ----- | ----------- | ------------ | ----------- | ------------- | ------------------ | ---------- | ------- |
|      |       |             |              |             |               |                    |            |         |

## 9. Recovering from a lost server

The aim: back within a working day (recovery time), losing at most the day's work since the 2 a.m. backup (recovery point).

1. Set up a new BAA-covered server (§ 5.1 to 5.5, without inviting an admin), with **the same `APP_KEY`, `BLIND_INDEX_KEY` and `BACKUP_KEY`** from the password manager, and a new database password.
2. Besides `<account>_verification`, which `.env` points at for now, create an empty `<account>_restored`, and give the app's database user the same privileges on it (§ 5.1).
3. Copy the newest backup from the off-site copy into `shared/storage/app/backups/`, and check it with `php artisan backup:verify`.
4. Restore it into the second database (the command never writes over the database `.env` points at):

    ```sh
    php artisan backup:restore <file> --database=<account>_restored --files-to=storage/app/restore-files
    ```

5. Move the files into place:

    ```sh
    cp -a storage/app/restore-files/verification_documents/. storage/app/private/verification-documents/
    cp -a storage/app/restore-files/verification_pdfs/.      storage/app/private/verification-pdfs/
    cp -a storage/app/restore-files/imports/.                storage/app/private/imports/
    rm -rf storage/app/restore-files
    ```

6. Change `DB_DATABASE` in `.env` to `<account>_restored`, run `php artisan optimize`, then delete the empty `<account>_verification`.
7. Run the checks in § 5.6. Everyone signs in again, because sessions aren't backed up.
8. Tell staff the time of the backup, so they can re-enter anything recorded after it.

## 10. Monitoring

| What                     | How                                                                                                                                                                 |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| The app is up            | An uptime monitor (for example UptimeRobot) checks `https://verify.lumora-healthcare.com/up` every 5 minutes and alerts `LUMORA_OPS_EMAIL`. The page holds no data. |
| Nightly backup and check | Emails to `LUMORA_OPS_EMAIL` on failure; the weekly glance (§ 7.3)                                                                                                  |
| Sign-in attacks          | The admin dashboard shows lockouts and failed sign-ins from the last 24 hours                                                                                       |
| Errors                   | `storage/logs/laravel-YYYY-MM-DD.log`, kept 14 days. Logs can hold patient names in error details, so they stay on the server.                                      |
| Security updates         | GitHub runs `composer audit` and `npm audit` on every push. Deploy dependency updates at least monthly, and at once for a security fix.                             |

## 11. Moving the Google Sheets data in

**On staging, before go-live (fake data only)**

1. For each sheet layout in use, make a copy that keeps the columns and replaces every row with made-up data.
2. Import each copy on staging (Settings → Imports) and check the column matching, the warnings and the imported records. Anything the import gets wrong is fixed before go-live.

**On production, after go-live**

1. Invite every staff member first. Employee names in the sheets are matched to staff accounts, and a name with no account is left blank.
2. Add every practice and insurance company, with the other names the sheets use for them (aliases).
3. On a Lumora work computer, download each sheet as Excel (File → Download → Microsoft Excel). Upload it in Settings → Imports, review the possible duplicates and errors, then import.
4. Spot-check ten rows per sheet against the app: patient, date of birth, member ID, status, employee.
5. Delete the downloaded files from the computer, including from Downloads and the trash. The app deletes its own copy of the raw sheet data 30 days after each import.

## 12. Parallel run and retiring the sheets

1. **From go-live day, new verifications go only into the app.** No double entry.
2. **Weeks 1–2:** the sheets stay available read-only for reference. In Google Sheets, change staff access to Viewer.
3. **After two weeks without gaps:** move the sheets to a restricted Drive folder only the owner can open. How long to keep them is Lumora's decision (practice contracts and state rules); the app now holds the same data.

## 13. Rolling back

- **A bad release:** point `current` back at the previous release (`ln -sfn releases/<previous> current`). If the bad release changed the database (it ran migrations), ask the developer first whether the previous release works with the new tables. Undoing a migration needs a developer and a fresh backup first.
- **Data damaged or deleted by mistake:** never restore over the live database. Restore the last good backup into a drill database (§ 8) and have a developer copy back the affected records.
- **Go-live itself fails during the parallel run:** make the sheets editable again, and list the verifications entered in the app since go-live (All Verifications, filtered from the go-live date) so none are lost.

## 14. Go-live day checklist

**Before**

- [ ] Every condition in § 1 is met.
- [ ] Production keys are generated, in the password manager, with fingerprints recorded.
- [ ] The off-site backup copy works: a test file has arrived at the destination.
- [ ] An uptime monitor is watching `/up`.

**On the day**

- [ ] Deploy (§ 5) and run every check in § 5.6.
- [ ] Invite the first admin; they sign in and set up their authenticator.
- [ ] Invite the staff and assign their practices. Add practices and insurance companies.
- [ ] Import the sheets and spot-check them (§ 11).
- [ ] Set the sheets to read-only and tell staff to use the app from now on.

**After**

- [ ] Next morning: the audit log shows `backup.created` and `backup.verified`, and the off-site copy has arrived.
- [ ] After one week: restore drill on production, logged in § 8.
- [ ] Quarterly drill reminders are in the calendar.
