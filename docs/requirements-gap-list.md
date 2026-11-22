# What the owner asked for, and what is really built (checked 22 Nov 2026)

Sources: `requirements.pdf`, `runo app.docx`, `squad soft.xlsx` (15 screenshots), `Lead import software name.docx`
(folder `Customer Care Software`), and the plan page (Call Center + CRM flow v4).
How it was checked: against routes, database columns and controllers. Unless it says so, a screen was NOT used by hand,
so "built" means the code exists, not that it is free of bugs.

Later decisions by the owner win over the PDF (video recordings on R2 for 15 days, Softnite-payroll leave in Master,
wallet billing).

## Admin menu (requirements.pdf p.1–3)

| Asked | State |
|---|---|
| Virtual numbers: Excel upload, edit | built 22 Nov: Master uploads, adds, edits, switches off, releases, deletes (free only), exports; given to one Admin; agents get only those |
| Service requests from partners: status + remark each time | partly: a plain ticket with replies |
| Agent services (name, grade, price; locked when assigned; export; search) | missing |
| Partner services (from agent services, own price) | missing |
| New partner / agent requests: full fields, statuses with remark popup, reschedule reminder, export, search | partly: short form and a status only |
| Groups | built |
| Sub-admin with access per menu / sub-menu | missing: every sub-admin sees the same screens |
| Agent ID: address, PIN, state, Aadhaar, PAN, bank, service + grade + price, at least 2 virtual numbers, export, search | mostly missing |
| Partner ID: assigned agents, partner services, virtual numbers, PAN, PIN, export | mostly missing |
| Assign holiday / weekly off to chosen agents | missing: one common holiday list, Sunday fixed |
| Attendance with grade, price, partner; salary; manual ESI / PF / PT / TDS / advance; date filter; export | partly: deductions are calculated, not typed; no export |
| Bank remittance entered by partners, Received / Not received | missing (the "remittance" screen is only a salary bank file) |
| TDS certificates uploaded by partners, Accepted / Rejected | missing |
| Agent and partner account documents by month / year, with search and export | partly: upload only |
| Website control: banners, testimonials with video, FAQ, social links, data security | partly: text pages only |
| Agent app advertisement banner / video | missing |
| Export to Excel, search, period on every list | mostly missing: only the lead template, salary bank file and Master's Admin list can be downloaded |

## Partner portal (p.3–7)

| Asked | State |
|---|---|
| Service request types with their own popups, ticket ID, date and time per status | missing (plain ticket) |
| Create / edit campaign with script and Q&A per language | missing for partners (Admin only) |
| Lead upload with per-agent assignment and result list | partly |
| Lead transfer | missing for partners |
| Outgoing / incoming lead report per agent with % → click → list → recording | missing |
| Partner scores calls on 5 points (incoming: call-missing counted by the system) | missing; the 5 points in the software are also not the owner's points |
| Agent quality, productivity (idle %), attendance reports with charts and export | missing for partners; Admin has simple versions |
| Chat / video with assigned agents, group chat | missing: partners are blocked from chat |
| Upload training videos, revoke, delete after 90 days | missing |
| Bank remittance, TDS certificate, invoices by month | remittance and TDS missing; invoices built |
| Alerts: leave request, idle 20 minutes with pending leads, missed call, missed reschedule (home, WhatsApp, email) | missing |

## Agent app (p.8–9)

| Asked | State |
|---|---|
| Profile with grade and price, profile photo | missing (password only) |
| Choose campaign, view / download script and Q&A | partly: script shown on the lead |
| "Qualified" form: phone 2, address, state, product details | missing: only a note is saved |
| Other outcomes with remark, reschedule reminder | built |
| Incoming leads list with the same outcome form | to be checked by hand |
| Attendance, leave days, working days | missing |
| Salary slips | built |
| Partner's videos | missing |
| Notifications on app, email, WhatsApp | missing (only badges while the app is open) |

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

Still open:
1. "Absent" = did not open the app. An agent who only takes calls on the phone is treated as absent and the Admin gets
   that day's money back.
2. 2-step verification can be set up again without the password.
3. No tests yet for: agent fees, GST bill PDF numbers, masked numbers, payroll, leads, campaigns, partner portal.
4. Master screens (numbers, billing) and the newest sentences (hold, transfer, call details) are in English only.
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
