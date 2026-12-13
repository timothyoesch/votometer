#!/usr/bin/env node
// Builds the seat-map skeletons (D-017) from the official seating plans:
//   node scripts/seat-maps/extract.mjs            # downloads both PDFs
//   node scripts/seat-maps/extract.mjs NR.pdf SR.pdf
//
// Each seat in the PDF is a portrait with the seat number and canton printed
// below it («35 ZG», often split into single glyphs). The
// skeleton keeps only the seat positions; who sits where comes from the
// nightly SeatOrganisationNr/Sr sync. Output: resources/seat-maps/{nr,sr}.json.

import { readFileSync, writeFileSync } from 'node:fs';
import * as pdfjs from 'pdfjs-dist/legacy/build/pdf.mjs';

const PLANS = {
    nr: {
        url: 'https://www.parlament.ch/centers/documents/de/NRSaal_P_09_12_2026.pdf',
        seats: 200,
    },
    sr: {
        url: 'https://www.parlament.ch/centers/documents/de/SRSaal_P_09_12_2026.pdf',
        seats: null,
    },
};
const CANTONS =
    'ZH BE LU UR SZ OW NW GL ZG FR SO BS BL SH AR AI SG GR AG TG TI VD VS NE GE JU'.split(
        ' ',
    );

const round = (n) => Math.round(n * 10) / 10;
// Distance from the seat label to the centre of the portrait above it, in pt.
const OFFSET = 14;
// Minimum distance between two seat centres, in pt.
const MIN_DISTANCE = 12;

async function load(source) {
    const data = source.startsWith('http')
        ? new Uint8Array(
              await (
                  await fetch(source, {
                      headers: { 'User-Agent': 'Votometer seat-map extractor' },
                  })
              ).arrayBuffer(),
          )
        : new Uint8Array(readFileSync(source));

    return pdfjs.getDocument({ data, isEvalSupported: false, verbosity: 0 })
        .promise;
}

/**
 * Seat labels: digits followed by a canton code, e.g. «35 ZG». The PDF often
 * splits them into single glyphs or mixed items («3» «4 N» «E»), so items are
 * split into characters and read in drawing order; consecutive characters
 * must be close to each other.
 */
async function labels(page) {
    const chars = [];
    for (const item of (await page.getTextContent()).items) {
        const [a, b, , , x, y] = item.transform;
        const angle = Math.atan2(b, a);
        for (const char of item.str) {
            if (char.trim() !== '') chars.push({ char, x, y, angle });
        }
    }

    const close = (a, b, limit) => Math.hypot(a.x - b.x, a.y - b.y) < limit;
    const isDigit = (c) => c >= '0' && c <= '9';
    const isUpper = (c) => c >= 'A' && c <= 'Z';
    const result = [];

    for (let k = 0; k < chars.length; k++) {
        if (
            !isDigit(chars[k].char) ||
            (k > 0 &&
                isDigit(chars[k - 1].char) &&
                close(chars[k - 1], chars[k], 8))
        )
            continue;

        let j = k;
        let digits = '';
        while (
            j < chars.length &&
            isDigit(chars[j].char) &&
            (j === k || close(chars[j - 1], chars[j], 8))
        )
            digits += chars[j++].char;

        let letters = '';
        while (
            j < chars.length &&
            letters.length < 2 &&
            isUpper(chars[j].char) &&
            close(chars[j - 1], chars[j], 12)
        )
            letters += chars[j++].char;

        const next = chars[j];
        const endsWord =
            next === undefined ||
            !(next.char >= 'a' && next.char <= 'z') ||
            !close(chars[j - 1], next, 12);

        if (digits.length <= 3 && CANTONS.includes(letters) && endsWord) {
            // Anchor: the middle of the label (first digit to last letter).
            const last = chars[j - 1];
            result.push({
                seat: Number(digits),
                canton: letters,
                x: (chars[k].x + last.x) / 2,
                y: (chars[k].y + last.y) / 2,
                angle: chars[k].angle,
            });
        }
    }

    return result;
}

async function extract(key, source) {
    const plan = PLANS[key];
    const page = await (await load(source)).getPage(1);
    const { width, height } = page.getViewport({ scale: 1 });
    const found = await labels(page);

    // The portrait images are clipped and larger than what is visible, so
    // their centres are unreliable. The printed labels sit regularly below
    // each portrait: the seat is placed a fixed distance "above" its label
    // (perpendicular to the text direction).
    const seats = found.map((label) => {
        const up = label.angle + Math.PI / 2;

        return {
            seat: label.seat,
            canton: label.canton,
            // SVG coordinates: origin top left, y downwards.
            x: round(label.x + Math.cos(up) * OFFSET),
            y: round(height - (label.y + Math.sin(up) * OFFSET)),
            rotation: round((-label.angle * 180) / Math.PI),
        };
    });
    console.log(`${key}: ${seats.length} seats`);

    validate(key, seats, plan);
    seats.sort((a, b) => a.seat - b.seat);

    return {
        source: plan.url,
        date: '2026-12-09',
        note: 'Generated by scripts/seat-maps/extract.mjs. Positions only; occupants come from SeatOrganisationNr/Sr.',
        viewBox: [0, 0, round(width), round(height)],
        seats,
    };
}

function validate(key, seats, plan) {
    const numbers = seats.map((seat) => seat.seat);
    if (new Set(numbers).size !== numbers.length)
        throw new Error(`${key}: duplicate seat numbers`);

    if (plan.seats !== null) {
        const expected = Array.from({ length: plan.seats }, (_, i) => i + 1);
        const missing = expected.filter((n) => !numbers.includes(n));
        if (missing.length || numbers.length !== plan.seats)
            throw new Error(
                `${key}: expected seats 1–${plan.seats}, missing ${missing.join(', ')}`,
            );
    }

    for (const a of seats) {
        for (const b of seats) {
            if (
                a.seat < b.seat &&
                Math.hypot(a.x - b.x, a.y - b.y) < MIN_DISTANCE
            ) {
                throw new Error(
                    `${key}: seats ${a.seat} and ${b.seat} overlap`,
                );
            }
        }
    }
}

const [nrSource = PLANS.nr.url, srSource = PLANS.sr.url] =
    process.argv.slice(2);

for (const [key, source] of [
    ['nr', nrSource],
    ['sr', srSource],
]) {
    const map = await extract(key, source);
    writeFileSync(
        `resources/seat-maps/${key}.json`,
        JSON.stringify(map, null, 2) + '\n',
    );
    console.log(
        `${key}: ${map.seats.length} seats → resources/seat-maps/${key}.json`,
    );
}
