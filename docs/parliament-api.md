# Parliament API – findings from the Phase-0 spike

Spike date: **11.12.2026**. Everything below was checked against the live services on that day. Sample payloads are saved as test fixtures (see [Fixtures](#10-fixtures)); tests never call the live APIs.

## 1. Sources

| Source                       | Base URL                             | Use                                                                                                               |
| ---------------------------- | ------------------------------------ | ----------------------------------------------------------------------------------------------------------------- |
| Parliament OData (primary)   | `https://ws.parlament.ch/odata.svc/` | Members, memberships, parl groups, parties, cantons, committees, businesses, bills, topics, **Nationalrat** votes |
| OpenParlData.ch (complement) | `https://api.openparldata.ch/v1/`    | **Ständerat** votes per member (not in OData), portrait mirror                                                    |

OpenParlData licence: CC BY 4.0, attribution «Quelle: OpenParlData.ch».

Lobbywatch.ch (Phase 6, see [§11](#11-lobbywatch-phase-6-22122026)): `https://cms.lobbywatch.ch/de/data/interface/v1/json/`, licence CC BY-SA 4.0. OpenAPI spec: [`docs/api/lobbywatch-dataif-openapi.json`](api/lobbywatch-dataif-openapi.json).

## 2. OData: protocol and quirks

- **OData v2** (`DataServiceVersion 1.0`, `MaxDataServiceVersion 2.0`). JSON via `$format=json`. `$filter`, `$select`, `$orderby`, `$top`, `$skip` and `$inlinecount=allpages` work.
- **Every entity exists once per language.** The key is composite: `(ID, Language)`. Always filter `Language eq 'DE'`, fetch `'FR'` separately for French names and titles.
- **Two response shapes.** Sometimes `{"d": {"results": [...], "__count": "253", "__next": "..."}}`, sometimes a bare list `{"d": [...]}` (seen for `Canton` and for queries with `$orderby` + `$top`). The client must accept both.
- **Paging:** the server returns at most **1’000 rows** per response and adds `d.__next` with a `$skiptoken`. Follow `__next` until it is missing. `__count` comes as a string.
- **Dates** use the Microsoft JSON format `/Date(1734681934159)/` = milliseconds since epoch, UTC. `*WithTimezone` variants look like `/Date(1734681934160+0060)/` (offset in minutes). Parse the epoch part and ignore the offset.
- **Text fields** can have trailing whitespace (e.g. the title of 21.426). Trim on import.
- **Duplicates:** `RelatedBusiness` returned the same related business twice for 21.426. Deduplicate.
- **Latency:** most queries answer in under 1 s, but the first query of a session took **16 s**. Use a 60 s timeout and retries with backoff.
- Navigation properties come back as `{"__deferred": {"uri": ...}}`. We don't use `$expand`; we query entity sets directly. Fixtures have the `__deferred` entries removed.

## 3. Council codes

`MemberCouncil.Council`:

| Code | Abbreviation | Meaning                                         | Use        |
| ---- | ------------ | ----------------------------------------------- | ---------- |
| 1    | `NR`         | Nationalrat                                     | yes        |
| 2    | `SR`         | Ständerat                                       | yes        |
| 99   | `BR`         | Bundesrat (7 entries)                           | **ignore** |
| 98   | `''`         | Bundeskanzler\*in (1 entry, empty abbreviation) | **ignore** |

Filter on `Council eq 1 or Council eq 2`. `Active eq true` alone returns 253 rows, not 246.

## 4. Spike questions answered

### 4.1 Current roster with dates

- `MemberCouncil` has one row per person with the **current** state only (`Active`, `Council`, `Canton*`, `ParlGroup*`, `Party*`, `DateJoining`, `DateLeaving`). Good for "who is in office now", not for history.
- **`MemberCouncilHistory`** has one row per person **per mandate period** (key is a GUID). Example Werner Salzmann (4172): NR 30.11.2015–01.12.2019, SR 02.12.2019–03.12.2023, SR 04.12.2023–open. Each row carries the parl group and party of that period. 6’760 rows in total. **→ source for `council_memberships`.**
- **`MemberParlGroupHistory`** and **`MemberPartyHistory`** give dated parl group and party memberships (`DateJoining`/`DateLeaving`). **→ sources for `parl_group_memberships` and `party_memberships`.**
- Identifiers: `PersonNumber` (e.g. 4172) is the stable person key used across `MemberCouncil`, `Voting`, `SeatOrganisation*`, `Rapporteur.MemberCouncilNumber`. `PersonIdCode` (e.g. 3092) is a second ID, needed for portraits. Store both on `people`.
- Count on 11.12.2026: **200 NR, 45 SR**. The SR seat for Ticino is vacant because Marco Chiesa was elected to the Bundesrat. Vacancies happen in both chambers (e.g. Alfred Heer, NR, died in office), so checks must not expect fixed counts; see D-018 in `docs/decisions.md`.

### 4.2 Seat numbers and the hemicycle

- `SeatOrganisationNr`: 200 rows, `SeatNumber` 1–200, all distinct, one per active NR member.
- `SeatOrganisationSr`: 45 rows, `SeatNumber` 1–47 with gaps (14 and 46 unused today).
- Seat numbers **alternate between parl groups** (e.g. NR 13–37 alternates Grüne/SVP). The numbering does not run block by block across sectors, so seat numbers alone don't give a position in the room.
- **Consequence:** seat numbers alone don't give a position. The official seating plans (PDF, with seat numbers) do; Phase 4 extracts seat maps from them (D-017).

### 4.3 How `Vote` / `Voting` link to `Business` / `Bill`

- `Vote.BusinessNumber` = `Business.ID` (e.g. `20210426`), also `Vote.BusinessShortNumber` = `"21.426"`.
- `Vote.BillNumber` (int, nullable) = `Bill.BillNumber` within that business. `Bill` has `BillNumber` 0 for the business itself (no bill type) and 1, 2, … for actual drafts (e.g. `1` = «Bundesgesetz»). Our `official_bills.number` = `"{BusinessShortNumber}-{BillNumber}"` for `BillNumber ≥ 1`.
- `Bill.BusinessNumber` = `Business.ID`. (`Bill.IdBusiness` is a GUID that does **not** match `Business.ID`; don't use it.)
- `Voting.IdVote` = `Vote.ID`. One `Voting` row per member, 200 per NR vote.
- `Vote` has **no council field**. It doesn't need one: **OData contains only Nationalrat votes.** Proof: Werner Salzmann's newest `Voting` row is from 27.09.2019, his last NR session; nothing since he moved to the SR.
- `RegistrationNumber` is the number in the Amtliches Bulletin («25.059/31147») and in the address of its PDF (`…/Abstimmung/52/out/vote_52_31147.pdf`). It is **not** `ID` and is only unique together with the affair: 886 numbers occur more than once (D-083).
- `Subject` and `MeaningYes` can contain line breaks, and French text in rows with `Language eq 'DE'`. The majority that was needed is not a field.
- Useful `Vote` fields: `ID`, `RegistrationNumber`, `IdSession`, `SessionName`, `Subject`, `MeaningYes`, `MeaningNo`, `VoteEnd`. 24’742 NR votes in total. Votes from today's session (Wintersession 2026) are already present.

### 4.4 `Voting.Decision` codes

| Code | `DecisionText` (DE)                        | Our `decision`                                            |
| ---- | ------------------------------------------ | --------------------------------------------------------- |
| 1    | Ja                                         | `yes`                                                     |
| 2    | Nein                                       | `no`                                                      |
| 3    | Enthaltung                                 | `abstain`                                                 |
| 4    | Anwesend                                   | `present` (rare, 126 rows overall; treat like not voting) |
| 5    | Hat nicht teilgenommen                     | `absent`                                                  |
| 6    | Entschuldigt gemäss Art. 57 Abs. 4         | `excused`                                                 |
| 7    | Die Präsidentin/der Präsident stimmt nicht | `president`                                               |
| 8    | Demissioniert                              | `resigned` (137 rows overall)                             |

No rows with code 9 or higher. PLAN §4.1 lists only `yes|no|abstain|absent|excused|president`; we add `present` and `resigned` (D-015).

### 4.5 Parl group colours

- `ParlGroup.ParlGroupColour` uses `0x0094EB`, and is **null for GL**.
- `Voting.ParlGroupColour` uses ARGB `#FF00BFFF`, and differs from the `ParlGroup` value (RL: `0x0094EB` vs `#FF00BFFF`).
- **→** Normalise to `#RRGGBB`. Take `ParlGroup.ParlGroupColour`; if null, take the colour from the latest `Voting` row; if still null, use a configured default. Editable in Filament.
- Active parl groups on 11.12.2026: RL (1), S (2), M-E (3), V (4), G (6), FRAKTIONSLOS (99), GL (137). `ParlGroupNumber` is the stable key; `ParlGroupCode` = abbreviation.

### 4.6 Portraits

- URL pattern: `https://www.parlament.ch/sitecollectionimages/profil/portrait-260/{PersonIdCode}.jpg` (**PersonIdCode**, not PersonNumber). About 47 KB per image. `profil/original/{PersonIdCode}.jpg` is ~7.7 MB, so don't use it. `portrait-120` returns 404.
- OpenParlData mirrors the images (`/v1/persons/{id}/person_images`).
- **Terms of use** ([Nutzungsbedingungen](https://www.parlament.ch/de/services/Seiten/Nutzungsbedingungen.aspx)): informative, non-commercial use; only cropping/resizing/compressing; visible credit «© ParlCH» required. See D-019.

### 4.7 Presiding member

- NR: the president's row has decision **7** «Die Präsidentin/der Präsident stimmt nicht» (1 of 200 rows).
- SR (OpenParlData): the president appears as `abstention_president`.
- So in **both** chambers the president does not vote in normal votes and is shown separately; they decide ties. The plan assumed the chambers differ, and the data doesn't support that.
- **Spending brake:** when the majority of all members is required (Art. 159 Abs. 3 BV: NR 101, SR 24), the president **votes too** (Art. 80 ParlG). See D-016.

### 4.8 Topics (`Tags`)

- 28 tags, identical IDs in DE and FR (e.g. `24` Finanzwesen / Finances, `36` Wissenschaft und Forschung / Science et recherche, `52` Umwelt / Environnement).
- `Business.Tags` = `"24|36|52"`, `Business.TagNames` = `"Finanzwesen|Wissenschaft und Forschung|Umwelt"`. Split on `|`.

### 4.9 Business 21.426 (acceptance example for Phase 3)

- `ID` 20210426, «Parlamentarische Initiative» (`Category` `IV`), submitted by «Christ Katja» on 18.03.2021, first council NR, department «Departement des Innern».
- Status «Beratung in Kommission des Nationalrates abgeschlossen».
- Topics: Finanzwesen, Wissenschaft und Forschung, Umwelt. ✔ matches PLAN §5.
- Bills: `0` (the business itself) and `1` «Bundesgesetz» (status «In Nationalrat geplant»).
- Rapporteurs: Christ (4252), Meier (4333), de Montmollin (4256), all on bill 1; `CommitteeNumber` is null.
- Related: petitions 21.2004 (listed twice) and 24.2014.
- Official votes: one NR vote (ID 33896, 20.12.2024, Fristverlängerung: 123 Ja, 63 Nein, 1 Enthaltung, 10 nicht teilgenommen, 2 entschuldigt, 1 Präsident).

## 5. OpenParlData: Ständerat votes

- `GET /v1/votings/?body_key=CHE&sort_by=-date` lists federal votes of **both** chambers. SR votes have `external_id` `Council_2_{n}`; their source is the SR's per-session XLSX on parlament.ch (`url_external`).
- `GET /v1/votings/{id}/votes` gives one row per member, e.g. `external_id` `Council_2_8755_4055` → the last part (`4055`) is the **PersonNumber**, so it maps onto our `people`.
- `vote` values: `yes`, `no`, `abstention`, `absent`, `absent_excused`, `abstention_president`. Anything else stops the import.
- **Lookup:** `/affairs/?body_key=CHE&external_id={Business.ID}` gives OpenParlData's affair ID, then `/affairs/{id}/votings`. The list contains both councils; `group_external_id` is `Council_1` (NR) or `Council_2` (SR).
- **Person:** the last part of a vote's `external_id` (`Council_2_8755_4055`) is the `PersonNumber`.
- **Number in the Bulletin:** `external_alternative_id`, e.g. `8620` for «25.059/8620». The PDF address is `…/AbstimmungSR/52/out/Abstimmung_52_8620.pdf`.
- **Times have no zone.** NR times are UTC (like OData `VoteEnd`), but SR times are Swiss local time: the earliest of 1'500 SR votes is 08:19, in summer and winter.
- `results_abstention` includes the president, so we count the rows ourselves.
- SR results appear the next morning.
- Rows appear the night after the vote (`created_at` 02:59 the next day), so SR results are not available "~90 min after the vote" like NR results.
- Example vote 119690 (Gesamtabstimmung, Voranschlag 2026 Nachtrag II, 08.12.2026): 41 Ja, 0 Nein, 1 Enthaltung, 4 abwesend = **46** rows, while OData lists 45 active SR members on 11.12.2026. Explained: the extra row is **Marco Chiesa** (4159, «Ja»), who was still a member on 08.12.2026. This is exactly why rosters must be built per date (`roster_date`), not from today's active list.
- Pagination: `offset`/`limit`, `meta.has_more`, `meta.next_page`.

## 6. Mapping to our tables (Phase 2)

| Our table                             | Source                                                | Key                                           |
| ------------------------------------- | ----------------------------------------------------- | --------------------------------------------- |
| `people`                              | `Person` (+ `MemberCouncil` for current state)        | `PersonNumber`, also store `PersonIdCode`     |
| `council_memberships`                 | `MemberCouncilHistory` where `Council` ∈ {1, 2}       | GUID `ID`                                     |
| `parl_group_memberships`              | `MemberParlGroupHistory`                              | GUID `ID`                                     |
| `party_memberships`                   | `MemberPartyHistory`                                  | GUID `ID`                                     |
| `parl_groups`                         | `ParlGroup` (DE + FR)                                 | `ParlGroupNumber`                             |
| `parties`                             | `Party` (DE + FR), 83 rows incl. historic             | `PartyNumber`                                 |
| `cantons`                             | `Canton` (DE + FR), 26 rows                           | `CantonNumber`                                |
| `committees`, `committee_memberships` | `Committee`, `MemberCommittee(History)`               | `CommitteeNumber`                             |
| seat numbers                          | `SeatOrganisationNr` / `SeatOrganisationSr`           | `PersonNumber`                                |
| `topics`                              | `Tags` (DE + FR)                                      | `ID`                                          |
| `official_affairs`                    | `Business` (DE + FR)                                  | `ID`                                          |
| `official_affair_topic`               | `Business.Tags` split on `\|`                         |                                               |
| `official_bills`                      | `Bill` with `BillNumber ≥ 1`                          | `Bill.ID` (GUID)                              |
| `official_affair_relations`           | `RelatedBusiness` (deduplicated)                      |                                               |
| `rapporteurs`                         | `Rapporteur` (`MemberCouncilNumber` = `PersonNumber`) | GUID `ID`                                     |
| `official_votes`                      | NR: `Vote`; SR: OpenParlData `votings`                | NR: `Vote.ID`; SR: OpenParlData `external_id` |
| `official_votings`                    | NR: `Voting`; SR: OpenParlData `votes`                |                                               |

## 7. Findings from Phase 2 (13.12.2026)

- **Dates are UTC midnight.** `/Date(1701648000000)/` = 04.12.2023 00:00 UTC. Read the epoch as a UTC date; no time zone conversion.
- **Future dates exist.** Announced resignations have a `DateLeaving` in the future, successors a `DateJoining` in the future. "Current" must be computed for a date (D-034).
- **`MemberCouncilHistory` repeats mandates.** One row per parl-group period inside a mandate, all with the same `ID` (753 extra rows out of 6’375). Deduplicate by `ID` (D-035). The other history entities have unique IDs.
- **Council presidents** are the presidents (function 2) of committee 1 «Büro Nationalrat» and 14 «Büro Ständerat» (D-033).
- **Colour of GL:** `ParlGroup` has none; the latest `Voting` row gives `#FFEE82EE` → `#EE82EE`. Query: `Voting?$filter=Language eq 'DE' and ParlGroupCode eq 'GL'&$orderby=IdVote desc&$top=1` (0.3 s, bare list shape).
- **`Person.NativeLanguage`** is empty for almost everyone (D-041).
- **Sizes:** `Person` 3’724, `MemberCouncilHistory` (NR+SR) 6’378, `MemberParlGroupHistory` 6’372, `MemberPartyHistory` 6’973, `MemberCommitteeHistory` 10’683, `Committee` 182, `ParlGroup` 31, `Party` 83. A full member sync takes about 25 s.
- `$top=0` is rejected; use `$top=1` with `$inlinecount=allpages` to count.
- Live check on 13.12.2026: **NR 200 / 200, SR 45 / 46** (vacant: TI, Marco Chiesa, left 09.12.2026), every member with canton, parl group, party and seat; 28 topics in DE and FR; 258 of 261 portraits available.

## 8. Findings from Phase 3 (13.12.2026)

- Business lookup by number: `Business?$filter=Language eq 'DE' and BusinessShortNumber eq '21.426'`; an unknown number returns an empty result (no 404).
- Bills, related affairs and rapporteurs are queried by `BusinessNumber eq {Business.ID}`.
- `Rapporteur.IdBill` matches `Bill.ID` (GUID) → `rapporteurs.official_bill_id`.
- The title of bill 1 of 21.426 is the affair title (the type «Bundesgesetz» is not in `Title`).
- `RelatedBusiness` carries title and type of the related affair, so they can be shown before it is imported.
- Live check: importing 21.426 gives type «Parlamentarische Initiative», status «Beratung in Kommission des Nationalrates abgeschlossen», topics Finanzwesen, Wissenschaft und Forschung, Umwelt, bill 21.426-1, related 21.2004 and 24.2014 (petitions), rapporteurs Christ, Meier, de Montmollin.

## 9. Findings from Phase 4 (13.12.2026)

- **OpenParlData languages:** `GET /v1/persons/?body_key=CHE&active=true` (1’789 active people of all bodies; federal members have a numeric `external_id` = `PersonNumber`). `language` is set for 127 of 245 current members (values `de`, `d`, `fr`, `it`), almost none in the SR. See D-048.
- **Seating plans** (`NRSaal_P_09_12_2026.pdf`, `SRSaal_P_09_12_2026.pdf`): one page each, text rotated with the seat, labels split into glyphs («3» «4 N» «E»). Seat labels are found in drawing order (digits, then a canton code). See D-049.

## 10. Fixtures

Recorded with `node scripts/fixtures/record-parliament.mjs` (calls the live API; tests never do). The Phase-2 files form a consistent "roster universe" of **12.12.2026**: everyone in the NR or SR on that day plus everyone who left in the 13 months before (incl. Marco Chiesa) with all their mandates. Long free-text fields (`Mandates`, `AdditionalActivity`, `AdditionalMandate`) and `__deferred` links are removed; everything else is unchanged.

`tests/Fixtures/parlament/` (OData):

- Reference data, DE and FR: `cantons-*` (bare-list shape), `parties-*`, `parl-groups-*`, `committees-*`, `tags-*`, `business-types-*`
- Roster universe, DE: `roster-member-council-history-de.json`, `roster-persons-de.json`, `roster-member-parl-group-history-de.json`, `roster-member-party-history-de.json`, `roster-member-committee-history-de.json`, `seat-organisation-{nr,sr}-de.json`, `voting-colour-gl-de.json`
- `portrait.jpg`: a generated 4×4 grey image (no real portrait in the repository)
- Affairs (`affairs` section, 13.12.2026): `business-21.426-{de,fr}.json`, `bills-21.426-{de,fr}.json`, `rapporteurs-21.426-de.json`, `related-business-21.426-de.json`, `business-unknown-de.json` (empty result)
- From the Phase-0 spike (recorded by hand, 11.12.2026): `votes-21.426-de.json`, `votings-vote-33896-de.json`, `member-council-active-de.json` (253 rows incl. BR and Bundeskanzler), `parl-groups-active-{de,fr}.json`, `member-council-history-4172-de.json`, `member-parl-group-history-4172-de.json`, `member-party-history-4172-de.json`, `person-page-1-de.json` (3 rows of a 1’000-row page, with `__count` and `__next`).

`tests/Fixtures/openparldata/`: `voting-119690.json`, `votes-of-voting-119690.json` (SR Gesamtabstimmung, 46 rows), `persons-active-che.json` (active federal members, trimmed to the fields we use; recorder section `openparldata`).

Interessenbindungen (Phase 6 of v1.0.0, recorded by hand on 22.12.2026): `parlament/person-interests-de.json` (all 45 `PersonInterest` rows of Graf 806, Jositsch 3891 and Christ 4252, `Persons` links removed). `tests/Fixtures/lobbywatch/`: `parlamentarier-ids.json` (4 mappings), `interessenbindungen.json` (Jositsch's 80 current ties, 6 each of Christ and Graf, 2 ended ones), `zutrittsberechtigte.json` (all badge-holder rows of Jositsch and Christ, former ones included), each with the sync's `select_fields`.

Recorder section `results` (Phase 6): the affairs 26.042 and 21.426 with their votings, the contested SR vote 119688 (28 Ja, 11 Nein), and `parlament/former-*-de.json`: the five NR members who voted on 33896 but left the council before the roster fixtures begin.

## 11. Lobbywatch (Phase 6, 22.12.2026)

- **OData `PersonInterest`** holds the parliament's register of interests: one row per tie and language, today's ties only (no end date). Fields used: `InterestName`, `InterestTypeText` (legal form), `OrganizationTypeText` (body), `FunctionInAgencyText`, `Paid`, `DateFrom`, `SortOrder`. `Agency` is «F» (977 rows) or «T» (23); «T» rows look like mandates for a public body, but the meaning is not documented. 1’999 DE rows, paged by 1’000. See D-100.
- **Lobbywatch dataIF** (spec above; the spec lists endpoints, not fields): responses are `{success, count, message, sql, source, build secs, data}`; `success: false` with `data: null` when nothing is found. `limit` defaults to 10, `limit=none` returns everything; `select_fields` trims the payload. Former members need `includeInactive=1` (permission required), so only published, current records come back.
- **Mapping:** `table/parlamentarier/flat/list?select_fields=id,parlament_biografie_id&limit=none` (512 rows, 65 KB). `parlament_biografie_id` is our `person_number`: 243 of 245 current members match; new members appear once Lobbywatch has entered them.
- **Ties:** `relation/interessenbindung_liste/flat/list?limit=none` returns all direct ties at once (17’492 rows, 2.7 MB, 0.6 s; 11’186 without `bis`). Per row: `organisation_name`, `rechtsform`, `art`, `funktion_im_gremium`, `von`/`bis`, `verguetung`, `wirksamkeit` (tief/mittel/hoch), `interessengruppe` and `interessengruppe_branche` (Lobbywatch's own classification), `quelle`. `relation/interessenbindung_liste_indirekt` adds indirect ties (`beziehung` = direkt/indirekt). Lobbywatch lists more than the official register (Jositsch: 80 vs. 18, incl. parliamentary groups).
- **Access badges:** `relation/zutrittsberechtigung_mit_mandaten/flat/list?filter_parlamentarier_id=…` lists the two badge holders per member (`zutrittsberechtigung_name`, `funktion`) with their mandates.
- **Profile URL:** `https://daten.lobbywatch.ch/de/parlamentarier/{id}`; search: `https://daten.lobbywatch.ch/de/search?term=…`.
