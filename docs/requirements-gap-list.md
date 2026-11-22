# What the owner asked for, and what is really built (checked 22 Nov 2026)

Sources: `requirements.pdf`, `runo app.docx`, `squad soft.xlsx` (15 screenshots), `Lead import software name.docx`
(folder `Customer Care Software`), and the plan page (Call Center + CRM flow v4).
How it was checked: against routes, database columns and controllers. Screens were NOT used by hand yet, so
"built" means the code exists, not that it is free of bugs.

Later decisions by the owner win over the PDF (video recordings on R2 for 15 days, Softnite-payroll leave in Master,
wallet billing).

## Admin menu (requirements.pdf p.1–3)

| Asked | State |
|---|---|
| Virtual numbers: Excel upload, edit | partly: no delete, no export, no "assigned to partner / agent" and no lock when assigned |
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

1. An agent on billing hold can still get in from a trusted computer, and an agent already logged in is not stopped.
2. "Absent" = did not open the app. An agent who only takes calls on the phone is treated as absent and the Admin gets
   that day's money back.
3. The operator webhooks accept any sender while `VI_ALLOWED_IPS` is empty.
4. Wallet charges check for a repeat before locking, so two at the same moment end in an error instead of being skipped.
5. Only 3 test files (9 tests): phone numbers, VI webhook parsing, translations. Nothing tests wallet, GST bills, agent
   fees, login, masking, roles or any screen.
6. Feature checks were run against the local working database instead of a test database.
