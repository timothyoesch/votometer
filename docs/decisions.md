# Decisions

Short decision records. **Accepted** = follows PLAN.md or was agreed with the maintainer. **Proposed** = needs the maintainer's OK before the phase that depends on it. **Open** = a question we can't answer yet.

Decisions D-002 and D-014 to D-023 were reviewed by the maintainer on 11.12.2026.

---

## Scaffold and tooling (Phase 0)

### D-001 Laravel 13 with the official Vue starter kit (Accepted)

Laravel 13.46, Inertia v3, Vue 3, TypeScript, Tailwind 4, Pest 5, Larastan 3. The kit already brings **Fortify with 2FA (TOTP)**, as PLAN §2 assumed, and also **passkeys** (`laravel/passkeys`) and **Wayfinder** (typed routes for the frontend). We keep both: passkeys cost nothing and help security; Wayfinder replaces hand-written URLs.

### D-002 Vite+ (`vp check`) instead of ESLint/Prettier (Accepted)

PLAN §2 asks for ESLint/Prettier. The current kit ships **Vite+** instead: `vp check` runs oxlint (type-aware, warnings fail) and oxfmt. It does the same job, is configured in `vite.config.ts`, and replacing it would mean fighting the kit. We keep Vite+. CI runs `npm run check`.

### D-003 Runtime versions (Accepted)

PHP **8.4** (DDEV and CI; the host's 8.5 isn't used), PostgreSQL **17** (PLAN: 16+), Redis 7, Node **24**.

### D-004 Tests run on PostgreSQL (Accepted)

The kit tests on SQLite in memory. We use `jsonb` and Postgres-specific behaviour, so `phpunit.xml` points at a separate database `testing` (created by a DDEV post-start hook; a service container in CI). Cache, queue, session and mail stay in memory for speed.

### D-005 Time zone and locale (Accepted)

`APP_TIMEZONE=Europe/Zurich`; timestamps are stored and shown in Swiss time. App locale `de` (fallback `de`); the HTML gets `lang="de-CH"`. Carbon uses `de_CH` (`diffForHumans` gives «vor 2 Tagen»). In the frontend, `resources/js/composables/useFormat.ts` formats with `Intl` `de-CH`: `11.12.2026`, `14:30`, `1’234`.

### D-006 How strings are translated (Accepted)

- Laravel: `lang/de/*.php` and `lang/de.json` (Fortify, passkeys, mails, error pages).
- Vue: `vue-i18n` with `resources/js/locales/de.json`. In templates use `$t('…')`; in scripts, `defineOptions` (page titles, breadcrumbs) and composables use `t` from `@/i18n`. Keys are grouped by area (`auth.login.title`, `settings.profile.heading`, …).
- `scripts/check-eszett.sh` fails on «ß» in `lang/`, `resources/js/`, `resources/views/` and (later) `handbuch/`. It runs in `composer test` and as its own CI step.

### D-007 Larastan level 7 (Accepted)

The kit ships level 7, stricter than PLAN's "6+". We keep it.

### D-008 Fonts are self-hosted (Accepted)

The kit's `laravel-vite-plugin` font helper downloads «Instrument Sans» **at build time** and bundles it into `public/build`. No font CDN is contacted at runtime, as PLAN §8 requires. Note: CI and the Docker build need network access to fonts.bunny.net while building.

### D-009 Starter-kit clean-up (Accepted)

Removed the kit's links to the Laravel repository and docs, the non-functional search button and the marketing welcome page (it loaded a font from rsms.me). `Welcome.vue` is a minimal German placeholder until Phase 8b.

### D-010 Primary keys (Accepted)

Workspace-facing tables (they appear in URLs and invite links) use Laravel `HasUuids` (UUIDv7, time-ordered). Global parliament tables use bigint IDs plus the parliament's own key as a unique column.

### D-011 Packages beyond PLAN §2 (Accepted)

- `vue-i18n` – named in PLAN §1, not in §2.
- `vitest` – Phase 4, to run the same JSON test cases against `TallyCalculator` (PHP) and `useTally.ts`.
- `vitepress` – Phase 8b, user handbook.
- `pdfjs-dist` (dev only) – Phase 4, to extract seat positions from the official seating plans (D-017).

### D-012 MVP scope (Accepted)

PLAN §10 says "MVP = Phases 0–7", but the `v0.1.0` release is Phase 9 and its criteria include Phase 8 (comments, contact log). We treat the MVP as **Phases 0–9**.

### D-013 New Phase 8b «Öffentliche Seite» (Accepted)

A deliberate exception to PLAN §1 "Nothing is publicly visible": a simple German landing page at `/` and a German user handbook (VitePress) at `/handbuch/`. Neither shows or loads any workspace or parliament data. Built before the release in Phase 9.

---

## From the parliament API spike (see `docs/parliament-api.md`)

### D-014 Ständerat votes come from OpenParlData (Accepted)

The parliament OData service contains **only Nationalrat votes**. Ständerat votes per member are published as XLSX per session; OpenParlData.ch harmonises them and serves them via its API (CC BY 4.0), with person keys that map to our `PersonNumber`. Phase 6 imports NR results from OData and SR results from OpenParlData. SR results arrive the night after the vote, not ~90 min later; the UI says so instead of waiting silently.

### D-015 More decision codes for official votings (Accepted)

OData uses codes 1–8. PLAN §4.1 lists `yes|no|abstain|absent|excused|president`. We add `present` (code 4, «Anwesend») and `resigned` (code 8, «Demissioniert»); both count as "did not vote" for comparisons.

### D-016 Presiding member (Accepted)

In both chambers the president normally does not vote (NR decision code 7; SR `abstention_president`) and decides ties. The `TallyCalculator` therefore:

- `majority_rule = simple`: shows the president separately, outside the yes/no count. On a tie the president's assessment decides; if it is unknown, the result is shown as «Stichentscheid offen».
- `majority_rule = absolute_members` (spending brake, Art. 159 Abs. 3 BV): the president **votes like every other member** and is counted normally. Legal basis, Art. 80 ParlG: «Ist die Zustimmung der Mehrheit der Mitglieder jedes Rates erforderlich, so stimmt die Ratspräsidentin oder der Ratspräsident mit.» The threshold stays at the majority of all members (NR 101, SR 24), vacancies included.

### D-017 Seating chart: static skeleton filled with live data (Accepted)

The Parlamentsdienste publish seating plans as PDF: [NR](https://www.parlament.ch/centers/documents/de/NRSaal_P_09_12_2026.pdf), [SR](https://www.parlament.ch/centers/documents/de/SRSaal_P_09_12_2026.pdf) (as of 09.12.2026). Both print every seat's number with the canton (e.g. «20 AG», «35 ZG»). The seat numbers are static and are the same numbers as `SeatNumber` in `SeatOrganisationNr` / `SeatOrganisationSr`. Checked on 11.12.2026: 181 of 183 automatically read NR seats and 42 of 43 SR seats have the same canton as in the API. The one SR difference is seat 14 (TI), vacant since Marco Chiesa's election to the Bundesrat; the two NR differences (105/127) are checked in Phase 4.

Approach:

- **Skeleton:** a one-off extraction turns each PDF into a seat map keyed by seat number (`seat → x, y, rotation`, plus the fixed room elements). It is committed as JSON and only changes when the room layout changes.
- **Filling:** the hemicycle view draws the skeleton as SVG and fills each seat from the current data: `SeatOrganisation*` (synced nightly) says who sits on seat N; the scenario says their stance. A seat without a member is drawn as vacant.
- JSON rendered by a Vue SVG component rather than a hand-edited SVG file: Vue can bind stance, selection, lasso and zoom per seat directly; ~250 SVG elements are fast enough without canvas, and SVG keeps click and keyboard access.
- The generated layout by parl group stays as a fallback for seats missing from a map.

### D-018 Roster checks without fixed counts (Accepted)

Vacancies happen in both chambers: on 11.12.2026 the SR has 45 members because Marco Chiesa (TI) was elected to the Bundesrat; earlier, Alfred Heer (NR, ZH) died in office. So no check may expect exactly 200 or 46. After each sync, and in the Phase-2 acceptance test, we check **invariants** instead:

1. Active members per chamber ≤ chamber size (NR 200, SR 46).
2. Active members per chamber = number of rows in `SeatOrganisationNr` / `SeatOrganisationSr`; seat numbers are unique.
3. Every active member has exactly one open council membership on the check date, plus a parl group, a party and a canton.
4. SR per canton: at most 2 members, at most 1 for the six former half-cantons (OW, NW, BS, BL, AR, AI).
5. **Vacancies are reported, not treated as errors:** chamber size − active members, each listed with the canton and the member whose mandate ended (latest `DateLeaving` without a successor). They appear in the `sync_runs` stats and in Filament («Vakanzen: SR 1 – TI»).

The sync fails only if an invariant is broken. Tests cover each invariant with fixtures, including a vacancy case.

### D-019 Portraits with «© ParlCH» credit (Accepted)

URL pattern: `profil/portrait-260/{PersonIdCode}.jpg` (~47 KB). The terms of use for photos provided by the Parlamentsdienste ([Nutzungsbedingungen](https://www.parlament.ch/de/services/Seiten/Nutzungsbedingungen.aspx)) say, in short:

- Free use for informative purposes; **no commercial, advertising or promotional use** without written permission.
- Only cropping, compressing, resizing and small colour/brightness corrections are allowed; no montages or other changes of meaning.
- **Attribution is required**, clearly visible: «© ParlCH / Name der Fotografin oder des Fotografen», or «© ParlCH» if no photographer is named. This applies to online use too.

So attribution can't be skipped. Implementation: `SyncPortraitsJob` downloads the 260 px portraits into private media (no hotlinking, no third-party requests from browsers). Wherever portraits are shown, a small «© ParlCH» credit links to the original file on parlament.ch (person page caption; one credit line under the hemicycle and table views when portraits are visible). Round cropping is allowed. An internal coalition tool is informative, not commercial use.

### D-020 Parl group colours (Accepted)

Two different formats and values in the API, and null for GL. We normalise to `#RRGGBB`: `ParlGroup` colour, else the latest `Voting` colour, else a configured default. Editable in Filament.

---

## Gaps in PLAN.md to fix in later phases

### D-021 `assessment_events` needs more columns (Accepted)

PLAN §4.2 has no actor ID and only tracks stance. We add `actor_type`, `actor_id`, and old/new values for `confidence`, `source` and `note`, so that undo of a batch and the person timeline are complete. Phase 4.

### D-022 Guests on Reverb (Accepted)

No hand-written authoriser: guests get a second auth guard (`guest`). Broadcasting routes use `auth:web,guest`; channels declare `['guards' => ['web', 'guest']]`. The Actor abstraction is built in Phase 1 and the guard in Phase 5.

### D-023 No public registration (Accepted)

The kit enables Fortify's public self-registration. PLAN describes users being created or invited by workspace owners/editors and guests joining via links. Phase 1 turns off `Features::registration()`; accounts are created through invitations, Filament or the command line (D-024).

### D-024 Creating users on the command line (Accepted)

So that installation and deployment work without putting credentials into `.env` (and without a seeder with a known password), Phase 1 adds:

- `php artisan votometer:user:create` – asks for name and e-mail; `--super-admin` and `--organisation=` are optional. The password is entered **hidden and interactively** (never as an argument, so it doesn't end up in shell history), or with `--send-reset-link` the user gets an e-mail to set their own password. Marks the e-mail as verified.
- `php artisan votometer:user:super-admin {email} [--revoke]` – grant or revoke super-admin rights.
- In production: `docker compose run --rm app php artisan votometer:user:create --super-admin` (documented in `docs/deploy.md`, Phase 9).
- Both commands write to the audit log and have feature tests.

---

## Phase 1 – users, workspaces, admin

### D-025 Who may create workspaces (Accepted)

PLAN doesn't say. Every signed-in user may create a workspace and becomes its owner; super admins can also create one in Filament and choose the first owner. Restricting this later is one policy method (`WorkspacePolicy::create`).

### D-026 2FA for owners and super admins (Accepted)

PLAN requires 2FA for owners. Super admins hold more power than owners, so they need it too. Users without confirmed 2FA are sent to «Sicherheit» (JSON requests get 403) until they set it up; editors and viewers are not forced. `VOTOMETER_REQUIRE_2FA=false` turns this off for local development only.

### D-027 Super admins don't see workspace content (Accepted)

Super admins manage users, organisations, workspaces and memberships in `/admin`, but they are not members of a workspace by being admins: in the app they get the same 404 as anyone else. To help inside a workspace, an owner has to invite them. This keeps coalition data private from whoever runs the server's admin account.

### D-028 Filament uses the app's login (Accepted)

The Filament panel has no login page of its own, so 2FA, passkeys, deactivation and rate limiting apply in one place. Guests are sent to `/login`; non-admins get 403. Deactivated users are logged out before any access check (`EnsureUserIsActive` is in the middleware priority list ahead of `Authenticate`, because the panel doesn't run the `web` group).

### D-029 Audit log (Accepted)

`spatie/laravel-activitylog`, log name `audit`, event names like `workspace.member_removed`, `properties.via` = `web` | `admin` | `cli`. The `subject`/`causer` columns are strings (not bigint), so UUID models, users and later guests fit in the same table. Super admins can read it in Filament; nobody can edit or delete entries there. Workspace activity (assessments, comments) stays in its own tables (PLAN §4.2); this log covers accounts, access and memberships.

### D-030 Invitations (Accepted)

- Token: 48 random characters, stored only as SHA-256; valid 7 days; one use; inviting the same address again revokes the older invitation.
- The e-mail names the inviting person but not the workspace (PLAN: no sensitive details in e-mails); the workspace name is shown after opening the link.
- The link works for signed-in users (accept), existing users (log in, then back to the link), and new people (create an account on the spot, e-mail pre-verified because the link proved it). A signed-in user with another address can't accept.
- Owners may invite with any role; editors invite editors and viewers. Viewers can't invite.
- An account can't be deleted while it is the last owner of a workspace; the last owner can't leave or step down either.

### D-031 Swiss orthography for package translations (Accepted)

Filament's German strings use «ß». A decorator around Laravel's translation loader replaces «ß» with «ss» for German locales, so package strings follow the same rule as ours without copying their language files. Tested.

### D-032 Gender asterisk in German texts (Accepted)

All German UI texts, e-mails, CLI output and the Handbuch use the gender asterisk («Inhaber\*in», «Benutzer\*innen»), not slash, colon or paired forms. Escape it in Markdown. Data from the parliament API is shown unchanged. Guideline in the README («Language and wording»).

---

## Phase 2 – parliament data sync

### D-033 Council presidents come from the Büro committees (Accepted)

OData has no "president" field. The president of each council chairs its office: committee 1 «Büro Nationalrat» and 14 «Büro Ständerat», function code 2 «Präsident/in» in `MemberCommitteeHistory`, with dates. Checked on 13.12.2026: the NR president from the Büro (Christ, 4252) is the member with decision code 7 «Präsident stimmt nicht» in the latest NR vote. Stored in `council_presidencies` (PLAN §4.1 allowed a separate table) and used by the tally in Phase 4 (D-016).

### D-034 "Current" always means "valid on a date" (Accepted)

The API has future dates: announced resignations (leaving 31.12.2026, 28.02.2027) and successors starting on 01.03.2027. Rows with `DateLeaving = null` are therefore not "today's members". Every query uses `start_date ≤ day ≤ end_date` (both inclusive, checked against the NR→SR move of Werner Salzmann). Dates arrive as UTC midnight and are stored as plain dates.

### D-035 One row per mandate (Accepted)

`MemberCouncilHistory` repeats a mandate once per parl-group period inside it (same GUID; e.g. a function change or a group switch). We keep one row per GUID; parl groups come from `MemberParlGroupHistory`.

### D-036 Scope and safety of the sync (Accepted)

- People: everyone who ever sat in the NR or SR (about 3’700), with all their dated memberships. Committees: full history. Small enough to sync in full every night (about 25 s).
- Upserts keyed on parliament IDs; rows that disappeared upstream are deleted. If the API returns less than half of the rows we have, the run aborts instead of deleting (an incomplete response must never wipe data).
- Seat numbers are only kept for today's mandates (the API has no seat history).

### D-037 Roster checks and vacancies (Accepted)

Implements D-018. Errors (the run is marked as failed, data is kept): more members than seats, several mandates or parl groups or parties for one member, a member without canton/parl group/party/seat, a seat used twice, a member of both councils, more SR members per canton than allowed. Warnings: no president found, open seats that can't be explained. A vacancy is a departure in the last 400 days without a successor from the same canton. Limitation: when cantons get a different number of NR seats at the start of a legislature, pairing by canton can misreport a vacancy; the warning "open seats … explained vacancies" shows that.

### D-038 Portraits in private storage (Accepted)

Implements D-019: portraits of current members and of those who left in the last 400 days are downloaded weekly into `storage/app/private/portraits` (refreshed after 30 days) and served by the app at `/portraits/{person}` to signed-in users. Plain files instead of the media library: one image per person, no conversions needed. Every place showing a portrait carries the «© ParlCH» credit with a link to the original.

### D-039 Queue, Horizon and schedule (Accepted)

Sync jobs run on their own queue `sync` (Redis connection `redis-long`, `retry_after` 2000 s, one process, 30 min timeout), never twice at once, without automatic retries: the next nightly run or the button in Filament retries. Schedule: topics 02:30, members 02:45, portraits Sundays 04:00. Horizon (`/horizon`) is open to super admins only, also in the local environment (Horizon's default opens it to everyone locally). The default user agent is a plain «Votometer»; operators can add a contact via `PARLIAMENT_USER_AGENT`.

### D-040 Official affair and vote tables now, filled later (Accepted)

All PLAN §4.1 tables exist from Phase 2. Affairs are imported in Phase 3, votes in Phase 6. `official_votes` uses `source` (odata | openparldata) + `source_id` instead of a single `parl_vote_id`, because SR votes come from OpenParlData (D-014).

### D-041 Members' language from OpenParlData (Accepted)

`Person.NativeLanguage` is empty for 260 of 261 current and recent members (13.12.2026: one row in all 3’724 people). PLAN §6.2 wants mass selection by language. Decision: take the language from OpenParlData; implemented before Phase 4 needs it. The OData mapping stays in place, and [issue #2](https://github.com/timothyoesch/votometer/issues/2) tracks whether OData ever fills the field, so we could drop the second source.

---

## Phase 3 – affairs and votes

### D-042 Imported affairs: official fields stay official (Accepted)

A workspace affair copies title, type, status, dates and topics from the official affair. For imported affairs these fields are read-only in the app and are refreshed by the re-sync button and every night (`SyncAffairsJob`, 03:15) for **all** workspaces tracking the affair. Summary, labels, documents and votes belong to the workspace and are never touched by a sync. Affairs entered by hand have all fields editable, including the official topics (PLAN §7.1). An official affair can be tracked once per workspace (partial unique index); several workspaces share the global official data.

### D-043 Import runs in the request (Accepted)

«Geschäft importieren: 21.426» runs synchronously (4–6 requests, usually under a second), so the user lands directly on the affair or sees the error («nicht gefunden», «Parlamentsdaten nicht erreichbar») at the input. The nightly refresh uses the queue. Rate limit: 20 imports per minute and user.

### D-044 Documents in the media library, on the private disk (Accepted)

`spatie/laravel-medialibrary` with the default disk switched to `local` (private) and string morph columns (affairs use UUIDs). PDFs only (MIME type checked on the content), at most 20 MB. Files are served only through `/w/{workspace}/affairs/{affair}/documents/{document}` after a policy check, with `Cache-Control: private, no-store` and `nosniff`. Link documents (http/https only) redirect from the same URL.

### D-045 Votes (Accepted)

- URL nested under the affair (`/w/{ws}/affairs/{affair}/votes/{vote}`); the vote page with the tally comes in Phase 4.
- `roster_date` is stored: the given date, else the planned date, else today (PLAN §3.2). It does not follow later changes of the planned date automatically; the form shows both.
- `official_bill_id` only accepts bills of the affair's official affair.
- Order within an affair: `position`, changed with up/down buttons.

### D-046 Deleting (Accepted)

Affairs and votes are soft-deleted (PLAN §4: soft deletes on workspace content) and logged. Documents (with their file) and labels are deleted for good, also logged. There is no restore UI yet; restoring is possible in the database.

### D-047 Policies check the record's workspace (Accepted)

Besides the global workspace scope, every content policy checks the role of the user in the workspace **of the record** (not of the URL). A record that slipped through a missing scope would still be refused. Owners and editors change content, viewers read.

---

## Phase 4 – tally core

### D-048 Members' language: several sources (Accepted)

D-041 chose OpenParlData. Measured on 13.12.2026, it has a language for only 127 of 245 current members (NR 113/200, SR 14/45). Order now: OData `NativeLanguage` (issue #2) → OpenParlData → the canton's language for the 22 monolingual cantons → none. About 35 members in BE, FR, VS and GR stay without a language; admins set it in Filament («Sprache festlegen»), and a manual value is never overwritten. If OpenParlData is down, the languages from the last successful sync are kept.

### D-049 Seat maps from the printed labels (Accepted)

Step 4.0 (D-017): the portrait images in the PDFs are clipped and larger than what is visible, so their centres are unreliable. `scripts/seat-maps/extract.mjs` reads the printed seat labels («35 ZG», often split into single glyphs) and places each seat 14 pt above its label. Result: NR seats 1–200, SR 46 seats (incl. 14 TI, vacant). The cantons printed in the plan match the API except NR seats 105/127 (Gaillard and Molina swapped seats after the plan was printed) – expected, because the skeleton only stores positions. Room decoration (rostrum, press) is not extracted; members without a seat on the map are listed below the plan.

### D-050 Counting details (Accepted)

The rules in `docs/tally.md`, in particular: margin and «knapp» (NR 5, SR 2 votes), leaning presidents decide only the expected outcome, and the best/worst case moves leaning and open members (and an undecided president) entirely to one side.

### D-051 Writing and live updates (Accepted)

- Clicks are JSON requests (`…/votes/{vote}/assessments`), not page visits; the page updates optimistically and rolls back on errors. Rate limit 180 per minute and user.
- One request is one batch; the last own batches can be undone (members changed by others since are skipped).
- Other viewers get changes via Reverb (`private-scenario.{id}`, about 100 ms measured end to end in DDEV), and see who else is looking (`presence-scenario-presence.{id}`).
- Reverb accepts messages up to 10 KB: large batches are split into several messages. A failed broadcast is logged and never fails the save (viewers catch up on reload).
- The main scenario is created on first use (vote page or first change), with one «Offen» row per roster member; changing the roster day adds new members and flags leavers as off roster (kept, not counted).

### D-052 Interaction on the vote page (Accepted)

Click cycles the stance (Offen → Ja → eher Ja → Enthaltung → eher Nein → Nein → Abwesend); Ctrl/⌘ or Shift click selects; right click or a long press opens the details (stance, confidence, source, note). List view: j/k or arrows, 1–7, space, enter. Mass assignment: select by filter (parl group, party, canton, committee, language, gender, stance), by group header, by lasso on the seat plan, or «Fraktionslinie anwenden» (optionally only members still open; source «Fraktionslinie»). Colours are relative to our position (green for us, red against, light = leaning); the raw Ja/Nein is always shown as text. The chosen view is remembered per browser.

---

## Phase 7 – scenario management

### D-053 Scenarios (Accepted)

- **New scenario:** a copy of the current one (branch; history starts with the copy), empty (all «Offen»), or from parl-group lines (stance per group, source «Fraktionslinie»).
- **Main scenario:** exactly one per vote (partial unique index); the vote page opens it. The main scenario can't be deleted; others are soft-deleted and logged.
- **Lock:** a locked scenario is read-only (assessments, rename, delete). Unlocking: the person who locked it, or a workspace owner (PLAN §6.2). Everything is logged.
- **Verify:** stores who, when, an optional comment and a fingerprint (`state_hash`, SHA-256 of person, stance, confidence and source of every member on the roster, sorted). If the scenario no longer matches, it shows «verifiziert (veraltet)». Notes are not part of the fingerprint (they don't change the count); changing a stance back makes the verification current again.
- **Compare:** members whose stance differs from another scenario of the same vote, plus that scenario's count.
- **History per member:** the events of one member in the scenario (who, when, old → new, undo, note), shown in the member dialog.
- URLs: `…/votes/{vote}` shows the main scenario, `…/votes/{vote}/scenarios/{scenario}` any scenario; assessments are written under the scenario.

### D-054 Vitest without the Laravel plugin (Accepted)

`laravel-vite-plugin` refuses to start a dev server when `CI=true`, which broke the Vitest step in CI. Under Vitest (`VITEST` set) `vite.config.ts` loads only the Vue plugin and the `@` alias.

---

## Phase 8 – comments, contact log, owners, person timeline

### D-055 Comment HTML is rendered by the server from a whitelist (Accepted)

PLAN wanted «sanitised HTML via an HTML sanitiser». Instead, the browser only sends the Tiptap JSON; the server renders the HTML itself (`app/Support/RichText/TiptapRenderer.php`) and refuses anything not on its list: paragraphs, lists, quotes, hard breaks, bold/italic/underline/strike/code, links (http, https, mailto only; `rel="noopener noreferrer nofollow"`), and mentions of members of the workspace. All text is escaped; depth (12), nodes (5'000) and text (20'000 characters) are capped. No sanitiser package is needed, and there is no HTML from the browser to clean. The editor (Tiptap 3) offers only these formats.

### D-056 Comments and contact logs (Accepted)

- **Roll-up** (PLAN §4.2, tested): affair page = all comments of the affair; vote page = comments on the vote, its scenarios and on persons in that affair; person page = the person's comments across the workspace's affairs, never from other workspaces.
- **Who:** every member comments, viewers too (guests from Phase 5, like PLAN §7.4). Authors edit their own; authors and owners delete (logged). A deleted comment with replies stays as «gelöscht».
- **Threads:** one level of replies; a reply belongs to the subject of its thread.
- **Contact log:** always about a member; date (not in the future) and channel (Gespräch, Telefon, E-Mail, Wandelhalle, Anlass, Andere). On the vote page it can carry the resulting stance, written into the vote's main scenario through AssessmentService (source «Direkter Kontakt», history, live update, undoable); only for people allowed to assess, never into a locked scenario.
- **Mentions:** only members of the workspace; each person gets one e-mail per comment (also when added later by editing), never the author. The e-mail contains no comment text, affair or stance – only a link (PLAN §7.5).

### D-057 Pat\*in, person page and hints (Accepted)

- **Pat\*in** per member and affair: editors assign workspace members in the member dialog on the vote page; the list can be filtered to «meine Ratsmitglieder».
- **Person page** (`/w/{workspace}/people/{person}`): profile, Pat\*in, stances in the workspace's main scenarios, comments and contact logs (a comment about a person is always filed under an affair), and the history of stance changes – all limited to the current workspace.
- **Hints** (PLAN §7.1): in the member dialog, the member's stance in the main scenarios of other affairs that share a label or an official topic, with «dafür/dagegen» relative to that vote's position. Shown only, never applied. Official results follow in Phase 6.

### D-058 General notes about a member (Accepted)

Changes PLAN §4.2 («affair_id NOT NULL»): a comment belongs to an affair, **or** it is a general note about a member of the workspace (no affair; only for the subject «person», enforced by a database check). Notes and contact logs both; a general contact log has no resulting stance (that needs a vote).

Roll-up: affair and vote pages are unchanged (comments of the affair only). The person page shows the affair comments and the general notes about the member, from the current workspace only. The member dialog on the vote page shows the general notes separately. Guests (Phase 5) only ever see comments of their affair, so general notes stay internal. Mentions in a general note link to the person page.

Also: a member list (`/w/{workspace}/people`, «Ratsmitglieder») with today's members of both councils, search, filters and «meine Ratsmitglieder», linking to the person pages.

### D-059 Every request starts without a current workspace (Accepted)

Route bindings run before `ResolveWorkspace`. In a long-running process (the test suite, later possibly Octane) the workspace scope still held the previous request's workspace, so a record could be looked up in the wrong workspace (found by a test as a wrong 404; it could never expose data, because policies check the record's own workspace). `ForgetCurrentWorkspace` runs first in the `web` group and clears it.

### D-060 Guests move to the backlog; a UI phase before Phase 6 (Accepted)

At the user's request, Phase 5 (guests and invite links) moves to the backlog: `v0.1.0` ships without guest links unless it is pulled back before the release. In its place, a phase «8c UI-Überarbeitung» comes before Phase 6. It grew out of the first real use: comments got lost, the affair page was overloaded, the texts of a Vorstoss were missing, and labels were hard to find. Where earlier decisions mention guests (D-056, D-058), that still holds once Phase 5 is built.

### D-061 Texts of an affair from Curia Vista (Accepted)

The import already stored the whole Business record (`official_affairs.raw`). Its texts now get their own columns: `submitted_text` (Eingereichter Text), `reason_text` (Begründung), `federal_council_response_text` (Antwort des Bundesrats), `federal_council_proposal_text` with `federal_council_proposal_date` (Antrag des Bundesrats), and `initial_situation` (Ausgangslage). They are filled on every import and resync. The migration fills them for affairs that were already imported, from `raw`, so no resync is needed. German only, like the rest of the UI.

The API returns HTML, which is external input. Unlike comments (D-055), there is no JSON to render from, so this needs a real sanitiser: `symfony/html-sanitizer` in `App\Parliament\ParliamentHtml`. It keeps paragraphs, line breaks, lists, bold, italic, underline, h2–h4 and blockquotes, plus links (http, https and mailto only; `rel="noopener noreferrer nofollow"`, new tab). Classes, styles, scripts, images and iframes are removed, as are empty paragraphs. The HTML is cleaned before it is stored, and the page shows it in a «Texte» tab.

### D-062 Comments: the feed first, the form on demand (Accepted)

One component (`CommentSection.vue`) is used for comments on the affair page, the vote page, the person page and in the member dialog. The form is hidden until someone clicks «Kommentar schreiben» (in the member dialog: «Notiz hinzufügen»). It then opens above the feed, which stays newest first. It closes after sending, or on «Abbrechen»; if a draft would be lost, it asks first.

On the vote page, comments move out from under the list of members into a non-modal side panel («Diskussion», `#diskussion` in the URL). The tally stays usable while it is open, and on wide screens the page makes room for it. «Kommentieren» in the scenario menu opens the panel with the form, and the scenario is preselected.

The affair page now uses tabs: Übersicht (summary and votes), Texte, Diskussion, Dokumente and Details (facts, topics, bills, rapporteurs, related affairs). The tab is kept in `?tab=`. A `#comment-…` link, such as the one in a mention e-mail, opens the Diskussion tab. Secondary actions (edit, resync, delete; on each vote: edit, move, delete) move into «⋯» menus, and documents are added in a dialog. The person page has tabs too: Kommentare, Haltungen and Verlauf.

### D-063 Assigning labels directly (Accepted)

Labels are the workspace's own tags. They never come from Curia Vista; the official topics do. Until now, labels could only be set under «Bearbeiten». A label picker now sits on the affair page and on each row of the affair list. It saves every tick at once, and typing a new name creates the label (with a stable colour from a fixed palette; a name that differs only in case reuses the existing label). Clicking a label in the list filters the list by it. Endpoint: `PUT /w/{workspace}/affairs/{affair}/labels`, for editors, audited and part of the isolation test. In the list, the search field stays visible, and the other filters sit behind «Filter» and show as removable chips while active.

### D-064 Label colours from a palette (Accepted)

On the labels page, a colour is chosen from a palette of 14 named colours (`Label::PALETTE`, sent to the page). The same palette colours labels created in the label picker (D-063). Any other colour is possible under «Eigene Farbe» (colour field or hex value). That field opens by itself for a label whose colour is not in the palette. A new label starts with the first palette colour not yet used. The server accepts any `#RRGGBB` as before.

### D-065 Official results move to the backlog; 8b before the release (Accepted)

At the user's request, Phase 6 (official results and the expected-vs-actual comparison) moves to the backlog, like guests (D-060). The `official_votes` and `official_votings` tables stay (D-040) and are not filled. Before `v0.1.0`, Phase 8b is still built: the landing page and the Handbuch. The Handbuch describes only what the app can do now, so it has no pages on guests and invite links or on official results.

### D-066 Landing page and Handbuch (Phase 8b) (Accepted)

- **Landing page** at `/`: one Inertia page in German, written for people who have run their lobbying from Excel lists: what changes («Bisher / Mit Votometer»), three steps, data protection, access by invitation only. The seating chart in it is a fixed example drawn in the browser, not data. It loads nothing from the database; signed-in users are sent to their workspace (`WelcomeController`).
- **Handbuch** with VitePress 1.6 in `handbuch/`, German (`de-CH`), built into `public/handbuch` (gitignored) and served by the app at `/handbuch/`. Local search, bundled fonts, no external requests (checked in a browser). Pages only for what the app can do now; guests and official results are mentioned as «kommt später» (D-060, D-065). CI builds it; the «ß» check covers it. Dev server: `ddev npm run handbuch:dev` on port 5175 (new DDEV port, needs `ddev restart`).
- **esbuild** is added as a dev dependency: VitePress 1.6 still calls `transformWithEsbuild`, which Vite+ no longer bundles. The build also logs a harmless Rolldown warning about VitePress assigning to the bundle. Both go away with VitePress 2 (still alpha).
- **Screenshots** come from example data only: `HandbuchDemoSeeder` fills a separate database `handbuch` from the recorded test fixtures (real parl groups, cantons, seats) and gives every member of parliament an invented name in the language of their canton, and no portrait. Stances, comments and users are invented too. It refuses to run against any other database. `scripts/handbuch/screenshots.mjs` takes the pictures with `playwright-core`, which is installed outside the project (not a dependency). How-to: `scripts/handbuch/README.md`.

### D-067 Deployment: one FrankenPHP image behind the host's Caddy (Accepted)

- **Runtime:** FrankenPHP (classic mode, not Octane) instead of PHP-FPM plus nginx. It is one process per container that serves PHP and the static files (build, Handbuch), so there is no process manager and no second web server. Classic mode keeps PHP's request lifecycle, so no code has to become Octane-safe.
- **One image, five roles** (`docker/entrypoint.sh`): `web`, `horizon`, `scheduler`, `reverb`, `migrate`. Anything else runs as a command, e.g. `php artisan votometer:user:create`. Long-running roles run `php artisan optimize` on start. Migrations run only through `migrate`. The containers run as uid 1000 (`votometer`).
- **TLS** is done by the Caddy already on the server. `web` (8000) and `reverb` (8001) are published on `127.0.0.1` only, and Caddy sends `/app/*` to Reverb, so the browser uses `wss://<domain>/app` on port 443. Laravel trusts `X-Forwarded-*` from private addresses.
- **Reverb's address is read at runtime** (`App\Support\ReverbClient`, `<meta name="reverb">`), not baked into the Vite build through `VITE_REVERB_*`. That way the same image works on any domain. Without settings, the browser connects to the app's own host on 443. The old `VITE_REVERB_*` values still work as a fallback for local `.env` files.
- **pg_dump 17** comes from the PostgreSQL apt repository, because Debian's client is older than the server.
- **The release** is built only for `linux/amd64`. The release workflow first calls the CI workflow (`workflow_call`).
- **The Handbuch** is served as static files by the Caddy in the image. VitePress on Vite+ (Rolldown) emits no `*.lean.js` chunks, so Caddy answers those with the full chunk.

### D-068 Content Security Policy and security headers (Accepted)

`App\Http\Middleware\SecurityHeaders` runs on every response:

- **CSP:** `default-src 'self'`.
    - Scripts need a per-request nonce (`Vite::useCspNonce()`). Vite, Filament and Livewire add it themselves, and the inline dark-mode script in `app.blade.php` has it too.
    - `/admin` also gets `'unsafe-eval'` (Alpine in Livewire).
    - `/horizon` gets `'unsafe-inline' 'unsafe-eval'` instead of the nonce. Its dashboard has an inline script without a nonce and compiles Vue templates at runtime. It is open to super admins only.
    - Styles allow `'unsafe-inline'`, because Vue and the UI components set style attributes.
    - `connect-src` includes the Reverb origin. With the Vite dev server running (`public/hot`), its origin is added.
    - `frame-ancestors`, `object-src`, `base-uri` and `form-action` are locked down.
- **Other headers:** `X-Frame-Options: DENY`, `X-Content-Type-Options`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, and HSTS over HTTPS.
- **Switch:** `VOTOMETER_CSP=false` turns off the CSP, but not the other headers.
- **Third-party requests the CSP uncovered:**
    - Filament's default avatars came from `ui-avatars.com`, which sent user names to a third party. They are now drawn locally as an inline SVG (`App\Filament\InitialsAvatarProvider`).
    - Horizon's dashboard loads a font from `fonts.bunny.net`. That request stays blocked, and the dashboard uses a system font.
- **Broadcast auth:** a channel name with an ID that is not a UUID now returns 403 instead of a database error (500).

### D-069 Backups: nightly, encrypted, in a local volume (Accepted)

- **What it does:** `php artisan votometer:backup` runs every night at 01:30, in production only (before the parliament syncs).
    - It runs `pg_dump --format=custom`, packs the dump with `storage/app` into a `tar.gz` and encrypts it with GnuPG (symmetric, AES-256).
    - The passphrase comes from `BACKUP_PASSPHRASE`. It is passed through a temporary file with mode 0600 and never appears on a command line.
    - Files go to `/backups` (a Docker volume, at the user's choice) with mode 0600.
- **Retention:** files older than `BACKUP_KEEP_DAYS` (14) are deleted, but the newest one is always kept. A failed run deletes nothing and logs an error.
- **Why GnuPG:** a backup can be restored on any machine with GnuPG, without the app.
- **Restore:** documented in `docs/deploy.md`, and tested against the Compose stack: workspace and file deleted, restored, both back.
- **Limit:** the backups live on the same server, so they don't protect against losing the server. Copying them off the server is up to the operator for now (documented).

### D-070 Workspace export and deletion move to the backlog (Accepted)

PLAN.md §8 asks for data export and deletion per workspace, for owners. Neither exists yet, and `v0.1.0` ships without them. Until then, the operator can delete a workspace on request.

### D-071 Guests see everything in their one affair (Accepted)

Phase 5 (moved to the backlog in D-060) is built for the release after `v0.1.0`. At the user's decision, guests see the whole affair they were invited to, including contact logs and assessment notes. Not visible to them: other affairs and hints from them, general notes about members (D-058), and person pages. At the user's request after the review, guests see all scenarios of the votes, not only the main one as PLAN.md §10 says.

- **Roles:** guests of an editor link change assessments in every unlocked scenario, create scenarios (empty, from parl-group lines, or as a copy, also of a locked one) and rename or delete their own (`scenarios.created_by_guest_id`). Setting the main scenario, locking and verifying stay with members, because the alliance relies on them; a guest's scenario that members make the main one is no longer the guest's. Guests of a viewer link only read and compare. Both may comment, like viewer members. Guests can't mention people: a mention sent anyway stays plain text and sends no e-mail.
- **Own routes:** guests only reach `/guest/{affair}/…`. The routes under `/w/{workspace}` stay closed to them, so a new page is closed to guests unless someone opens it on purpose. Both sets share the presenters `AffairPage` and `VotePage`.
- **Identity:** one random token per browser in the encrypted, httpOnly cookie `votometer_guest`; the database stores its hash. One browser can be a guest in several affairs. `ResolveGuest` checks token, affair, ban and revocation on every request and answers 404.

### D-072 Revoking a link ends its guests' access (Accepted)

At the user's decision, revoking a link also ends access for everyone who joined through it. Their contributions stay. A revoked link can't be reopened. An expiry date or a maximum only stops new guests.

The maximum counts guests, not page views, and is taken with one conditional `UPDATE`, so simultaneous joins can't exceed it. Coming back with the same browser is not another use. If that browser joins through another link of the same affair, the guest moves to the new link and takes the name entered there. A banned guest can't rejoin with the same browser, but can with another one; the ban dialog says so.

### D-073 Claiming a guest at login (Accepted)

When someone logs in, or accepts an invitation, in a browser that holds a guest, the guest's assessments, history entries, comments and scenarios move to their account. This happens only if they are a member of that workspace, so claiming never gives access. Banned and revoked guests can't be claimed. The claim is audited.

### D-074 Guests get live updates on their own channel (Accepted)

Reverb checks a subscription only when it starts, so a banned guest with an open page would keep receiving updates on a shared channel. Each guest therefore has a private channel `guest.{id}`, and `AssessmentsChanged` picks the guests with access at the moment of sending. A ban or revocation also sends `access.ended`, which makes open guest pages reload and show that the access is over. The list of people viewing a scenario includes guests. It stays a shared presence channel, so a manipulated guest page could keep seeing who is viewing until its connection ends, but no assessments.

### D-075 Sessions only ever store users (Accepted)

`sessions.user_id` refers to `users`. Laravel fills it with the ID of the default guard, which on guest pages is the guest's UUID, so saving the session failed with the `database` driver. `UserSessionHandler` always takes the ID from the `web` guard: guests have `user_id = null`, and a signed-in user who is also a guest keeps their own ID, so ending a user's sessions in the admin panel still finds all of them. Guests need no ID there, because `ResolveGuest` checks their own cookie on every request.

### D-076 Linking an official result freezes all scenarios (Accepted)

**Changed by D-082:** the vote is frozen too, except its title and description, and the state is `votes.result_id`.

At the user's decision, linking a vote to its official result freezes every scenario of that vote, so the comparison shows what was expected before. While the result is linked:

- no assessment changes, and no scenario is created, renamed, deleted, locked, unlocked, verified or made the main one, by members or guests;
- the vote's council and roster day stay fixed. Title, position and majority rule can still be changed, and comments stay open.

Removing the link (owners and editors) lifts the freeze; a lock set before the result stays. Linking and removing are audited. The state is `votes.official_vote_id`, not a flag per scenario. Linking locks the vote and its scenarios in the database, so a change in progress finishes first.

A past vote can still be assessed first and linked afterwards. The overview then says that the scenario was created or changed after the vote.

### D-077 How expectations are compared with the result (Accepted)

The rules are in `docs/tally.md`. Leanings count like firm votes. The opposite vote is a «Überraschung»; every other difference, such as an expected Ja who was absent, is an «Abweichung». Both lower the accuracy, but they are listed separately. All scenarios are compared, for guests too (D-071). The person page shows the accuracy over the main scenarios of the workspace, and the hints in the member dialog show how the member really voted (completes D-057).

### D-078 Official votes are imported on request, in the web request (Accepted)

**Changed by D-082 and D-083:** results are added to the affair on a page of their own, not in a dialog of the vote. The import itself is the same.

- **Choosing:** the link dialog lists the council's votes on the affair: NR from OData, SR from OpenParlData (D-014). Same bill first, then closest to the planned date. Nothing is linked automatically, because one affair can have over 100 votes. Only affairs from Curia Vista can have a result.
- **Importing:** the plan had a job with status columns. Like the affair import, it runs in the request instead: it needs one to three calls that normally take under a second each, and errors appear in the dialog at once.
- **Strict:** an unknown decision code, an unknown person or a result without individual votes stops the import, and nothing is saved. The message says what to do.
- **Not updated later:** linking the same result again takes over corrections.

### D-079 New scenarios can start from another vote (Accepted)

**Changed by D-084:** a result no longer needs a linked vote, and the sources are searched on the server.

«Neues Szenario» is a page of its own instead of a dialog. A scenario can start from any scenario of the vote, from a scenario of another vote, from the official result of another linked vote, from parl-group lines, or empty.

- **Which votes:** the same council, in the same workspace. Guests only get votes of their affair (D-071). Searching any past vote in Curia Vista is a possible second step.
- **From another scenario:** only the stances are taken over. Notes, confidence and source belong to the other affair, and guests could otherwise read them. Expected absences become «Offen». A copy within the same vote still takes everything.
- **From a result:** a real vote is a clue, not a commitment, so Ja becomes «eher Ja» and Nein «eher Nein», with the source «Bisheriges Abstimmungsverhalten». Abstentions stay; absent members and the president become «Offen».
- **Direction:** Ja and Nein can be swapped. The page suggests it when our position differs between the two votes.
- **Origin:** the history shows the changes as one batch, and the audit log records where they came from. `parent_scenario_id` stays empty, because it means a copy within the vote.

### D-080 A page for all scenarios of a vote (Accepted)

Every vote has a page «Szenarien». The bar above the count stays for switching quickly.

- **List:** name, description, expected count, open members, last change and state of each scenario, with the same menu as in the bar. Nobody has to switch to a scenario first to lock or rename it.
- **Comparing:** two to four scenarios of the list, whichever they are. It shows the members on whom they differ. The selection is in the URL, so the comparison can be shared. This replaces the compare dialog, which always compared with the scenario on screen.
- **Description:** up to 500 characters for the assumption behind a scenario, e.g. «Die Mitte gibt die Stimme frei». It can be edited like the name, so not while the scenario is locked or frozen.
- **Guests** see the page too, as they see all scenarios of their affair (D-071).
- Taking over differences from one scenario into another is a possible next step.

### D-081 Image based on serversideup/php, migrations on start (Accepted)

Changes D-067: the base image is `serversideup/php` (FrankenPHP, Debian, pinned to a release) instead of `dunglas/frankenphp`. One image for all roles, the host's Caddy and classic mode stay.

- **Why:** it is made for Laravel and maintains what we wrote ourselves: production PHP settings through environment variables, an entrypoint that waits for the database, migrates and optimises, and health checks for Horizon, Reverb and the scheduler. `docker/entrypoint.sh` and `docker/php.ini` are gone. We switch now, while there is only one installation.
- **Migrations run when `web` starts**, no longer by hand through `migrate`. The image itself has them off, and only `web` turns them on in `docker-compose.yml`. The other roles wait until `web` is healthy, so they never start on an old database. If a migration fails, `up` fails.
- **Our own Caddyfile stays.** The one in the image sets `X-Frame-Options: SAMEORIGIN` over Laravel's `DENY`. It can also replace the proxy's address with the visitor's, and then Laravel no longer trusts `X-Forwarded-Proto`.
- **uid 1000 stays** (`www-data` is renumbered), so volumes of 0.1.0 remain writable.
- **OPcache** is off in the image by default and is turned on in the `Dockerfile`.
- The release in `SERVERSIDEUP_VERSION` is raised by hand.

### D-082 Official results are an entity of their own (Accepted)

Before, a result existed only through a vote (`votes.official_vote_id`), so people who only wanted the result had to invent a vote. Now an affair has `results`, and a vote can be linked to one (`votes.result_id`).

- **`results`** belongs to the affair and the workspace, with its own title and majority rule, and points to the shared `official_votes`. The same official vote appears once per affair. Only affairs from Curia Vista can have results, because there is nothing to look up for the others.
- **Majority rule:** neither source delivers it. «Ausgabenbremse» and «Dringlichkeitsklausel» (or the French words) in the subject or the meaning of Ja preselect the majority of all members (Art. 159 para. 3 BV). It is visible and can be changed. In a comparison, the vote's own rule applies.
- **Linking** freezes the vote except its title and description, at the user's decision, and its scenarios as in D-076. Several votes can use one result. Unlinking keeps the result.
- **Deleting** a result is refused while a vote is linked to it; otherwise its scenarios would silently become editable again.
- **Guests** see the results of their affair, but don't change them (D-071).
- **Migration:** one result per affair and official vote, taken from the linked votes. It is plain SQL without models, so later code can't break it. It stops if a linked vote would lose its result, and PostgreSQL then undoes everything. Going back restores the old column, but results without a vote are lost.

### D-083 Results are found by what people copy from the Amtliches Bulletin (Accepted)

The Bulletin links each roll call as «namentlich - nominatif: 25.059/31147». People paste that text or the link; `VoteReference` reads it, and the page shows what was found before anything is added.

- **The number** is OData's `Vote.RegistrationNumber` (not `Vote.ID`) and OpenParlData's `external_alternative_id`. It is not unique: 886 numbers occur more than once in the NR, and the councils overlap. Together with the affair it is. So it is only searched within the affair, and if both councils have it, people choose.
- **Forgiving on form, strict on content:** surrounding text, line breaks, special spaces and slashes are no problem. Several different numbers, another affair or a wrong link are, and each has its own message with the next step. A number of another affair links to that affair, or to its import, and the reference is carried along.
- **Only digits reach the sources.** The pasted text and its address are never requested or stored. The lookup is a POST, because people paste whole passages.
- **The field handles pasting itself:** browsers drop line breaks in an input, and two numbers on two lines would become one.
- **The list** of all roll calls is loaded only on click. Opening the page asks no source.
- **Waiting:** lookups make one attempt of at most 25 s per source instead of the sync's three of 60 s. If one council's source is down and the other has no match, the message says «nicht erreichbar», not «gibt es nicht».

### D-084 Sources of a new scenario are searched on the server (Accepted)

«Neues Szenario» loaded and counted every scenario of the workspace. `ScenarioSourceSearch` now returns at most 20, scenarios and results in one list: this vote, then this affair, then the newest. It searches names, titles, affairs and Bulletin numbers, and counts stances only for what it returns.

- A result appears once, whether votes are linked to it or not.
- **Direction:** Votometer suggests swapping Ja and Nein from our position (D-079). A result without a vote, or with votes of different positions, has none. Then the page shows what Ja and Nein meant, and people have to choose. A wrong default would turn a whole count around.

---

## v1.0.0 – Phase 0 (preparation)

### D-085 Where the v1.0.0 plan lives (Accepted)

The plan is copied unchanged to `docs/V1_IMPLEMENTATION_PLAN.md`. The scope notes from the planning chat stay private (`docs/v1.0.0/`, ignored by git), and the plan alone is the reference. `docs/PLAN.md` points to it, and the v1.0.0 plan applies where the two disagree.

### D-086 E-mails may contain content (Accepted)

Replaces the «nur ein Link» rule in D-030 (invitations) and D-056 (mentions), and the last bullet of PLAN §7.5.

- From v1.0.0 Phase 11 on, e-mails say what changed and include the comment text, rendered from the Tiptap JSON on the server.
- **Link only, always:** contact logs and all Kommission content.
- **Subject lines stay neutral**, e.g. «Votometer: Neue Erwähnung». No affair, person or stance in a subject.
- Invitation e-mails still name the inviting person and not the workspace (D-030). The scope doesn't change them.
- Until Phase 11, today's link-only e-mails stay. The Handbuch («Keine Inhalte in E-Mails» in `kommentare.md`, `arbeitsbereiche.md`, `datenschutz.md`) changes in Phase 11, together with the code.

### D-087 Text documents replace the wiki (Accepted)

PLAN §7.3 and its Phase 10 are dropped. Instead, an affair gets text documents (v1.0.0 Phase 5): a new document kind «Text» in `affair_documents`, written in Tiptap, with a version on every save, optimistic locking and restore. One text document can be pinned as the affair's briefing. It replaces `affairs.summary`, which is migrated and later dropped.

- Unlike the wiki plan, there is **no diff** between versions, only view and restore.
- Real-time co-editing stays in the backlog.

### D-088 `Vote` stays the internal name for «Entscheid» (Accepted)

The UI's umbrella term becomes «Entscheid», with the types «Abstimmung» and «Antrag». Code, tables, routes, policies and events keep `Vote` / `votes`. A rename would touch every layer (`votes`, `vote_id` in five tables, broadcasts, Wayfinder routes, the Handbuch's URLs) and buy nothing. `votes.kind` (what is decided) stays next to the new `type`. Glossary: Entscheid = `Vote`.

### D-089 v1.0.0 changes PLAN.md's limits (Accepted)

- **Public pages** (v1.0.0 Phase 13): PLAN §1 said «Not a public site». From v1.0.0 on, official data (affairs and results) has public pages and e-mail subscriptions. Workspace data stays private, and a test makes sure the public code can't read it.
- **Lobbying at committee stage** moves from the backlog into v1.0.0 as Kommissions-Entscheide in Kreise, with only own expectations and official totals (v1.0.0 plan, «Rules for Kommission content»).
- **Notifications** (PLAN §7.5, Phase 11) shrink to what v1.0.0 Phase 11 describes: mentions, replies, an opt-in daily digest and an in-app bell. No web push. No events for stance changes, verifications or locks.
- **Interest ties:** official parlament.ch data plus a link to Lobbywatch. Lobbywatch data waits until its licence is cleared.
- **Export: PDF briefing per vote** from the backlog becomes the print view (v1.0.0 Phase 12).

### D-090 Where the v1.0.0 plan doesn't fit the code (Accepted)

Found while reading the code paths of every phase in `f274373`. Each point needs either a «so machen» or another answer before its phase starts. Points marked **decide** need your answer.

**Phase 1 – Searchable selects**

- Fits. 37 `<NativeSelect>`/`<select>` in 16 files (one is `NativeSelect.vue` itself). reka-ui 2.9.8 has `Combobox`. There is no combobox in `components/ui` yet.

**Phase 2 – Invitation and activation links**

- The `verified` middleware guards the whole signed-in app (`routes/web.php`, `routes/settings.php`), and `User` implements `MustVerifyEmail`. An unverified account can't open any page today. Phase 2 needs a narrower gate: the inviting workspace and the settings stay open, everything else needs verification. A banner alone is not enough.
- «Must verify before they can be invited to other workspaces»: invitations go to an address, and accepting through an e-mailed token proves it. Proposal: accepting an e-mailed invitation verifies the address instead of being refused.
- «Or become owner»: any user may create a workspace (`WorkspacePolicy::create`) and becomes its owner. Creating a workspace and being promoted to owner both need the verified check.
- «Never activated» can't be told today. Filament `CreateUser` and `votometer:user:create` mark the address verified at creation and set a random password, and no login time is stored. A new `activated_at` column is needed. Existing users are backfilled as activated, which is the safe direction: the action doesn't exist for them.
- Queuing `WorkspaceInvitationNotification` would put the plaintext token into the queue payload (Redis, Horizon, `failed_jobs`). Proposal: the notification implements `ShouldBeEncrypted`.
- With a queue, the request doesn't learn whether sending failed. The copy option is therefore always offered on open invitations, not only after a failure (the plan's dialog already works that way).

**Phase 3 – Shared data, change log, result without affair**

- Only `official_affairs` has `synced_at`. `official_votes` has none, and a roll call doesn't change after the session. Proposal: a stored result is reused whenever it exists, with no 24-hour window. The finder still asks the sources for the list of roll calls, so reuse only saves the votings request.
- The nightly sync refreshes affairs only (`SyncAffairsJob`). New results are never found automatically. The change kind «new result» and the sessions-day sync of «new results» need a new step: per tracked affair and council, ask the finder (OData for the NR, OpenParlData for the SR). **Decide:** new official votes are stored globally and logged, but not added to workspaces as `results`. Each workspace still decides which results it adds.
    - **Answer (22.12.):** yes. New official votes are stored globally and logged. People add them to a workspace by hand.
- **«Behandlung»** isn't stored anywhere. No such entity is synced. **Decide:** limit the change kinds to status, title, texts, bills and new result, or add an entity for Behandlungen (new spike).
    - **Answer (22.12.):** a Behandlung is one step in the affair's chronology (a Vorberatung in a Kommission, a Beschluss of a council), with date, body and decision text. Phase 3 starts with a check whether OData's `Resolution` and `Preconsultation` deliver them reliably. If they do, they are synced and logged as the change kind «Beschluss / Vorberatung». If not, the change kinds stay at status, title, texts, bills and new result, and the check result is recorded.
- Workspace `affairs` copy title, status and dates from the official affair (`ApplyOfficialAffair`). Changes must be detected in the importer, before it overwrites the official row.
- The timestamp leak is in the props, not only the UI: `AffairPresenter` sends `official.syncedAt`, also to guests. It is removed from the props.

**Phase 4 – Seat history, results in all views**

- `syncSeats` already runs inside `MemberSync`'s transaction. The gap is the history, not the transaction.
- The plan says a result is «only a list (`ResultView`)». In fact the results page (`results/Show.vue`) has its own list, and `ResultView` is the expected-vs-actual view on the vote page. A result without a linked vote has no «our position» (D-084), so the new views colour by decision, not by match.

**Phase 5 – Comments, text documents, briefing**

- `TiptapRenderer` allows no headings and no tables, and caps text at 20’000 characters (D-055). Text documents need their own allow-list and limits. Tables need `@tiptap/extension-table`, a new package (to be recorded per PLAN §12). The Markdown download needs a new JSON-to-Markdown renderer.
- `affair_documents` holds uploads and URLs (media library). The text body and its versions need new columns or a version table.
- `affairs.summary` is plain text from a textarea. The migration wraps its paragraphs into Tiptap JSON.

**Phase 7 – Entscheid types**

- `VoteKind` already has `minderheit` (Minderheitsantrag). **Decide** how it relates to the type «Antrag». Proposal: the type says whether we track a proposal (author, text, submitted on) or a vote. The kind still says what is decided, so a Minderheitsantrag can be an Antrag of kind `minderheit`.
    - **Answer (22.12.):** «Antrag» is the broader term: any proposal someone submits for a decision (Einzelantrag, Antrag in a Kommission, Minderheitsantrag, Ordnungsantrag). «Abstimmung» is a vote we count without tracking a proposal. A minority only exists after a Kommission has prepared the Vorlage, so the kind `minderheit` is only allowed when a council decides. The same applies to `schluss`. An Antrag that fails in a Kommission and comes back as a Minderheitsantrag in the council is two Entscheide. Linking them is in the backlog.
- `committees.council` is nullable. Joint committees and delegations have no single council, and the list also holds bureaus and subcommittees (182 rows). **Decide** which committees can decide an Entscheid. Accepted: only committees with a council, without bureaus. Still open: may Subkommissionen decide an Entscheid?
    - **Answer (22.12.):** A Subkommission should be able to decide an Entscheid. Unfortunately, it seems like most Subkommissionen don't derive from the ODATA source. To be decided at a later date.

**Phase 8 – Kreise and agreements**

- The 2FA enforcement (`EnsureTwoFactorIsEnabled`) is a global redirect for owners and super admins, and `votometer.require_two_factor` can turn it off. Proposal: for Kreis members, 2FA is checked when Kommission content is accessed, not as a global redirect, and this check ignores the config switch.
- Workspaces have no settings column yet. «Kommissionsarbeit» needs one.
- **Decide:** do guests accept the Nutzungsbedingungen? They have no account. Proposal: a short notice with a link on the join page, without a stored acceptance.
    - **Answer (22.12.):** as proposed.

**Phase 9 – Visibility**

- Rule 2 misses **broadcasts**. `AssessmentsChanged` goes to `scenario.{id}` and to every `guest.{id}` channel of the affair, and the presence channel lists viewers. The channel auth uses `ScenarioPolicy`, and the guest channels need their own exclusion. Both go into the Phase 9 scope and tests.
- Guests have their own code path (`GuestController`), which lists every vote, scenario and result of their affair (D-071). Kommission content must be excluded there too.
- A contact log about a person stores the person as its subject and `resulting_vote_id` only when a stance results. «Created in a Kommission context» needs a new column (e.g. `context_vote_id`) on comments, and later on tasks.
- There is no global search (it is in the backlog). Rule 2's «search results» means `ScenarioSourceSearch`, the hints and the people and affair lists.
- Super admins see audit properties in Filament (`ActivityResource`). The «IDs only» rule covers that.

**Phase 10 – Kommission count**

- The synced committee memberships mark the chair: `function_code` 2 «Präsident/in», the same code used for council presidents (D-033). They also contain 6 «Vizepräsident/in» and 12 «Stellvertreter/in». Picking the chair by hand is then only a fallback. The legal checks (GRN/GRS) stay in Phase 10.
- `TallyCalculator` and `Roster` take the council size and the council presidency. A committee needs its roster size and its chair. The majority of all members (`absolute_members`) doesn't apply.

**Phase 11 – Notifications**

- There is no `notifications` table yet. `MentionedInComment` is queued, mail only and link only.
- A Pat\*in is per affair and person (`affair_member_owners`). **Decide:** does the digest's «new comments on Ratsmitglieder I'm Pat\*in of» cover every comment about that person in the workspace, or only in the affairs where I'm Pat\*in? Proposal: every comment in the workspace. Contact logs are link-only anyway.
    - **Answer (22.12.):** as proposed.

**Phase 12 – Tasks**

- There is no «Nachfassen bis» date in the code (only a heading «Nachfassen» on the landing page). Tasks are new, and there is nothing to replace or migrate.

**Phase 13 – Public pages**

- Portraits are served only to signed-in users (`PortraitController`) and guests. Public pages need a public, rate-limited portrait route.

**Phase 14 – Trash, export, deletion**

- `affairs`, `votes`, `scenarios`, `results` and `comments` already use soft deletes. Deleting an affair doesn't soft-delete its children, because the parent hides them. «Restore what was deleted with it» therefore needs a deletion batch, or restoring would also bring back things that were deleted separately before. There is no purge job yet.

**Phase 15 – Operations**

- Uploading to S3 needs `league/flysystem-aws-s3-v3`, which isn't installed (to be recorded per PLAN §12). `votometer:backup` writes to a local path and prunes by `keep_days`.

---

## v1.0.0 – Phase 1 (searchable selects)

### D-091 Searchable selects (Accepted)

`SearchableSelect` replaces native selects whose options are workspace or parliament data. No new package: reka-ui's `Popover` with its `Combobox` inside.

- **Structure:** the field is a real button in a popover, and the search field and list sit in the popup. reka's `ComboboxTrigger` is meant as a helper next to an input: it can't be focused with the keyboard and carries an English label.
- **Same use as `NativeSelect`:** `v-model` (a string) and `options` as an object. The option with the value `''` is the empty choice and always comes first. An array of `{ value, label, group?, description? }` keeps its order. An object with numeric keys is sorted by key in JavaScript. That broke the order of topics, business types, bills, parl groups and committees, with «Alle» at the end. Those now pass arrays, sorted by name.
- **Matching** (`resources/js/lib/search.ts`): case- and accent-insensitive, every word must occur. «ue», «oe» and «ae» also stand for the umlauts («zuerich» → «Zürich»), but only in query words that contain them, so a plain «e» doesn't find every «ü». The description is searched too (committees: «Bildung» finds «WBK-N»).
- **Keyboard:** typing on the closed field opens it and starts the search; arrows, Enter, Escape. Escape needs to be forwarded, because the list is a layer of its own and gets it first.
- **Server search** (`searchUrl`): for lists without limit. The page passes the newest 20, and once something is typed the server answers, debounced by 250 ms, only the latest answer counts. Used for the affair on the person page, which used to load only the newest 200, so older affairs couldn't be chosen. Endpoint `GET /w/{workspace}/affairs/options?q=` (20 at most, newest first, throttled). `App\Support\TextSearch` matches like the browser, folding accents with PostgreSQL's `translate()`, so no `unaccent` extension is needed. It is not yet used for the affair list's own search field.

**Switched (15):**

| Where                             | Select                               | Options                                                       |
| --------------------------------- | ------------------------------------ | ------------------------------------------------------------- |
| Geschäfte list                    | Thema, Label, Geschäftstyp, Status   | parliament topics, workspace labels, business types, statuses |
| Geschäft form                     | Geschäftstyp                         | business types                                                |
| Abstimmung form                   | Vorlage                              | bills of the affair                                           |
| Abstimmung page, filters          | Fraktion, Partei, Kanton, Kommission | from the roster                                               |
| Abstimmung page, «Fraktionslinie» | Fraktion                             | from the roster                                               |
| Ratsmitglieder list               | Fraktion, Kanton                     | from the members                                              |
| Person page, comment              | Geschäft                             | workspace affairs, server search                              |
| Szenario bar                      | Szenario                             | scenarios of the vote                                         |

**Kept native (21):** short fixed lists.

- Rat: Geschäfte list, Ratsmitglieder list, Abstimmung form, Resultat erfassen.
- Art, Mehr: Abstimmung form. Mehr also on Resultat erfassen and the Resultat page.
- Sprache, Geschlecht, Haltung (filter and «Fraktionslinie»): Abstimmung page.
- Haltung per Fraktion: new scenario.
- Dokumentart: Geschäft page.
- Rolle: members (twice), invite links.
- Kanal, resulting Haltung: comment composer.
- Sicherheit, Quelle: member dialog.

Later phases follow the same rule.

### D-092 Copied invitation links and unconfirmed addresses (Accepted)

Some organisations filter mail from unknown senders. Whoever may invite can now pass the link on themselves.

- **Two tokens per invitation:** the e-mailed one (`token_hash`) and a copy token (`copy_token_hash`). «Link kopieren» makes a new copy token and replaces the earlier one; the e-mailed link stays valid. Both end with the invitation (expiry, revoke, accept). The link is shown once, only hashes are stored.
- **Who:** owners and editors, as for inviting. No copy link for owner invitations, since owners need a confirmed address.
- **Audit:** `workspace.invitation_link_copied` with the invitation ID only, never the token. `workspace.invitation_accepted` records `via` (`email` or `copied_link`).
- **Mail:** the invitation is queued and encrypted. If sending fails, it is reported, the invitation stays and the dialog after inviting offers the link anyway.
- **Verification per path:** an account made through the e-mailed link is confirmed; through a copied link it is not, and a confirmation mail (queued) goes out. Accepting any invitation through its e-mailed link confirms the address.
- **Unconfirmed accounts:** the global `verified` middleware is gone. They work in their workspaces and see a banner with «E-Mail erneut senden». A confirmed address is needed to create a workspace, to become owner, and to join a further workspace through a copied link (page status `verify_first`). Side effect: someone who changes their e-mail address is no longer locked out until they confirm it; they see the banner.

### D-093 Activation links for unused accounts (Accepted)

For accounts a super admin created whose password mail didn't arrive.

- **Activated:** new column `users.activated_at`, set at the first login or the first password set (reset or activation link). Existing accounts were backfilled. Accounts from the CLI or Filament start without it; accounts from an invitation are activated at once.
- **Filament:** «Aktivierungslink kopieren» on the list and edit page, only for accounts never activated and not deactivated; checked again when run. The link is shown once in a notification that stays open, with a copy button. Audit `user.activation_link_copied` without the token. The list shows «Nie angemeldet».
- **Own broker** `activation` (table `user_activation_tokens`, 7 days), so password-reset tokens and activation tokens don't mix. A new link replaces the earlier one.
- **No takeover:** `/activate` refuses once the account is activated or deactivated and deletes any open token. Activating deletes the token too.

## v1.0.0 – Phase 3 (shared data, change log, result without affair)

### D-094 Shared parliament data, change log, session days (Accepted)

- **Reuse:** the affair and vote importers reuse official data synced within `parliament.reuse_hours` (24). «Aus Curia Vista aktualisieren» and the sync always fetch. Votes got `synced_at` too: D-090 proposed reusing a stored vote forever, but D-078 promises that adding it again takes over corrections, so votes use the same 24-hour window.
- **No timestamp leak:** `official.syncedAt` is gone from the props. The page says «jede Nacht, an Sessionstagen alle zwei Stunden» instead, with the refresh link. The Verlauf only shows changes found after the workspace started tracking the affair: older entries would show that another workspace tracked it.
- **Change log:** global table `official_changes` (public data only): affair, kind, subject (vote or resolution), old and new value, the source's date, found at. Written by the affair importer, comparing with the stored row before it is overwritten, and by the sync. Kinds: status, title, texts (only the names of the changed fields), bills (added, removed, renamed), resolution, result. The first import logs nothing.
- **Check «Behandlung» (22.12.2026):** OData `Resolution`, queried per bill (`IdBill`, bill 0 included), gives the decisions with date, council or committee and text, e.g. «Folge geben (Erstrat)» (WBK-N), «Zustimmung», «Annahme in der Schlussabstimmung». It is synced (`official_resolutions`) and logged as kind «Beschluss». `Preconsultation` only names the committees an affair is assigned to, all with the assignment date, and some rows have no committee, so it isn't used. A decision dated more than 14 days before the previous sync is stored silently, so affairs imported before this release don't log their whole history at once.
- **New results:** the sync asks the finder per tracked affair and council for votes newer than the affair's first import, stores them globally and logs them. They are added to no workspace (D-090). At most 30 per affair and run.
- **Check «sessions» (22.12.2026):** OData `Session` has start and end dates, but lists no session after the Wintersession 2026, although the Frühjahrssession 2027 starts on 1 March. Coming sessions aren't published there ahead of time. `Session` is synced nightly with the topics, and `parliament.session_dates` holds the 2027 and 2028 dates from parlament.ch's session schedule. A day counts as a session day if either source covers it. Replaced by sessions entered by hand (D-096).
- **Session sync:** `SyncAffairsJob` runs nightly as before, and on session days at 8, 10, … 20 h Zurich time.

### D-095 «Resultat importieren» and the «Resultate» list (Accepted)

- **Entry points:** «Resultat importieren» on the Geschäfte list and on a new page «Resultate» in the sidebar (asked 22.12.2026; the list answers «what was decided?» after a session day). The list shows all results of the workspace, newest vote first, with outcome, and filters by council and text.
- **Lookup:** the reference is read as on the affair page (D-083). With an affair number (in the text or typed in), the affair is imported globally and its votes are searched. Without one (a link to a record PDF), the National Council is searched by vote number in OData (`Vote`, `RegistrationNumber`); numbers restart with each legislature, so all matches are offered, newest first. The Council of States can't be searched that way, so the page asks for the affair number.
- **Import:** the official affair and vote are stored globally first (public data). Then the workspace affair, if needed, and the result are created in one transaction: both or neither. A workspace affair entered by hand with that number is refused. An existing result is kept, not duplicated.
- **Reuse:** `ImportAffair::track()` and `OfficialResultService::attach()` are the pieces of the existing imports, called inside the transaction. No parsing is duplicated.

### D-096 Sessions entered by hand (Accepted)

- **Why:** OData lists a session only once it has begun (D-094), and special sessions are called at short notice. A config file can't be changed without a deploy.
- **Admin page:** «Sessionen» under «Parlamentsdaten» (super admins only). Sessions from Curia Vista are read-only. Sessions entered by hand (name, first and last day) can be added, edited and deleted. The audit log records `parliament.session_created/updated/deleted` with `via admin`.
- **Source:** `parliament_sessions.source` is `odata` or `manual`; `parl_id` is null for manual rows. The nightly sync upserts on `parl_id` and never touches manual rows. A session may then exist twice (by hand and from OData). That does no harm, as a day only has to be covered by one.
- **Migration:** the 2027 and 2028 dates move from `parliament.session_dates` into the table as manual rows, and the config key is gone. There is one place to look.

## v1.0.0 – Phase 4 (seat history, Resultate in all views)

### D-097 Seat history and a result in the views of a vote (Accepted)

- **Check «seats» (23.12.2026):** `SeatOrganisationNr/Sr` have no dates and there is no other seat entity in the metadata (`ID` is the seat number + 999). The Gaillard/Molina swap (D-049) shows only as today's state: seat 105 Gaillard, 127 Molina. A change can only be seen by comparing nights.
- **History:** table `seat_assignments` (person, council, seat, start and end date, both inclusive like the memberships). The nightly sync, in its transaction, leaves an unchanged seat alone. A changed or vacated seat ends yesterday, and the new one starts today. A seat seen and changed on the same day is deleted. A member's first seat in a mandate starts with the mandate.
- **Backfill:** the migration and the first sync take today's seats back to the start of each mandate, flagged `backfilled`. Older votes of former members have no seat; they are listed below the plan. `council_memberships.seat_number` stays as today's seat for the health check and Filament.
- **Which day:** `SeatHistory::on(council, day)`. Scenarios use the roster day, results the day of the vote. Filament shows the history per person (read-only).
- **Result views:** the result page offers Liste, Fraktionen, Kantone, Kommissionen and Sitzplan (`ResultViews.vue`), with parl group, canton, committees and seat of the vote day. The components only take props, so Phase 13 can reuse them. The vote page's «Resultat» tab stays the comparison list and links to the result page.
- **Mapping:** Ja, Nein and Enthaltung keep their colour. Nicht teilgenommen, Entschuldigt and «Anwesend, nicht gestimmt» count as absent (grey). Präsidium and Zurückgetreten count as not rated (dashed, ★ for the president). One table, `tests/Fixtures/tally/decisions.json`, runs against `OfficialDecision::stance()` (Pest) and `decisionStance()` (Vitest). `ResultComparison` uses the same mapping. With no position to compare against, Ja is green and Nein red, and the columns count Ja, Nein and Enthaltung.
- **Kommissionen:** the council's main permanent committees (`CommitteeTypeName` «Ständig», no `MainCommitteeNumber`). Subcommittees and delegations would only repeat their members. A member appears in every committee they sit in. The sync now stores `is_subcommittee` and takes `Abbreviation1` («WAK-N») where `Abbreviation` is empty, which it is for most committees.

## v1.0.0 – Phase 5 (comments about a Ratsmitglied, text documents, Briefing)

### D-098 «Betrifft Ratsmitglied», text documents and the Briefing (Accepted)

- **Diskussion:** the affair's composer has an optional «Betrifft Ratsmitglied» (today's members of both councils, searchable, also for guests: public data). With a member chosen, the comment's subject is the person, as from the member dialog (`StoresAffairComments` was unchanged). It can be a Notiz or a Kontaktprotokoll, and a resulting Haltung goes into the main scenario of a chosen vote. Only votes without a result (frozen otherwise) where the author may assess are offered. A filter «Ratsmitglied» narrows the Diskussion to one person.
- **Kind «Text»:** `DocumentKind::Text`. «Text» is how the document is made, so the kind select stays for links and files. Tiptap JSON in `affair_documents.body_json`, rendered on the server by `TiptapRenderer::forDocuments()`. That mode adds headings (three levels, shown as h2–h4), tables (colspan/rowspan only) and longer texts; it allows an empty text and no mentions, so a document notifies nobody. Comments still refuse headings and tables.
- **Versions:** every save writes `affair_document_versions` (author, time, title, JSON). A save that changes nothing writes none. Restoring is a new save that notes where it came from (`restored_from`) and is audited. Saves themselves are not audited: the versions are the record.
- **Conflicts:** the client sends the version it started from. The server locks the row and refuses a save based on an older one with a validation error naming who saved when. The editor keeps the text, so the author can copy it and load the new version. No live co-editing.
- **Markdown:** `TiptapMarkdown` writes headings, lists, quotes, marks, links and GitHub tables (header from the first row; merged cells written once). Members and guests can download.
- **Briefing:** `is_briefing`, at most one per affair (partial unique index). Pinning another replaces it. It shows on the Übersicht. The migration turns every non-empty `affairs.summary` into a pinned «Briefing» (blank lines become paragraphs, single line breaks stay). The summary field is gone from the form and the page; the column stays until Phase 15.
- **Guests:** same as other documents. They read the current text and download it, but don't see older versions or who saved.

### D-099 PDFs through Gotenberg, from Phase 12 on (Accepted)

- **Why:** printable pages (the print view per Entscheid, text documents) should look the same in every browser and on phones. Browser printing differs in page breaks, headers and footers. Instead, a PDF is made on the server.
- **How:** Gotenberg (headless Chromium behind an HTTP API) as one more container in `deploy/docker-compose.yml`. It sits on the internal network only, with no published port. It gets the finished HTML (never a URL), and outside requests are blocked, so nothing in a document can load anything else. Memory limit about 1 GB, one or two conversions at a time. Fonts are embedded and the app's print CSS is reused.
- **Scope:** built in Phase 12, for the print view and for text documents («Als PDF herunterladen»). If Gotenberg is unreachable, the download fails with a clear message, and a print stylesheet remains for browser printing.
- **Not chosen:** dompdf/mPDF (weak modern CSS, so prints would look different from the app); Browsershot/Puppeteer in the web image (same Chromium, but a bigger app image and mixed concerns).
- **Check in Phase 12:** memory at rest and per conversion on the production server, and the deploy guide's update routine for the image.

## v1.0.0 – Phase 6 (Interessenbindungen)

### D-100 Interessenbindungen from the register and from Lobbywatch (Accepted)

- **Check «register» (22.12.2026):** OData `PersonInterest`: one row per tie and language, today's ties only (no end date). 1’999 DE rows, paged by 1’000. `Agency` is «F» or «T» and undocumented, so it is stored but not shown. Details in `docs/parliament-api.md` §11.
- **Check «Lobbywatch»:** the dataIF (`cms.lobbywatch.ch/…/v1/json`, spec in `docs/api/`) is licensed CC BY-SA 4.0, which allows showing the data with attribution. `parlamentarier.parlament_biografie_id` is our person number: 243 of 245 current members match. Lists default to 10 rows; `limit=none` and `select_fields` fetch everything in one request (ties: 17’492 rows, 8 MB).
- **Scope change:** the plan said «no Lobbywatch data in this release». The licence is now clear, so v1.0.0 shows Lobbywatch's ties and access-badge holders.
- **Storage:** global tables `person_interests` (register), `lobbywatch_interests` and `lobbywatch_guests`, plus `people.lobbywatch_id`. The nightly members sync replaces them. The register runs in the members transaction. Lobbywatch runs afterwards: if it is down, the sync still succeeds, yesterday's data stays, and the error is in the stats. Pruning stops if a response looks incomplete (below half).
- **Shown:** a tab «Interessenbindungen» on the person page with two separate sections and no merging by name, which would be fuzzy. (1) The register, in its order, with paid/unpaid and the source «Register der Interessenbindungen, parlament.ch». (2) Lobbywatch: current ties (no `bis`, or one in the future), ordered by Wirksamkeit, with Branche › Lobbygruppe, compensation (`verguetung`: 0 ehrenamtlich, 1 bezahlt, more is CHF per year, null or negative unknown) and a filter by Branche, plus the badge holders. Each section carries its own source line; Lobbywatch's names the licence and links the profile, or a search for members Lobbywatch does not list. The member dialog shows the first five register ties, the total, Lobbywatch's counts by Wirksamkeit and its top three Branchen, loaded on demand. Guests get the dialog version: it is public data.
- **Badge holders:** the public dataIF cannot tell current from former holders. `zutrittsberechtigung_mit_mandaten` joins the mandate's columns over the badge's (`id`, `bis`, `aktiv`); `includeInactive` changes nothing; the badge table is not public; GraphQL is gone. Parliament's `PersonEmployee` lists personal staff only. So the list is labelled «inkl. frühere». Follow-up with Lobbywatch in GitHub issue #8.
- **Names:** `organisation_name` joins the DE, FR and IT names with «; ». The sync takes `organisation_name_de`.

## v1.0.0 – Phase 7 (Entscheid: types and status)

### D-101 Abstimmung and Antrag, with a status (Accepted)

- **Model:** `votes.type` (`abstimmung`, `antrag`) and `votes.status`. An Abstimmung is `geplant` or `entschieden`. An Antrag can also be `eingereicht` or `zurueckgezogen`. Only an Antrag has an author (`author_person_id`), a submission date and a text. The migration sets `entschieden` where a result is linked, else `geplant`. `kind` stays («Was entschieden wird»). The model refuses inconsistent rows (`Vote::assertConsistent`).
- **Status and results:** linking a result sets `entschieden` (the model does so for any row with `result_id`). Unlinking goes back to `eingereicht` for an Antrag with a submission date, else `geplant`. `entschieden` can also be set by hand without a result, e.g. for an Antrag accepted without a vote. A withdrawn Antrag stays countable and is not frozen. With a result, type and status are fixed like the other count-relevant fields, but the Antrag's author, date and text stay editable.
- **Author:** optional, offered from today's members of the chosen council. It must have been a member on the roster day; otherwise the form shows an error.
- **Text:** Tiptap JSON, rendered by the comment renderer without mentions. An empty text is stored as none. A request without `text` keeps the stored text.
- **Open and closed:** `entschieden` and `zurueckgezogen` are closed. Closed Entscheide are neither «Nächster Entscheid» in the Geschäfte list nor in «Nächste Entscheide» on the dashboard.
- **Filter:** the plan's «Geschäft overview» is the list of Entscheide on the affair page. It shows a type badge for an Antrag, a status badge unless `geplant`, and status filters (Alle, Offen, Entschieden, Zurückgezogen) once there is more than one kind of status. Moving is disabled while a filter is active.
- **Decider:** `committee_id` (nullable) with a model guard: the Kommission belongs to the Entscheid's council, and `minderheit`/`schluss` are council-only. There is no input in the UI or the controller until Phase 9.
- **Wording:** «Entscheid» wherever the generic thing is meant, in the UI and the Handbuch. «Abstimmung» stays for the type, the official votes (results, Amtliches Bulletin) and the welcome page. Routes, the `Vote` class and the Handbuch URL `/abstimmungen` stay.

## v1.0.0 – Phase 8 (Kreise, agreements, terms of use)

### D-102 Kreise, Kommissions-Vereinbarung and Nutzungsbedingungen (Accepted)

- **Setting:** `workspaces.committee_work` (boolean, off). Only owners switch it. Switching it off hides the Kreise (the page returns 404 and the sidebar hides the link) but keeps them. A boolean column, not a JSON settings column: it is the only setting so far.
- **Kreise:** `circles` (per workspace, unique name), `circle_user` (with `added_by`) and `circle_committee`. Owners create, rename and delete them, tick Kommissionen and add members. Workspace members see only the Kreise they belong to. Leaving the workspace removes someone from its Kreise. Deleting is final; Phase 14's trash doesn't cover Kreise.
- **Kommissionen offered:** `Committee::deciding()` returns committees with a council, no bureau or presidency (abbreviations `Bü-` and `Präs-`) and with members today: 13 Kommissionen per council and 24 Subkommissionen (December 2026). Phase 9 uses the same scope. «All» is a button that ticks every Kommission of a council that is currently shown, not a stored flag.
- **Subkommissionen (settles D-090's open point):** OData does deliver the current Subkommissionen with council and members (FK, GPK, APK, and special ones such as SGK-N Cannabisregulierung). Those of the Vereinigte Bundesversammlung (Gerichts- and Redaktionskommission) have no council and stay out, like joint committees. The sync now stores `committees.main_committee_number` (`MainCommitteeNumber`), so the dialog lists each Subkommission under its main committee. Ticking a Kommission doesn't include its Subkommissionen: each is ticked on its own. The dialog's search matches abbreviation and name (accent-insensitive, `lib/search`). Groups created by hand (bodies not in OData, informal groups) are GitHub issue #9.
- **Bodies that disappear:** the nightly members sync (02:45) adds new committees and never deletes any. A disbanded Subkommission's memberships get an end date (or are pruned), so it leaves `deciding()` and is no longer offered. A Kreis keeps it, so Phase 9 can still show its past Entscheide. The dialog lists it under «Nicht mehr bestehend», where it can be unticked, and the Kreis list strikes its badge through. Saving keeps already-linked bodies valid; only a new link needs a body that still decides.
- **Access:** `User::hasCommitteeAccess()` requires 2FA and the current Kommissions-Vereinbarung. Owners are not exempt, and `votometer.require_two_factor` doesn't apply (D-090). There is no global redirect: Phase 9 checks it when Kommission content is opened. Until then, the Kreis list shows each member's status, and the dashboard reminds Kreis members what is missing.
- **Owner adds themselves:** the other Kreis members get a queued e-mail with a link to the Kreise page only. It contains no Kreis, Kommission, workspace or owner name. There is no e-mail when an owner adds someone else, or when they join an empty Kreis.
- **Agreements:** Markdown in `resources/agreements/{key}.md` with a small front matter (`version`, `title`, `draft`), parsed without YAML because symfony/yaml is a dev dependency only. Rendered with CommonMark with HTML stripped and unsafe links dropped. The Kommissions-Vereinbarung's statements and cases are in `kommissions-vereinbarung.quiz.php`, which belongs to the same version. Acceptances: `agreement_acceptances` (user, agreement, version, time), audited as `agreement.accepted`. A submission naming an older version is refused, so nobody accepts a text they haven't seen.
- **Nutzungsbedingungen:** the `terms.accepted` middleware runs before the 2FA check, on every page in the app. The settings stay open, so someone who declines can still delete their account. JSON requests get 403. After accepting, the user returns to the page they wanted. The text is public at `/nutzungsbedingungen`. The join page links it for guests, without a stored acceptance (D-090). The Filament panel is not gated: super admins are operators. Test users accept by default (`UserFactory`, `withoutTerms()`).
- **Kommissions-Vereinbarung:** one per account at `/kommissions-vereinbarung`, for all Kreise. Five statements confirmed one by one, then three cases. Each answer is checked on the server (`check`), so the answers never reach the browser. A wrong answer shows the explanation and the question again. The final submission checks everything again.
- **Texts:** both are drafted from the plan's rules and marked «Entwurf – rechtliche Prüfung ausstehend». The Vereinbarung cites Art. 47 ParlG (Kommission deliberations are confidential).
- **Audit:** `workspace.committee_work_enabled/disabled`, `circle.created/renamed/committees_changed/deleted`, `circle.member_added/member_removed`, `agreement.accepted`. Properties hold IDs only (no names), following rule 2.

## v1.0.0 – Phase 9 (Kommissions-Entscheide: visibility)

### D-103 Visibility of Kommission content (Accepted)

- **Two layers.** Rule 1 (who may see it) is a global scope, `CommitteeScope`, on Vote, Scenario, Assessment, AssessmentEvent and Comment. During web requests it hides every Entscheid of a Kommission that the actor can't see (`CommitteeVisibility::hiddenVotesFor`). The `RestrictCommitteeContent` middleware turns the scope on per request: it runs first in the web group, so route model binding is covered too. Console and queue are unrestricted. Rule 2 (never outside the Entscheid) is the explicit `outsideCommittees()` scope in each listed place. It applies to everyone, including Kreis members. As a second line, a policy `before()` hook (`ChecksCommitteeVisibility`) on votes, scenarios and comments refuses any ability on content the actor can't see.
- **Who sees it:** a member of a Kreis of the same workspace that includes the Kommission, with `hasCommitteeAccess()` (2FA and the current Kommissions-Vereinbarung), while `committee_work` is on. Guests (an actor of null) never. Switching Kommissionsarbeit off hides the content but keeps it.
- **Comments:** new `comments.context_vote_id` (cascade on delete), backfilled for comments on votes and scenarios. It is set from the subject (vote, or the scenario's vote), from the parent (replies inherit it), or from the page the comment was written on: `votes/Show` provides `{voteId, committee}` and the composer sends `context_vote_id`, which must be an Entscheid of the affair the actor can see. A Haltung for a Kommissions-Entscheid can only be taken on its own page, and a contact log written there can't send a Haltung anywhere else. General notes (no affair) never get a context, so the member dialog shows them read-only on a Kommissions-Entscheid.
- **Feeds:** the Geschäft's Diskussion, the person page, general notes and the people list's comment counts exclude Kommission context. `forVote` of a council Entscheid excludes it too. `forVote` of a Kommissions-Entscheid shows its own context and comments about members from outside any Kommission.
- **Rule 2 places:** `PersonHints`, the person page's Haltungen and Verlauf, `ScenarioSourceSearch` (a Kommission scenario is a source only within its own Entscheid), the dashboard's «Nächste Entscheide», the Geschäfte list's «Nächster Entscheid», and the Diskussion's choice of Entscheid for a Haltung.
- **Broadcasts:** `AssessmentsChanged` for a Kommission scenario goes only to `scenario.{id}`, never to guest channels. Channel auth runs in the web group, so the scope and policies refuse the scenario and presence channels to outsiders.
- **Audit:** for a Kommission subject (vote, scenario, comment in context), `Audit::log` keeps only `via` and keys ending in `_id`/`_ids`. Titles and names are dropped (super admins see properties in Filament). `vote.created` now logs `committee_id`.
- **Mails:** mention mails were already link-only; a test pins this for Kommission content.
- **Results:** `VotePolicy::linkResult` is false for a Kommissions-Entscheid, and `OfficialResultService::link` throws. Phase 10 adds the official totals.
- **Creating:** «Wer entscheidet?» (Rat/Kommission) appears for a new Entscheid only when `committeeIdsFor` returns something: Kommissionen of the user's Kreise that still decide (`deciding()`), with Kommissionsarbeit on and access. The council comes from the Kommission. `minderheit`/`schluss` give a validation error, and the form hides them. Who decides is fixed after creation, so the update ignores `decider`/`committee_id`.
- **UI:** `vote.committee` (`abbreviation`, `name`, `circles`) in `AffairPresenter::vote`. `VoteBadges` shows the Kommission and a lock badge «Sichtbar für Kreis …» on the Geschäft's list and the Entscheid page. The form shows the lock for the chosen Kommission. Every composer on a Kommissions-Entscheid shows «Nur eigene Einschätzungen – nichts aus der Sitzung.»
- **Not yet:** the vote page still counts the council roster; Phase 10 brings the Kommission roster. Workspace exports and public pages don't exist yet; Phases 13 and 14 must use `outsideCommittees()`.
- **Tests:** `CommitteeVisibilityTest` checks every route with a vote, scenario or comment parameter against six outsiders (member and owner not in a Kreis, Kreis member without agreement, without 2FA, with Kommissionsarbeit off, other workspace), every guest route, and every listing. Its first test fails when a new route with such a parameter is missing from its list.

## v1.0.0 – after Phase 9

### D-104 Comments about members belong to the Geschäft or to one Entscheid (Accepted)

- **Before:** an Entscheid's Diskussion and member dialog showed every comment about a member in the Geschäft (D-098), so a note about one Entscheid showed up on all the others.
- **Now:** a comment about a member belongs to one Entscheid when `context_vote_id` is set (D-103), and to the whole Geschäft otherwise. `CommentFeed::forVote` shows member comments without a context and those of this Entscheid, never those of another one. This also covers D-103's exclusion of Kommission content.
- **Where the context comes from:** written on an Entscheid's page, including the member dialog → that Entscheid. A contact log with a Haltung → the Entscheid of the Haltung, wherever it was written (refinement; the Haltung says what it's about). Written in the Geschäft's Diskussion or on the person page without a Haltung → the whole Geschäft. Replies keep their thread's context.
- **Unchanged:** the Geschäft's Diskussion and the person page show all of them (except Kommission content).
- **Existing data:** contact logs with a Haltung get the Haltung's Entscheid (migration `backfill_comment_context_from_stance`). Other member comments written on Entscheid pages before Phase 9 have no context and stay Geschäft-wide; they can't be told apart.

### D-105 Results without an Entscheid on the person page (Accepted)

- **What:** the person page's «Haltungen» tab lists, below the Haltungen, «Resultate ohne Entscheid»: the workspace's official results (`results`) that no Entscheid is linked to, and in which the member voted. Each row shows the Geschäft, the council, the result's title, the date, and the member's decision, and links to the result page. The tab count includes them.
- **Trefferquote unchanged:** it still comes only from the Haltungen of main scenarios of Entscheide with a linked result, and only from rated matches: a Haltung other than «Offen» against a real vote (D-077). Results without an Entscheid have no expectation, so they never count. Once a result is linked, it moves into the Haltungen and is rated as usual.
- **Where:** `PersonHints::unlinkedResults`, a separate prop `unlinkedResults`. The hints in the member dialog stay as they are: without an Entscheid there is no Haltung to hint at.
- **Edge:** a result whose only linked Entscheid was deleted counts as unlinked.

## v1.0.0 – Phase 10 (Kommissions-Entscheide: roster, count, result)

### D-106 Kommission roster, count and result (Accepted)

- **Check: the rules (GRN, GRS, read 22.12.2026 on droit-bilingue.ch).** Both chambers say the same about chairs: «Die Präsidentin oder der Präsident stimmt in der Kommission mit. Bei Stimmengleichheit fällt sie oder er den Stichentscheid» (GRN Art. 16 Abs. 3, GRS Art. 12 Abs. 3). Substitution: a member may be represented for a sitting (NR: «für eine einzelne Sitzung», the Fraktion names the substitute; SR: «für eine Sitzung oder einzelne Sitzungstage»), and the secretariat is told (GRN Art. 18 Abs. 1–3, GRS Art. 14 Abs. 1–3). There is no substitution in the GPK, a PUK and their Subkommissionen (GRN Art. 18 Abs. 4, GRS Art. 14 Abs. 4). In a Subkommission only another member of its Kommission may substitute, in the NR except in the Finanzkommission (GRN Art. 18 Abs. 3bis, GRS Art. 14 Abs. 5). A member who leaves the council may be replaced by the Fraktion until the Büro fills the seat (Abs. 2); Votometer doesn't model that separately, since a substitute does the same.
- **Check: the memberships.** The synced memberships mark the chair (function 2) and vice chair (6) in all deciding Kommissionen except the LPK and one Subkommission (December 2026). Function 12 «Stellvertreter/in» appears only in delegations, the Redaktionskommission and the IK-N (standing substitutes); they are not members of the roster.
- **Roster** (`App\Tally\VoteRosters`, value `VoteRoster`): for a council as before. For a Kommission: its memberships on the roster day without function 12, minus those substituted, plus their substitutes, as council memberships of that day (so canton, Fraktion and party work). Size = the regular members. Every place that used the council roster for a vote now uses it: scenario sync, vote page, scenario list and comparison, new scenario, Fraktion lines, scenario sources.
- **Substitutes:** `vote_substitutions` (vote, person, substitute; both unique per vote). Candidates: council members of that day who aren't in the Kommission and don't substitute already; in a Subkommission only members of its Kommission (except FK-N); none in GPK/PUK (by abbreviation of the body or its main committee). The Fraktion isn't enforced; options show it. Every change syncs all scenarios of the Entscheid: the absent member's row goes off roster, the substitute gets one.
- **Presiding:** `votes.presiding_person_id` if chosen and on the roster, else the chair, else the vice chair, as long as they take part themselves (a substitute never presides). Without anyone, a tie stays «Stichentscheid offen».
- **Count:** new mode `chair_votes` in `TallyCalculator` and `lib/tally.ts` (three new shared vectors, `docs/tally.md`). The presiding member is in the counts and breaks a tie with their own stance; `members` has no extra seat for them. A Kommission always decides by the simple majority: the controller forces it, the form hides «Mehr».
- **Views:** list, Fraktion, stance and canton; no seating chart (`seatMap` null). The ★ tooltip and the headline say that the chair votes. A substitute's row says «vertritt …».
- **Result:** `votes.committee_yes/no/abstain/outcome`; no table of individual votes (D-090 rule 3). The outcome is derived from the totals and asked for only on a tie. Totals can't exceed the size. Entering it syncs the scenarios once more and freezes them (`hasResult()` covers both kinds of result), together with substitutes and presiding; status becomes «Entschieden». Removing it unfreezes and resets the status like unlinking a council result. The page shows the totals against the main scenario's expected outcome; there is no per-member comparison or Trefferquote. A council result can't be linked to a Kommissions-Entscheid (model guard and policy).
- **Permissions:** `manageCommittee` (substitutes, presiding: editors, without a result) and `enterCommitteeResult` (editors). Both also go through D-103's visibility hook. Audit events `vote.substitution_added/removed`, `vote.presiding_changed`, `vote.committee_result_entered/removed` carry IDs only.
- **Routes:** `affairs.votes.substitutions.store/destroy` (the member in the body, so scoped bindings stay on), `affairs.votes.presiding.update`, `affairs.votes.committee-result.update/destroy`; in the isolation and visibility route lists.
- **Phase 12:** the print view must take the roster from `VoteRosters` and respect D-103.

## v1.0.0 – Phase 11 (Notifications)

### D-107 Notifications: bell, e-mails, preferences, digest (Accepted)

- **Bell:** Laravel's database notifications (`notifications` table). A notification stores IDs only (kind, comment, workspace, author name, URL). The bell reads the comment when it shows the list, through the visibility scopes, so an edited, deleted or no longer visible comment never lingers there; it shows «nicht mehr verfügbar» instead. Routes `notifications.index` (JSON, the last 30), `notifications.read`, `notifications.read-all`. The unread count is a shared prop for users (not guests). Broadcast on `App.Models.User.{id}` (Reverb, channel auth: only that user); the event carries only the kind, and the bell fetches the rest.
- **Immediate:** mentions and replies to one's own comment, in the bell always, by e-mail per preference (both on by default). A reply notifies the author of the comment replied to, unless they wrote it or were mentioned in it; guests neither get nor cause reply notifications to themselves. Nobody is notified about Kommission content they may not see (D-103). Notifications are queued after commit and dropped if the comment is gone.
- **E-mail content:** author, Geschäft and the comment's text, as escaped plain text (Markdown in the comment stays literal, so no links can be smuggled in). Link only for contact logs and Kommission content (`CommentText::mayQuote`). Neutral subjects («Votometer: Neue Erwähnung», «… Neue Antwort», «… Ihre Tageszusammenfassung»). The link goes to the Entscheid page for Kommission comments (they show only there; this fixes the Phase 9 mention link) and otherwise to the Geschäft or person page as before.
- **Preferences:** `notification_preferences` per user and workspace (`mentions`, `replies`, `digest_changes`, `digest_people`, `digest_followed`); without a row the defaults apply. Settings → Benachrichtigungen saves on every change. Every e-mail links to a signed page (`notifications.manage`, no expiry, no login) with the same form, posting to a signed URL for that user only. Leaving a workspace deletes its preferences and follows.
- **Follow:** `affair_followers`; «Folgen» on the Geschäft page for members (`affairs.follow.store/destroy`).
- **Digest:** `votometer:digest`, scheduled daily at 07:00 Europe/Zurich, one e-mail per user and workspace with at least one digest line on, only if there is something. Window: since the last run for that preference (`digest_sent_at`), else the last 24 hours. Content: official changes of kind status and result for the workspace's Geschäfte; new comments about members one is Pat\*in of, in the whole workspace (D-090 answer); new comments in followed Geschäfte (without those already listed). Never one's own comments, never Kommission content (rule 2), contact logs only as «… hat einen Kontakt protokolliert». At most 20 items per section, then «… und N weitere».
- **Guests** receive no notifications.
- **Test speed (noted):** about two thirds of the 5–6 minutes of `composer test` go to ~200 tests that run the fake parliament member sync in `beforeEach`. A shared snapshot of the synced fixtures, or a working parallel run (Postgres `max_locks_per_transaction`), would cut that; not part of this phase.

## v1.0.0 – Phase 12 (Tasks, «Meine Gespräche», print view)

### D-108 Tasks, «Meine Gespräche», print view and PDFs (Accepted)

- **Tasks:** `tasks` (title, optional plain text, assignee, due date, done, links to a Geschäft, an Entscheid and/or a Ratsmitglied). An Entscheid brings its Geschäft along. Links are checked through the scopes, so only what the workspace has and the actor may see. No boards, projects, subtasks or recurrence; deleting is final and audited. Editors and owners create, change and delete; the assignee may tick off (`complete`), even as a viewer. Guests have none.
- **Where:** created and listed on the Geschäft (tab «Aufgaben»), the Entscheid (panel «Aufgaben»: its own and the Geschäft's without an Entscheid), the member dialog (the member's tasks there) and the person page (tab). The page «Aufgaben»: mine (assigned to me) or all, open or done; open ones overdue first, then by due date, none last (ordering uses the app's date, not the database's). The dialog defaults the assignee to oneself; on «Aufgaben» a Geschäft can be searched.
- **Kommission tasks:** a task with a Kommissions-Entscheid is Kommission content (D-103): `CommitteeScope`, `outsideCommittees()`, the policy hook and the audit filter know `Task`. Shown on its Entscheid and on «Aufgaben» to those who may see it, never on the Geschäft or the person page (rule 2).
- **Digest:** new preference `digest_tasks` (opt-in, like the others). Not windowed: every open task assigned to me and due by today, each morning until done. A Kommission task appears as «Eine Aufgabe zu einem Kommissions-Entscheid» with a link only.
- **«Meine Gespräche»:** the members I am Pat\*in of in this workspace. Per member: the Haltung in the main scenario of each open Entscheid of those Geschäfte in their council (no result, status open, never Kommission Entscheide), the last contact (date of the latest contact log, never its content, never Kommission context), the next Entscheid and the open tasks about them. Order: the earliest upcoming Entscheid with a Haltung that isn't firm (offen, eher Ja, eher Nein), then the next Entscheid, then the name.
- **Print view:** `affairs.votes.print` (`?scenario=`), a Blade page with its own inline CSS, no Vite, no outside resources. Header, the count of the chosen scenario (expected, firm, best, worst), members by Fraktion with Haltung, Pat\*innen and last contact; open and leaning members highlighted. No comment content. The roster comes from `VoteRosters` (Kommission members, substitutes, presiding), so D-106 and D-103 apply; a Kommissions-Entscheid prints a confidentiality footer on every page (Art. 47 ParlG, the Kreise). Members only.
- **PDFs (settles D-099):** `App\Pdf\Gotenberg` posts the finished HTML as `index.html` to `/forms/chromium/convert/html`, A4 with the page's own `@page` margins. `GOTENBERG_URL` (DDEV: `.ddev/docker-compose.gotenberg.yaml`, production: `deploy/docker-compose.yml`, internal network, no port, `--chromium-allow-list=^file:///tmp/.*`, 1 GB). Without a URL there is no PDF link; on failure the print view says so and browser printing remains. PDFs for the print view (`affairs.votes.print.pdf`) and text documents (`affairs.documents.pdf`, `guest.documents.pdf`), throttled to 10 per minute.
- **Open check (D-099):** memory at rest and per conversion on the production server can only be measured there; the deploy guide now covers the image, its updates and the troubleshooting.

## v1.0.0 – Test speed

### D-109 Member sync once per test process, parallel Pest (Accepted)

- **Problem (noted in D-107):** about 200 tests ran the fake parliament member sync in `beforeEach`, at about 1 s each; `--parallel` failed now and then with «out of shared memory».
- **Snapshot:** `FakeParliament::syncMembers()` runs `SyncParliamentMembersJob` once per test process and key (with or without former members, and the frozen time), takes the rows it wrote with `COPY` inside the test transaction (`Tests\Support\MemberSyncSnapshot`), and copies them back on later calls, parents before children, sequences moved forward, never back. Only without `transform()`, `respond()` or `portraits()`; otherwise it runs the job. It refuses to cache a sync that changed tables that already had rows, and to restore into tables that are not empty. The sync has no side effects outside the database (no cache, files, events). Chosen over a template database: it stays inside `RefreshDatabase`, needs no second schema to keep in step, and works per parallel process.
- **Who uses it:** `beforeEach` setups that need a synced parliament as a starting point (results, Tally, admin, result import and views, seat history, portraits). Tests of the sync itself (`MemberSyncTest`, `InterestSyncTest`, the re-syncs in `SeatHistoryTest`, `OfficialChangesTest`, `AffairImportTest`) still dispatch the job, and the first call in each process is a real sync.
- **Parallel:** each process's `migrate:fresh` locks about 280 tables, indexes and sequences in one transaction; 14 processes ran out of the shared lock table (64 × 100 connections). `.ddev/postgres/conf.d/votometer.conf` sets `max_locks_per_transaction = 256`, mounted by `.ddev/docker-compose.postgres-conf.yaml` (DDEV's generated `postgresql.conf` includes `conf.d`); `ddev restart` once. `composer test` runs `artisan test --parallel`. CI keeps the image default: with 4 processes it needs about a quarter of the lock table.
- **Also:** «keeps the old history when the sync fails» fakes `Sleep`, like the other tests that serve a 500 (it waited 6 s for retries).
- **Effect (Pest, 1317 tests, same 28348 assertions):** 143 s → 81 s in one process, 20–30 s in parallel; `composer test` as a whole about 165 s → 46 s.

## v1.0.0 – Phase 13 (Public pages and subscriptions)

### D-109 Public pages, member pages and subscriptions (Accepted)

- **Separation:** controllers in `App\Http\Controllers\Public`, presenters in `App\Http\Presenters\Public`, services in `App\Parliament\Public`, jobs in `App\Jobs\Public`. An architecture test (`tests/Unit/PublicArchitectureTest.php`) fails if any of them uses a model directly in `App\Models` (all workspace data), the workspace scope, or the workspace-side presenters, tally, comments or Kommission code. Official data lives in `App\Models\Parliament`, subscriptions in `App\Models\Public`. Feature tests check the rendered pages for workspace names, slugs, IDs and comment text. The result views (`ResultViews`, D-097) moved to the public namespace; the workspace result page uses them from there.
- **Any Geschäft** (`/geschaeft/{nummer}`): read from `official_affairs` if stored, else loaded on demand by `LoadPublicAffairJob` (import with the 24-hour reuse, D-094) with a loading state that polls every two seconds. A stale or result-less Geschäft is shown at once and refreshed in the background. Unknown numbers get a 404 page for an hour. **Known limit:** a Geschäft loaded in the last 24 hours (by a workspace or a visitor) appears without the loading state; the timing can tell that someone looked it up recently, not who or why.
- **Content:** title, type, status, dates, the Verlauf (stored resolutions, newest first), the texts (sanitised on import, D-061), rapporteurs, and the results of both councils (`OfficialVoteFinder`, cached an hour), each with a page `/geschaeft/{nummer}/resultat/{nr|sr-…}` loaded on demand (`LoadPublicVoteJob`) in all views of D-097. Members in the views link to their public page (`personNumber`). Sources and «© ParlCH» as in the app; public portraits at `/portraets/{personNumber}`.
- **Check: which votes on member pages.** Measured 23.12.2026: the NR held 4649 votes in the 52nd legislature (930 000 individual votes); one member's are 4649 rows from OData `Voting` in 0.4 s, the vote metadata 4649 rows in 0.7 s. SR: OpenParlData has 7503 SR votings in all, without a date filter; one member has 5000+ votes in all (2307 in this legislature), 11 pages, about 10 s on the first call. Storing everything isn't worth it, and listing what workspaces imported would reveal what they track. **Decision:** on demand, cached for a day (`MemberVotes`, `LoadMemberVotesJob`): the legislature's vote list per council (shared) and each member's decisions. The legislature comes from OData `LegislativePeriod`. The page shows 50 per page, newest first, filterable by decision. NR rows link straight to the result page; SR rows (OpenParlData has no Geschäft number on votings) go through `/resultat/{key}`, which finds the Geschäft once (cached a month) and redirects.
- **Rate limits:** page views 120 per minute per address (`throttle:public`); portraits 1000 per minute per address on a limit of their own (`throttle:public-portraits`), because the members list loads about 250 at once and used up the page limit in testing; loading from the sources 20 per minute per address and 300 per minute overall (`PublicLoads`); beyond that the page says so instead of loading. Subscribing: 5 per minute per address, one confirmation per address and Geschäft every ten minutes.
- **Subscriptions:** `public_subscriptions` (address, Geschäft, token hash, confirmed at, last change sent). Double opt-in: the link opens a page with a button (mail scanners open links, they don't press buttons). The form always answers the same; a hidden honeypot field silently drops bots; no captcha. Changes of kind status, title, resolution and result from `official_changes`, sent by `votometer:notify-subscribers` hourly at :40, only those after the confirmation. Every mail has a signed unsubscribe link (also as `List-Unsubscribe`), valid as long as the subscription; unsubscribing deletes the row. Unconfirmed rows are deleted after seven days. The nightly and session syncs also refresh Geschäfte with confirmed subscriptions.
- **Search engines:** indexing allowed (`robots.txt` unchanged); public pages set a server-side title, description, `og:` tags and canonical URL (`publicMeta`), since crawlers may not run JavaScript. A short call to action about Votometer on every public page; the landing page has the lookup field and a link to the members. `/geschaeft` without a number is a search page of its own: a large field, three example numbers, «Alle Ratsmitglieder» and the call to action; there the header leaves out its small lookup field.

### D-110 Informal «du» throughout (Accepted)

- **Decision (23.12.2026):** Votometer addresses people with «du», no longer with «Sie». Asked around, the formal address felt out of place for the people who use Votometer.
- **Scope:** every German text: the app (`resources/js/locales/de.json`), server messages and e-mails (`lang/de/*.php`, `lang/de.json` incl. the framework's mail and passkey texts), the Filament admin texts, the Nutzungsbedingungen and the Kommissions-Vereinbarung with its quiz, the public pages, and the whole Handbuch. Comments in code that described the old convention now point here (`i18n.ts`, `validation.php`, README).
- **Style:** «du», «dein», «dich», «dir» in lower case (current Swiss/German rules). Short imperatives where natural («Gib», «Klick», «Leg», «Wähle», «Bestätige»). Where a text speaks to a team, «ihr/eure» («eure gemeinsame, beste Einschätzung»). Swiss spelling and the gender star stay as before.
- **Unchanged on purpose:** «Sie/Ihre» where it means «they/their» (guests, the person, a task, an e-mail), e.g. «Ihre Beiträge bleiben erhalten» about guests.
- **Agreements:** the wording of the Nutzungsbedingungen and the Kommissions-Vereinbarung changed only in the form of address, not in content, so their versions stay and earlier acceptances remain valid.
- **Handbuch anchors:** headings that changed («Dein Konto absichern», «Wo du Kommentare findest», «Was du selbst tun kannst», «So fängst du an») got new anchors; the one link that used an old anchor is updated.
- **Supersedes** the «formal Sie» rule from the v1.0.0 plan for all new texts; the plan file itself stays as it is.

## v1.0.0 – Phase 14 (Trash, export and deletion)

### D-111 Trash, workspace export and deletion (Accepted)

- **Trash:** Geschäfte, Entscheide, scenarios and Resultate use `Trashable` (soft delete plus `deleted_by`). Deleting doesn't touch the children: a trashed parent hides them, so restoring a Geschäft brings back exactly what went with it; anything deleted on its own before keeps its own entry. The page lists only roots (a trashed Entscheid whose Geschäft is also trashed appears once the Geschäft is back). Restoring is refused when the place was taken (the same official Geschäft or Resultat is live again) or the parent is gone. Owners and editors restore; owners delete for good, with confirmation. Comments, documents and tasks have no trash of their own; they go with their Geschäft or Entscheid. Lists outside the Geschäft (tasks, conversations, the person page and its counts, the digest) leave out those of a trashed Geschäft or Entscheid (`outsideTrash()`); before, tasks of a deleted Geschäft stayed in the task list with a dead link. Kommission items follow the usual visibility (D-103).
- **Purge:** `votometer:purge` daily at 04:30: trash entries older than 30 days (documents via Eloquent so their files go too), expired or stale exports, and workspaces due for deletion.
- **Export:** owners only, queued (`ExportWorkspaceJob`), one at a time. A ZIP with every table as JSON and CSV (UTF-8 with BOM for Excel), uploaded files, text documents as Markdown and editor JSON, the referenced Ratsmitglieder, and `LIESMICH.txt`. Built with plain queries: no Kommission content (committee votes with their scenarios, assessments, events, comments and tasks), nothing from the trash, no secrets (token hashes, passwords) and no raw editor JSON in the tables. The mail holds only a link; the download needs the 24-hour signature **and** a signed-in owner. Requested and downloaded exports are audited.
- **Deletion:** the name, typed exactly, plus a TOTP or recovery code (confirmed 2FA required). The workspace is locked at once (`deletion_requested_at`): 404 for members and guests, left out of lists, the switcher, the dashboard and digests; the other owners get a mail. After 7 days `votometer:purge` deletes it with documents and files, exports, guests, invitations, Kreise and tasks (FK cascade), and the activity log of its subjects; only `workspace.purged` (workspace and requester ID) remains. Super admins cancel the deletion or delete at once in Filament; the workspace resource now allows them to edit and delete, since they aren't members and the workspace policy shut them out of the edit page.
- **Backups:** nightly backups keep deleted data until they rotate (14 days); the Datenschutz page says so.

## v1.0.0 – Phase 15 (Release)

### D-112 Release 1.0.0 (Accepted)

- **Legal texts:** the Nutzungsbedingungen and the Kommissions-Vereinbarung were reviewed (23.12.2026) and are final: the `draft` line and the Handbuch notes are gone. Their version stays 1, so acceptances remain valid. The draft mechanism stays for later revisions.
- **`affairs.summary` dropped:** since Phase 5 (D-087) the summary lives on as a Briefing; the column is removed. An older image can't run against the new schema, so going back needs the backup taken before the update (`docs/deploy.md`).
- **Off-site backups:** left out of 1.0.0; the operator copies the nightly backups if wanted (backlog).
- **Test bed:** `votometer:testbed` (not in production) creates a fresh workspace «Testumgebung» with six users `…@votometer.test`, password `votometer`: two owners, an editor in the Kreis «Staatspolitik» (SPK-N/SPK-S) with the Kommissions-Vereinbarung, an editor, a viewer and a super admin. Owners, the Kreis member and the super admin have 2FA with fixed secrets and a recovery code each, so the codes can be added to an authenticator once; `--codes` prints the current codes. Every run deletes the workspaces of the test users (via the normal purge) and resets passwords, 2FA, sessions, agreements and notification settings: a safe state to test from.
- **Screenshots:** all pictures retaken; new ones for text documents, the print view, Kreise, Kommissions-Entscheide, tasks, Meine Gespräche, the bell, notification settings, trash, export/deletion, Interessenbindungen and the public pages. The demo data gets 2FA for Lea and Marco (the deletion form needs it) and invented Interessenbindungen (a fake Lobbywatch ID, so the section shows), never the synced real ones (D-066).
- **Version:** `1.0.0` comes from the git tag (release workflow); `deploy/.env.example` pins it. No `CHANGELOG.md`: release notes go to the GitHub release.

## v1.0.0 – Regression fixes

### D-113 Faster affair sync, slow-sync alerts, error pages (Accepted)

- **Check: why the affair sync took 30 s per Geschäft.** Measured 23.12.2026 on 14 tracked Geschäfte (8.5 minutes): every call took under a second except `Business` filtered by `BusinessShortNumber`, about 15 s per language when the source has no cached answer. Filtered by `ID` the same row comes in 0.3–0.5 s, so the source evidently indexes only `ID`. **Decision:** the importer asks by `ID`: the stored `parl_business_id`, or derived from the short number (`21.426` → 20210426, `24.2014` → 20242014; two-digit years after next year are 19xx). If the answer is missing or has another short number, it falls back to the short-number filter. The same 14 Geschäfte now take 30 s; about 2 s each, so 500 Geschäfte fit well inside the 30-minute job limit.
- **Slow-sync alert:** `votometer:watch-syncs` every five minutes mails every active super admin once per run (`sync_runs.slow_notified_at`) when a sync has run, or ran, longer than `PARLIAMENT_SLOW_SYNC_MINUTES` (15). Runs older than a day are left alone. A run still «Läuft» after the job limit means the worker died; the mail says so.
- **Workspace copies follow every import:** the change log and the digest read the shared official affair, the Geschäft page its workspace copy, and only the sync updated the copies. A public page, another workspace's import or a Resultat refreshed the official affair and logged the change, while the copies kept the old status until the next sync. Now every import fires `OfficialAffairImported`, and `RefreshOfficialAffair::applyEverywhere` updates all copies. The public code still never touches workspace models itself (D-109).
- **Error pages:** 403, 404, 429, 500 and 503 render the Inertia page `Error` (short text, «Zurück», «Zur Startseite») with the same status; JSON requests keep JSON. A 419 (form open too long) goes back with a toast instead of a page. With `APP_DEBUG`, a 500 keeps Laravel's stack trace.
- **Viewers** no longer see the pencil on an Entscheid (`can.updateVote`); before, it led to 403.
