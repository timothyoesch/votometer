#!/usr/bin/env node
// Records the OData fixtures used by the Phase-2 sync tests.
//
// Calls the LIVE parliament API (only this script does; tests never do).
// Run from the repo root:  node scripts/fixtures/record-parliament.mjs [roster] [affairs] [openparldata] [results]
// (no argument records both). Recording "roster" moves the fixture day: the
// tests in tests/Feature/Parliament then need FakeParliament::FIXTURE_DAY updated.
//
// The fixtures form a small, consistent "roster universe": every person who is
// a member of the NR or SR today, plus everyone who left either council during
// the last 13 months (e.g. Marco Chiesa → Bundesrat) and their successors.
// Long free-text fields are removed to keep the files small; everything else
// is unchanged except for the `__deferred` navigation links.

import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const BASE = 'https://ws.parlament.ch/odata.svc';
const OUT = 'tests/Fixtures/parlament';
const USER_AGENT = 'Votometer fixture recorder';
const SINCE = Date.now() - 400 * 24 * 3600 * 1000;
const DROP = [
    'AdditionalActivity',
    'AdditionalMandate',
    'Mandates',
    '__metadata',
];

const ms = (value) => (value ? Number(/-?\d+/.exec(value)[0]) : null);

async function fetchAll(entity, filter) {
    let url = `${BASE}/${entity}?$filter=${encodeURIComponent(filter)}&$format=json`;
    const rows = [];
    let shape = null;

    while (url) {
        const response = await fetch(url, {
            headers: { 'User-Agent': USER_AGENT },
        });
        if (!response.ok) throw new Error(`${response.status} for ${url}`);
        const { d } = await response.json();
        shape ??= Array.isArray(d) ? 'list' : 'results';
        const page = Array.isArray(d) ? d : d.results;
        rows.push(...page);
        url = Array.isArray(d) ? null : (d.__next ?? null);
        if (url && !url.includes('$format=json')) url += '&$format=json';
        process.stdout.write(`\r${entity}: ${rows.length}`);
    }

    process.stdout.write('\n');
    const result = rows.map(clean);
    result.shape = shape; // keep the server's response shape in the fixture
    return result;
}

function clean(row) {
    const result = {};
    for (const [key, value] of Object.entries(row)) {
        if (DROP.includes(key)) continue;
        if (value && typeof value === 'object' && '__deferred' in value)
            continue;
        result[key] = value;
    }
    return result;
}

function keep(rows, predicate) {
    const result = rows.filter(predicate);
    result.shape = rows.shape;
    return result;
}

function save(name, rows) {
    const list = [...rows];
    const body = rows.shape === 'list' ? { d: list } : { d: { results: list } };
    writeFileSync(join(OUT, name), JSON.stringify(body, null, 2) + '\n');
    console.log(`  → ${name} (${rows.length})`);
}

mkdirSync(OUT, { recursive: true });

const de = "Language eq 'DE'";
const fr = "Language eq 'FR'";

const sections = new Set(process.argv.slice(2));
const record = (name) => sections.size === 0 || sections.has(name);

if (record('roster')) {
    // Reference data (complete).
    for (const [entity, name] of [
        ['Canton', 'cantons'],
        ['Party', 'parties'],
        ['ParlGroup', 'parl-groups'],
        ['Committee', 'committees'],
        ['Tags', 'tags'],
        ['BusinessType', 'business-types'],
    ]) {
        save(`${name}-de.json`, await fetchAll(entity, de));
        save(`${name}-fr.json`, await fetchAll(entity, fr));
    }

    // Council memberships of the roster universe.
    const history = await fetchAll(
        'MemberCouncilHistory',
        `${de} and (Council eq 1 or Council eq 2)`,
    );
    const recent = history.filter(
        (row) => row.DateLeaving === null || ms(row.DateLeaving) >= SINCE,
    );
    const people = new Set(recent.map((row) => row.PersonNumber));
    // Keep all mandates of these people (e.g. NR → SR moves).
    save(
        'roster-member-council-history-de.json',
        keep(history, (row) => people.has(row.PersonNumber)),
    );

    const persons = await fetchAll('Person', de);
    save(
        'roster-persons-de.json',
        keep(persons, (row) => people.has(row.PersonNumber)),
    );

    const parlGroups = await fetchAll('MemberParlGroupHistory', de);
    save(
        'roster-member-parl-group-history-de.json',
        keep(parlGroups, (row) => people.has(row.PersonNumber)),
    );

    const parties = await fetchAll('MemberPartyHistory', de);
    save(
        'roster-member-party-history-de.json',
        keep(parties, (row) => people.has(row.PersonNumber)),
    );

    const committees = await fetchAll('MemberCommitteeHistory', de);
    save(
        'roster-member-committee-history-de.json',
        keep(
            committees,
            (row) =>
                people.has(row.PersonNumber) &&
                (row.DateLeaving === null || ms(row.DateLeaving) >= SINCE),
        ),
    );

    save(
        'seat-organisation-nr-de.json',
        await fetchAll('SeatOrganisationNr', de),
    );
    save(
        'seat-organisation-sr-de.json',
        await fetchAll('SeatOrganisationSr', de),
    );

    // Colour fallback for parl groups without ParlGroupColour (D-020): latest Voting row.
    const colour = await fetch(
        `${BASE}/Voting?$filter=${encodeURIComponent("Language eq 'DE' and ParlGroupCode eq 'GL'")}&$orderby=IdVote%20desc&$top=1&$select=IdVote,ParlGroupCode,ParlGroupColour&$format=json`,
        { headers: { 'User-Agent': USER_AGENT } },
    ).then((response) => response.json());
    const colourRows = colour.d.map(clean);
    colourRows.shape = 'list';
    save('voting-colour-gl-de.json', colourRows);
}

// Affairs for the Phase-3 import tests: business, bills, relations, rapporteurs.
const AFFAIRS = ['21.426'];

if (record('affairs')) {
    for (const shortNumber of AFFAIRS) {
        for (const [language, filter] of [
            ['de', de],
            ['fr', fr],
        ]) {
            const business = await fetchAll(
                'Business',
                `${filter} and BusinessShortNumber eq '${shortNumber}'`,
            );
            save(`business-${shortNumber}-${language}.json`, business);
            const id = business[0].ID;
            save(
                `bills-${shortNumber}-${language}.json`,
                await fetchAll('Bill', `${filter} and BusinessNumber eq ${id}`),
            );

            if (language === 'de') {
                save(
                    `related-business-${shortNumber}-de.json`,
                    await fetchAll(
                        'RelatedBusiness',
                        `${filter} and BusinessNumber eq ${id}`,
                    ),
                );
                save(
                    `rapporteurs-${shortNumber}-de.json`,
                    await fetchAll(
                        'Rapporteur',
                        `${filter} and BusinessNumber eq ${id}`,
                    ),
                );
            }
        }
    }

    // An unknown number: the service answers with an empty result.
    save(
        'business-unknown-de.json',
        await fetchAll('Business', `${de} and BusinessShortNumber eq '99.999'`),
    );
}

// OpenParlData: active federal members (numeric external_id = PersonNumber),
// trimmed to the fields we use (language, D-048).
if (record('openparldata')) {
    let url =
        'https://api.openparldata.ch/v1/persons/?body_key=CHE&active=true&limit=500';
    const people = [];

    while (url) {
        const response = await fetch(url, {
            headers: { 'User-Agent': USER_AGENT },
        });
        if (!response.ok) throw new Error(`${response.status} for ${url}`);
        const body = await response.json();
        people.push(...body.data);
        url = body.meta.has_more ? body.meta.next_page : null;
    }

    const federal = people
        .filter((person) => /^\d+$/.test(String(person.external_id)))
        .map(
            ({
                id,
                external_id,
                fullname,
                language,
                parliament_sector,
                active,
            }) => ({
                id,
                external_id,
                fullname,
                language,
                parliament_sector,
                active,
            }),
        );

    mkdirSync('tests/Fixtures/openparldata', { recursive: true });
    writeFileSync(
        'tests/Fixtures/openparldata/persons-active-che.json',
        JSON.stringify(
            {
                meta: {
                    offset: 0,
                    limit: federal.length,
                    total_records: federal.length,
                    has_more: false,
                    next_page: null,
                },
                data: federal,
            },
            null,
            2,
        ) + '\n',
    );
    console.log(`  → openparldata/persons-active-che.json (${federal.length})`);
}

// Official results (Phase 6). NR vote 33896 (21.426) itself was recorded by
// hand in Phase 0; this adds the members who voted then but left the council
// before the roster fixtures start, and the SR votes of 26.042.
if (record('results')) {
    const rowsOf = (name) => {
        const { d } = JSON.parse(readFileSync(join(OUT, name), 'utf8'));
        return Array.isArray(d) ? d : d.results;
    };
    const known = new Set(
        rowsOf('roster-persons-de.json').map((row) => row.PersonNumber),
    );
    const former = rowsOf('votings-vote-33896-de.json')
        .map((row) => row.PersonNumber)
        .filter((number) => !known.has(number));
    const people = former
        .map((number) => `PersonNumber eq ${number}`)
        .join(' or ');

    for (const [entity, name, extra] of [
        ['Person', 'former-persons', ''],
        [
            'MemberCouncilHistory',
            'former-member-council-history',
            ' and (Council eq 1 or Council eq 2)',
        ],
        ['MemberParlGroupHistory', 'former-member-parl-group-history', ''],
        ['MemberPartyHistory', 'former-member-party-history', ''],
    ]) {
        save(
            `${name}-de.json`,
            await fetchAll(entity, `${de} and (${people})${extra}`),
        );
    }

    const api = 'https://api.openparldata.ch/v1';
    for (const [path, name] of [
        ['affairs/?body_key=CHE&external_id=20260042', 'affair-26.042'],
        ['affairs/?body_key=CHE&external_id=20210426', 'affair-21.426'],
        ['affairs/280490/votings?limit=500', 'votings-of-affair-280490'],
        ['affairs/157733/votings?limit=500', 'votings-of-affair-157733'],
        // Contested: 28 yes, 11 no, 6 absent, 1 president.
        ['votings/119688/votes?limit=500', 'votes-of-voting-119688'],
    ]) {
        const response = await fetch(`${api}/${path}`, {
            headers: { 'User-Agent': USER_AGENT },
        });
        if (!response.ok) throw new Error(`${response.status} for ${path}`);
        const body = await response.json();
        writeFileSync(
            `tests/Fixtures/openparldata/${name}.json`,
            JSON.stringify(body, null, 2) + '\n',
        );
        console.log(`  → openparldata/${name}.json (${body.data.length})`);
    }
}
