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

### D-017 Seating chart from the official seating plans (Accepted)

Seat numbers don't encode a position in the room, but the Parlamentsdienste publish seating plans as PDF with seat numbers: [NR](https://www.parlament.ch/centers/documents/de/NRSaal_P_09_12_2026.pdf), [SR](https://www.parlament.ch/centers/documents/de/SRSaal_P_09_12_2026.pdf) (as of 09.12.2026). A quick probe showed both are **vector PDFs**: every seat is a placed portrait image, names are positioned text, and the NR plan prints «seat number + canton» as text (e.g. «20 AG»). The SR plan has only a few seat numbers as text, so SR seats are matched via the member names and `SeatOrganisationSr`.

Phase 4 therefore starts with a one-off extraction step that turns the PDFs into seat maps (`seat number → x, y, rotation`) stored as JSON in the repo; the hemicycle view draws from them. The generated layout by parl group stays as a fallback for seats missing from a map. Details: `IMPLEMENTATION_PLAN.md`, Phase 4. The PDFs themselves are not committed; the script downloads them.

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
