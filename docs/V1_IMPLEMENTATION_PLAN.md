# Votometer – implementation plan for v1.0.0

## Context
Votometer is at `v0.1.5` (commit `f274373`, 17.12.2026). This plan takes it to the first stable release, `v1.0.0`. The scope was agreed in a planning conversation; every decision below is final unless marked «check» or «decide». Where this plan and the code disagree, the code is the truth about *what exists*, this plan is the truth about *what to build*: stop and ask if they conflict in a way that changes the design.

Copy this file unchanged to `docs/V1_IMPLEMENTATION_PLAN.md` in Phase 0.

## Working mode (same as for v0.1)
- Work one phase at a time. **Stop at the end of every phase** and wait for me. I test each phase myself in the browser.
- **Never start a browser, a VM, Playwright, Dusk or a screenshot tool.** Manual testing is my job. Instead, end each phase with a «Zu testen» checklist: concrete steps in the UI, what I should see, and how to get the required state (an artisan command, a seeder or a tinker snippet you provide).
- **Before you stop, all automated checks must pass:** `ddev composer test` (eszett check, lint, types, Pint, Larastan, Pest) and `ddev npm run test` (Vitest), plus `ddev npm run build` and `ddev npm run handbuch:build`. Write tests for everything you build. Report the results at the stop.
- **I never let you commit or push.** At each stop, leave the changes in the working tree and propose a commit split (files per commit, conventional commit message). Please provide copyable commands for those splits including the commit message as `-m "MESSAGE"`.
- Record every design decision you make, and every «check» result, as a new entry in `docs/decisions.md` (next number: D-085). Keep entries short.
- No live API calls in tests; extend the fixtures in `tests/Fixtures/parlament/`. Live calls are fine for the «check» steps; trim the payloads you use into fixtures.
- Update the Handbuch (`handbuch/`) in the same phase as the feature. UI and Handbuch: German, formal «Sie», Swiss spelling (no «ß»), gender star as used today.
- Grow the workspace-isolation dataset (`WorkspaceIsolationTest`) with every new workspace route.

## Terms used in this plan
- **Entscheid**: the UI's umbrella term for something that gets decided and can be counted. Internally the model stays `Vote` / table `votes`; do **not** rename it. Types: **Abstimmung** and **Antrag**. Decided by a council (NR, SR) or a **Kommission**.
- **Kreis**: a named group of people in a workspace that may see Kommissions-Entscheide of certain Kommissionen.
- **Kommission content**: every Entscheid decided by a Kommission and everything created in its context: its scenarios, assessments, assessment events, comments and contact logs, tasks, results.

## Rules for Kommission content (apply from Phase 9 on, test in every later phase)
1. Visible only to members of a Kreis that includes the Kommission, who have accepted the current Kommissions-Vereinbarung and have two-factor login enabled. Owners are not exempt. Guests never.
2. Never appears in: the Geschäft's comment feed, the person page (comments, Haltungen, Verlauf), person hints, scenario sources, the dashboard, search results, e-mail bodies (link only), audit log titles or properties beyond IDs, workspace exports, public pages.
3. Votometer holds expectations, never content from the sitting. After the decision, only the official totals can be entered, never individual votes.

---

## Phase 0 – Preparation
1. Add a short section to `docs/PLAN.md` that points to this document and marks the old Phase 10 (wiki) as dropped.
2. Add decision entries for the scope decisions in this plan that change earlier decisions: e-mails may contain content (replaces the «keine Inhalte in E-Mails» rule except for contact logs and Kommission content), the wiki is replaced by text documents, `Vote` stays the internal name for «Entscheid».
3. Read the code paths named in each phase and list, in one decision entry, anything in this plan that doesn't fit the code. Don't change code in this phase.

**Stop 0** – I review the decision entries and your list of mismatches.

---

## Phase 1 – Searchable selects
**Goal:** replace native dropdowns that grow with use by a searchable select, before later phases add more of them.
- Build one `SearchableSelect` component on shadcn-vue's Combobox pattern (reka-ui `Combobox` in a `Popover`, both already available). Same props and `v-model` as `NativeSelect` where possible, so it can be swapped in. Type to filter (accent- and case-insensitive, so «zurich» finds «Zürich»), full keyboard use, optional groups (e.g. Ratsmitglieder by council), optional empty choice, German texts («Suchen …», «Keine Treffer»), works on touch screens.
- Optional server-side search for lists that can grow without limit (Geschäfte, Entscheide): the component calls an endpoint after a short pause instead of receiving all options.
- Go through all `NativeSelect` and `<select>` uses (about 36 in 16 files) and switch those whose options are workspace or parliament data: Ratsmitglieder, members, labels, Geschäfte, Entscheide, Kommissionen, scenarios and similar. Keep native selects for short fixed lists (e.g. Haltung, Kanal, Rolle); list each select and your choice in a decision entry.
- Every new select in later phases follows the same rule.
- Vitest tests for filtering (including accents), keyboard selection and the empty choice.

**Stop 1 – Zu testen:** each switched select: open, type part of a name with and without accents, choose with the keyboard, clear it; check one on a phone.

---

## Phase 2 – Copyable invitation and activation links
**Goal:** if an e-mail doesn't arrive, the inviter can copy the link. E-mail stays the default.

Workspace invitations (owners, workspace settings → Mitglieder):
- An invitation can have two tokens: the e-mailed one and one for copying. Store both as hashes, as today. «Link kopieren» on an open invitation creates a new copy token (replacing an earlier copy token) and shows the link once with a copy button. The e-mailed token stays valid.
- Show the link right after creating an invitation as well (dialog: «E-Mail gesendet. Falls sie nicht ankommt: Link kopieren»).
- Accepting through the **e-mailed** token keeps today's behaviour (address marked verified). Registering through the **copied** token creates an account whose address is not verified. Check how `verified` is enforced today; such accounts must be able to use the inviting workspace, show a banner «E-Mail-Adresse nicht bestätigt» with a resend button, and must verify before they can be invited to other workspaces or become owner.
- Copy tokens expire like the invitation itself. Revoking the invitation invalidates both.
- Audit log: `workspace.invitation_link_copied` with the invitation ID, never the token.
- Personal links only; no reusable multi-person links.
- Queue the invitation notification. If sending fails, the invitation must still exist and the inviter sees the copy option.

Super admins (Filament, Users):
- Action «Aktivierungslink kopieren», only for accounts that have never been activated (check how this can be told today; add an `activated_at` column if needed, set on first password set or first login).
- Use a separate password broker («activation») with a longer expiry (7 days); the action shows the link once. Audit-logged without the token.
- The action must not exist for activated accounts (it would allow taking over an account).

Tests: both tokens work independently, copy token replaced on regeneration, revoke kills both, verification state per path, unverified account limits, super-admin action visibility, queued mail, audit entries without secrets, isolation.

**Stop 2 – Zu testen:** invite an address, copy the link, register in a private window, see the banner; accept a second invitation by e-mail and see the address verified; try the Filament action on an active and an inactive user.

---

## Phase 3 – Shared parliament data, change log, Resultat without Geschäft
**Shared data and freshness**
- Importers (`OfficialAffairImporter`, `OfficialVoteImporter`): reuse stored official data if it was synced in the last 24 hours (config `parliament.reuse_hours`). The manual refresh still forces a fetch.
- Remove the shared «Zuletzt aktualisiert» timestamp from workspace pages (it reveals that another workspace tracks the Geschäft). Show «Wird jede Nacht aktualisiert» instead, plus the manual refresh.
- **Check:** whether the OData service exposes session dates (`Session` entity). On session days, sync tracked Geschäfte and new results every two hours between 08:00 and 20:00 Zurich time; otherwise nightly as today. If no reliable source exists, use a config list of session dates and record that.

**Change log for official data** (needed for notifications and public subscriptions)
- Global table (not workspace-scoped, it holds only public data), e.g. `official_changes`: subject (official affair or official vote), kind (status, title, texts, new result, new Behandlung …), old and new value, detected at.
- Written by the importers and the nightly sync whenever a tracked field changes. Today these changes overwrite silently.
- Show it on the Geschäft page as «Verlauf (offizielle Daten)».

**Resultat without Geschäft**
- New entry point on the Geschäfte list: «Resultat importieren». The user pastes a reference (as today in the result form).
- Preview step: the Resultat, and if the Geschäft isn't in the workspace yet, the note «Das Geschäft 25.059 wird ebenfalls importiert». Confirm imports both in one transaction, or neither.
- PDF links carry no Geschäft number and vote numbers aren't unique: show the matching candidates to choose from, or ask for the Geschäft number.
- Reuse the existing finder and importers; don't duplicate parsing.

Tests: reuse window, forced refresh, change detection per kind, no timestamp leak in workspace props, both import paths, ambiguous references, rollback on failure.

**Stop 3 – Zu testen:** import the same Geschäft in two workspaces and confirm only one API call (log); import a Resultat whose Geschäft is new; change a fixture's status and run the sync to see the Verlauf.

---

## Phase 4 – Seat history and Resultate in all views
**Check first:** how seat changes reach the data. Today `MemberSync::syncSeats` clears `council_memberships.seat_number` and sets it anew each night, so there is no history. Find out whether the OData seat entities carry dates or only the current state, and how the Gaillard/Molina swap (NR seats 105/127, see D-049) appears. Record the result.

**Seat history**
- Table `seat_assignments` (person, council, seat number, valid from, valid to). The nightly sync closes the open row and opens a new one when a seat changes; unchanged seats are not touched. Make the seat sync transactional.
- Initial rows: valid from the membership start, flagged as backfilled (history starts with this release).
- A helper returns seats for a council on a given day. Scenarios use the roster day; Resultate use the vote date.
- Filament: seat history per person (read-only).

**Resultate in all views**
- Today a Resultat is only a list (`ResultView`). Offer the same views as a vote: list, by Fraktion, by Kanton, by Kommission (memberships active on the vote date), seating chart (seats on the vote date).
- Map official decisions (yes, no, abstention, not voted, excused, president) to the existing view components. Build the view components so they need no workspace context: the public pages in Phase 13 reuse them.
- Shared mapping tests in Vitest and Pest.

**Stop 4 – Zu testen:** open a Resultat in every view; swap two seats in a fixture, run the sync, and see the old Resultat keep the old seats while the current count shows the new ones.

---

## Phase 5 – Comments about a Ratsmitglied, text documents, briefing
**Diskussion of a Geschäft**
- Optional field «Betrifft Ratsmitglied» in the composer (searchable, members of both councils). With a person selected: Notiz or Kontaktprotokoll (date, channel); if the Geschäft has Entscheide, an optional resulting Haltung with a choice of Entscheid. The server side largely exists (`StoresAffairComments` accepts subject «person»).
- Filter the Diskussion by Ratsmitglied. The entry also appears on the person page and in the member detail dialog, as today.

**Text documents**
- New document kind «Text» in `affair_documents`: rich text in the Tiptap editor used for comments, extended with headings, tables and links. Store Tiptap JSON.
- Version history: every save creates a version (author, time); view and restore old versions. Optimistic locking: if someone else saved in between, show a conflict message instead of overwriting. No live co-editing.
- Download as Markdown.
- One text document per Geschäft can be pinned as **Briefing**; it appears on the Geschäft's overview. Migrate each non-empty `affairs.summary` into a pinned document titled «Briefing» (keep the column until Phase 15, then drop it).
- Guests: same rule as today's documents.

**Stop 5 – Zu testen:** log a contact from the Diskussion with a resulting Haltung; filter by person; write, edit, restore and pin a document; provoke a save conflict in two windows.

---

## Phase 6 – Interessenbindungen
- **Check:** which OData entity holds Interessenbindungen and its fields. Sync them nightly into a global table and show them on the person page and, shortened, in the member detail dialog, with the source.
- Link to the person's Lobbywatch profile. **Check** whether Lobbywatch's API (`cms.lobbywatch.ch/data/interface/v1/json/table/parlamentarier/…`) gives an ID that matches our people (e.g. the parlament.ch biography ID); store the mapping in the nightly sync, fall back to a search link. Show **no** Lobbywatch data in this release (licence not yet cleared).

**Stop 6 – Zu testen:** person page and detail dialog for a member with many ties; Lobbywatch link.

---

## Phase 7 – Entscheid: types and status (councils only)
**Goal:** generalise the vote into an Entscheid without Kommissionen yet.
- Keep `Vote`/`votes`. Add `type` (`abstimmung`, `antrag`) and `status` (`geplant`, `eingereicht`, `entschieden`, `zurueckgezogen`; existing votes: `entschieden` if they have a result, else `geplant`). The existing `kind` stays («what is decided»).
- An Antrag has an optional author (Ratsmitglied), a text (rich text) and a submission date.
- Prepare the decider: nullable `committee_id` next to `council` (validated: the Kommission belongs to that council). Not usable in the UI until Phase 9.
- UI and Handbuch: «Abstimmung» becomes «Entscheid» wherever the generic thing is meant; «Abstimmung» stays as the type name. Routes stay.
- Status filter and badges in the Geschäft overview.

**Stop 7 – Zu testen:** create an Antrag in the NR, count it, mark it «zurückgezogen»; check existing votes still work and read naturally.

---

## Phase 8 – Kreise, agreements, terms of use
**Kreise**
- Workspace setting «Kommissionsarbeit» (off by default, owners only).
- Tables for Kreise, their members and their Kommissionen. Owners create, rename and delete Kreise, add members and tick Kommissionen (one, several, all).
- A member's access applies only once they have accepted the current Kommissions-Vereinbarung **and** enabled two-factor login (extend the existing owner 2FA enforcement). The Kreis list shows each member's status.
- When an owner adds themselves to a Kreis, the other members are notified (e-mail, link only).
- Audit-logged.

**Agreements**
- Versioned texts (stored in the repo, e.g. Markdown under `resources/agreements/`), acceptances per user with version and time.
- **Nutzungsbedingungen:** every user at first login and after each new version.
- **Kommissions-Vereinbarung:** before first access to Kommission content. Five short statements to confirm, then three practical cases (multiple choice) that must all be answered correctly; a wrong answer shows the explanation and the question again. New version → reconfirm.
- Draft both texts from this plan's rules and mark them clearly «Entwurf – rechtliche Prüfung ausstehend». Example case: «Eine Nationalrätin erzählt Ihnen, wie X in der Kommission gestimmt hat. Was erfassen Sie?» (correct: nothing about X's vote).

**Stop 8 – Zu testen:** enable the setting, create a Kreis, add a member without 2FA and see the status; go through the agreement including a wrong answer; bump the version and reconfirm; accept the terms as a new user.

---

## Phase 9 – Kommissions-Entscheide: visibility first
Build the protection before the features.
- A central visibility scope for Kommission content (rules above), applied to votes, scenarios, assessments, assessment events, results, comments and every query that lists them. Anything created in a Kommission context stores the Entscheid's ID and inherits its visibility (e.g. a contact log written from the member dialog of a Kommissions-Entscheid).
- Go through every place in rule 2 and exclude Kommission content: `CommentFeed`, `PersonHints`, `ScenarioSourceSearch`, person page, dashboard, mention mails, audit properties.
- Creating an Entscheid: decider «Kommission» offers only Kommissionen of the user's Kreise, and only if the workspace setting is on. A lock badge shows «Sichtbar für Kreis …».
- Reminder line in every composer inside Kommission content: «Nur eigene Einschätzungen – nichts aus der Sitzung.»
- Tests: a dataset of every route and every listing × (member not in a Kreis, owner not in a Kreis, Kreis member without agreement, without 2FA, guest, other workspace) → no access, nothing listed.

**Stop 9 – Zu testen:** create a Kommissions-Entscheid, then check as a non-member that it is absent everywhere (Geschäft, Diskussion, person page, dashboard, search, mails).

---

## Phase 10 – Kommissions-Entscheide: roster, count, result
- Roster: members of the Kommission on the roster day (from synced `committee_memberships`). Substitutes per Entscheid: «X wird vertreten durch Y». **Check** the rules in GRN Art. 18 and the GRS and record them (in the NR the Fraktion names a substitute for one sitting; no substitutes in the GPK and investigation committees).
- Count: Kommission chairs vote and break ties (GRN Art. 16 Abs. 3). **Check** the SR rule (GRS) and record it. Add the mode to `TallyCalculator`, `resources/js/lib/tally.ts`, the shared vectors in `tests/Fixtures/tally/` and `docs/tally.md`. **Check** whether the synced memberships mark the chair; otherwise let the user pick the chair per Entscheid.
- Views: list, by Fraktion, by Kanton. No seating chart.
- Result: only the official totals (yes, no, abstentions) and accepted/rejected. No field for individual votes. Entering the result freezes the scenarios, as for council results.
- Print view (see Phase 12) must already respect visibility when it arrives.

**Stop 10 – Zu testen:** count a WBK-N Antrag with a substitute and a tie broken by the chair; enter a result.

---

## Phase 11 – Notifications
- Per user and workspace preferences (profile → Benachrichtigungen):
  - immediately: mentions (on by default, as today), replies to my comments (on by default);
  - daily digest (opt-in, 07:00 Zurich time, only sent if there is something): status changes and new Resultate of the workspace's Geschäfte (from `official_changes`), new comments on Ratsmitglieder I'm Pat\*in of, new comments on Geschäfte I choose to follow.
- **In-app bell:** database notifications with unread count, list, mark as read; broadcast with Reverb if simple.
- **E-mail content:** include what changed and the comment text (rendered safely from Tiptap JSON). **Link only** for contact logs and all Kommission content. Subject lines neutral (e.g. «Votometer: Neue Erwähnung»). Every e-mail has a signed link to the preferences.
- Guests receive no notifications.
- Handbuch: replace the «Keine Inhalte in E-Mails» box in `kommentare.md`, new page on notifications, update `datenschutz.md`.

**Stop 11 – Zu testen:** set preferences, trigger a mention, a reply, a contact log mention (link only) and a status change; run the digest command; use the bell.

---

## Phase 12 – Tasks, «Meine Gespräche», print view
**Tasks** (small on purpose: no boards, projects, subtasks or recurrence)
- Fields: title, optional text, assignee (workspace member), optional due date, done, optional link to a Geschäft, an Entscheid or a Ratsmitglied (or both a person and an Entscheid). Tasks linked to Kommission content follow its visibility.
- Create from the Geschäft, the Entscheid, the member dialog and the person page. Page «Aufgaben»: mine / all, open / done, overdue first.
- Due and overdue tasks go into the digest.

**«Meine Gespräche»**
- Page listing the Ratsmitglieder I'm Pat\*in of, across all Geschäfte: current Haltung per open Entscheid, last contact (latest contact log), next Entscheid date, open tasks. Sorted by urgency (next Entscheid soon and Haltung not firm first).

**Print view per Entscheid**
- Print-styled page (A4): headline count for a chosen scenario, members by Fraktion with Haltung, Pat\*in and last contact, the open and leaning members highlighted. No comment content. Kommission Entscheide print a confidentiality footer.

**Stop 12 – Zu testen:** create and complete tasks from several places; check «Meine Gespräche» ordering; print an Entscheid (browser print preview).

---

## Phase 13 – Public pages and subscriptions
- Routes outside the workspace area, e.g. `/geschaeft/21.426` and `/geschaeft/21.426/resultat/{id}`, linked from the landing page with a lookup field.
- Separate controllers and presenters (e.g. `App\Http\Controllers\Public`) that read **only** official tables. Add a Pest architecture test that fails if that namespace uses any workspace model, and a test that the rendered props contain no workspace data.
- **Any** Geschäft can be looked up: if it isn't stored, load it on demand (with the 24-hour reuse). Otherwise the existence of a page would reveal that a workspace tracks it. Rate limits per IP and globally; show a loading state if the import is queued.
- Content: title, status, texts, official Verlauf, list of Resultate; each Resultat in all views from Phase 4. Note the source and «© ParlCH» for portraits as elsewhere.
- **Subscriptions:** e-mail field per Geschäft, double opt-in, store only the address and the Geschäft, unsubscribe link in every e-mail, honeypot and rate limits (no captcha). Notifications from `official_changes`.
- **Public member pages:** a list of today's Ratsmitglieder (search, filter by council, parl group, canton) and one page per member, e.g. `/ratsmitglied/{person}`, with council, canton, parl group, party and committees, the **official voting behaviour** (Resultate, each with the member's decision and a link to the public Resultat page) and the **Interessenbindungen** from Phase 6 (register and Lobbywatch, with the same source and licence lines, D-100). Same rules as the Geschäft pages: official tables only, covered by the architecture test, no workspace data in the props. **Check:** which votes to list. They must not depend on what workspaces have imported, or the page would reveal what they track: either all votes of the current legislature (OData `Voting` for the NR, OpenParlData for the SR; check the volume) or loaded on demand like the Geschäft pages. Link from the public Resultat views to the member pages.
- A short call to action about Votometer. Indexing allowed; page title and description set.
- Datenschutz section for public subscriptions.

**Stop 13 – Zu testen:** open a public page logged out for a tracked and an untracked Geschäft; switch result views; open a member from a Resultat, check their votes and Interessenbindungen with the sources; subscribe, confirm, receive a change mail, unsubscribe.

---

## Phase 14 – Trash, workspace export and deletion
**Trash**
- Page «Papierkorb» per workspace: deleted Geschäfte, Entscheide, scenarios and Resultate; restore (owners and editors), restoring a Geschäft restores what was deleted with it. Final deletion after 30 days by a scheduled job; owners can delete earlier (confirmation).

**Export**
- Owners start an export (queued): ZIP with JSON and CSV per entity, uploaded files, text documents as Markdown and JSON. Kommission content is **excluded**; say so on the page. Signed download link valid 24 hours, sent link-only. Audit-logged.

**Deletion**
- Owners delete a workspace after typing its name and confirming with two-factor login. The workspace is locked for 7 days (super admins can restore it in Filament), then deleted for good, including files, guests, invitations, Kreise and tasks. The audit log keeps a minimal entry. The Datenschutz page states that backups keep data until they rotate.

**Stop 14 – Zu testen:** delete and restore a Geschäft; export a workspace and open the ZIP; delete a workspace, restore it in Filament, delete it again and run the purge job.

---

## Phase 15 – Operations and release
- **Off-site backups:** extend `votometer:backup` to upload the encrypted backup to S3-compatible storage (config via `.env`), with retention, and add `votometer:backup:verify` that downloads and test-restores the latest backup into a temporary database. Update `docs/deploy.md`. I provide the bucket.
- Drop `affairs.summary`.
- Review the whole Handbuch for the new terms and features, `datenschutz.md`, `fragen.md`, the agreement and terms texts (still marked as drafts until I confirm the legal review).
- `CHANGELOG.md` entry, version `1.0.0`, `docs/PLAN.md` updated.
- A full regression «Zu testen» list across all phases.

**Stop 15** – I run the regression list, finish the legal review and tag `v1.0.0`.

---

## Backlog (not in v1.0.0)
- One contact log about several Ratsmitglieder (a comment has one subject today).
- Lobbywatch data (ties, Zutrittsberechtigte) once the licence is cleared with Lobbywatch.
- Session programme import.
- French interface.
- Global search.
- Kreise for whole Geschäfte, not only Kommissionen.
