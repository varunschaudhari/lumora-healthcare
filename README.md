# Lumora Healthcare

This repository holds two separate things for Lumora Healthcare LLP:

| Folder | What it is | Where it runs |
|---|---|---|
| [`website/`](website/README.md) | The public website, lumora-healthcare.com: plain HTML, CSS and JS, plus `contact.php` | Uploaded automatically to the site's document root on cPanel by [`deploy-website.yml`](.github/workflows/deploy-website.yml) |
| [`verification-app/`](verification-app/README.md) | The Lumora Insurance Verification Management System, an internal staff app for dental insurance verification. **In design review: no application code yet.** | Its own subdomain (planned: `verify.lumora-healthcare.com`), **never** inside the website's document root |

## Rules for this repository

- **The two parts deploy separately.** Only `website/` is uploaded to the public site. The verification app will get its own build and deploy workflow, limited to `verification-app/`.
- **This repository is public.** Anyone can read it. Never commit:
  - passwords, FTP or database credentials, API keys or `.env` files (secrets go in GitHub's encrypted Actions secrets or on the server only)
  - any real patient or client information, including in test files, screenshots, sample spreadsheets or PDFs. The verification app uses fake data only outside production.
- **Changes go through `main`.** Each push to `main` that touches `website/` updates the live site.
