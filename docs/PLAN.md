# PLAN.md – Votometer

> **Status: `v1.0.0` is built.** This file was the original plan; it now describes Votometer as of `v1.0.0`. Phases 0–9 came from this file, the way from `v0.1.5` to `v1.0.0` from [`docs/V1_IMPLEMENTATION_PLAN.md`](V1_IMPLEMENTATION_PLAN.md) (§10). The reasons behind each change are in [`docs/decisions.md`](decisions.md).
>
> Original note: implementation plan for Claude Code. Work through it **phase by phase**. Finish each phase's acceptance criteria (including tests) before starting the next. When the plan and the reality of an API or package disagree, stop, write the finding into `docs/decisions.md`, and ask before changing direction.

---

## 1. Goal

**One sentence:** Votometer gives a coalition of lobbyists, NGOs and members of parliament a shared, trustworthy and live estimate of how each upcoming vote in the Swiss Federal Assembly will go, and of who still needs to be worked on, so that nothing on the floor comes as a surprise.

### Primary users

- **Coalition members** (staff of MPs, NGO campaigners, MPs themselves) who lobby the same Geschäft together across organisations.
- **Guests** who are invited to one Geschäft via a link (e.g. a volunteer, a staffer from another office).
- **Super admin** (operator of the instance) who manages the parliament data sync and users via Filament.

### Non-goals (v1)

- Not a public site for workspace data. Everything a workspace records sits behind login or an invite link. Only official parliament data has public pages: any Geschäft with its results, and the Ratsmitglieder with their votes (D-109).
- Not a general parliament monitoring tool (no keyword alerts on all Geschäfte, no news feed).
- No ML vote prediction in v1. Historical data may be _shown_ as a hint, never used to auto-set stances.
- No real-time collaborative text editing (Google-Docs-style) in v1; text documents save versions instead (D-087).
- No cantonal parliaments.

### UI language & tone

- UI is **German only** in v1 (French later, see backlog), but every string goes through `__()` / vue-i18n from day 1 (`lang/de/*.php`, `resources/js/locales/de.json`).
- **Swiss Standard German orthography: never use «ß», always «ss»** (Strasse, gross, schliessen). Add a CI check that fails if `ß` appears in any locale file or Vue template.
- **Informal address («du»)** everywhere: «Gib deinen Namen ein», «Deine Einschätzung wurde gespeichert» (D-110; the original plan said «Sie»).
- Swiss conventions: guillemets «…» for quotes, dates `11.12.2026`, times `14:30`, thousands separator `’` (e.g. `1’234`), locale `de-CH` for `Intl` formatting, Carbon locale `de_CH`.
- Use the official parliamentary terms (Geschäft, Entwurf, Fahne, Minderheit, Gesamtabstimmung, Schlussabstimmung, Fraktion, Ratsmitglied, Berichterstattung).

### Glossary (use these terms in code, UI is German first)

| Term (UI, de)            | Code name                      | Meaning                                                                                            |
| ------------------------ | ------------------------------ | -------------------------------------------------------------------------------------------------- |
| Geschäft                 | `Affair`                       | A parliamentary item, e.g. `21.426`                                                                |
| Thema / Sachbereich      | `Topic`                        | Official thematic tag from the parliament (e.g. «Umwelt», «Gesundheit»)                            |
| Label                    | `Label`                        | Workspace-defined tag (e.g. «Tierschutz»), finer than official topics                              |
| Entwurf                  | `Bill`                         | A draft act attached to a Geschäft, e.g. `21.426-1`                                                |
| Abstimmung               | `Vote`                         | A single vote in one chamber (Eintreten, Minderheitsantrag, Gesamtabstimmung, Schlussabstimmung …) |
| Szenario / Version       | `Scenario`                     | One version of the expected count for a vote                                                       |
| Einschätzung             | `Assessment`                   | Expected behaviour of one member in one scenario                                                   |
| Ratsmitglied             | `Person` + `CouncilMembership` | A member of parliament and their (dated) seat                                                      |
| Fraktion                 | `ParlGroup`                    | Parliamentary group (SP, Grüne, GLP, Mitte-EVP, FDP, SVP, fraktionslos …) – import, never hardcode |
| Partei                   | `Party`                        | Party (differs from Fraktion, e.g. EVP in Mitte-EVP, EDU/Lega/MCG in SVP)                          |
| Kammer                   | `Council` enum                 | `NR` (Nationalrat, 200) / `SR` (Ständerat, 46)                                                     |
| Arbeitsbereich / Allianz | `Workspace`                    | The collaboration unit (see §3)                                                                    |

---

## 2. Tech stack

- **Backend:** Laravel (latest stable), PHP 8.3+
- **Admin:** Filament (latest stable) at `/admin` – super admin only
- **Frontend:** Vue 3 + Inertia (Laravel's Vue starter kit as base), TypeScript, Tailwind
- **DB:** PostgreSQL 16+ (use `jsonb` for raw API payloads)
- **Cache/queue:** Redis, queues via **Horizon**
- **Realtime:** **Laravel Reverb** + Echo (live tally updates when several people edit during a session day)
- **Auth:** Laravel Fortify (via starter kit) incl. **2FA (TOTP)** – mandatory for workspace owners
- **Rich text (wiki, comments):** Tiptap (Vue 3) storing ProseMirror JSON + rendered sanitized HTML
- **Packages (suggested, verify compatibility):** `spatie/laravel-activitylog` (audit), `spatie/laravel-medialibrary` (documents, portraits), `spatie/laravel-data` (DTOs for API sync), Pest, Larastan (level 6+), Pint, ESLint/Prettier
- **Dev:** DDEV (`ddev` config with PostgreSQL + Redis add-on)
- **Deploy:** Docker image built by GitHub Actions on SemVer tags, pushed to GHCR; `docker-compose.yml` on the server with no source code (see §9)

---

## 3. Core architectural decisions

### 3.1 Tenancy: Workspace (coalition), not Organisation

The real use case is a **cross-organisation coalition** (an MP's office + several NGOs + other MPs' offices) working on the same Geschäft. Therefore:

- `Workspace` is the tenant / unit of data isolation. Example: "Allianz Tierversuche".
- `Organisation` is only a **label** on users (to show "Vier Pfoten", "Büro NR X" next to names), not a security boundary.
- A user can belong to several workspaces with a role per workspace: `owner`, `editor`, `viewer`.
- Owners/editors can create users or invite existing users into their workspace.
- **Global (shared) data:** everything imported from parliament (people, memberships, parl groups, official affairs, official votes). Not tenant-scoped.
- **Workspace data:** affairs (as tracked by the workspace), votes, scenarios, assessments, comments, wiki, documents, invite links. **Every query on workspace data must be scoped** – implement via a `BelongsToWorkspace` trait + global scope + policies, and cover it with tests (cross-workspace leakage tests are mandatory).

### 3.2 Council versioning: dated memberships

Do **not** version the whole council. Store `council_memberships` with `start_date` / `end_date`, parl group, party, canton. Every `Vote` has a `roster_date` (default: planned vote date, else today). The roster for a vote = all memberships of that council active on `roster_date`. When an assessment is created for a person not on the roster (e.g. after a replacement), flag it.

Parl group / party changes mid-term are also memberships (separate `parl_group_memberships` / `party_memberships` with dates) so that historical tallies stay correct.

### 3.3 Scenarios: full snapshots, copy-on-branch

A scenario holds one assessment row per roster member. "Branching" = copying all rows into a new scenario with `parent_scenario_id`. No merges in v1 (maybe later: "apply changes from scenario B to A" as a diff view). Every vote has exactly one **main scenario** (`is_main`) which drives the headline numbers.

### 3.4 Assessments store the button, the vote stores our position

An assessment stores what the member is expected to **press**: `yes`, `lean_yes`, `abstain`, `lean_no`, `no`, `absent`, `unknown`. The vote stores `our_position` (`yes` | `no`), because the meaning of Ja/Nein flips between votes (e.g. majority vs. minority proposal). The UI colours by "for us / against us" and also shows the raw Ja/Nein.

### 3.5 Append-only history

Every assessment change writes an `assessment_events` row (old, new, user, batch id, timestamp). This gives audit, undo of mass assignments, "who changed what", and a timeline per member.

---

## 4. Data model

Use UUIDv7 or ULIDs for workspace-facing primary keys (they appear in URLs and invite links). Timestamps everywhere. Soft deletes on workspace content.

### 4.1 Global parliament data

```
people                      id, parl_person_number (unique), first_name, last_name, official_name,
                            gender, birth_date, language, portrait_media, raw jsonb, synced_at
parl_groups                 id, parl_code (unique), abbreviation, name_de, name_fr, color_hex, active
parties                     id, parl_code (unique), abbreviation, name_de, name_fr
cantons                     id, code (ZH, BE …), name_de, name_fr
council_memberships         id, person_id, council (NR|SR), canton_id, start_date, end_date null,
                            seat_number null, is_president_from/to null (or separate table), raw jsonb
parl_group_memberships      id, person_id, parl_group_id, start_date, end_date null
party_memberships           id, person_id, party_id, start_date, end_date null
committees                  id, parl_code, abbreviation (WBK-N …), name_de, council
committee_memberships       id, person_id, committee_id, function (Präsidium, Mitglied …), start_date, end_date
official_affairs            id, parl_business_id (e.g. 20210426, unique), short_number ("21.426", unique),
                            title_de, title_fr, business_type_id, category ("IV", "Mo" …), status, status_date,
                            submission_date, submitted_by, submission_council, first_council,
                            responsible_department, raw jsonb, synced_at
business_types              id, parl_id, name_de, name_fr, abbreviation_de, abbreviation_fr
topics                      id, parl_tag_id (unique), name_de, name_fr          -- OData "Tags" entity
official_affair_topic       official_affair_id, topic_id                        -- from Business.Tags ("24|36|52")
official_affair_relations   official_affair_id, related_official_affair_id, relation_type
                            -- from OData "RelatedBusiness" (e.g. Postulat related to a Motion)
rapporteurs                 id, official_affair_id, official_bill_id null, person_id, council, committee
                            -- from OData "Rapporteur" (Berichterstattende)
official_bills              id, official_affair_id, number ("21.426-1"), title_de, title_fr, raw jsonb
official_votes              id, parl_vote_id (unique), council, voted_at, official_affair_id null,
                            official_bill_id null, subject, meaning_yes, meaning_no,
                            yes_count, no_count, abstain_count, absent_count, raw jsonb
official_votings            id, official_vote_id, person_id, decision (yes|no|abstain|absent|excused|president)
sync_runs                   id, type, started_at, finished_at, status, stats jsonb, error text
```

### 4.2 Workspace data

```
organisations               id, name, kind (ngo|mp_office|parl_group|other)
users                       (Laravel) + organisation_id null, is_super_admin
workspaces                  id, name, slug, created_by
workspace_user              workspace_id, user_id, role (owner|editor|viewer), joined_at

affairs                     id, workspace_id, official_affair_id null, short_number null,
                            title, type, status, submission_date, summary, extra jsonb,
                            created_by   -- manual or imported; imported fields can be re-synced
labels                      id, workspace_id, name, color            -- own, finer topics (e.g. «Tierschutz»)
affair_label                affair_id, label_id
affair_documents            id, affair_id, kind (fahne|bericht|faktenblatt|other), title, url null, media
affair_member_owners        affair_id, person_id, user_id   -- "Pat*in": who talks to this MP

votes                       id, affair_id, council, title, description, official_bill_id null,
                            kind (eintreten|detail|minderheit|gesamt|schluss|other),
                            planned_date null, roster_date, our_position (yes|no),
                            majority_rule (simple|absolute_members), result_id null,
                            position int (ordering within affair)
results                     id, affair_id, official_vote_id, title, majority_rule, created_by null
                            -- official results, with or without a vote (D-082)
scenarios                   id, vote_id, parent_scenario_id null, name, description null, is_main bool,
                            created_by, locked_by null, locked_at null
scenario_verifications      id, scenario_id, user_id, comment, state_hash, verified_at
assessments                 id, scenario_id, person_id, stance, confidence (low|medium|high) null,
                            source (direct_contact|fraktion|indirect|history|guess) null,
                            updated_by_user_id / updated_by_guest_id, updated_at
                            UNIQUE(scenario_id, person_id)
assessment_events           id, scenario_id, person_id, old_stance, new_stance, batch_id null,
                            actor (user|guest), created_at       -- append-only

comments                    id, workspace_id, affair_id NOT NULL, commentable_type, commentable_id
                            (affair|vote|scenario|person), parent_id null, kind (note|contact_log),
                            body_json, body_html, author (user|guest), contact_date null,
                            contact_channel null, edited_at, deleted_at
wiki_pages                  id, affair_id UNIQUE, current_revision_id
wiki_revisions              id, wiki_page_id, body_json, body_html, summary, author, created_at

invite_links                id, affair_id, token_hash, label, max_uses null (=unlimited), use_count,
                            role (editor|viewer), expires_at null, revoked_at null, created_by
guests                      id, invite_link_id, affair_id, display_name, session_token_hash,
                            claimed_by_user_id null, banned_at null, banned_by null, last_seen_at

notification_subscriptions  id, user_id, subscribable_type, subscribable_id (workspace|affair|vote|person),
                            events jsonb, channels jsonb (mail|database|webpush), digest (instant|daily)
```

**Comment roll-up rule:** a comment always has an `affair_id`. The affair page shows all its comments; a vote page shows comments on the vote, its scenarios and on persons (filtered to that affair); the person page shows that person's comments **across all affairs of the current workspace** (never across workspaces).

---

## 5. Parliament data integration

### Sources

1. **Primary:** official OData service `https://ws.parlament.ch/odata.svc/` (OData v2/v3, JSON via `$format=json`, every entity exists once per `Language` – filter `Language eq 'DE'` and fetch `FR` for titles).
   Entity sets confirmed on 11.12.2026 via `$metadata`: `Person`, `MemberCouncil`, `MemberCouncilHistory`, `MemberParlGroup(History)`, `MemberParty(History)`, `MemberCommittee(History)`, `ParlGroup(History)`, `Party`, `Canton`, `Committee`, `Business`, `BusinessType`, `BusinessStatus`, `BusinessResponsibility`, `BusinessRole`, `Bill`, `BillLink`, `BillStatus`, `RelatedBusiness`, `Rapporteur`, `Tags`, `Vote`, `Voting`, `Session`, `LegislativePeriod`, `SeatOrganisationNr`, `SeatOrganisationSr`, `Mutation`, `PersonInterest`, `Preconsultation`, `Publication`, `Transcript`, `Subject`, `SubjectBusiness`, `Meeting`.
   Useful confirmed fields:
    - `Business`: `ID` (e.g. `20210426`), `BusinessShortNumber` (`21.426`), `BusinessTypeName`, `Category`, `Title`, `Description`, `SubmittedBy`, `BusinessStatusText`, `BusinessStatusDate`, `SubmissionDate`, `SubmissionCouncil*`, `FirstCouncil1*`, `ResponsibleDepartmentName`, **`Tags` (`"24|36|52"`) and `TagNames` (`"Finanzwesen|Wissenschaft und Forschung|Umwelt"`)**.
    - `Tags`: `ID`, `TagName` – ~28 thematic areas (Staatspolitik, Umwelt, Gesundheit, Landwirtschaft …). These become `topics`.
    - `Vote`: `ID`, `RegistrationNumber`, `BusinessShortNumber`, `BillNumber`, `BillTitle`, `IdSession`, `Subject`, `MeaningYes`, `MeaningNo`, `VoteEnd`.
    - `Voting`: `IdVote`, `PersonNumber`, `Decision`, `DecisionText`, `ParlGroupCode`, `ParlGroupColour` (use as default Fraktion colour!).
    - `MemberCouncil`: `PersonNumber`, `Active`, `Council*`, `Canton*`, `ParlGroup*`, `Party*`, `DateJoining`, `DateLeaving`, `IdPredecessor`, `DateOfBirth`.
    - `SeatOrganisationNr` / `SeatOrganisationSr`: `SeatNumber`, `PersonNumber` → **a real seating chart is possible.**
    - `Rapporteur`: `BusinessShortNumber`, `IdBill`, `MemberCouncilNumber`.
    - `RelatedBusiness`: `BusinessShortNumber`, `RelatedBusinessShortNumber`, `RelatedBusinessTypeName`.
    - Note: `Subject`/`SubjectBusiness` are **agenda items of a meeting** (Traktanden), not topics – useful later for "when is it on the agenda".
2. **Fallback / complement:** OpenParlData REST API `https://api.openparldata.ch` (documented via OpenAPI).

### Phase-0 spike (do this before writing models)

- Query `$metadata`, document entities, keys, and the fields we need in `docs/parliament-api.md`.
- Confirm: how to get the current NR/SR roster with dates (`MemberCouncil` vs. `MemberCouncilHistory`); how `SeatNumber` maps onto the physical hemicycle layout (rows/sectors) for NR and SR; how `Vote`/`Voting` link to `Business`/`Bill`; the `Decision` code values; how portraits can be fetched (URL pattern + terms of use).
- Record anything surprising in `docs/decisions.md`.

### Sync jobs (queued, Horizon)

- `SyncParliamentMembersJob` – people, memberships, parl groups, parties, committees, cantons. Scheduled nightly + button in Filament.
- `SyncTopicsJob` – `Tags` (DE + FR) into `topics`; part of the nightly sync.
- `ImportAffairJob(short_number)` – fetch Business + Bills (+ status, committee, submitter, topics from `Business.Tags`, related businesses, rapporteurs). Triggered from the UI ("Geschäft importieren: 21.426"). Re-sync button on the affair.
- `ImportOfficialVoteJob(...)` – search official votes for an affair/bill and date; let the user pick which official vote matches which planned `Vote`; then import the `Voting` rows. Results are usually online ~90 min after the vote.
- `SyncPortraitsJob` – download portraits into media library (only if terms allow; otherwise hotlink with cache headers or skip).
- All jobs: idempotent upserts keyed on parliament IDs, raw payload saved to `raw jsonb`, a `sync_runs` row with stats, retries with backoff, HTTP client with timeout + user agent.
- Tests: use recorded fixtures (JSON files under `tests/Fixtures/parlament/`), never hit the live API in CI.

---

## 6. Vote count (the centerpiece)

### 6.1 Counting rules

- Roster = active `council_memberships` on `roster_date`.
- The **presiding member** (Ratspräsident/in) normally does not vote and only breaks ties – show them separately (verify rule for both chambers in the spike and document it).
- Counts shown:
    - **Firm:** yes / no / abstain
    - **Including leaning:** yes+lean_yes / no+lean_no
    - **Open:** unknown; **Absent:** absent
    - **Best case / worst case** for our position (unknowns and leans all to us / all against us)
- `majority_rule = simple`: majority of yes+no votes cast (abstentions don't count). `absolute_members` (Ausgabenbremse): majority of all members (NR 101, SR 24) needed regardless of turnout.
- **Headline:** "Erwartet: 98 Ja : 92 Nein (6 offen, 4 abwesend) → knapp angenommen", plus "fehlen X Stimmen" / "Vorsprung X".
- Counting logic lives in one pure PHP service (`TallyCalculator`) with exhaustive unit tests, and is mirrored in a TS composable for instant client-side feedback (server is the source of truth).

### 6.2 Interactions

- Click/tap a member cycles: `unknown → yes → lean_yes → abstain → lean_no → no → absent → unknown`. Long-press / right-click opens a menu to pick directly, set confidence/source, and add a note.
- **Keyboard:** in list view, `j/k` to move, `1–7` to set stance.
- **Multi-select & mass assignment:** select by click, lasso (hemicycle), or by filter (parl group, party, canton, committee, language, gender, "currently unknown"). Then "set stance". One mass action = one `batch_id`, undoable.
- **"Apply Fraktion line":** set all members of a parl group to a stance, optionally only those currently `unknown`.
- Locked scenarios are read-only (UI and policy). Only the user who locked it (or a workspace owner) can unlock.
- Live updates via Reverb: other users' changes appear instantly; show small avatars of who is currently viewing the scenario.

### 6.3 Views (same scenario, different layouts)

1. **Hemicycle / seating chart** (SVG): one circle per seat in the parl group colour, ring/fill indicates stance. Seat numbers come from `SeatOrganisationNr` / `SeatOrganisationSr`; map them onto a hemicycle layout (document the mapping). Fallback: generated hemicycle ordered by parl group (left→right). At high zoom, show portraits and names. Must stay performant (200 nodes – plain SVG is fine).
2. **By parl group:** columns per Fraktion with member chips and per-group subtotals.
3. **By stance:** kanban columns (yes, lean yes, abstain, lean no, no, absent, unknown); drag & drop to change.
4. **By canton:** grouped grid (relevant for SR and for cantonal delegations).
5. **Table/list:** sortable, filterable, shows confidence, source, owner (Pat\*in), last change, last comment. **This is the default view on mobile.**

### 6.4 Scenarios / versions

- Create scenario (empty, from Fraktion lines, or **branch** from an existing one; from another vote's scenario or official result, see D-079).
- Rename, set as main, lock/unlock, delete (not if main).
- **Verify:** stores user, timestamp, comment and a `state_hash` of all assessments. If the scenario changes afterwards, show "verifiziert (veraltet)".
- **Overview:** a page per vote lists all scenarios with description, expected count, open members, last change and state (D-080).
- **Compare:** diff between two to four scenarios (list of members whose stance differs).

### 6.5 Expected vs. actual

After importing the official result, show per member: expected stance (main scenario) vs. actual decision, highlight surprises (expected yes/lean_yes → voted no, etc.), and a per-vote accuracy summary. Keep this per vote and aggregated per person over time ("Überraschungen").

---

## 7. Other features

### 7.1 Affairs

- List of tracked affairs per workspace, with status, next planned vote, headline count of the next vote. Filter by official topic, workspace label, type, status, council.
- **Topics & comparison:** each affair shows its official topics (auto-imported, editable for manual affairs) and workspace labels. Official topics are coarse (21.426 is tagged «Finanzwesen | Wissenschaft und Forschung | Umwelt», nothing about animals), so labels like «Tierschutz» matter. Uses:
    - «Ähnliche Geschäfte»: other affairs sharing topics/labels, plus official related businesses.
    - On a person (Ratsmitglied): how they voted / were assessed on other affairs with the same label or topic (workspace assessments + imported official results). Shown as a hint next to the assessment, never auto-applied.
    - Topic overview: per label, list of affairs and the accuracy of past counts.
- Create manually or import by Geschäftsnummer (§5). Structured fields optional.
- Documents: upload (PDF) or link (Fahne, Kommissionsbericht, Faktenblatt).
- Owners per MP ("Wer spricht mit wem") – assignable per affair, shown in all tally views, filterable ("meine Ratsmitglieder").

### 7.2 Comments & contact log

- Comments on affair, vote, scenario, person (within an affair), with threads, mentions (`@name` → notification), edit/delete by author.
- Special kind **contact log**: date, channel (Gespräch, Telefon, Mail, Wandelhalle …), summary, optional "resulting stance" which can update the main scenario in one click.
- Person timeline: all comments, contact logs and stance changes for that person across the workspace's affairs.

### 7.3 Text documents and briefing (replaced the wiki)

- Text documents per Geschäft (Tiptap: headings, lists, links, tables), with versions, conflict detection instead of silent overwrites, and PDF download (D-087).
- One document can be pinned as the **Briefing** of the Geschäft; the old free-text summary became a Briefing and the column is gone (D-112).
- Comments about a Ratsmitglied outside any Geschäft.

### 7.4 Guests & invite links

- Editors create invite links per affair: label, role (viewer/editor), max uses or unlimited, optional expiry. Revocable.
- Opening a link asks for a display name (required), creates a `guests` row and a long-lived, httpOnly, signed cookie with a random token (hash stored server-side). The guest can only access that one affair.
- Guests can comment and (if editor) change assessments; everything is attributed to the guest.
- Guest can later **claim** their identity by registering/logging in → content is re-attributed to the user.
- Editors can **ban** a guest (immediate session invalidation) and see all guests per link.
- Rate-limit invite endpoints; log every guest action.

### 7.5 Notifications

- In-app bell for mentions and replies, live via Reverb.
- E-mail per workspace, set by each person: mentions and replies at once; a daily digest at 7:00 with due tasks, new status and results of Geschäfte, comments on Ratsmitglieder one is Pat\*in of, and comments in followed Geschäfte.
- E-mails hold no assessments and no Kommission content; mostly a link (data sensitivity). No browser push.

### 7.7 Added in v1.0.0

- **Shared parliament data** with a change log; Resultate without a Geschäft; seat history; Resultate in all views.
- **Interessenbindungen** from the official register and from Lobbywatch on the person page.
- **Entscheide:** a vote becomes an Entscheid of type Abstimmung or Antrag (with author and text), with a status (geplant, eingereicht, entschieden, zurückgezogen).
- **Kreise and Kommissions-Entscheide:** committee work with a Kommissions-Vereinbarung and 2FA, visible only to the members of a Kreis; Nutzungsbedingungen accepted by everyone.
- **Tasks**, **Meine Gespräche** and a print view / PDF of an Entscheid.
- **Public pages:** any Geschäft and Ratsmitglied, with e-mail subscriptions to changes (D-109).
- **Trash** (30 days), **workspace export** (ZIP) and **deletion** with a 7-day lock (D-111).
- Searchable selects, copyable invitation and activation links.

### 7.6 Admin (Filament)

- Users, organisations, workspaces, memberships.
- Parliament data browser (read-only) and sync controls with `sync_runs` history.
- Ability to deactivate a user globally.

---

## 8. Security & data protection (non-negotiable)

Expected stances of MPs and notes on private conversations are **politically sensitive** and, under the Swiss revDSG, data about political views counts as particularly sensitive personal data. Leaks would damage the coalition and the MPs involved.

- Every workspace-scoped model has a policy; feature tests assert that a user of workspace A gets 404 on every resource of workspace B (affairs, votes, scenarios, comments, wiki, documents, guests, websockets channels).
- Private Reverb channels per workspace/affair/scenario with channel authorization tests.
- 2FA mandatory for owners, optional for others; session timeout configurable.
- Audit log (activitylog) for: role changes, invites, bans, locks, verifications, exports, deletions.
- No third-party analytics, fonts or CDNs in the app (self-host all assets). Strict CSP headers.
- Documents stored on private disk, served through authorized controller.
- Backups: nightly encrypted `pg_dump` + media, retention policy, documented restore procedure.
- Hosting in Switzerland (own infrastructure).
- Data export and deletion per workspace (owner only, D-111). Off-site copies of the backups are left to the operator.

---

## 9. Deployment

- Multi-stage `Dockerfile`: composer deps → node build (Vite) → runtime image (PHP-FPM + Nginx or FrankenPHP; pick one, document why). Non-root user, healthcheck endpoint `/up`.
- One image, several roles via command: `web`, `horizon`, `scheduler`, `reverb`. Migrations run when `web` starts; the other roles wait for it (D-081).
- `docker-compose.yml` (in `deploy/`) with: app, horizon, scheduler, reverb, postgres, redis; volumes for postgres, redis, storage; `.env` from server. No source code on the server.
- GitHub Actions:
    - `ci.yml` on PR/push: Pint, Larastan, ESLint, type-check, Pest (with Postgres + Redis services), Vite build.
    - `release.yml` on tag `v*.*.*`: build & push to GHCR with tags `X.Y.Z`, `X.Y`, `X`, `latest`; generate release notes.
- `docs/deploy.md`: first install, update procedure, backup/restore, rollback to previous tag.

---

## 10. Phases & acceptance criteria

**MVP = Phases 0–7**, released as `v0.1.0`. Guests are part of the MVP because most coalition partners will only ever join via an invite link.

### Phase 0 – Spike & scaffold ✔

- Laravel + Vue/Inertia starter kit, DDEV (Postgres, Redis), Pint/Larastan/ESLint/Pest, CI workflow green (incl. the «ß» check, §1).
- `docs/parliament-api.md` from the API spike (§5). `docs/decisions.md` started.
- ✅ `ddev start && ddev composer test` passes; CI green; API findings documented with sample payloads saved as fixtures.

### Phase 1 – Users, workspaces, admin ✔

- Organisations, workspaces, roles, invites of registered users, 2FA, Filament admin for super admin.
- Workspace switcher in UI; `BelongsToWorkspace` scope + policies.
- Authorization is designed for **two actor types from the start** (user and guest): an `Actor` abstraction / guard so that policies, `updated_by` columns and events work for both (guests themselves come in Phase 5).
- ✅ Cross-workspace isolation tests exist and pass.

### Phase 2 – Parliament data sync ✔

- Models/migrations §4.1 incl. `topics`, `business_types`, relations, rapporteurs, seat numbers; sync jobs, schedule, Filament sync buttons & `sync_runs`.
- ✅ Fixture-based tests; running the sync against the live API locally produces 200 NR + 46 SR active members with correct parl group, party, canton and seat number, and the ~28 topics in DE and FR.

### Phase 3 – Affairs & votes ✔

- Affair CRUD + import by number; bills; documents; official topics + workspace labels; votes per affair with `our_position`, `majority_rule`, `roster_date`.
- ✅ Importing `21.426` creates an affair with its bills and the topics «Finanzwesen», «Wissenschaft und Forschung», «Umwelt»; affairs list filters by topic and label; votes can be created for NR and SR.

### Phase 4 – Tally core ✔

- One main scenario auto-created per vote, assessments (incl. a short free-text note per assessment as a stop-gap until comments exist), `TallyCalculator`, events.
- Views: **table/list and by parl group first**, then by stance (kanban), by canton, hemicycle.
- Click-cycle, direct pick, keyboard, multi-select, filter-based mass assignment, Fraktion line, undo of batch.
- Reverb live updates; mobile-friendly list view.
- ✅ Two browsers editing the same scenario see each other's changes within ~1 s; counts match unit-tested calculator; usable on a phone.

### Phase 5 – Guests & invite links (after `v0.1.0`) ✔

- Everything in §7.4 except claiming content after registration can be simplified to "claim on first login from the same browser" if needed.
- Guest UX must be frictionless: open link → enter name → land directly on the affair, mobile-first. No e-mail required.
- Guests (role editor) can change assessments and assessment notes; they see only their one affair (votes, scenarios, documents; see D-071).
- Editors see a list of guests per link with last activity, can ban/unban and revoke links.
- ✅ Max-use, expiry, revoke, ban and claim flows tested; a guest gets 404 for every other affair, workspace and Reverb channel (tests); every guest change is attributed to the guest in the history.

### Phase 6 – Official results & comparison (after `v0.1.0`) ✔

- Find and link official vote, import votings, expected-vs-actual view, surprise list. Linking freezes all scenarios of the vote, and each one is compared (D-076 to D-078).
- ✅ Fixture test with a real past vote produces correct per-member comparison.

### Phase 7 – Scenario management ✔

- Branch, compare, set main, lock/unlock, verify (+ outdated detection), history per member.
- ✅ Policy tests for lock/unlock; verification becomes «veraltet» after a change.

### Phase 8 – Comments, contact log, owners, person timeline ✔

- Includes guests as comment authors; topic/label-based hints on the person page (§7.1).
- ✅ Roll-up rule (§4.2) tested; person timeline never shows other workspaces' data.

### Phase 9 – MVP release `v0.1.0` ✔

- Dockerfile, compose, release workflow, backups, CSP, `docs/deploy.md` (§9), basic e-mail sending (password reset, user invites).
- ✅ Tagging `v0.1.0` produces an image on GHCR; fresh server install following `docs/deploy.md` works; a guest can join via link on a phone and edit a count, scenarios can be branched, compared, set as main, locked/unlocked, verified. Comments, contact logs, owners and person timelines work as described.

### Phase 10 – Wiki ✘ (dropped)

- Dropped for `v1.0.0`: text documents with versions and a pinned briefing replace the wiki (D-087).

### Phase 11 – Notifications ✔

- Built as Phase 11 of the `v1.0.0` plan (below).

### Release `v1.0.0` ✔

The way from `v0.1.5` to `v1.0.0` was planned in [`docs/V1_IMPLEMENTATION_PLAN.md`](V1_IMPLEMENTATION_PLAN.md) (D-085 to D-089) and built in 16 phases, all done:

0. Preparation ✔ · 1. Searchable selects ✔ · 2. Copyable invitation and activation links ✔ · 3. Shared parliament data, change log, Resultat without Geschäft ✔ · 4. Seat history, Resultate in all views ✔ · 5. Comments about a Ratsmitglied, text documents, briefing ✔ · 6. Interessenbindungen ✔ · 7. Entscheid types and status ✔ · 8. Kreise, agreements, terms of use ✔ · 9. Kommissions-Entscheide: visibility ✔ · 10. Kommissions-Entscheide: roster, count, result ✔ · 11. Notifications ✔ · 12. Tasks, «Meine Gespräche», print view ✔ · 13. Public pages and subscriptions ✔ · 14. Trash, export and deletion ✔ · 15. Release: legal texts final, `affairs.summary` dropped, Handbuch and screenshots updated, test bed (`votometer:testbed`) ✔ (D-112). Off-site backups were left out.

---

## 11. Backlog (not now)

- Hints from history: show each member's past votes on linked/similar affairs, and minority-proposal signatories, next to the assessment.
- Session programme import (when is the vote scheduled?) and calendar view.
- Off-site backup copies (dropped from `v1.0.0`).
- French UI (i18n prepared from day 1: all strings via `__()` / vue-i18n).
- Real-time co-editing of text documents (Yjs/Hocuspocus).

---

## 12. Working agreements for Claude Code

- German UI strings (informal «du», D-110; Swiss orthography without «ß», see §1), English code/comments. Use the glossary names.
- Small, reviewable commits per feature; conventional commit messages.
- Every feature ships with Pest feature tests; calculators/parsers with unit tests.
- Never call the live parliament API in tests.
- Do not add packages beyond §2 without noting the reason in `docs/decisions.md`.
- At the end of each phase: update `README.md` (setup) and tick the phase in this file.
