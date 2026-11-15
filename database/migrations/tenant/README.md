# Tables inside every Admin's own database (crm_t_{code})

| File | Tables |
|---|---|
| `000001_create_users_and_settings` | `users` (admin, sub_admin, agent — human or AI), `settings`, `audit_logs` |
| `000002_create_groups_numbers_campaigns` | `groups`, `group_user`, `virtual_numbers`, `campaigns`, `campaign_scripts` (one per language) |
| `000003_create_leads` | `leads`, `lead_activities`, `dnd_numbers`, `lead_imports` |
| `000004_create_calls` | `call_logs`, `call_events` (raw webhooks), `quality_scores` |
| `000005_create_attendance` | `agent_status_logs`, `attendances`, `holidays` |

New Admin: created automatically (`App\Jobs\MigrateTenantDatabase`).
After adding a migration here: `php artisan tenants:migrate`.
