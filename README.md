# Votometer

Votometer gives a coalition of lobbyists, NGOs and members of parliament a shared, live estimate of how each upcoming vote in the Swiss Federal Assembly will go, and of who still needs to be worked on.

> Status: `v0.1.1` adds guests, official results and scenario management; see [docs/deploy.md](docs/deploy.md) for installing and updating. Workspace export and deletion are in the backlog (D-070).

## Screenshots

The interface is in German. All pictures show example data: the names of the members are invented, and so are all stances and results.

|                                                                                                                                                                |                                                                                                                                                            |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| ![Vote count](resources/images/welcome/count-desktop.webp)<br>**Vote count** – The expected result, the votes still missing, and every member’s stance.        | ![Seating plan](resources/images/welcome/seats-desktop.webp)<br>**Seating plan** – The whole chamber, coloured by expected vote. A click changes a stance. |
| ![Contact log](resources/images/welcome/contacts-desktop.webp)<br>**Contact log** – Who talked to whom, and what came out of it.                               | ![Scenarios](resources/images/welcome/scenarios-desktop.webp)<br>**Scenarios** – Play through variants and compare up to four of them.                     |
| ![Official results](resources/images/welcome/result-desktop.webp)<br>**Official results** – After the vote: how accurate the count was, and who surprised you. | ![Guests](resources/images/welcome/guests-desktop.webp)<br>**Guests** – Invite people to a single affair with a link, without an account.                  |

## Stack

Laravel 13 · Vue 3 + Inertia + TypeScript · Tailwind 4 · PostgreSQL 17 · Redis · Pest · Larastan · Vite+ · DDEV. Details and reasons are in [docs/decisions.md](docs/decisions.md).

## Local setup

Requirements: [DDEV](https://ddev.com) and Docker.

```sh
ddev start                       # web, PostgreSQL 17 (incl. test DB "testing"), Redis
cp .env.example .env             # already set up for DDEV
ddev composer install
ddev npm ci
ddev artisan key:generate
ddev artisan migrate
ddev npm run build               # or: ddev npm run dev (hot reload)
ddev launch                      # opens https://votometer.ddev.site
```

With `ddev npm run dev`, the Vite dev server runs at `https://votometer.ddev.site:5173` and the app picks it up automatically.

E-mails go to Mailpit: `ddev mailpit`.

### First user

There is no public registration. Create the first account on the command line (the password is asked for hidden, never passed as an argument):

```sh
ddev artisan votometer:user:create --super-admin
ddev artisan votometer:user:create --name="…" --email="…" --send-reset-link   # e-mail a link instead
ddev artisan votometer:user:super-admin person@example.ch [--revoke]
```

Super admins manage users, organisations and workspaces at `/admin`. Everyone else joins by invitation from a workspace. Owners and super admins must set up two-factor authentication after their first login; for local development only, `VOTOMETER_REQUIRE_2FA=false` turns that off.

### Test bed

For manual testing, `votometer:testbed` sets up a fresh workspace «Testumgebung» with six users of every role (owners, editors, a viewer, a Kreis member with the Kommissions-Vereinbarung, a super admin), all with the password `votometer`. It prints the 2FA keys and recovery codes; add the keys to an authenticator app once, they stay the same. Each run starts over: it deletes the test users' workspaces and resets their accounts. It refuses to run in production.

```sh
ddev artisan votometer:testbed           # (re)create the safe state
ddev artisan votometer:testbed --codes   # also print the current 2FA codes
```

## Parliament data

Members of both councils (with dated memberships, seats and presidents), topics and portraits come from the parliament's OData service ([docs/parliament-api.md](docs/parliament-api.md)).

```sh
ddev artisan votometer:parliament:sync            # topics, members, portraits – runs now, prints the roster check
ddev artisan votometer:parliament:sync members    # or: topics, portraits, affairs (--force downloads all portraits again)
ddev artisan votometer:parliament:sync --queue    # hand it to the queue instead
```

- Run it once after installation; afterwards the scheduler syncs nightly (topics 02:30, members 02:45, tracked affairs 03:15, portraits Sundays 04:00). Locally the scheduler doesn't run by default: `ddev artisan schedule:work`.
- Queue jobs run in Horizon, started by DDEV as a daemon. Dashboard: `/horizon` (super admins).
- In `/admin` → «Parlamentsdaten»: members, parl groups (colours can be overridden), topics, and every sync run with its roster check (vacancies, announced changes). Syncs can be started there too.
- After each member sync, roster checks run without fixed member counts: vacancies (e.g. after an election to the Bundesrat) are reported, broken invariants mark the run as failed (D-018, D-037).
- Portraits are stored privately and served by the app; wherever they appear, the credit «© ParlCH» links to the original (D-019).
- Refreshing the test fixtures: `node scripts/fixtures/record-parliament.mjs [roster] [affairs]` (calls the live API).

## Affairs and votes

- **Geschäfte** (`/w/{slug}/affairs`): import by number (e.g. `21.426`: title, type, status, bills, topics, related affairs, rapporteurs) or enter by hand. Filters: topic, label, type, status, council, text.
- Imported affairs are refreshed every night and with «Aus Curia Vista aktualisieren»; the workspace's own summary, labels, documents and votes are never overwritten (D-042).
- **Labels** are the workspace's own, finer topics (e.g. «Tierschutz»).
- **Documents**: PDF upload (private, served only to members) or link.
- **Votes** per affair and council, with our position (Ja/Nein), the majority rule (simple or spending brake) and the roster day. The count itself comes in Phase 4.

## Vote count

Open a vote from its affair. One main scenario per vote holds the expected stance of every member on the roster day; the count follows the rules in [docs/tally.md](docs/tally.md).

- Views: list (default, keyboard: j/k, 1–7), parl groups, stance (drag & drop), cantons, seat plan.
- Several people can work on the same vote: changes appear for the others within about a second (Reverb), and the page shows who else is looking.
- Mass changes (selection, filter, «Fraktionslinie anwenden») can be undone.
- Scenarios: besides the main scenario, a vote can have variants (copy, empty or from parl-group lines). Scenarios can be compared, locked (unlock: whoever locked it, or an owner) and verified; a verification shows «veraltet» once a stance changes. The member dialog shows each member's history (D-053).
- Reverb runs as a DDEV daemon (`wss://votometer.ddev.site:8080`). Keys: `ddev artisan reverb:install` writes them into `.env`; see `.env.example`.
- Seat maps: `resources/seat-maps/{nr,sr}.json`, generated from the official seating plans with `node scripts/seat-maps/extract.mjs` (D-017, D-049).
- `ddev npm run test` runs Vitest (the same count vectors as Pest).

## Comments and contacts

- Comments (Tiptap, with @mentions) on affairs, votes, scenarios and members; contact logs about a member, optionally with the resulting stance for the vote (written into the main scenario).
- Which comments appear where follows the roll-up rule (D-056); the HTML is rendered by the server from the editor's JSON (D-055).
- Pat\*in per member in the member dialog; person page with timeline and hints from affairs with the same labels or topics (D-057).
- «Ratsmitglieder»: list of all current members; general notes about a member without an affair (D-058).

## Workspaces and roles

All coalition data lives in a workspace (URL `/w/{slug}`). Non-members get 404, also super admins.

| Role                    | Can                                                    |
| ----------------------- | ------------------------------------------------------ |
| Inhaber\*in (owner)     | everything, incl. renaming, roles and removing members |
| Bearbeiter\*in (editor) | edit content, invite editors and viewers               |
| Leser\*in (viewer)      | read                                                   |

A workspace always keeps at least one owner. Account, access and membership changes are written to the audit log (`/admin/activities`).

For workspace models in later phases: use the `BelongsToWorkspace` trait, bind child routes with `scopeBindings()`, and add every new route under `w/{workspace}` to the isolation test ([tests/Feature/Workspaces/WorkspaceIsolationTest.php](tests/Feature/Workspaces/WorkspaceIsolationTest.php)). That test fails if a route is missing from its list.

## Checks

| Command                    | What it runs                                                        |
| -------------------------- | ------------------------------------------------------------------- |
| `ddev composer test`       | «ß» check, Pint, Larastan (level 7), Pest (in parallel, PostgreSQL) |
| `ddev npm run check`       | Lint (oxlint) and formatting (oxfmt) via Vite+                      |
| `ddev npm run types:check` | `vue-tsc`                                                           |
| `ddev npm run build`       | Production build (also generates Wayfinder route helpers)           |
| `ddev npm run test`        | Vitest (count rules, shared vectors with Pest)                      |

CI ([.github/workflows/ci.yml](.github/workflows/ci.yml)) runs all of these on every push to `main` and on every pull request.

Parallel Pest needs `max_locks_per_transaction = 256` in the DDEV database ([.ddev/postgres/conf.d/votometer.conf](.ddev/postgres/conf.d/votometer.conf)); run `ddev restart` once after pulling it. For a readable single-process run: `ddev artisan test`.

Tests never call the parliament API. They use recorded payloads in [tests/Fixtures/](tests/Fixtures/) and `Http::preventStrayRequests()` is on for every test.

## Language and wording

The UI is German only (Swiss Standard German, informal «du» (D-110), «ss» instead of «ß»). Every string goes through translations:

- Laravel: [lang/de/](lang/de/) and [lang/de.json](lang/de.json)
- Vue: [resources/js/locales/de.json](resources/js/locales/de.json), used via `$t()` in templates and `t` from `@/i18n` in scripts
- Dates, times and numbers: [resources/js/composables/useFormat.ts](resources/js/composables/useFormat.ts) (`11.12.2026`, `14:30`, `1’234`)

`scripts/check-eszett.sh` fails the build if «ß» appears in any user-facing text.

### Gender-inclusive language

Person nouns use the gender asterisk (Gendersternchen): «Inhaber\*in», «Benutzer\*innen», «Administrator\*innen», «eine\*n Inhaber\*in», «die\*der einzige …». Not «Inhaber/in», «Inhaber:in», «InhaberIn» or paired forms like «Inhaberinnen und Inhaber». Where it reads more naturally, use a neutral word instead («Person», «Mitglied», «Team»).

The asterisk is markup in Markdown: escape it there (`Inhaber\*in`), for example in this README, `docs/` and the Handbuch. PHP and JSON translation strings need no escaping. Text taken over unchanged from the parliament API (e.g. «Präsident/in») stays as it is.

## Documentation

- [docs/deploy.md](docs/deploy.md) – production setup with Docker and Caddy: install, update, backup and restore, rollback
- [docs/parliament-api.md](docs/parliament-api.md) – what the parliament APIs provide, their quirks, and how they map to our tables
- [docs/decisions.md](docs/decisions.md) – decision records, including open questions
- [handbuch/](handbuch/) – the user handbook in German (VitePress), served by the app at `/handbuch/`. `ddev npm run handbuch:build` builds it into `public/handbuch`; `ddev npm run handbuch:dev` serves it with hot reload at `https://votometer.ddev.site:5175/handbuch/` (after `ddev restart`, for the new port). Its screenshots come from invented example data: [scripts/handbuch/README.md](scripts/handbuch/README.md).

## Licence

[MIT](LICENSE)
