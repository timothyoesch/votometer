<?php

return [

    /*
    | Workspace owners and super admins must confirm two-factor authentication
    | before they can use the app or the admin panel (PLAN.md §8).
    */
    'require_two_factor' => (bool) env('VOTOMETER_REQUIRE_2FA', true),

    /*
    | Nutzungsbedingungen and Kommissions-Vereinbarung (D-102). They are part
    | of the repository; tests point this elsewhere to raise a version.
    */
    'agreements_path' => resource_path('agreements'),

    /*
    | Content Security Policy (App\Http\Middleware\SecurityHeaders, D-068).
    */
    'csp' => (bool) env('VOTOMETER_CSP', true),

    /*
    | Gotenberg turns finished HTML into PDFs (App\Pdf\Gotenberg, D-099, D-108).
    | Without a URL, PDF downloads are off and browser printing remains.
    */
    'gotenberg' => [
        'url' => env('GOTENBERG_URL'),
        'timeout' => (int) env('GOTENBERG_TIMEOUT', 60),
    ],

    /*
    | Where the browser connects to Reverb (App\Support\ReverbClient). Without
    | a host the app's own host is used. The VITE_REVERB_* fallbacks keep
    | older local .env files working.
    */
    'reverb_client' => [
        'key' => env('REVERB_APP_KEY'),
        'host' => env('REVERB_PUBLIC_HOST', env('VITE_REVERB_HOST')),
        'port' => env('REVERB_PUBLIC_PORT', env('VITE_REVERB_PORT', 443)),
        'scheme' => env('REVERB_PUBLIC_SCHEME', env('VITE_REVERB_SCHEME', 'https')),
    ],

    /*
    | Nightly encrypted backups of the database and the uploaded files
    | (App\Console\Commands\BackupCommand, docs/deploy.md).
    */
    'backup' => [
        'path' => env('BACKUP_PATH', storage_path('backups')),
        'passphrase' => env('BACKUP_PASSPHRASE'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    ],

    /*
    | Auth guards whose users count as actors (see App\Contracts\Actor).
    | «guest»: people who joined through an invite link (App\Guests).
    */
    'actor_guards' => ['web', 'guest'],

    /*
    | Parliament data (PLAN.md §5, docs/parliament-api.md).
    */
    'parliament' => [
        'odata_url' => env('PARLIAMENT_ODATA_URL', 'https://ws.parlament.ch/odata.svc'),
        'openparldata_url' => env('OPENPARLDATA_URL', 'https://api.openparldata.ch/v1'),
        'portrait_url' => env('PARLIAMENT_PORTRAIT_URL', 'https://www.parlament.ch/sitecollectionimages/profil/portrait-260/{id}.jpg'),
        // Biography with the register of interests (D-100); {id} is the person number.
        'biography_url' => 'https://www.parlament.ch/de/biografie/name/{id}',
        // Lobbywatch (D-100): only the ID mapping is synced, no data is shown.
        'lobbywatch' => [
            'api_url' => env('LOBBYWATCH_API_URL', 'https://cms.lobbywatch.ch/data/interface/v1/json'),
            'profile_url' => 'https://daten.lobbywatch.ch/de/parlamentarier/{id}',
            'search_url' => 'https://daten.lobbywatch.ch/de/search?term={term}',
        ],
        'user_agent' => env('PARLIAMENT_USER_AGENT', 'Votometer'),
        // The first request of a session can take 16 s (spike, 11.12.2026).
        'timeout' => (int) env('PARLIAMENT_TIMEOUT', 60),
        'retries' => 3,
        // Official data synced this recently is reused, not fetched again
        // (D-094). «Aus Curia Vista aktualisieren» and the sync always fetch.
        'reuse_hours' => (int) env('PARLIAMENT_REUSE_HOURS', 24),
        // On session days, tracked affairs and new results are synced every
        // two hours in this window, Europe/Zurich (D-094).
        'session_sync_hours' => [8, 20],
        // Pause between portrait downloads, in milliseconds (be polite).
        'portrait_delay_ms' => (int) env('PARLIAMENT_PORTRAIT_DELAY_MS', 250),
        // Super admins get a mail when a sync runs longer (D-113); jobs are
        // stopped after job_timeout seconds (SyncJob).
        'slow_sync_minutes' => (int) env('PARLIAMENT_SLOW_SYNC_MINUTES', 15),
        'job_timeout' => 1800,
        // Queue for the sync jobs; tests run them synchronously.
        'queue_connection' => env('PARLIAMENT_QUEUE_CONNECTION', 'redis-long'),
        'queue' => 'sync',
        // Nominal chamber sizes (BV Art. 149, 150).
        'council_sizes' => ['NR' => 200, 'SR' => 46],
        // Cantons with one SR seat (BV Art. 150 Abs. 2).
        'half_cantons' => ['OW', 'NW', 'BS', 'BL', 'AR', 'AI'],
        // Language of the canton, for members without a known language (D-048).
        // Bilingual cantons (BE, FR, VS) and GR are left out on purpose.
        'canton_languages' => [
            'de' => ['ZH', 'LU', 'UR', 'SZ', 'OW', 'NW', 'GL', 'ZG', 'SO', 'BS', 'BL', 'SH', 'AR', 'AI', 'SG', 'AG', 'TG'],
            'fr' => ['VD', 'NE', 'GE', 'JU'],
            'it' => ['TI'],
        ],
        // Look back this many days when explaining vacancies.
        'vacancy_lookback_days' => 400,
    ],

];
