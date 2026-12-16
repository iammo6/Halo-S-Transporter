<?php
// Halo Stack Transport settings - edit before going live
const COMMISSION_AFTER = 0.0;  // fee on freight AFTER the free launch (0 = freight stays free). Example: 0.05 for 5%
const RATE_PER_KM  = 1.20;   // price charged to cargo owner per km (your currency)
const MIN_PRICE    = 50;
const ADMIN_EMAIL  = 'admin@transporter.co.zw';   // register with this email to become admin
const DB_FILE      = __DIR__ . '/data/iamtrucking.sqlite'; // old file name kept on purpose so existing data is not lost. Do not rename
// ---- Added: payments, notifications ----
const SITE_URL     = 'https://yourdomain.com';  // no trailing slash
const CURRENCY     = 'USD';
const PAYNOW_ID    = '';   // Paynow integration ID (EcoCash, OneMoney, ZimSwitch, Visa/Mastercard) - paynow.co.zw
const PAYNOW_KEY   = '';   // Paynow integration key
const PAYPAL_EMAIL = '';   // your PayPal business (receiving) email; payments are confirmed automatically via PayPal IPN
const BANK_DETAILS = "Bank: NMB Bank Zimbabwe\nAccount name: Halo Stack Technologies (Private) Limited\nAccount no: 0000000000\nBranch: Harare";
const MAIL_FROM    = 'Halo Stack Transport <halo@transporter.co.zw>';
const TWILIO_SID   = ''; const TWILIO_TOKEN = ''; const TWILIO_FROM = ''; // SMS; swap send_sms() in lib.php for a local provider if preferred
// ---- v2: bidding, safety, freight ----
const MIN_BID_PCT=0.8;      // lowest bid a truck owner may place = 80% of the standard owner payout (protects your margin)
const DEVIATION_KM=3;       // alert when the truck is this far from the planned route
const SIGNAL_LOST_MIN=20;   // alert when no GPS update for this long during a trip
const INSURANCE_RATE=0.015; // goods-in-transit premium collected = 1.5% of declared value (pass through to your real insurer)
const CREDIT_DAYS=14;       // invoice due date for invoiced customers
const PAYOUT_DAYS=3;        // days after delivery you pay the truck owner
// ---- free launch + paid extras ----
const FREE_LAUNCH_UNTIL = '2027-04-30';  // no commission on freight until this date (YYYY-MM-DD)
const FAST_PAYOUT_FEE   = 0.02;          // owner pays 2% to be paid the same day (free for Pro members)
const PRO_OWNER_PRICE   = 15;            // per month: free fast payouts + Pro badge on bids
const PRO_SHIPPER_PRICE = 25;            // per month: CSV reports and priority support
const INSURER_SHARE     = 0.8;           // share of the insurance premium you pass on to the insurer (you keep the rest)
const DEBUG = false;  // keep false on a live site. Set true only while fixing a setup problem
// ---- AI (Claude) ----  Get a key at console.anthropic.com. Leave empty and the AI features still work in a simpler rule-based mode.
const ANTHROPIC_API_KEY = '';                 // paste your key here (keep this file private)
const AI_MODEL      = 'claude-sonnet-5-5';    // used for admin briefings
const AI_MODEL_FAST = 'claude-haiku-5-5';     // used for chat + cargo helper (cheaper, faster)

// ===== v4: legal, security and live tracking =====
// Company details shown on the legal pages and footer (Zimbabwe e-commerce and consumer rules expect a trader to be identifiable).
const BRAND      = 'Halo Stack Transport';        // trading name shown to users, in emails and authenticator apps
const CO_NAME    = 'Halo Stack Technologies (Private) Limited';  // registered legal name
const CO_REG_NO  = '';                            // company / registration number
const CO_ADDRESS = 'Harare, Zimbabwe';            // physical address
const CO_EMAIL   = 'support@transporter.co.zw';      // public support email
const CO_PHONE   = '';                            // public support phone / WhatsApp
const DPO_NAME   = '';                            // your appointed Data Protection Officer
const DPO_EMAIL  = 'privacy@transporter.co.zw';      // privacy requests and breach contact
const POTRAZ_LICENCE_NO = '';                     // data controller licence number issued by POTRAZ (Cyber and Data Protection Act)
const LEGAL_VERSION = '2026-12-v5';                  // bump when you change the Terms or Privacy Notice; users are asked to re-accept
// Documents every truck owner must have approved (and unexpired) before accepting any load.
const REQUIRED_DOCS = ['drivers_licence','vehicle_registration','national_id','operators_licence','certificate_of_fitness','third_party_insurance'];
// Extra documents needed for border loads
const BORDER_DOCS   = ['cross_border_permit','regional_insurance'];
// GPS data: pings are deleted this many days after delivery. Financial records are kept separately as required by law.
const PING_RETENTION_DAYS = 90;
const SHARE_LINK_HOURS_AFTER_DELIVERY = 0;   // public tracking links stop working once the load is delivered
const TRACK_MOVE_M   = 20;   // driver phone sends a new point after moving this many metres...
const TRACK_HEARTBEAT_S = 10; // ...or at least this often while stationary
const ARRIVE_KM      = 0.4;  // "truck is arriving" alert when this close to pickup or drop-off
const MAX_SPEED_KMH  = 200;  // jumps faster than this between two GPS points are flagged as suspicious (GPS spoofing)
const ADMIN_IDLE_MIN = 30;   // admin sessions end after this many idle minutes
const USER_IDLE_MIN  = 240;  // other sessions end after this many idle minutes

// ===== v5: service fee, client incentives, Express (bus/minivan) parcels, trucker buy-in =====
// --- Service fee: added ON TOP of the freight price, paid by the cargo owner. The truck owner's payout is not reduced. ---
const SERVICE_FEE_PCT = 0.08;   // 8% of the freight price...
const SERVICE_FEE_MIN = 2.00;   // ...but never less than this (in CURRENCY)
// --- Convenience discounts: they reduce the SERVICE FEE only (never the truck owner's pay). Each is a share of the fee. ---
const DISC_WELCOME  = 0.50;     // first booking
const DISC_FLEX     = 0.25;     // cargo owner allows a flexible pickup window (helps trucks combine loads)
const DISC_ADVANCE  = 0.15;     // pickup booked this many hours or more ahead (lets us plan the best truck)
const ADVANCE_HOURS = 48;
const LOYALTY_TIERS = [[10,0.20,'Gold'],[3,0.10,'Silver']];   // [delivered bookings, discount, name], highest first
const DISC_MAX      = 0.60;     // discounts never add up to more than this share of the fee
// --- Express: small goods by bus / minivan between drop-off zones ---
const EXPRESS_PRICING = ['envelope'=>[1.5,0.006],'small'=>[2.0,0.010],'medium'=>[3.5,0.016],'large'=>[6.0,0.025]]; // size => [base, per km]
const EXPRESS_MIN = 2.00;               // minimum parcel price before the service fee
const EXPRESS_MAX_KG = 30;              // heaviest parcel
const EXPRESS_MAX_VALUE = 300;          // highest declared value (CURRENCY). Keeps buses to genuinely small goods
const EXPRESS_SERVICE_FEE_PCT = 0.10;   // service fee on parcels, added on top
const EXPRESS_SERVICE_FEE_MIN = 0.50;
const EXPRESS_COMMISSION = 0.0;         // share of the parcel price kept from the bus driver (0 = driver gets 100%)
const PARCEL_PII_DAYS = 30;             // receiver ID number is wiped this many days after delivery (receiver phone after PING_RETENTION_DAYS)
// --- Trucker buy-in ---
const FOUNDING_LIMIT = 50;              // first N verified truck owners (and N bus/minivan drivers) become Founding members
const FOUNDING_PRO_MONTHS = 3;          // free Pro membership for founders
const REFERRAL_PRO_MONTHS = 1;          // both people get this many free Pro months when an invited trucker completes a first trip
const TRUCKER_GROUP_URL = '';           // optional WhatsApp group / channel link for truckers (https://chat.whatsapp.com/...)
