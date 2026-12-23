# Deployment

Votometer runs as one Docker image in several roles, next to Postgres and Redis, on a server where Caddy terminates TLS (PLAN.md §9, D-067). The image is based on [serversideup/php](https://serversideup.net/open-source/docker-php/) with FrankenPHP (D-081). The server holds no source code: only `docker-compose.yml`, `.env` and the Docker volumes.

```
Browser ──https──> Caddy (host) ──> 127.0.0.1:8000  web        FrankenPHP: app, Handbuch, /up
                                └─> 127.0.0.1:8001  reverb     WebSockets (/app/*)
                                                    horizon    queue workers
                                                    scheduler  syncs, digest, nightly backup
                                                    gotenberg  PDFs (internal network only)
                                                    postgres, redis
```

| Volume     | Contents                                                     |
| ---------- | ------------------------------------------------------------ |
| `postgres` | the database                                                 |
| `redis`    | queues and cache (append-only file)                          |
| `storage`  | `storage/app`: uploaded documents, portraits                 |
| `backups`  | encrypted nightly backups (`/backups` in the scheduler only) |

## Releasing a version

1. On `main`, with green CI, push a tag: `git tag v0.1.0 && git push origin v0.1.0`. Creating the release by hand on GitHub (with a new tag `v0.1.0`) works too, because it creates the tag.
2. The `release` workflow runs the full CI again, builds the image for `linux/amd64` and pushes it to GHCR as `ghcr.io/timothyoesch/votometer:0.1.0`, `:0.1` and `:latest`. Then it creates the GitHub release with generated notes, unless one already exists. It takes around 10 minutes; follow it under Actions.
3. **Only after the first release:** GitHub creates the package as private, even for a public repository. Make it public once: GitHub → your profile → Packages → `votometer` → Package settings → Change visibility → Public. Then servers can pull without logging in.

For an ARM server, set `platforms: linux/amd64,linux/arm64` in `.github/workflows/release.yml` (the build gets much slower).

## First install

You need Docker (25 or newer) with Compose and Caddy on the server, a domain pointing at it, and SMTP credentials from Mailgun.

**1. Check that the server can pull the image.**

```sh
docker pull ghcr.io/timothyoesch/votometer:0.1.2
```

If this says `denied` or `unauthorized`, the package is still private: make it public (see «Releasing a version»), or log in with a GitHub token (classic) that has only the `read:packages` scope: `echo <token> | docker login ghcr.io -u timothyoesch --password-stdin`.

**2. Put the two files in place.**

```sh
sudo mkdir -p /opt/votometer && cd /opt/votometer
# copy deploy/docker-compose.yml and deploy/.env.example from the repository
mv .env.example .env && chmod 600 .env
```

**3. Fill in `.env`.** Every line marked `CHANGE`. Generate the secrets on the server:

```sh
openssl rand -hex 24     # DB_PASSWORD
openssl rand -hex 16     # REVERB_APP_ID, REVERB_APP_KEY, REVERB_APP_SECRET (one each)
openssl rand -base64 32  # BACKUP_PASSPHRASE
echo "base64:$(openssl rand -base64 32)"   # APP_KEY
```

Store `BACKUP_PASSPHRASE` in your password manager as well: without it, no backup can be restored.

**4. Start everything.** `web` migrates the database first. The other services start once it is healthy.

```sh
docker compose up -d
docker compose ps          # web, reverb, horizon and scheduler should turn "healthy"
curl -fsS http://127.0.0.1:8000/up
```

**5. Caddy.** Add the block from `deploy/Caddyfile.example` to the server's Caddyfile with your domain, then `caddy reload` (or `systemctl reload caddy`). Open `https://<domain>/`: the landing page should appear, and `/handbuch/` should show the Handbuch.

**6. Load the parliament data.** The first sync takes a few minutes, and the portraits take longer. After that, the scheduler syncs every night. When a sync runs longer than 15 minutes (`PARLIAMENT_SLOW_SYNC_MINUTES`), every super admin gets one e-mail about it (D-113).

```sh
docker compose exec web php artisan votometer:parliament:sync members
docker compose exec web php artisan votometer:parliament:sync topics
docker compose exec web php artisan votometer:parliament:sync portraits --queue
```

**7. Create the first administrator.** The password is asked for interactively and never stored in `.env` (D-024):

```sh
docker compose exec web php artisan votometer:user:create --super-admin
```

Sign in at `https://<domain>/login` and set up two-factor authentication, which is required for administrators. Then create a workspace and invite people; invitations go out by e-mail.

**8. Check the e-mail.** Use «Passwort vergessen» with your own address. If no mail arrives, the cause is in `docker compose logs web horizon`.

## Updating

```sh
cd /opt/votometer
docker compose exec scheduler php artisan votometer:backup
# set the new VOTOMETER_VERSION in .env
docker compose pull
docker compose up -d
```

`web` runs new migrations every time it starts, and only then do the other services start. If a migration fails, `up` stops with an error and the app stays down until you fix the cause or roll back. The release notes say when a migration cannot be rolled back.

**From 0.1.0 to 0.1.1:** replace `docker-compose.yml` with the new `deploy/docker-compose.yml` before `docker compose up -d`. The image starts its roles differently, so the old file does not work with it. `.env` and the volumes stay as they are.

**To 1.0.0:** replace `docker-compose.yml` with the new `deploy/docker-compose.yml`. It adds `gotenberg` (PDFs, D-099, D-108) on an internal network of its own. `docker compose pull` also fetches the Gotenberg image; its tag `8` follows minor and patch releases, so every update brings them. Without Gotenberg the app still runs: PDF downloads fail with a message and browser printing remains. The update's migrations can't be undone by going back to an older image (among other things, the summaries of Geschäfte become Briefings and the old column is dropped), so take the backup first: rolling back to 0.1.x means restoring it.

**From 0.1.2:** the update moves official results into a table of their own. Linked results, frozen scenarios and their accuracy stay as they are. If the migration finds a vote that would lose its result, it stops and changes nothing.

One-off commands run in the existing containers, with `docker compose exec`. A new container from `docker compose run web …` would migrate first.

## Rolling back

Set the previous `VOTOMETER_VERSION` in `.env` and run `docker compose up -d`. To go back to 0.1.0, also restore its `docker-compose.yml`, because the roles were started differently. If the newer version ran migrations that the old one does not understand, restore the backup taken before the update. This applies to going back to 0.1.2 or older: those versions don't know the table `results`. Going back from 1.0.0 to any 0.1.x version always needs the backup taken before the update.

## Backups

Every night at 01:30 the scheduler runs `php artisan votometer:backup`:

1. `pg_dump` of the database,
2. packed with `storage/app` (documents, portraits) into a `tar.gz`,
3. encrypted with GnuPG (AES-256, `BACKUP_PASSPHRASE`) into `/backups/votometer-<date>_<time>.tar.gz.gpg`.

Backups older than `BACKUP_KEEP_DAYS` (14) are deleted, but the newest one is always kept. A failed backup is logged as an error in `docker compose logs scheduler`.

The Datenschutz page of the Handbuch tells users that deleted data stays in backups until they rotate; change it there too if you change `BACKUP_KEEP_DAYS`. Workspace exports (`storage/app/private/exports`, at most 24 hours old) are part of the backup like any other file.

## Purge

Every night at 04:30 the scheduler runs `php artisan votometer:purge` (D-111): it deletes trash entries older than 30 days, expired workspace exports, and workspaces whose deletion was requested more than 7 days ago. Super admins can cancel a requested deletion, or delete at once, on the workspace in Filament.

Run one by hand, for example before an update:

```sh
docker compose exec scheduler php artisan votometer:backup
docker compose exec scheduler ls -la /backups
```

**The backups live on the same server.** They protect against mistakes, not against losing the server. Copy them elsewhere now and then, for example:

```sh
docker compose cp scheduler:/backups ./backups-copy
```

### Restoring

This replaces the database and the files with the backup's state. Everything written since then is lost.

```sh
cd /opt/votometer
docker compose exec scheduler ls /backups        # pick the file
docker compose stop web horizon scheduler reverb
docker compose run --rm --no-deps scheduler sh -c '
  set -e; cd "$(mktemp -d)"
  printf %s "$BACKUP_PASSPHRASE" | GNUPGHOME="$PWD" gpg --batch --quiet --pinentry-mode=loopback --passphrase-fd 0 \
    --decrypt /backups/votometer-2026-12-15_013000.tar.gz.gpg | tar -xz
  export PGPASSWORD="$DB_PASSWORD"
  psql --quiet --host="$DB_HOST" --username="$DB_USERNAME" --dbname="$DB_DATABASE" \
    --command="DROP SCHEMA public CASCADE; CREATE SCHEMA public;"
  pg_restore --clean --if-exists --no-owner --no-privileges \
    --host="$DB_HOST" --username="$DB_USERNAME" --dbname="$DB_DATABASE" database.dump
  cp -a app/. /var/www/html/storage/app/'
docker compose up -d
```

The database is emptied before the restore, but only after the backup was decrypted. Otherwise, tables from a newer version would block it. `VOTOMETER_VERSION` must be the version that made the backup or a newer one, which then migrates the restored database on start.

**With version 0.1.0,** the app is in `/app` instead of `/var/www/html`: end the command with `cp -a app/. /app/storage/app/`.

If the server itself is gone, use a copied backup file. It can be decrypted on any machine with GnuPG, using the passphrase from the password manager: `gpg --decrypt votometer-….tar.gz.gpg > backup.tar.gz`. The archive contains `database.dump` (for `pg_restore`) and `app/` (for `storage/app`). Install the server as above (steps 1–4), copy the file into the `backups` volume with `docker compose cp <file> scheduler:/backups/`, and restore as shown.

## Security

- **Ports.** `web` and `reverb` are bound to `127.0.0.1` only; Caddy is the only way in. The app trusts `X-Forwarded-*` headers only from private addresses.
- **Headers.** Every app response carries a strict Content Security Policy with a per-request nonce, and also `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` and (over HTTPS) HSTS (D-068). The Handbuch gets its own, slightly looser policy from the Caddy inside the image.
- **WebSockets.** Reverb accepts connections only from `REVERB_ALLOWED_ORIGINS`. Every channel is authorised by workspace membership.
- **Admin areas.** `/admin` and `/horizon` are open to super admins only, and they must use two factors.
- **PDFs.** Gotenberg has no published port and sits on an internal network without a way out. It receives the finished HTML, never a URL, and its Chromium may load nothing but that file.
- **Containers.** The containers run as an unprivileged user (`www-data`, uid 1000) with `no-new-privileges`.

## Troubleshooting

| Symptom                                        | Look at                                                                                                                                         |
| ---------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `docker compose up -d` says `web is unhealthy` | `docker compose logs web`: usually a failed migration or no database connection. `web` keeps retrying, the other services wait                  |
| 502 from Caddy                                 | `docker compose ps`, `docker compose logs web`                                                                                                  |
| Changes by others only show after reloading    | The browser console (WebSocket to `wss://<domain>/app/…`), the Caddy block for `/app/*`, `REVERB_ALLOWED_ORIGINS`, `docker compose logs reverb` |
| No e-mails                                     | `docker compose logs horizon web`, Mailgun → Logs                                                                                               |
| Login loops or «Die Seite war zu lange offen»  | `APP_URL` must be `https://<domain>`, and `SESSION_SECURE_COOKIE=true` only works over HTTPS                                                    |
| Parliament data missing                        | `/horizon` (failed jobs), `docker compose logs scheduler`                                                                                       |
| Mail «Synchronisierung dauert lange»           | `/admin` → Synchronisierungen (stats per run), `/horizon`; still «Läuft» after 30 minutes means the worker died: `docker compose logs horizon`  |
| `collation version mismatch` in the logs       | The Postgres image moved to a newer Debian: see below                                                                                           |
| Changed `.env` has no effect                   | `docker compose up -d` (recreates the containers; `restart` does not reread `.env`)                                                             |
| «Das PDF lässt sich gerade nicht erstellen»    | `docker compose logs gotenberg`; `docker stats` for its memory (limit 1 GB). The app logs the failed request.                                   |

### «collation version mismatch»

A new Debian version in the Postgres image sorts text slightly differently. The data is intact, but the text indexes still follow the old order and should be rebuilt. This happened to servers from before 0.1.2, when `docker-compose.yml` said `postgres:17` without a Debian version. It now says `postgres:17-trixie`. It will be necessary again whenever that name is changed on purpose.

```sh
cd /opt/votometer
docker compose exec scheduler php artisan votometer:backup
docker compose stop web horizon scheduler reverb
docker compose exec postgres sh -c 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" \
  -c "REINDEX DATABASE \"$POSTGRES_DB\"" \
  -c "ALTER DATABASE \"$POSTGRES_DB\" REFRESH COLLATION VERSION" \
  -c "ALTER DATABASE postgres REFRESH COLLATION VERSION" \
  -c "ALTER DATABASE template1 REFRESH COLLATION VERSION"'
docker compose up -d
```

The warning appears one last time while the command runs. If `REINDEX` fails, find the cause first: `REFRESH` alone only hides the warning.
