# Votometer – implementation plan (execution of PLAN.md)

## Context
The repo `timothyoesch/votometer` holds only `LICENSE` (MIT). PLAN.md describes the product: a private, coalition-shared live vote count for the Swiss Federal Assembly (Laravel + Filament + Vue/Inertia + Postgres + Redis/Horizon + Reverb). This plan describes **how** we build PLAN.md's Phases 0–9 (MVP `v0.1.0`), one phase at a time, plus a new Phase 8b (public landing page + VitePress Handbuch) before the release.

Agreed working mode:
- Build the whole MVP, **stopping at the end of every phase** for your review of the acceptance criteria.
- **I never commit or push.** At each stop I leave the changes in the working tree and hand you a proposed commit split (files per commit + conventional commit message, ending with the attribution line). You review, commit and push.
- PLAN.md is copied unchanged to the repo root. Gaps and contradictions I find go into `docs/decisions.md` as proposals for you to approve; I don't change PLAN.md's direction without asking.

Local toolchain checked: DDEV 1.25.4, PHP 8.5 (host), Node 26, Docker, Laravel installer. The app itself runs inside DDEV (PHP 8.4 there unless 8.5 is supported by all packages, to be checked during scaffolding).

---

## Phase 0 – Spike & scaffold (detailed)

1. **Scaffold** Laravel latest + official Vue starter kit (Inertia, TS, Tailwind, Pest) in a scratch dir, then move it into the repo (the repo isn't empty). Keep `LICENSE`, add `PLAN.md`. Check whether the starter kit already uses Fortify with 2FA (recent versions do); record the result in `docs/decisions.md`.
2. **DDEV**: `.ddev/config.yaml` (type laravel, docroot `public`, `postgres:16`), Redis add-on (`ddev/ddev-redis`), `.env.example` wired to DDEV hosts. Reverb port exposure comes in Phase 4.
3. **Tooling**: Pint (in kit), Larastan level 6 (`phpstan.neon`), ESLint/Prettier (in kit), `vue-tsc` type check. Composer script `test` = pint `--test` + phpstan + pest, so that `ddev composer test` is the single gate.
4. **i18n & locale from day 1**: `APP_LOCALE=de`, Carbon `de_CH`, `lang/de/*.php`, vue-i18n with `resources/js/locales/de.json`, a `useFormat` composable (`Intl` `de-CH`: `11.12.2026`, `14:30`, `1’234`). Translate the starter-kit UI strings to German (formal «Sie»).
5. **«ß» check**: `scripts/check-eszett.sh` (grep `lang/`, `resources/js/locales/`, `resources/js/**/*.vue`, exit 1 on a hit), used by a composer script and CI.
6. **CI** `.github/workflows/ci.yml`: PHP job (Pint, Larastan, Pest with Postgres 16 + Redis services) and Node job (ESLint, type check, Vite build, «ß» check).
7. **Parliament API spike** (live calls allowed here, never in tests): fetch `$metadata` and sample queries from `ws.parlament.ch/odata.svc`; answer PLAN §5's open questions (current roster with dates, `SeatNumber` → hemicycle layout for NR/SR, Vote/Voting ↔ Business/Bill link, `Decision` codes, portrait URL + terms, paging/limits, presiding-member voting rule per chamber). Output: `docs/parliament-api.md` and trimmed sample payloads in `tests/Fixtures/parlament/` (e.g. Business 21.426, its Bills, Tags DE/FR, a MemberCouncil page, SeatOrganisationNr/Sr, one past Vote + its Votings).
8. **`docs/decisions.md`** (short ADR entries), starting with the gaps found in PLAN.md:
   - §10 calls the MVP "Phases 0–7", but the `v0.1.0` release and its criteria are in Phase 9 and include Phase 8 → treat MVP as 0–9.
   - Presiding member: NR president votes only to break a tie; SR president has a casting vote, verify in spike → `TallyCalculator` needs per-council rule.
   - `assessment_events` needs `actor_type`/`actor_id`, and old/new `confidence`/`source`/note so undo and the timeline are complete.
   - Guests on Reverb: handled with a second auth guard (see Phase 1), not a hand-rolled authorizer.
   - Seat → hemicycle mapping is a risk; fallback layout by parl group from the start.
   - Primary keys: Laravel `HasUuids` (UUIDv7) on workspace-facing tables; bigint on global parliament tables.
   - Extra packages beyond §2: `vue-i18n` (named in §1), `vitest` (shared tally test vectors, Phase 4), `vitepress` (Handbuch, Phase 8b).
   - New Phase 8b «Öffentliche Seite» (landing page + Handbuch) before the release, a deliberate exception to "nothing is public".
9. **README**: DDEV setup, `ddev composer test`, links to docs.

**Stop 1**: `ddev start && ddev composer test` green, the «ß» check fails on a planted «ß», API findings ready for your review. You push, CI green.

---

## Phases 1–9 – approach and key design choices
Each phase ends with: acceptance criteria from PLAN §10 met, README updated, phase ticked in PLAN.md, proposed commits handed over.

### Phase 1 – Users, workspaces, admin
- Models: `Organisation`, `Workspace`, `workspace_user` pivot with `WorkspaceRole` enum; `users.is_super_admin`, `organisation_id`, `deactivated_at`.
- **Workspace in the URL**: `/w/{workspace:slug}/…`. Middleware `ResolveWorkspace` checks membership (else 404) and binds `CurrentWorkspace` in the container. `BelongsToWorkspace` trait adds a global scope + auto-fills `workspace_id`; child route bindings use `scopeBindings()`, so foreign IDs yield 404.
- **Actor abstraction**: `Guest` will implement `Authenticatable` behind a second guard `guest` (session-token driver, built in Phase 5; stubbed now). Policies type-hint `User|Guest`; an `Actor` value object (`type`, `id`, `displayName`) plus a `HasActor` trait (`*_actor_type`/`*_actor_id` columns) is used for `updated_by`, events and comments. Broadcast routes use `auth:web,guest` and channels `['guards' => ['web','guest']]`.
- Roles: owner/editor/viewer policies; invite registered users by e-mail (notification + accept link); workspace switcher in the sidebar.
- 2FA via Fortify; middleware `EnsureOwnersHaveTwoFactor` blocks owners without confirmed 2FA.
- Filament (latest stable) panel `/admin`, `canAccessPanel` = super admin; resources: Users (deactivate), Organisations, Workspaces + members.
- **No public registration** (D-023): turn off `Features::registration()`, remove the register page and its tests, add a test that `/register` is gone.
- **Users from the command line** (D-024): `votometer:user:create` (name, e-mail, `--super-admin`, `--organisation=`; password asked hidden, or `--send-reset-link`; e-mail marked verified) and `votometer:user:super-admin {email} [--revoke]`. Audit-logged, feature-tested. README shows how to create the first admin locally.
- Tests: a reusable `assertIsolated()` helper + Pest dataset of every workspace route × foreign workspace → 404. This dataset grows in every later phase.

### Phase 2 – Parliament data sync
- Migrations/models per PLAN §4.1 (+ seat number table or column, `Council` enum).
- `App\Parliament\ODataClient`: Laravel `Http` with timeout, user agent, retry/backoff, `$format=json`, paging, DE/FR merge. DTOs via `spatie/laravel-data`.
- Jobs: `SyncParliamentMembersJob`, `SyncTopicsJob`, `SyncPortraitsJob`, all idempotent upserts, `raw` jsonb, `sync_runs` stats. Nightly schedule; Horizon installed.
- Memberships come from `MemberCouncilHistory`, `MemberParlGroupHistory`, `MemberPartyHistory` (dated); only council codes 1 (NR) and 2 (SR). The client handles both OData response shapes, `/Date(ms)/` dates and `__next` paging (see `docs/parliament-api.md`).
- **Roster invariants instead of fixed counts** (D-018): after each sync a `RosterHealthCheck` verifies chamber size limits, seat rows = active members, one open membership + parl group + party + canton per member, SR per-canton limits. Vacancies (size − active, with canton and departed member) are reported in `sync_runs` stats and in Filament; only broken invariants fail the sync.
- **Portraits** (D-019): 260 px images keyed by `PersonIdCode`, stored on the private disk, served through the app; every place that shows portraits carries a «© ParlCH» credit linking to the original file.
- Filament: read-only browsers (people, memberships, parl groups, topics) + "Sync starten" actions + `sync_runs` history.
- Tests: `Http::fake()` with the Phase-0 fixtures (incl. a vacancy case: SR with 45 members). Live check: roster invariants hold and the vacancy report matches reality (today: SR – TI, after Marco Chiesa's election to the Bundesrat); 28 topics in DE and FR.

### Phase 3 – Affairs & votes
- `affairs`, `labels`, `affair_label`, `affair_documents` (medialibrary on a **private** disk, served through an authorised controller), `affair_member_owners`, `votes` (enums `VoteKind`, `OurPosition`, `MajorityRule`, `roster_date` default).
- `ImportAffairJob(short_number)`: Business, Bills, Tags → topics, RelatedBusiness, Rapporteur; re-sync button.
- Inertia pages: affair list (filters topic/label/type/status/council), affair detail (bills, documents, topics/labels, votes), vote form.

### Phase 4 – Tally core
**Step 4.0 – Seat skeletons from the official seating plans** (D-017), before any view:
- Sources: [NRSaal_P_09_12_2026.pdf](https://www.parlament.ch/centers/documents/de/NRSaal_P_09_12_2026.pdf) and [SRSaal_P_09_12_2026.pdf](https://www.parlament.ch/centers/documents/de/SRSaal_P_09_12_2026.pdf). Both are vector PDFs with one placed portrait image per seat and the seat number + canton printed as text (e.g. «20 AG»). Seat numbers are static and equal `SeatNumber` in `SeatOrganisationNr/Sr`.
- Script `scripts/seat-maps/extract.mjs` (Node, `pdfjs-dist` as dev dependency, run in DDEV): downloads a PDF, takes the placement of every seat image (centre, size, rotation) and the printed seat number next to it, and extracts fixed room elements (presidium, rostrum, aisles) when they are drawn as paths.
- Output: `resources/seat-maps/nr.json` and `sr.json` – `{ source, date, viewBox, seats: [{ seat, x, y, rotation }], decor: [...] }`, committed. This is the static **skeleton**; it changes only when the room layout changes.
- Validation in the script and in Pest: NR has exactly seats 1–200, SR the seats of its plan; no two seats overlap; the canton printed at each seat matches the canton of the member on that seat in the `SeatOrganisation*` data of the plan's date (vacant seats excepted). The two NR differences found in Phase 0 (seats 105/127) are resolved here. A dev-only preview page draws the skeleton with seat numbers for a visual comparison with the PDF.
- The hemicycle view renders the skeleton as SVG in a Vue component and **fills** each seat from live data: member from the nightly `SeatOrganisation*` sync, stance from the scenario. Vacant seats are greyed out; seats missing from a map fall back to the generated layout by parl group.
- `scenarios`, `assessments` (+ `note`), `assessment_events`; main scenario auto-created with one `unknown` row per roster member (`RosterResolver` on `roster_date`; off-roster assessments flagged).
- `TallyCalculator` (pure PHP) + `useTally.ts`, both tested against **shared JSON test vectors** in `tests/Fixtures/tally/` (Pest + Vitest), so server and client can't drift.
- Presiding member (D-016): with `simple` majority the president is shown separately and decides ties («Stichentscheid offen» if their assessment is unknown); with `absolute_members` (Art. 159 Abs. 3 BV) the president votes and is counted like everyone else (Art. 80 ParlG); thresholds NR 101 / SR 24 count vacant seats as no-votes. Test vectors cover ties, vacancies and both rules.
- `assessment_events` with `actor_type`/`actor_id` and old/new stance, confidence, source and note (D-021).
- `AssessmentService::apply(changes, actor, batchId)` is the only write path → events + broadcast `AssessmentsChanged` on private channel `scenario.{id}`; presence channel for "who is viewing"; undo batch.
- Views in order: table/list (default on mobile, keyboard j/k + 1–7), by parl group, by stance (drag & drop), by canton, hemicycle SVG (seat maps from step 4.0, fallback by parl group, lasso; portraits at high zoom with «© ParlCH»).
- Reverb in DDEV (extra daemon + exposed port); two-browser check done manually and with a broadcast feature test.

### Phase 5 – Guests & invite links
- `invite_links` (hashed token), `guests`; flow: link → name form → signed httpOnly cookie → affair page. Guest guard limits everything to that one affair; rate limiting; activity log.
- Editor UI: guests per link, last activity, ban/unban, revoke. Claim on login from the same browser re-attributes actor columns.
- Tests: max uses, expiry, revoke, ban, claim; guest gets 404 on every other affair/workspace/channel (extends the isolation dataset).
- **Built after `v0.1.0`** (moved by D-060); the details are in D-071 to D-075.

### Phase 6 – Official results & comparison
- `ImportOfficialVoteJob`: search candidates by affair/bill/date, user picks, import votings. **NR from OData `Vote`/`Voting`; SR from OpenParlData** (`/v1/votings`, `/v1/votings/{id}/votes`, person key = last part of `external_id`) (D-014). The UI tells users that SR results arrive the night after the vote.
- Decision codes incl. `present` and `resigned` (D-015). Roster for the comparison is the one on the vote date (the 08.12.2026 SR fixture still includes Marco Chiesa).
- Expected-vs-actual view, surprise list, per-vote accuracy, per-person surprises. Fixture tests with a real NR vote (33896) and a real SR vote (119690).
- **Built after `v0.1.0`** (moved by D-065); the details are in D-076 to D-078. The import runs in the request, not as a job.

### Phase 7 – Scenario management
- Branch (copy rows), compare (diff), set main, lock/unlock (policy: locker or owner), verify with `state_hash` (sha256 of sorted assessments) → «verifiziert (veraltet)», per-member history.

### Phase 8 – Comments, contact log, owners, timeline
- Tiptap editor (JSON + sanitised HTML via an HTML sanitiser, noted in decisions.md), threads, `@mentions`, contact log with "resulting stance" → `AssessmentService`. Owners UI. Person timeline scoped to current workspace. Topic/label hints on person page. Roll-up rule tests.

### Phase 8b – Public-facing side (your addition, not in PLAN.md)
Deviates from PLAN §1 "Nothing is publicly visible" → recorded in `docs/decisions.md`; and noted as a new phase there and in PLAN.md's phase list when ticked. Neither part shows or loads any workspace or parliament data.
- **Landing page** at `/` (logged-in users go straight to their workspace): one simple Inertia page in German («Sie»), what Votometer is and does (shared live count, scenarios, guests via link, data protection / hosting in CH), buttons «Anmelden» and «Handbuch». No tracking, self-hosted assets, works under the strict CSP. Feature test: `/` returns 200 for guests and contains no data from the DB.
- **Usage docs (Handbuch)** with VitePress in `handbuch/` (separate from the developer docs in `docs/`), German only, `lang: 'de-CH'`, default-theme labels translated, built-in local search (no Algolia), no external fonts or requests. Pages: Einführung, Arbeitsbereich & Rollen, Geschäft importieren, Abstimmungen & Szenarien, Einschätzungen erfassen (Ansichten, Tastatur, Massenzuweisung), Gäste & Einladungslinks, Offizielle Resultate, Kommentare & Kontaktprotokoll, Datenschutz.
- Served by the app at `/handbuch/` (VitePress `base: '/handbuch/'`, built into `public/handbuch` – gitignored – by an npm script; the Docker build in Phase 9 runs it). Dev: `ddev npm run handbuch:dev`.
- The «ß» check and CI also cover `handbuch/**/*.md`; CI runs `handbuch:build`. VitePress goes into `docs/decisions.md` as an added package.

### Phase 9 – MVP release `v0.1.0`
- Multi-stage `Dockerfile` (runtime choice decided and documented then; leaning FrankenPHP for one process instead of Nginx + FPM), roles `web|horizon|scheduler|reverb|migrate`, `/up` healthcheck, non-root.
- `deploy/docker-compose.yml`, `release.yml` (GHCR tags `X.Y.Z`, `X.Y`, `X`, `latest`), CSP middleware (self-hosted fonts/assets, Vite nonce), encrypted nightly `pg_dump` + media backups, `docs/deploy.md` (install, update, backup/restore, rollback), mail for password reset + invites.

Phases 10 (wiki) and 11 (notifications) come after `v0.1.0`; planned when we get there.

---

## Critical files (created)
`PLAN.md`, `docs/decisions.md`, `docs/parliament-api.md`, `.ddev/config.yaml`, `.github/workflows/ci.yml`, `scripts/check-eszett.sh`, `phpstan.neon`, `lang/de/*.php`, `resources/js/locales/de.json`, `tests/Fixtures/parlament/*.json`, `handbuch/.vitepress/config.ts`, `resources/js/pages/Welcome.vue`, later `app/Parliament/ODataClient.php`, `app/Support/Actor.php`, `app/Models/Concerns/BelongsToWorkspace.php`, `app/Services/TallyCalculator.php`, `resources/js/composables/useTally.ts`.

## Verification (every stop)
- `ddev start && ddev composer test` («ß» check, Pint, Larastan, Pest) and `ddev npm run check && ddev npm run types:check && ddev npm run build` green; Vitest from Phase 4.
- The phase's acceptance criteria from PLAN §10, run manually in the browser where needed (e.g. two browsers on one scenario, guest link on a phone via the DDEV URL).
- Isolation dataset passes for all routes added so far.
- After you push: GitHub Actions CI green.
