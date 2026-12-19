# lumora-healthcare.com

Website for Lumora Healthcare LLP: remote revenue cycle management for U.S. behavioral health and dental practices. It's a plain HTML/CSS/JS site with one PHP file for the contact form. There's no build step.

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

Current contact details used across the site:

- Phone: +1 (251) 278-2550 (`tel:+12512782550`)
- Email: info@dentalclaimdesk.com
- Hours: Monday – Saturday, 9:00 a.m. – 10:30 p.m. CT
- USA: Cypress, TX 77433 · India: Vasai, Maharashtra 401202

## Contact form

`contact.php` validates the form and emails it to `info@dentalclaimdesk.com` using PHP's `mail()`. The sender is `no-reply@lumora-healthcare.com`, and Reply-To is set to the visitor's email, so you can reply to them directly. The form has a hidden honeypot field to filter out spam bots.

To change where messages go, edit the `LUMORA_TO` constant at the top of `contact.php`.

## Deploying (cPanel or other PHP hosting)

1. Upload everything except `.git` and `README.md` to `public_html` for lumora-healthcare.com. Make sure the hidden file `.htaccess` is included.
2. Turn on SSL, then uncomment the "Force HTTPS" lines in `.htaccess`.
3. Send a test message from the contact form and check that it arrives in the inbox (look in spam too). If it doesn't arrive, ask your host to allow mail from `no-reply@lumora-healthcare.com`, or add SPF/DKIM records for the domain.
4. Submit `https://lumora-healthcare.com/sitemap.xml` in Google Search Console.

## Preview locally

```sh
python -m http.server 8000
```

Then open http://localhost:8000. The contact form needs a PHP server to actually send, so test it on the real host.
