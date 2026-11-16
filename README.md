# Softnite CRM — Call Center + CRM

A separate product from Softnite ERP. Will run at **crm.softnite.in** (for now: local only).
Same stack as the ERP: Laravel 13 · PHP 8.3 · MySQL · Inertia + Vue 3 + TypeScript · Tailwind 4 · stancl/tenancy.

## Who uses it

| Role | Where | What |
|---|---|---|
| **Master Admin** (Softnite) | `/master` | Adds Admins (customer companies), packages, sees usage. Never sees leads or recordings. "Login as" for support is logged and can be switched off (`CRM_MASTER_LOGIN_AS`). |
| **Admin** / sub-admin | `/admin` | Agents, groups, virtual numbers, campaigns + scripts per language, leads, calls, recordings, quality scoring, reports, settings. |
| **Agent** (human or AI) | `/agent` (phone app / PWA) | Available / Break, my leads, script in my language, outcome, call-back reminders, incoming-call pop-up. Numbers are always masked (98XXXXX210). |

Each **Admin has its own MySQL database** `crm_t_{code}`; the central database `softnite_crm` only holds
Admins, packages and the login directory. Everybody logs in on the same `/login` page with email or agent ID.

## Run it on your computer (Laragon)

```bash
composer install
npm install
copy .env.example .env      # then set DB_* and the SEED_* passwords
php artisan key:generate
php artisan migrate --seed  # creates Master Admin, 3 packages, Admin "softnite" + its database
npm run build
php artisan serve --port=8100
```

Logins after seeding: `SEED_MASTER_EMAIL` (Master Admin) and `SEED_ADMIN_EMAIL` (Softnite Admin) with the passwords
from `.env`. Change them after the first login.

After changing tenant migrations: `php artisan tenants:migrate` (all Admin databases).

## Where things are

| Folder | What is inside |
|---|---|
| `app/Models` | Database tables. `Central/` = central database (Tenant = Admin, Package, LoginDirectory). |
| `app/Services` | The business rules — one small class per job. See `app/Services/README.md`. |
| `app/Telephony` | Operators (Vodafone Idea today). See `app/Telephony/README.md`. |
| `app/Http/Controllers` | One folder per role: `Master`, `Admin`, `Agent`, plus `Webhooks`. Controllers stay thin. |
| `config/crm.php` | Languages, outcomes, quality points, office hours, operators — change rules here. |
| `database/migrations` | Central tables. `database/migrations/tenant` = tables inside every Admin database. |
| `lang/*.json` | App text in 11 Indian languages (English text is the key). |
| `resources/js/pages` | Screens: `master/`, `admin/`, `agent/`, `auth/`. |
| `resources/js/components` | Small shared pieces (Modal, StatCard, PageHeader …). |
| `resources/css/app.css` | The Softnite look: white + red `#F23E31`, Rubik font, cards, pills, buttons. |

## Operator (Vodafone Idea) webhooks

Admin → Settings shows 4 URLs to give VI: `/hooks/vi/{secret}/dial | attended | post | missed`.
GET or POST, query / form / JSON / XML all work. Set `VI_ALLOWED_IPS` on the server.
**Outgoing "Call Now"**: when the operator gives a click-to-call address, paste it in Settings → Call Now with
`{agent}`, `{customer}`, `{number}` place-holders (`app/Telephony/UrlDialer.php`). Until then the button stays off.
If an operator needs signed requests, write that in its own class in `app/Telephony/Operators` (Airtel will be one).

## Video calls

Chat → **Video call**. Browser to browser (WebRTC, `resources/js/lib/videoCall.ts`); the server only passes the
connection notes and stores the manager's recording in 5-second pieces (`VideoCallController`). When the call ends the
file moves to **Cloudflare R2** and is deleted after **15 days** (`php artisan video:clean`, every 5 minutes,
`app/Services/Video/RecordingStore.php`). Set `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT` in .env;
without them recordings stay on the server. On the live server add a TURN server (`CRM_TURN_URL`,
`CRM_TURN_USER`, `CRM_TURN_PASSWORD`) so calls also work behind strict office firewalls. The site must be on https
for the camera to work.

## Wallet and paid services

Each Admin has a prepaid wallet in the central database (`tenants.wallet_balance` + `wallet_transactions`).
Only `app/Services/Billing/Wallet.php` changes it (row lock + one history line per change).
- Master Admin → Admins → **Wallet**: add money (minus amount corrects a mistake), switch **video calls** on/off and set **₹ per minute**.
- Video calls (`Services/Billing/VideoCallBilling.php`): blocked when off or the balance is below one minute; every started
  minute is charged when the call ends (once per call); a call stops by itself when the next minute can't be paid.
- **Recharge with a GST bill** (same flow as the Softnite ERP VMS wallet, `Services/Billing/WalletRecharge.php`):
  Admin → Wallet → Recharge ₹X → Softnite's GST bill (₹X + 18% GST, CGST+SGST same state / IGST other state) →
  Razorpay **payment link + QR** → paid (webhook `/hooks/razorpay` event `payment_link.paid`, the "I have paid"
  button, or the page asking every 5 s) → bill paid and ₹X into the wallet, once only. Bill PDF with dompdf.
- Master Admin → **Billing**: Softnite's seller details (GSTIN, state, SAC, prefix, GST %), Softnite's Razorpay keys
  + Test, all bills; a bill paid by bank / UPI / cash is **marked paid** there. Bills are numbered per financial year
  (`SNC/26-27/0001`).
- Admin sets a **low-balance alert**; below it a strip shows on every Admin screen.
## Everything from the wallet (default billing)

`tenants.billing_mode = wallet` (Master → Admins → Wallet → "How this Admin pays"):
- **Agent added / switched on** → one month of that agent's fee is taken from the wallet in advance
  (human agent: package price per human agent; AI agent: price per AI agent). Each agent has its own month.
- **Every night** (`php artisan billing:daily`, `Services/Billing/AgentBilling.php`):
  a human agent absent or on leave on a working day gets that day back the next day (fee ÷ days in the month);
  Sundays and holidays are not given back (paid days); a switched-off agent gets the unused days back;
  a finished month is taken again. Not enough money → the agent is **on hold** (cannot log in) until a recharge.
- **GST** is billed once, on the wallet recharge; wallet deductions have no further GST.
- **Zoho Books**: every Softnite GST bill (recharge / renewal) and its payment goes to Softnite's Zoho Books
  (`Services/Billing/SoftniteZoho.php`, `php artisan billing:zoho` every 10 minutes; keys in Master → Billing).
- `billing_mode = invoice`: the older renewal GST bill with a valid-till date.

## Prices (set by the Master Admin)

| Price | Where | Paid how |
|---|---|---|
| ₹ per **human** agent per month | Package | renewal bill |
| ₹ per **AI** agent per month | Package | renewal bill |
| ₹ per talk minute, **human** agent call | Package, or per Admin (Master → Wallet) | from the wallet |
| ₹ per talk minute, **AI** agent call | Package, or per Admin | from the wallet |
| ₹ per minute, video call | per Admin | from the wallet |

Calls: every started minute of talk (1 min 5 s = 2 min), missed calls free, charged once when the operator's "post"
event arrives (`Services/Billing/CallBilling.php`). At ₹0 balance "Call Now" is blocked.

## Package renewal (GST bill)

Same flow as the wallet recharge, `kind = renewal` on `wallet_invoices`:
- Admin → **Plan**: package, valid till, Renew 1 / 3 / 6 / 12 months → bill (price per agent per month × the package's
  agents × months + GST) → Razorpay link + QR → paid → **valid till** moves forward by itself (from the day after the
  current end date, or from today if it already ended).
- Master → Admins → Wallet → **Make a renewal bill** (any package, months, agents, or a typed amount); bank / UPI
  payments are marked paid in Master → Billing.
- 10 days before the end date the Admin sees a "renew" strip on every screen.

## Softnite staff, Admin profile and login security

- **Softnite payroll agents**: Master → Softnite staff → per agent "Payroll by: Admin / Softnite" (`users.payroll_by`).
  Softnite agents' leave and salary are handled in Master (`Master\StaffController`, shared logic in
  `Services/Accounts/PayrollDesk.php`); the Admin no longer sees their leave or payroll, only their work.
- **Admin profile** (Master → Admins → Add / Edit): full address, PIN code, state, optional GSTIN (state must match the
  GSTIN) — printed on Softnite's GST bills. **Logo** upload: shown on every screen of that Admin and its agents and in
  the browser tab (`brandLogo` prop, `components/Logo.vue`). **Reset the Admin's password** (optionally switch off 2-step).
- **Trust this computer for 30 days** (login page): no auto logout on that computer and no 2-step code there
  (`Support/TrustedDevices.php`, cookie `crm_trust`; logout or a password reset ends it).
- **2-step verification** (My account → Security): authenticator app code after the password, 8 recovery codes
  (`Support/TwoFactor.php`, `TwoFactorController`, middleware `EnsureTwoFactorPassed`).

## After testing on the live server

```bash
php artisan crm:clear-test-data softnite             # leads, calls, chats, video, leave, notices, tickets, attendance
php artisan crm:clear-test-data softnite --accounts  # also salary slips, advances, invoices, documents
```

Users, settings and keys, campaigns, groups, virtual numbers, holidays and the DND list are kept. It shows the row
counts and asks you to type the Admin code first. Take a database backup before running it.

## Leads from other services

All of them go through `app/Services/Leads/LeadIntake.php` (repeat check, DND, language, assign to an agent).

| Source | How | Where to set it |
|---|---|---|
| Facebook lead forms | webhook `/hooks/facebook/{secret}` | Settings → Facebook |
| JustDial | webhook `/hooks/justdial/{secret}` (answers `RECEIVED`) | Settings → More lead sources |
| Google Ads lead forms | webhook `/hooks/google/{secret}` + the same key typed in Google Ads | Settings → More lead sources |
| Privyr / website / Zapier | POST `/hooks/leads/{secret}` (name, phone, email, city, state) | Settings → More lead sources |
| IndiaMART | pulled every 10 minutes: `php artisan leads:indiamart` | Settings → More lead sources |
| Incoming calls | the IVR key the caller pressed → campaign + language | Virtual numbers → IVR keys |

## Background jobs

The server needs one cron line: `* * * * * php artisan schedule:run` (see `routes/console.php`).
It runs the IndiaMART pull (every 10 minutes) and the AI call review (`calls:ai-score`, every 15 minutes, only for
Admins who switched it on and saved Deepgram + Claude keys).

## Team tools

- **Chat**: agent ↔ Admin / sub-admins (`ChatController`, screen polls every 4 seconds).
- **Leave**: agent asks, manager approves; shows as L (paid) / U (unpaid) in attendance and payroll (`LeaveController`).
- **Notices**: manager → all agents or one group, with read count (`NoticeController`).
- **Yearly salary statement**: April → March totals for TDS work, `/salary-statement/{agent}/{year}`.

## Tests

```bash
php artisan test
```
