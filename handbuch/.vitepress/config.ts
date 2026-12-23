import { defineConfig } from 'vitepress';

// The user handbook (Phase 8b, D-013, D-066). German only, served by the app
// at /handbuch/. No external requests: local search, bundled fonts.
export default defineConfig({
    lang: 'de-CH',
    title: 'Votometer',
    titleTemplate: ':title – Handbuch Votometer',
    description:
        'Handbuch für Votometer, die gemeinsame Stimmenzählung für die Bundesversammlung.',
    base: '/handbuch/',
    outDir: '../public/handbuch',
    cacheDir: './.vitepress/cache',
    cleanUrls: false,
    lastUpdated: false,
    head: [
        ['link', { rel: 'icon', href: '/favicon.svg', type: 'image/svg+xml' }],
    ],
    markdown: {
        image: { lazyLoading: true },
    },
    themeConfig: {
        logo: '/logo.svg',
        socialLinks: [
            {
                icon: 'github',
                link: 'https://github.com/timothyoesch/votometer',
            },
        ],
        siteTitle: 'Handbuch',
        sidebar: [
            {
                text: 'Erste Schritte',
                items: [
                    { text: 'Was ist Votometer?', link: '/' },
                    { text: 'Anmelden und Konto', link: '/anmelden' },
                    {
                        text: 'Arbeitsbereiche und Rollen',
                        link: '/arbeitsbereiche',
                    },
                ],
            },
            {
                text: 'Geschäfte',
                items: [
                    { text: 'Geschäft importieren', link: '/geschaefte' },
                    { text: 'Labels und Themen', link: '/labels' },
                ],
            },
            {
                text: 'Entscheide',
                items: [
                    { text: 'Entscheid erfassen', link: '/abstimmungen' },
                    { text: 'Einschätzungen erfassen', link: '/einschaetzen' },
                    { text: 'Ansichten', link: '/ansichten' },
                    { text: 'Szenarien', link: '/szenarien' },
                    { text: 'Offizielle Resultate', link: '/resultate' },
                    { text: 'Papierkorb', link: '/papierkorb' },
                ],
            },
            {
                text: 'Zusammenarbeiten',
                items: [
                    { text: 'Kommentare und Kontakte', link: '/kommentare' },
                    { text: 'Ratsmitglieder', link: '/ratsmitglieder' },
                    { text: 'Gäste einladen', link: '/gaeste' },
                    { text: 'Kreise und Kommissionsarbeit', link: '/kreise' },
                    { text: 'Aufgaben und Meine Gespräche', link: '/aufgaben' },
                    { text: 'Benachrichtigungen', link: '/benachrichtigungen' },
                ],
            },
            {
                text: 'Weiteres',
                items: [
                    { text: 'Öffentliche Seiten', link: '/oeffentlich' },
                    { text: 'Datenschutz', link: '/datenschutz' },
                    { text: 'Häufige Fragen', link: '/fragen' },
                ],
            },
        ],
        outline: { level: [2, 3], label: 'Auf dieser Seite' },
        docFooter: { prev: 'Vorherige Seite', next: 'Nächste Seite' },
        darkModeSwitchLabel: 'Darstellung',
        lightModeSwitchTitle: 'Zum hellen Modus wechseln',
        darkModeSwitchTitle: 'Zum dunklen Modus wechseln',
        sidebarMenuLabel: 'Menü',
        returnToTopLabel: 'Nach oben',
        langMenuLabel: 'Sprache',
        skipToContentLabel: 'Zum Inhalt springen',
        notFound: {
            title: 'Seite nicht gefunden',
            quote: 'Diese Seite gibt es im Handbuch nicht (mehr).',
            linkLabel: 'Zur Startseite des Handbuchs',
            linkText: 'Zur Startseite',
        },
        search: {
            provider: 'local',
            options: {
                translations: {
                    button: { buttonText: 'Suchen', buttonAriaLabel: 'Suchen' },
                    modal: {
                        displayDetails: 'Details anzeigen',
                        resetButtonTitle: 'Suche zurücksetzen',
                        backButtonTitle: 'Suche schliessen',
                        noResultsText: 'Keine Treffer für',
                        footer: {
                            selectText: 'auswählen',
                            selectKeyAriaLabel: 'Eingabetaste',
                            navigateText: 'navigieren',
                            navigateUpKeyAriaLabel: 'Pfeil nach oben',
                            navigateDownKeyAriaLabel: 'Pfeil nach unten',
                            closeText: 'schliessen',
                            closeKeyAriaLabel: 'Escape',
                        },
                    },
                },
            },
        },
    },
});
