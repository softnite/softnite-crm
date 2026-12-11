# What the owner asked for, and what is really built (checked 22 Nov 2026)

Sources: `requirements.pdf`, `runo app.docx`, `squad soft.xlsx` (15 screenshots), `Lead import software name.docx`
(folder `Customer Care Software`), and the plan page (Call Center + CRM flow v4).
How it was checked: against routes, database columns and controllers. Unless it says so, a screen was NOT used by hand,
so "built" means the code exists, not that it is free of bugs.

Later decisions by the owner win over the PDF (video recordings on R2 for 15 days, Softnite-payroll leave in Master,
wallet billing).

## Admin menu (requirements.pdf p.1–3)

| Asked | State on 22 Nov, evening |
|---|---|
| Virtual numbers | built: Master uploads and gives them, agents get only those |
| Service requests from partners | built: types, ticket ID, status only with a remark, Excel |
| Agent services, partner services | built |
| New partner / agent requests | built |
| Groups | built |
| Sub-admin with access per menu | built, also for document downloads |
| Agent ID, Partner ID | built. "At least 2 numbers per agent" is not forced: it fights with the package limits |
| Assign holiday / weekly off | built |
| Attendance, salary, typed deductions, export | built |
| Bank remittance, TDS certificates, account documents | built |
| Website control | not wanted (owner, 22 Nov: it is in the ERP) |
| Agent app banner / video | built (App banners) |

## Partner portal (p.3–7)

| Asked | State on 22 Nov, evening |
|---|---|
| Service requests | built |
| Campaign, script, Q&A per language | built; the partner types each language |
| Lead upload with agent ID, transfer | built |
| Outgoing / incoming lead report | built |
| "Listen in the desired language" | built with Sarvam AI (Softnite's key and price in Master -> Paid services, no key yet; paid from the wallet once for each language): tested with pretend answers only |
| Scores: 5 points, call-missing counted by the software | built |
| Quality, productivity, attendance reports | built |
| Chat, video call, group chat | built, group video call (LiveKit) |
| Training videos, revoke, 90 days | built |
| Remittance, TDS, documents by month | built |
| Alerts: leave, idle 20 min, missed call, missed call-back | built in the app, on the phone (push), by email and on WhatsApp (each Admin's own Meta account) |

## Agent app (p.8–9)

| Asked | State on 22 Nov, evening |
|---|---|
| Profile, photo | built |
| Campaigns, script download | built |
| Qualified form, outcomes with remark | built |
| Incoming leads | built |
| Leave, attendance, salary | built |
| Partner's videos | built |
| Notifications | built in the app, on the phone (push), by email and on WhatsApp |

Tests do not use a real operator, Razorpay, Zoho, mail server or WhatsApp.
All sentences are in the 12 languages, except about 38 technical ones of the WhatsApp and Sarvam setup.

## From the plan page and the reference files

Missing: live team status since when (runo), auto-dial next lead after 10 seconds (runo), Google Calendar (runo),
lead pipeline board with own stages, custom lead fields, follow-up overdue list, merge duplicates, lead not called in
5 minutes → next agent + alert, agent duty days and hours, hold / transfer / conference, voicemail, sticky agent,
blacklist / VIP, break reasons, team leader, campaign analytics and lead funnel (squad), scheduled reports (squad),
trial, grace period, reseller.
The call routing part (IVR, next agent, queue) needs an operator API; VI's document only reports calls.

## Known faults found by reading the code

Fixed on 22 Nov (with tests): billing hold could be passed with a trusted computer; operator webhooks accepted any sender;
wallet repeat check was outside the lock; tests ran on the working database.

Fixed on 11 Dec (with tests):
2. Switching 2-step verification on now asks for the password too (like switching it off), so an open screen alone
   cannot tie the login to another phone (`TwoFactorController::start`, `NewServerTest`).
3. Tests for agent fees (`AgentFeeTest`: month in advance, absent days back, switch-off days back, next month, hold)
   and the GST bill numbers (`BillNumbersTest`: CGST + SGST / IGST always add up, the bill page shows the saved amounts).

Still open:
4. 189 sentences are in English only (counted 11 Dec): most are Master screens (numbers, billing, packages, paid
   services: only Softnite uses them), about 45 are the Admin's WhatsApp setup and its messages. Waits for the
   owner's choice: Master in English is fine?
6. Razorpay links, Zoho and email were tested with fake answers only; no real key has been used.
7. Hold, transfer and voicemail: the software side is ready, but they work only when the operator gives an API; tested
   with pretend answers only.
8. Later (owner, 22 Nov): several operators (Airtel, Vodafone Idea ...) with a switch, when their APIs are integrated.
   Place for it: app/Telephony/Operators + config/crm.php; today one operator per Admin (Settings).

## The owner's bug file of 22 Nov (10 points)

| Point | State |
|---|---|
| 1 Master billing like the ERP | built, tested, used by hand (payment link only with a fake Razorpay) |
| 2 PIN code → state | built, tested, used by hand |
| 3 Password reset by Master | built, tested, opened by hand |
| 4 Trust question after the 2-step code | built, tested, used by hand |
| 5 What is Business → Partners | a question: it is the Admin's own client companies (requirements.pdf) |
| 6 Incoming module | built, tested, tried on screen; no real call yet |
| 7 Master mobile numbers + dashboard | built, tested, used by hand (Excel upload by test only) |
| 8 Admin form: several incoming / outgoing numbers, exclusive | built, tested, used by hand |
| 9 Add-on price per extra number at renewal | built, tested, used by hand |
| 10 Users only get the Admin's numbers | built and tested |
## Asked on 22 Nov after the bug file

| Asked | State |
|---|---|
| Audio file for the welcome | built, tested |
| Hold music (incoming, outgoing, transfer) | built, tested, uploaded by hand |
| Agent to agent transfer of a live call | built, tested; waits for the operator's API |
| Admin sees each agent, time, talk and hold of a call | built, tested, used by hand |

## Asked on 22 Nov, evening

| Asked | State |
|---|---|
| Admin training: PDF, audio, video, chosen agents, several languages | built, tested, used by hand. One file per language is uploaded; there is no automatic translation of a file |
| Expired Admin logs in and sees only Renew | built, tested, used by hand |
| Renewal from the wallet | built, tested, used by hand |
| Yearly maintenance bill | built, tested; price in Master -> Packages; the first year is billed too, 15 days to pay |
| Group video call | built with LiveKit (keys and price in Master -> Paid services; free plan 5,000 minutes; every person's minutes are paid from the wallet), tested with a pretend server only; not recorded |
| Airtel / Vodafone switch | later, with the operator APIs |
