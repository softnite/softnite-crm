# Services — the business rules

Each class does one job and can be read top to bottom. Controllers only check input and call these.

| Class | Job |
|---|---|
| `Tenants/CreateAdmin` | Master Admin adds a company: tenant row → its own database (auto-migrated) → Admin login + default settings. |
| `Leads/LeadImporter` | Reads an Excel / CSV of leads. Cleans numbers, flags invalid and DND, skips duplicates, guesses language from state. |
| `Leads/LeadAssigner` | Gives leads to agents: same group (campaign), speaks the lead's language, fewest open leads first. Also transfers. |
| `Leads/FacebookLeadReceiver` | Facebook lead form → fetch answers from Graph API with the Admin's page token → new lead → assigned. |
| `Calls/CallRecorder` | Saves every operator call update in `call_logs`, links agent and lead, turns a missed call into a call-back task. |
| `Agents/AgentPresence` | Available / Break periods and daily attendance (first and last time seen). |
| `Reports/CallReport` | Incoming / outgoing totals, missed %, talk time, per agent. |
| `Reports/ProductivityReport` | Available, break, talk and idle time inside office hours. |
| `Reports/QualityReport` | Average quality score (5 points × 20) per agent. |
| `Reports/AttendanceReport` | Month grid P / A / H / S per agent. |

Rules that change often (languages, outcomes, quality points, office hours) live in `config/crm.php`, not in code.
