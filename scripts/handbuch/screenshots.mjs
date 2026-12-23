// Screenshots for the Handbuch (D-066), taken from the example data of
// HandbuchDemoSeeder. See scripts/handbuch/README.md for how to run it.
//
//   node scripts/handbuch/screenshots.mjs [name …]
//
// Env: HANDBUCH_URL (default http://127.0.0.1:8123), PLAYWRIGHT_CORE (path to
// playwright-core's index.mjs, if it isn't installed where Node finds it).

import { execFileSync } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { mkdir, rm } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const { chromium } = await import(
    process.env.PLAYWRIGHT_CORE ?? 'playwright-core'
);

const BASE = process.env.HANDBUCH_URL ?? 'http://127.0.0.1:8123';
const OUT = join(
    dirname(fileURLToPath(import.meta.url)),
    '../../handbuch/bilder',
);
// Shared by the landing page and the README: WebP, for desktop and phone.
const WELCOME = join(OUT, '../../resources/images/welcome');
const WS = '/w/allianz-tierversuche-beispiel';
const only = process.argv.slice(2);

await mkdir(OUT, { recursive: true });
await mkdir(WELCOME, { recursive: true });

const browser = await chromium.launch({ channel: 'chrome' });
const context = await browser.newContext({
    viewport: { width: 1280, height: 800 },
    deviceScaleFactor: 2,
    locale: 'de-CH',
    timezoneId: 'Europe/Zurich',
    colorScheme: 'light',
});
const page = await context.newPage();
// Fail fast: a wrong selector should not wait 30 s.
page.setDefaultTimeout(5000);
// Pages may take longer to load than a selector to appear.
page.setDefaultNavigationTimeout(20000);

// Two-factor secrets of HandbuchDemoSeeder::TOTP (base32).
const TOTP = {
    'lea.brunner@example.ch': 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
    'marco.keller@example.ch': 'KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU',
};

/** The current six-digit code (RFC 6238, SHA-1, 30 s). */
function totp(secret) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';
    for (const char of secret) {
        bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
    }
    const key = Buffer.from(
        bits.match(/.{8}/g).map((byte) => parseInt(byte, 2)),
    );
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
    const hmac = createHmac('sha1', key).update(counter).digest();
    const offset = hmac[hmac.length - 1] & 0xf;
    const code = (hmac.readUInt32BE(offset) & 0x7fffffff) % 1000000;
    return String(code).padStart(6, '0');
}

async function login(email) {
    await context.clearCookies();
    await page.goto(`${BASE}/login`);
    await page.fill('#email', email);
    await page.fill('#password', 'handbuch');
    await page.click('[data-test=login-button]');
    if (TOTP[email]) {
        await page.waitForURL(/two-factor-challenge/);
        await page.waitForTimeout(300);
        await page.keyboard.type(totp(TOTP[email]));
        await page.locator('button[type=submit]').first().click();
    }
    await page.waitForURL(/\/w\//);
}

async function open(path) {
    await page.goto(BASE + path);
    await page.waitForLoadState('networkidle');
    if (
        path !== '/login' &&
        path !== '/' &&
        new URL(page.url()).pathname === '/login'
    ) {
        throw new Error(`${path} redirected to the login page`);
    }
}

async function settle() {
    await page.waitForTimeout(400);
}

/** Saves a screenshot: of the viewport, a clip, or one element. */
async function shot(name, target = {}) {
    const path = join(OUT, `${name}.png`);
    if (target.locator) {
        // Crop around the element: element screenshots wait for it to be "stable".
        const box = await target.locator.first().boundingBox();
        const pad = 12;
        await page.screenshot({
            path,
            clip: {
                x: box.x - pad,
                y: box.y - pad,
                width: box.width + 2 * pad,
                height: box.height + 2 * pad,
            },
        });
    } else {
        await page.screenshot({
            path,
            clip: target.clip,
            fullPage: target.fullPage ?? false,
        });
    }
    console.log(`✓ ${name}`);
}

/** Feature pictures for the landing page and the README (needs cwebp). */
async function welcomeShot(name) {
    await settle();
    const png = join(WELCOME, `${name}.png`);
    await page.screenshot({ path: png });
    execFileSync('cwebp', [
        '-quiet',
        '-q',
        '85',
        '-sharp_yuv',
        png,
        '-o',
        join(WELCOME, `${name}.webp`),
    ]);
    await rm(png);
    console.log(`✓ welcome/${name}`);
}

/** Scrolls so that the element is just below the top edge. */
async function scrollTo(selector) {
    await page
        .locator(selector)
        .first()
        .evaluate((el) =>
            window.scrollBy(0, el.getBoundingClientRect().top - 12),
        );
}

/** Opens a vote of the affair page by its title (a click is lost on phones). */
async function openVote(title) {
    const href = await page
        .locator('[data-test=open-vote]', { hasText: title })
        .first()
        .getAttribute('href');
    await open(new URL(href, BASE).pathname);
}

async function firstAffair() {
    await open(`${WS}/affairs`);
    const href = await page
        .locator('a[href*="/affairs/"]')
        .filter({ hasText: '3R-Forschung' })
        .first()
        .getAttribute('href');
    return new URL(href, BASE).pathname;
}

async function nrVote(affair) {
    await open(affair);
    // The first vote of the affair (NR); not «Abstimmung erfassen» or «bearbeiten».
    const hrefs = await page
        .locator('a[href*="/votes/"]')
        .evaluateAll((links) => links.map((a) => a.getAttribute('href')));
    const href = hrefs.find(
        (h) => !/\/(create|edit)$/.test(new URL(h, BASE).pathname),
    );
    return new URL(href, BASE).pathname;
}

// A member with a contact log, a general note and a Gotte in the example data
// (HandbuchDemoSeeder is seeded, so the invented names stay the same).
const EXAMPLE_MEMBER = 'Weber Alex';

/** Opens the details dialog of a member on the vote page (list view). */
async function openMember(name) {
    await page.locator('[data-test=view-list]').click();
    await page
        .locator('tr', { hasText: name })
        .first()
        .locator('[data-test=cycle]')
        .click({ button: 'right' });
    await page.getByRole('dialog').waitFor();
    await settle();
}

const shots = {
    async anmelden() {
        await context.clearCookies();
        await open('/login');
        await shot('anmelden');
    },

    async startseite() {
        await context.clearCookies();
        await open('/');
        // The seats in the example fill up first.
        await page.waitForTimeout(2000);
        await shot('startseite');
    },

    /** The picture in link previews (Open Graph), public/og-image.png. */
    async linkvorschau() {
        await context.clearCookies();
        await page.setViewportSize({ width: 1200, height: 630 });
        await open('/');
        await page.evaluate(() => {
            const logo = document.querySelector('header svg').outerHTML;
            const seats = document.querySelector('figure svg').outerHTML;
            const glow = (at, colour) =>
                `radial-gradient(700px 480px at ${at}, ${colour}, transparent)`;
            document.body.innerHTML = `
                <style>
                    .og * { animation: none !important }
                    .og > div > svg { width: 84px; height: 84px }
                    .og figure svg { width: 600px; display: block }
                </style>
                <div class="og" style="width:1200px;height:630px;display:flex;align-items:center;gap:40px;padding:0 60px;background:${glow('0% 0%', 'rgb(16 185 129 / 22%)')},${glow('100% 0%', 'rgb(244 63 94 / 17%)')},#fff;color:#171717">
                    <div style="flex:1">
                        ${logo}
                        <p style="font-size:68px;font-weight:600;letter-spacing:-0.03em;line-height:1.1;margin-top:12px">Votometer</p>
                        <p style="font-size:34px;line-height:1.3;margin-top:20px;color:#525252">Gemeinsame Stimmenzählung für die Bundes&shy;versammlung</p>
                    </div>
                    <figure>${seats}</figure>
                </div>`;
        });
        await settle();
        await page.screenshot({
            path: join(OUT, '../../public/og-image.png'),
            scale: 'css',
        });
        console.log('✓ public/og-image.png');
        await page.setViewportSize({ width: 1280, height: 800 });
    },

    async uebersicht() {
        await open(WS);
        await shot('uebersicht');
    },

    async mitglieder() {
        await open(`${WS}/members`);
        await shot('mitglieder', { fullPage: true });
    },

    async importieren() {
        await open(`${WS}/affairs/create`);
        await page.getByPlaceholder('z. B. 21.426').fill('21.426');
        await shot('geschaeft-importieren', {
            clip: { x: 256, y: 0, width: 1024, height: 240 },
        });
    },

    async geschaefte() {
        await open(`${WS}/affairs`);
        await shot('geschaefte-liste');
    },

    async geschaeft() {
        const affair = await firstAffair();
        await open(affair);
        await shot('geschaeft-uebersicht');
        await page.getByRole('tab', { name: /Texte/ }).click();
        await settle();
        await shot('geschaeft-texte');
        await page.getByRole('tab', { name: /Details/ }).click();
        await settle();
        await shot('geschaeft-details');
    },

    async gaeste() {
        await open(await firstAffair());
        await page.locator('[data-test=tab-guests]').click();
        await settle();
        await shot('gaeste');
        await page.locator('[data-test=new-invite-link]').click();
        await page.getByRole('dialog').waitFor();
        await page.fill('#link-label', 'Büro Nationalrätin Muster');
        await settle();
        await shot('einladungslink');
    },

    async labelPicker() {
        const affair = await firstAffair();
        await open(affair);
        await page.locator('[data-test=label-picker]').first().click();
        await settle();
        await shot('label-picker', {
            clip: { x: 256, y: 60, width: 760, height: 420 },
        });
    },

    async labels() {
        await open(`${WS}/labels`);
        await page.locator('[data-test=label-color]').first().click();
        await settle();
        await shot('labels');
    },

    async abstimmungErfassen() {
        const affair = await firstAffair();
        await open(`${affair}/votes/create`);
        await shot('abstimmung-erfassen', { fullPage: true });
    },

    async abstimmung() {
        const vote = await nrVote(await firstAffair());
        await open(vote);
        await shot('abstimmung');
        await shot('zaehlung', {
            locator: page.locator('[data-test=tally-headline]'),
        });

        for (const [view, name] of [
            ['groups', 'ansicht-fraktionen'],
            ['stance', 'ansicht-haltung'],
            ['cantons', 'ansicht-kantone'],
            ['hemicycle', 'ansicht-sitzplan'],
        ]) {
            await page.locator(`[data-test=view-${view}]`).click();
            await settle();
            await page.evaluate(() => window.scrollTo(0, 420));
            await settle();
            await shot(name);
            await page.evaluate(() => window.scrollTo(0, 0));
        }
    },

    async auswahl() {
        const vote = await nrVote(await firstAffair());
        await open(`${vote}`);
        await page.locator('[data-test=view-list]').click();
        const boxes = page.locator(
            'table input[type=checkbox], table [role=checkbox]',
        );
        for (const i of [1, 2, 4]) {
            await boxes.nth(i).click();
        }
        await settle();
        await page.evaluate(() => window.scrollTo(0, 420));
        await settle();
        await shot('auswahl');
    },

    async fraktionslinie() {
        const vote = await nrVote(await firstAffair());
        await open(vote);
        await page.getByText('Filter und Auswahl').click();
        await page
            .getByRole('button', { name: 'Fraktionslinie anwenden' })
            .click();
        // The Fraktion is a searchable select (D-091).
        await page.locator('#l-group').click();
        await page.keyboard.type('M-E');
        await page
            .locator('[data-slot=searchable-select-option]', { hasText: 'M-E' })
            .first()
            .click();
        await page.selectOption('#l-stance', 'lean_yes');
        await settle();
        await shot('fraktionslinie');
    },

    async details() {
        const vote = await nrVote(await firstAffair());
        await open(vote);
        await openMember(EXAMPLE_MEMBER);
        await shot('details');
        // The lower half: Pat*in and the contact log.
        await page
            .getByRole('dialog')
            .evaluate((d) => (d.scrollTop = d.scrollHeight));
        await settle();
        await shot('details-kontakte');
    },

    async szenarien() {
        const vote = await nrVote(await firstAffair());
        await open(vote);
        await page.locator('[data-test=scenario-actions]').click();
        await settle();
        await shot('szenario-menue', {
            clip: { x: 256, y: 160, width: 1024, height: 420 },
        });
        await page.keyboard.press('Escape');
        await page.locator('[data-test=scenario-actions]').click();
        await page.locator('[data-test=new-scenario]').click();
        await page.waitForURL(/scenarios\/create/);
        await page.fill('#sc-name', 'Wie beim Eintreten');
        await page
            .locator('[data-test=sources] label', { hasText: 'Resultat' })
            .click();
        await settle();
        await shot('szenario-neu', { fullPage: true });
        await open(vote);
        await page.locator('[data-test=compare]').click();
        await page.locator('[data-test=comparison]').waitFor();
        await settle();
        await shot('szenario-vergleich');
        await page.goto(page.url().split('?')[0]);
        await page.locator('[data-test=scenario-list]').waitFor();
        await settle();
        await shot('szenarien-liste', {
            clip: { x: 256, y: 0, width: 1024, height: 420 },
        });
    },

    async diskussion() {
        const vote = await nrVote(await firstAffair());
        await open(`${vote}#diskussion`);
        await page.locator('[data-test=discussion-panel]').waitFor();
        await settle();
        await shot('diskussion');
    },

    async kontakt() {
        const vote = await nrVote(await firstAffair());
        await open(vote);
        await openMember(EXAMPLE_MEMBER);
        const dialog = page.getByRole('dialog');
        await dialog.locator('[data-test=open-composer]').first().click();
        await dialog.locator('[data-test=kind-contact]').click();
        await settle();
        await dialog.evaluate((d) => (d.scrollTop = d.scrollHeight));
        await settle();
        await shot('kontaktprotokoll');
    },

    async resultat() {
        await open(await firstAffair());
        await openVote('Eintreten');
        await page.locator('[data-test=result-panel]').waitFor();
        await settle();
        await shot('resultat');
        await open(await firstAffair());
        await page.locator('[data-test=new-result]').click();
        await page.locator('[data-test=reference]').waitFor();
        await settle();
        await shot('resultat-hinzufuegen', {
            clip: { x: 256, y: 72, width: 1012, height: 370 },
        });
    },

    async ratsmitglieder() {
        await open(`${WS}/people`);
        await shot('ratsmitglieder');
        await page.getByPlaceholder('Name oder Partei').fill('Weber');
        await settle();
        await page
            .getByRole('link', { name: new RegExp(EXAMPLE_MEMBER) })
            .first()
            .click();
        await page.waitForURL(/\/people\/\d+/);
        await page.waitForLoadState('networkidle');
        await settle();
        await shot('person');
    },

    // --- v1.0 ------------------------------------------------------------

    async textdokument() {
        const affair = await firstAffair();
        await open(`${affair}?tab=dokumente`);
        const href = await page
            .locator('a[href*="/documents/"]', { hasText: 'Argumentarium' })
            .first()
            .getAttribute('href');
        await open(new URL(href, BASE).pathname);
        await page.locator('[data-test=edit-document]').click();
        await page.locator('[data-test=document-editor]').waitFor();
        await settle();
        await shot('textdokument');
    },

    async druckansicht() {
        const vote = await nrVote(await firstAffair());
        await open(`${vote}/print`);
        await settle();
        await shot('druckansicht');
    },

    async kommissionsEntscheid() {
        await open(await firstAffair());
        await openVote('Vorberatung');
        await page.locator('[data-test=committee-panel]').waitFor();
        await settle();
        await shot('kommissions-entscheid');
    },

    async kreise() {
        await login('marco.keller@example.ch');
        await open(`${WS}/circles`);
        await settle();
        await shot('kreise');
        await open(`${WS}/daten`);
        await settle();
        await shot('daten', { fullPage: true });
        await login('lea.brunner@example.ch');
    },

    async aufgaben() {
        await open(`${WS}/tasks`);
        await settle();
        await shot('aufgaben');
        await open(`${WS}/gespraeche`);
        await settle();
        await shot('meine-gespraeche');
    },

    async benachrichtigungen() {
        await open(WS);
        await page.locator('[data-test=bell]').click();
        await page.locator('[data-test=bell-item]').first().waitFor();
        await settle();
        await shot('glocke', {
            clip: { x: 760, y: 0, width: 520, height: 360 },
        });
        await page.keyboard.press('Escape');
        await open('/settings/notifications');
        await settle();
        await shot('benachrichtigungen');
    },

    async papierkorb() {
        await open(`${WS}/papierkorb`);
        await settle();
        await shot('papierkorb');
    },

    async interessen() {
        await open(`${WS}/people`);
        await page.getByPlaceholder('Name oder Partei').fill('Weber');
        await settle();
        const href = await page
            .getByRole('link', { name: new RegExp(EXAMPLE_MEMBER) })
            .first()
            .getAttribute('href');
        await open(`${new URL(href, BASE).pathname}?tab=interessen`);
        await settle();
        await shot('interessenbindungen');
    },

    async oeffentlich() {
        await context.clearCookies();
        await open('/geschaeft');
        await settle();
        await shot('oeffentlich-suche');
        await open('/geschaeft/21.426');
        // Loaded on demand the first time; the page refreshes itself.
        await page.waitForTimeout(3000);
        await shot('oeffentlich-geschaeft');
        await login('lea.brunner@example.ch');
    },

    async landingpage() {
        const affair = await firstAffair();
        const vote = await nrVote(affair);
        for (const [device, width, height] of [
            ['desktop', 1100, 688],
            ['phone', 390, 620],
        ]) {
            await page.setViewportSize({ width, height });
            // More room for the content: only the icons of the sidebar.
            await context.addCookies([
                { name: 'sidebar_state', value: 'false', url: BASE },
            ]);

            await open(vote);
            await scrollTo('[data-test=tally-headline]');
            await welcomeShot(`count-${device}`);

            await page.locator('[data-test=view-hemicycle]').click();
            await scrollTo('[data-test=view-hemicycle]');
            await welcomeShot(`seats-${device}`);

            await open(vote);
            await openMember(EXAMPLE_MEMBER);
            await page
                .getByRole('dialog')
                .evaluate((d) => (d.scrollTop = d.scrollHeight));
            await welcomeShot(`contacts-${device}`);

            await open(vote);
            await page.locator('[data-test=compare]').click();
            await page.locator('[data-test=comparison]').waitFor();
            await scrollTo('[data-test=scenario-list] tbody');
            await welcomeShot(`scenarios-${device}`);

            await open(affair);
            await openVote('Eintreten');
            await page.locator('[data-test=result-panel]').waitFor();
            await scrollTo('[data-test=result-panel]');
            await welcomeShot(`result-${device}`);

            await open(affair);
            await page.locator('[data-test=tab-guests]').click();
            await scrollTo('[data-test=tab-guests]');
            await welcomeShot(`guests-${device}`);
        }
        await context.clearCookies({ name: 'sidebar_state' });
        await page.setViewportSize({ width: 1280, height: 800 });
    },
};

// Signed-in pages first; the public pages sign out, so they come last.
const GUEST = ['anmelden', 'startseite', 'linkvorschau'];
const order = [
    ...Object.keys(shots).filter((n) => !GUEST.includes(n)),
    ...GUEST,
];

await login('lea.brunner@example.ch');

for (const name of order) {
    if (only.length > 0 && !only.includes(name)) {
        continue;
    }
    try {
        await shots[name]();
    } catch (error) {
        console.error(`✗ ${name}: ${error.message.split('\n')[0]}`);
    }
}

await browser.close();
