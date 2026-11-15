# Frontend (Vue 3 + TypeScript + Inertia)

- `pages/` — one file per screen; the folder decides the frame (see `app.ts`):
  `auth/` no frame · `agent/` phone app (`layouts/AgentLayout.vue`) · `master/`, `admin/` sidebar (`layouts/ShellLayout.vue`).
- `components/` — shared pieces: `Modal`, `Field`, `PageHeader`, `StatCard`, `Pagination`, `EmptyState`, `DateRange`, `FlashMessages`, `Logo`.
- `lib/i18n.ts` — `const { t } = useT(); t('Save')`. Translations come from `lang/{code}.json` on the server.
- `lib/format.ts` — durations, dates, Indian number format, status colours.
- `types/index.ts` — the shapes of data the server sends.

Look and feel: classes from `resources/css/app.css` — `card`, `btn-primary`, `btn-light`, `btn-ghost`, `input`, `label`,
`pill-red / -green / -amber / -blue / -grey`, `table`, `wash`. Colours: `brand` (red), `ink`, `body`, `muted`, `line`.

Rule: never show a customer's full number or email on agent screens — the server already sends them masked.
