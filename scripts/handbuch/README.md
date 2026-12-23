# Handbuch screenshots

The pictures in `handbuch/bilder/` come from example data, never from a real workspace (D-066). `HandbuchDemoSeeder` loads the recorded parliament fixtures into a separate database `handbuch` and gives every member of parliament an invented name, so no stance in the Handbuch belongs to a real person. The seeder refuses to run against any other database.

## 1. Example data

```sh
# once: create the database
ddev exec -s db "psql -U db -d postgres -c 'CREATE DATABASE handbuch'"

# (re)fill it
ddev exec "DB_DATABASE=handbuch QUEUE_CONNECTION=sync MAIL_MAILER=log BROADCAST_CONNECTION=log php artisan migrate:fresh --force --seed --seeder=HandbuchDemoSeeder"
ddev npm run build
```

Users (password `handbuch`): Lea Brunner (editor, used for the screenshots), Marco Keller (owner), Sara Meier (editor), Jonas Frei (viewer), all `@example.ch`. Lea and Marco have two-factor sign-in with fixed secrets (`TOTP` in the seeder); the script computes the codes itself.

Besides the counts, the seeder fills what the newer pages show: a Kreis with three members in different states, a Kommissions-Entscheid, a text document, tasks, a mention, a trashed Geschäft and scenario, a finished export, and invented Interessenbindungen. It deletes the register and Lobbywatch entries the member sync loaded, since they belong to real people.

## 2. Serve the app against that database

On the host (PHP 8.4+ with `pdo_pgsql`), with the port of DDEV's database from `ddev describe`:

```sh
env PHP_CLI_SERVER_WORKERS=4 APP_URL=http://127.0.0.1:8123 DB_HOST=127.0.0.1 DB_PORT=<db port> DB_DATABASE=handbuch \
    CACHE_STORE=array QUEUE_CONNECTION=sync BROADCAST_CONNECTION=log SESSION_DRIVER=file \
    MAIL_MAILER=log VOTOMETER_REQUIRE_2FA=false \
    php artisan serve --host=127.0.0.1 --port=8123
```

## 3. Take the screenshots

`playwright-core` is not a project dependency; install it anywhere outside the project. It drives the installed Google Chrome, so no browser download is needed.

```sh
npm install --prefix /tmp/pw playwright-core
PLAYWRIGHT_CORE=/tmp/pw/node_modules/playwright-core/index.mjs node scripts/handbuch/screenshots.mjs          # all
PLAYWRIGHT_CORE=/tmp/pw/node_modules/playwright-core/index.mjs node scripts/handbuch/screenshots.mjs details  # one
```

The step `landingpage` takes the pictures for the landing page and the README (`resources/images/welcome/`), for desktop and phone. It converts them to WebP with `cwebp` (`brew install webp`). The step `linkvorschau` makes the picture for link previews (`public/og-image.png`).

Each step waits at most 5 seconds, so a changed selector fails fast (page loads 20 seconds; the server needs several workers, or the first loads time out). Run single shots after UI changes and look at the result before committing it.
