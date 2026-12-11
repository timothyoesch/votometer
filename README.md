# Votometer

Votometer gives a coalition of lobbyists, NGOs and members of parliament a shared, live estimate of how each upcoming vote in the Swiss Federal Assembly will go, and of who still needs to be worked on.

The product plan is in [PLAN.md](PLAN.md); the build order is in [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).

> Status: Phase 0 (scaffold and API spike). Not usable yet.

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

## Documentation

- [docs/parliament-api.md](docs/parliament-api.md) – what the parliament APIs provide, their quirks, and how they map to our tables
- [docs/decisions.md](docs/decisions.md) – decision records, including open questions

## Licence

[MIT](LICENSE)
