# Votometer

Votometer gives a coalition of lobbyists, NGOs and members of parliament a shared, live estimate of how each upcoming vote in the Swiss Federal Assembly will go, and of who still needs to be worked on.

The product plan is in [PLAN.md](PLAN.md); the build order is in [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).

> Status: Phase 1 (users, workspaces, admin). No parliament data yet.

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

| Command                    | What it runs                                              |
| -------------------------- | --------------------------------------------------------- |
| `ddev composer test`       | «ß» check, Pint, Larastan (level 7), Pest (on PostgreSQL) |
| `ddev npm run check`       | Lint (oxlint) and formatting (oxfmt) via Vite+            |
| `ddev npm run types:check` | `vue-tsc`                                                 |
| `ddev npm run build`       | Production build (also generates Wayfinder route helpers) |

CI ([.github/workflows/ci.yml](.github/workflows/ci.yml)) runs all of these on every push to `main` and on every pull request.

Tests never call the parliament API. They use recorded payloads in [tests/Fixtures/](tests/Fixtures/) and `Http::preventStrayRequests()` is on for every test.

## Language and wording

The UI is German only (Swiss Standard German, formal «Sie», «ss» instead of «ß»). Every string goes through translations:

- Laravel: [lang/de/](lang/de/) and [lang/de.json](lang/de.json)
- Vue: [resources/js/locales/de.json](resources/js/locales/de.json), used via `$t()` in templates and `t` from `@/i18n` in scripts
- Dates, times and numbers: [resources/js/composables/useFormat.ts](resources/js/composables/useFormat.ts) (`11.12.2026`, `14:30`, `1’234`)

`scripts/check-eszett.sh` fails the build if «ß» appears in any user-facing text.

### Gender-inclusive language

Person nouns use the gender asterisk (Gendersternchen): «Inhaber\*in», «Benutzer\*innen», «Administrator\*innen», «eine\*n Inhaber\*in», «die\*der einzige …». Not «Inhaber/in», «Inhaber:in», «InhaberIn» or paired forms like «Inhaberinnen und Inhaber». Where it reads more naturally, use a neutral word instead («Person», «Mitglied», «Team»).

The asterisk is markup in Markdown: escape it there (`Inhaber\*in`), for example in this README, `docs/` and the Handbuch. PHP and JSON translation strings need no escaping. Text taken over unchanged from the parliament API (e.g. «Präsident/in») stays as it is.

## Documentation

- [docs/parliament-api.md](docs/parliament-api.md) – what the parliament APIs provide, their quirks, and how they map to our tables
- [docs/decisions.md](docs/decisions.md) – decision records, including open questions

## Licence

[MIT](LICENSE)
