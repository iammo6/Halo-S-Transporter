# Halo Stack Transport v5: service fee, Express (buses/minivans), trucker buy-in, feedback loop

**Upgrade:** upload the files over v4 (keep `data/` and your edited `config.php` values; copy the new `v5` block at the bottom of the new config.php into yours). New tables and columns are created automatically. Terms/Privacy changed, so users are asked to accept again.

## What is new
1. **Trucker buy-in**: landing page section (earnings calculator + "I want in" form, shown to admin), Founding members (first `FOUNDING_LIMIT` verified owners and bus/minivan drivers get `FOUNDING_PRO_MONTHS` free Pro), referral codes (both get `REFERRAL_PRO_MONTHS` free Pro after the invited trucker's first trip), optional WhatsApp group link (`TRUCKER_GROUP_URL`).
2. **Express for buses and minivans** (new role "Carry parcels"): driver registers only registration number, driver name and phone (admin approves each vehicle once). Sender gives receiver name, ID number and phone. Receiver gets an SMS code (needs SMS configured); the driver types the last 4 digits of the receiver's ID plus the code to hand over. Driver never sees the full ID.
3. **Drop-off zones**: admin panel > Zones. Starter zones are one per town at the town centre: **replace them with real spots** (bus termini, partner shops).
4. **Service fee** added on top of freight (`SERVICE_FEE_PCT`, `SERVICE_FEE_MIN`; parcels use `EXPRESS_SERVICE_FEE_*`). Shown as its own line in the quote, invoice and bids. Truck owner / driver pay is not reduced.
5. **Client incentives**: service-fee discounts for first booking, flexible pickup window, booking 48h+ ahead, Silver/Gold loyalty (all in config, capped by `DISC_MAX`). **Refine with movers**: truckers save their routes (alerts when loads/parcels appear), give pay-fairness and loading feedback after each job, and the admin "Refine" panel shows busiest routes, uncovered routes, feedback and lets you set a per-route rate multiplier.

## Before going live
- SMS (Twilio or your local provider in `send_sms()`) is needed for receiver codes and alerts.
- Passenger buses carrying goods may need transport permits. The platform deliberately asks drivers for no documents; check vehicles at approval and have a Zimbabwean lawyer review the new Terms section 13 and Privacy additions.
- Parcels are released to drivers only after payment is confirmed (Paynow/PayPal automatic; bank transfer when admin presses Mark paid).
- Cron (every 10 min) also wipes receiver ID numbers after `PARCEL_PII_DAYS`.

# Halo Stack Transport v4: live tracking, security and compliance

## Setup on Verpex (cPanel)
1. Upload the whole folder (including the hidden `.htaccess`) to `public_html`. PHP 7.4+ with `pdo_sqlite`, `curl`, `fileinfo`.
2. Turn on the free SSL certificate (cPanel > SSL/TLS Status > Run AutoSSL). The site forces HTTPS.
3. Edit `config.php`: `SITE_URL`, `ADMIN_EMAIL`, bank details, payment keys, and the **company / DPO / POTRAZ details** (`CO_*`, `DPO_*`, `POTRAZ_LICENCE_NO`). These fill the Terms, Privacy Notice and footers automatically.
4. To run the setup check: set `DEBUG = true`, open `/check.php`, fix anything red, then set `DEBUG = false` and delete `check.php`.
5. **Register the admin account straight away** with `ADMIN_EMAIL` (12+ character password). You will be asked to set up an authenticator app (Google/Microsoft Authenticator or Authy). If the phone is lost: `php reset_admin_2fa.php` from a terminal.
6. Cron every 10 minutes (cPanel > Cron Jobs): `php /home/USER/public_html/cron.php` (alerts, payouts, and deletion of old GPS data).
7. **Back up the `data/` folder daily** (cPanel > Backup, or a cron copy). It holds the database and uploaded documents.

## How live tracking works
- Truck owner accepts a load and assigns a driver (confirming the driver was told location is shared). Driver gets a private link.
- Driver opens it, **agrees to share location for this trip**, and the phone sends GPS (every ~20 m moved or 10 s). The cargo owner sees "driver heading to pickup".
- Cargo owner gives the **pickup code**. The driver enters it when cargo is loaded: trip starts, status becomes in transit.
- Cargo owner's map polls every 3 s: truck glides along the route with ETA, distance left, speed, and a "last update" light. Alerts at arrival, route deviation, lost signal, SOS.
- Trip ends when the driver enters the receiver's **delivery code** and uploads a photo. GPS stops; public share links stop working; GPS history is deleted after `PING_RETENTION_DAYS`.
- Offline: points are saved on the phone and sent when signal returns. Fake GPS jumps are ignored and flagged.
- **Limit of a web page:** the phone must keep the page open (the app keeps the screen awake). True background tracking with the screen locked needs a native app; this web version can be wrapped into one later.

## Security built in
HTTPS + HSTS, strict Content-Security-Policy (no inline scripts), secure/HttpOnly/SameSite cookies, session idle timeouts, password rules, per-account lockout, admin two-step login (TOTP), CSRF protection, rate limits, private sandboxed file serving, audit log (admin dashboard), pickup/delivery code brute-force lockout, GPS spoofing detection, no personal names sent to the AI.

## Compliance checklist (not legal advice: have a Zimbabwean lawyer confirm)
- Cyber and Data Protection Act: register/license as a data controller with POTRAZ, appoint a Data Protection Officer, keep the Privacy Notice accurate, breach plan (notify POTRAZ within 24 hours, and affected people within 72 hours when the risk is high). The controller licence is time-limited, so diarise its renewal.
- Business: company registration, tax registration; ask a lawyer/RBZ whether holding client funds before payout needs a payment-provider licence or a licensed escrow arrangement.
- Transport: truck owners need operator's licence, certificate of fitness, third-party insurance, and for border trips cross-border permits and regional insurance; the platform checks these documents but responsibility stays with the operator. Edit `REQUIRED_DOCS` / `BORDER_DOCS` in `config.php` if rules change.
- Review `terms.html` and `privacy.html` with your lawyer; bump `LEGAL_VERSION` after edits so users re-accept.

---
# Earlier version notes
# Halo Stack Transport
Requires PHP 8+ with pdo_sqlite, served over HTTPS (phone GPS needs HTTPS).
1. Upload the folder to your host (the `data/` folder is created automatically; block web access to it - see .htaccess).
2. Edit `config.php` (commission, rate per km, admin email).
3. Register with the admin email to get the admin dashboard.

## Added features - setup
- Payments: set PAYNOW_ID/PAYNOW_KEY (EcoCash, OneMoney, ZimSwitch, cards), PAYPAL_ME, BANK_DETAILS and SITE_URL in config.php. PayPal and invoice payments are confirmed manually by admin ("Mark paid").
- Notifications: email uses PHP mail() (configure your host's mail/SMTP). SMS via Twilio keys, or edit send_sms() in lib.php for a local provider.
- Owner verification: owners upload 3 documents; admin approves; owners can then accept loads. Uploads live in data/uploads (not web-accessible).

## Update 3 - setup
- PayPal: set PAYPAL_EMAIL (a PayPal Business account) and SITE_URL in config.php. Payments are confirmed automatically through PayPal IPN, which PayPal calls on api.php?action=paypal_ipn (the site must be on public HTTPS).
- Password reset: link is emailed (and SMS'd if a phone is on file), valid 1 hour, one use.
- Document expiry: owners must enter an expiry date. Add a daily cron job: `0 6 * * * php /path/to/Halo Stack Transport/cron.php` to send expiry warnings and pause owners with expired documents.
- Existing documents uploaded before this update have no expiry date, so owners must re-upload them.

## Version 2 - setup
- Same install as v1 (new tables/columns are created automatically, so an existing v1 database keeps working).
- config.php: MIN_BID_PCT (bid floor), DEVIATION_KM, SIGNAL_LOST_MIN, INSURANCE_RATE, CREDIT_DAYS, PAYOUT_DAYS. Cron (daily is not enough for signal-lost alerts): run cron.php every 10 minutes.
- SOS/alerts reach people by email and by SMS (Twilio) only if configured, so set SMS up before relying on them.
- The insurance premium is collected from the customer, but you must arrange a real goods-in-transit policy with an insurer.

## Free launch update
- Freight is free: no commission until FREE_LAUNCH_UNTIL (config.php). After that COMMISSION_AFTER applies (0 = stays free). Existing loads keep their stored prices. Update the banner in index.html if you change the date.
- Income comes from extras: fast payouts (FAST_PAYOUT_FEE, free for Pro), Pro memberships (admin activates after payment is confirmed), and the part of each insurance premium you keep (1 - INSURER_SHARE).
- Pro owners: free fast payouts and a Pro badge on bids. Pro cargo owners: CSV export.

## If app.html shows nothing
Run it from a PHP server (never by double-clicking the file): `php -S localhost:8000` inside this folder, then open http://localhost:8000/app.html. Open /check.php to see what the server is missing, and delete check.php once everything is OK.

## Landing page (light theme)
`index.html` + `landing.css` (light, friendly design; the portal stays as before). Illustrations are in `assets/img/` (hero-truck, driver, navigation, bus, zones as SVG). To use real photos, save JPG/WebP files in `assets/img/` and change the matching `<img src>` in `index.html`. `assets/logo-light.png` is the logo with a transparent background for light pages.

## Rebrand: Halo Stack Transport
Name, logo, tagline ("Move · Deliver · Grow") and legal name (Halo Stack Technologies (Private) Limited) are updated everywhere. Logo files are in `assets/` (`logo.png` full, `logo-header.png` for headers, `favicon.png`). Two things were left unchanged on purpose: the database file name `data/iamtrucking.sqlite` (renaming it would hide your existing data) and `ADMIN_EMAIL` in `config.php` (change it to your real admin email before launch; the admin account is the one registered with that email). Fill in your registration number, address, email and phone in `config.php` (CO_* lines).
