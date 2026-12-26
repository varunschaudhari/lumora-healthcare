# lumora-healthcare.com

This folder is the public website for Lumora Healthcare LLP: remote revenue cycle management for U.S. behavioral health and dental practices. It's a plain HTML/CSS/JS site with one PHP file for the contact form. There's no build step.

## Pages

| File | Page |
|---|---|
| `index.html` | Home |
| `services.html` | All nine services, with an in-page menu |
| `behavioral-health.html` | Behavioral health specialty page (the lead specialty) |
| `dental.html` | Dental specialty page, which links to dentalclaimdesk.com |
| `about.html` | Story, milestones, team, locations |
| `contact.html` | Contact form, which posts to `contact.php` |
| `thank-you.html` | Shown after the form sends (not indexed) |
| `privacy.html`, `terms.html`, `refund-cancellation.html`, `shipping-delivery.html` | Policies, adapted from Dental Claim Desk's |
| `404.html` | Not-found page (wired up in `.htaccess`) |

Shared files:

- `assets/css/style.css`: all styles. Brand colours are CSS variables at the top of the file.
- `assets/js/main.js`: mobile menu, Specialties dropdown, scenario tabs, scroll effects, and contact form messages.
- `assets/img/logo-mark.svg` and `assets/img/favicon.svg`: the logo mark (a rising sun, because "Lumora" means light).

## Editing

The header and footer are repeated in every page. If you change a phone number, email address, menu item or footer link, change it in every `.html` file. A find-and-replace across the folder is the easiest way.

The "Our client onboarding process" section (four steps, `id="onboarding"`) appears on three pages: `index.html`, `services.html` and `behavioral-health.html`. Edit it in all three so they stay identical.

The site calls the free first step a **billing assessment**, not a "billing review". Use the same term in any new copy. Every billing button that leads to the contact form reads **Request your free billing assessment**.

Don't promise that claims will be paid. Describe the work ("followed up until resolved", "corrected where appropriate") rather than the outcome. Section 6 of the terms says payer outcomes can't be guaranteed.

The Dental page has two parts: **01 Dental Claim Desk** (`#claims`) and **02 Dental equipment** (`#equipment`). Wherever the offerings are listed (Specialties menu, footer, Home page cards), keep this order: **1. Behavioral health, 2. Dental Claim Desk, 3. Dental equipment, 4. Credentialing**. Credentialing links to the "Credentialing & enrollment" section of `services.html` (`#credentialing`); the Dental page also lists dental credentialing in the Dental Claim Desk "What's included" cards. Equipment buttons read **Request an equipment quote** and open the contact form with "Dental equipment" selected (`contact.html?specialty=dental&service=equipment`). The equipment copy shows no prices, brands or warranty promises: price, delivery, installation, warranty and returns are all "as stated in your written quote". The terms (section 3), the refund policy (section 8) and the shipping policy (section 6) say the same, so keep them in step if the equipment offer changes.

Current contact details used across the site:

- Phone: +1 (251) 278-2550 (`tel:+12512782550`)
- Email: info@lumora-healthcare.com
- Hours: Monday – Saturday, 9:00 a.m. – 10:30 p.m. CT
- USA: Cypress, TX 77433 · India: Vasai, Maharashtra 401202

Co-founders' direct contacts appear only on `about.html` (team cards) and `contact.html` ("Talk to a co-founder" box), not in the top bar or footer:

- Shubham Ramaiyya: sramaiyya29@gmail.com · +91 84688 47368
- Rohan Bhatia: bhatiasince042625@gmail.com · +91 73032 63761 · +91 91852 63761

## Contact form

`contact.php` validates the form and emails it to `info@lumora-healthcare.com` using PHP's `mail()`. The sender is `no-reply@lumora-healthcare.com`, and Reply-To is set to the visitor's email, so you can reply to them directly. A copy of every message goes to both co-founders' Gmail addresses (`LUMORA_CC`). The form has a hidden honeypot field to filter out spam bots.

To change where messages go, edit the `LUMORA_TO` and `LUMORA_CC` constants at the top of `contact.php`. Gmail is strict about mail sent from a website: if copies land in spam or don't arrive, add an SPF record for lumora-healthcare.com that allows your host's mail server (most cPanel hosts can also turn on DKIM under Email Deliverability).

## Deploying (cPanel)

Deploys are automatic. Every push to `main` that changes something in `website/` runs [`.github/workflows/deploy-website.yml`](../.github/workflows/deploy-website.yml). It uploads the changed files from this folder, except this README, to lumora-healthcare.com over secure FTP. Nothing outside `website/` is ever uploaded, so the verification app's code can't reach the public site.

One-time setup:

1. In cPanel, create an FTP account whose directory is lumora-healthcare.com's document root: `public_html`, or the addon domain's own folder if the site is an addon domain.
2. In GitHub, open the repository's **Settings → Secrets and variables → Actions** and add three repository secrets:
   - `FTP_SERVER`: the server name on the FTP certificate, from cPanel's FTP Accounts page
   - `FTP_USERNAME`: the FTP account, e.g. `deploy@lumora-healthcare.com`
   - `FTP_PASSWORD`: that account's password

   Until all three exist, the workflow skips the upload and says so.
3. Run it once by hand for the first full upload: **Actions → Deploy website → Run workflow**.

Then, once:

1. ~~Turn on SSL, then switch on the HTTPS redirect in `.htaccess`.~~ Done 26 December 2026: every visit goes to `https://lumora-healthcare.com` (HTTPS, without www).
2. Send a test message from the contact form and check that it arrives in the inbox (look in spam too). If it doesn't arrive, ask your host to allow mail from `no-reply@lumora-healthcare.com`, or add SPF/DKIM records for the domain.
3. Submit `https://lumora-healthcare.com/sitemap.xml` in Google Search Console.

Manual fallback: upload the *contents* of this `website/` folder (not the folder itself), except `README.md`, to the document root. Include the hidden `.htaccess` file. Never upload anything from outside this folder.

## Preview locally

From the repository root:

```sh
cd website
python -m http.server 8000
```

Then open http://localhost:8000. The contact form needs a PHP server to actually send, so test it on the real host.
