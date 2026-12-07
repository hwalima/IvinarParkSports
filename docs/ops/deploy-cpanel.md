# Deploying the online copy (sports.ivinarpark.academy, cPanel)

The online copy runs on shared cPanel hosting. The host only needs PHP: the dev PC builds everything else, pushes it to GitHub, then runs the deploy on the server over SSH. GitHub Actions and cPanel Terminal are **not available** on this account.

> **For Claude Code:** never run a deploy, SSH command or `.env` change unless the user asks for it in this session. Never print, commit or guess hostnames, ports, usernames or passwords: they are kept out of this public repo. The venue server (meet days) is set up separately; see `ops/venue-setup.md`.

```
dev PC: git push origin main ──► bash deploy/build-production.sh ──► production branch (GitHub)
                                                                              │
dev PC: ssh arena-cpanel ──► git pull in ~/repositories/IvinarParkSports ◄────┘
                                  │
                                  └─ bash deploy/cpanel-deploy.sh
                                       ├─ ~/arena               app + .env (private)
                                       └─ ~/public_html/sports  public files + bridge index.php
```

| Thing                  | What it is                                                                                                                                                                                                              |
| ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `main`                 | Source code. Never deploy it: it has no `vendor/` and no built assets.                                                                                                                                                  |
| `production`           | Built on the dev PC by `deploy/build-production.sh`: `vendor/` without dev packages, plus `public/build`. One commit per release. (`.github/workflows/build-production.yml` does the same if Actions are ever enabled.) |
| `~/arena`              | The app, next to `public_html` (not inside it), so `.env`, logs and uploads can never be downloaded.                                                                                                                    |
| `~/public_html/sports` | The subdomain's document root: public files and a small `index.php` that boots `~/arena`.                                                                                                                               |
| `~/arena/BUILD`        | Names the commit that is live.                                                                                                                                                                                          |

## Releasing (every time)

From Git Bash in the project folder on the dev PC:

```bash
git push origin main                 # the pre-push hook runs lint, types, PHPStan, build and tests
bash deploy/build-production.sh      # builds and pushes the production branch (refuses if uncommitted changes)
ssh arena-cpanel 'cd ~/repositories/IvinarParkSports && git pull -q && bash deploy/cpanel-deploy.sh'
```

The deploy puts the site in maintenance mode for a few seconds, swaps the files, runs migrations and rebuilds the caches.

**Before a release with migrations**, back up the database first (the deploy script does not):

```bash
ssh arena-cpanel 'mkdir -p ~/backups && mysqldump --single-transaction ivinarp1_sports | gzip > ~/backups/sports-$(date +%F-%H%M).sql.gz'
```

(`mysqldump` reads the password from `~/.my.cnf` on the server; create that once in File Manager with `chmod 600`.) Keep the last 10 backups; delete older ones.

## Rolling back

1. Find the previous release: `ssh arena-cpanel 'cd ~/repositories/IvinarParkSports && git log --oneline -5'`.
2. Check it out and deploy it:

    ```bash
    ssh arena-cpanel 'cd ~/repositories/IvinarParkSports && git checkout -q <commit> && bash deploy/cpanel-deploy.sh'
    ```

3. If the bad release changed the database, restore the backup taken before it (`gunzip < backup.sql.gz | mysql ivinarp1_sports`). Migrations are not rolled back automatically.
4. When fixed, return the clone to the branch: `git checkout -q production && git pull -q`.

Write migrations so the previous release still works against the new schema (add columns, don't rename or drop in the same release). Then step 3 is rarely needed.

## Live updates on this host

On the **venue server**, scoreboards, the Broadcast console and the public `/live` pages update instantly through Reverb. Shared hosting cannot keep a websocket server running, so the online copy **polls**: screens every 2–5 s, public pages every 3–15 s. A poll with nothing new gets a short "unchanged" answer, so this is cheap. Details: `blueprint/04-realtime-and-sync.md`.

- In `~/arena/.env` leave Reverb off: `BROADCAST_CONNECTION=log` and no `REVERB_APP_KEY`. Pages only open a socket when a key is set.
- `build-production.sh` blanks `VITE_REVERB_*` while building, so a Reverb key in the dev PC's `.env` never reaches the online build.
- The console shows **Instant updates (Reverb)** when sockets are on and **Screens refresh every few seconds** when they are off.

## What this host cannot do

| Limit                                  | Consequence for the code                                                       |
| -------------------------------------- | ------------------------------------------------------------------------------ |
| No websockets / long-running processes | Polling fallback everywhere; queue runs from cron for ≤ 50 s a minute          |
| No Redis                               | `database` cache, queue and session drivers                                    |
| PHP 8.3 (8.4 here lacks `pdo_mysql`)   | No PHP 8.4-only syntax                                                         |
| No FFmpeg / MediaMTX                   | Video, replays and photo finish exist only on the venue server                 |
| No `rsync`                             | The deploy script copies with `cp`                                             |
| Shared CPU                             | Keep cron jobs short; heavy work (PDF books, imports) stays queued and chunked |

## Server facts

|          |                                                                                                                                                                               |
| -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| SSH      | Host, port and user are in the hosting provider's email (not in this repo). Key login only.                                                                                   |
| PHP      | The subdomain runs the server default, `ea-php83`. Do not switch the site or the CLI to `ea-php84` (no `pdo_mysql`). The deploy script picks a PHP 8.3+ that has `pdo_mysql`. |
| Tools    | Git yes; `rsync` no.                                                                                                                                                          |
| Database | MySQL database and user `ivinarp1_sports` on `localhost`. Check the server version once (`SELECT VERSION();`) and note it here; if it is MariaDB, avoid MySQL-only SQL.       |

## SSH access from a new PC

In Git Bash on the new PC:

```bash
ssh-keygen -t ed25519 -N "" -C "arena-deploy" -f ~/.ssh/arena_cpanel
cat ~/.ssh/arena_cpanel.pub
```

1. **cPanel › SSH Access › Manage SSH Keys › Import Key**: paste the public key (the `ssh-ed25519 …` line). Leave the private key box empty.
2. Under **Public Keys**, click **Manage › Authorize**.
3. Add to `~/.ssh/config`:

    ```
    Host arena-cpanel
        HostName <server IP from the host>
        Port <SSH port from the host>
        User <cPanel username>
        IdentityFile ~/.ssh/arena_cpanel
        IdentitiesOnly yes
        PasswordAuthentication no
    ```

4. Test: `ssh arena-cpanel 'echo ok'`.

The private key never leaves the PC. Revoke a lost PC's key in the same cPanel screen. `-N ""` means no passphrase; on a laptop that travels, use a passphrase and `ssh-agent` instead.

## Changing `.env`

`~/arena/.env` holds production settings and secrets. Edit it in **File Manager** (home › `arena` › `.env` › Edit › Save Changes). Type secrets there only; never commit them or paste them anywhere else.

**Accreditation signing key.** Tags are signed with `ARENA_CREDENTIAL_KEY` (blueprint 06 §2). Make it once on the dev PC or venue server with `php artisan arena:credential-key`, then copy the two lines `ARENA_CREDENTIAL_KEY=…` and `ARENA_CREDENTIAL_KEY_ID=…` (and any `ARENA_CREDENTIAL_PREVIOUS_*` lines) into this `.env` the same way. Both servers must hold the same key, or tags printed on one fail at gates run by the other. Until it is set, the accreditation page shows a warning.

Settings are cached, so after any change:

```bash
ssh arena-cpanel 'cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan optimize'
```

## First-time setup (done 2026-12-05; kept for rebuilding)

1. **Clone** over SSH:
   `git clone --branch production https://github.com/hwalima/IvinarParkSports.git ~/repositories/IvinarParkSports`
   (cPanel › Git Version Control also works but queues very slowly here). The repository is public, so no token is needed.
2. **First deploy:** `bash deploy/cpanel-deploy.sh` in that folder. It copies the files and stops with "`.env` does not exist yet".
3. **`.env`:** copy `~/arena/.env.example` to `~/arena/.env` and set:

    ```dotenv
    APP_NAME="ARENA"
    APP_ENV=production
    APP_DEBUG=false
    APP_URL=https://sports.ivinarpark.academy

    DB_CONNECTION=mysql
    DB_HOST=localhost
    DB_PORT=3306
    DB_DATABASE=ivinarp1_sports
    DB_USERNAME=ivinarp1_sports
    DB_PASSWORD=          # typed in File Manager, on the server only

    SESSION_DRIVER=database
    SESSION_SECURE_COOKIE=true
    CACHE_STORE=database
    QUEUE_CONNECTION=database
    BROADCAST_CONNECTION=log
    LOG_CHANNEL=daily
    LOG_LEVEL=warning

    # First Super Admin, created by the seeder. Clear the password after first sign-in.
    SEED_ADMIN_NAME="Your name"
    SEED_ADMIN_EMAIL=you@example.com
    SEED_ADMIN_PASSWORD=
    ```

    Leave `APP_KEY` empty: the deploy script generates it.

4. **Deploy again:** generates the key, runs migrations, builds caches.
5. **Seed once** (roles, venue, athletics disciplines, regions, first Super Admin):

    ```bash
    cd ~/arena && P=/opt/cpanel/ea-php83/root/usr/bin/php && $P artisan config:clear && $P artisan db:seed --force && $P artisan optimize
    ```

    Sign in, change the password, clear `SEED_ADMIN_PASSWORD` in `.env`, run `artisan optimize`. Never run `DemoSeeder` on this host.

6. **Cron** (cPanel › Cron Jobs, every minute):

    ```bash
    cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
    cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan queue:work --stop-when-empty --max-time=50 >> /dev/null 2>&1
    ```

    The scheduler runs time-based jobs such as closing protest windows, so it must be in place before any meet uses the online copy.

## If something goes wrong

| Symptom                                     | Fix                                                                                                                          |
| ------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Blank page or 500 error                     | `ssh arena-cpanel 'tail -50 ~/arena/storage/logs/laravel-$(date +%F).log'`                                                   |
| "Access denied for user"                    | `DB_PASSWORD` in `~/arena/.env` is empty or wrong, or the config cache is stale (run `artisan optimize`)                     |
| "No PHP 8.3+ CLI with pdo_mysql found"      | Run as `ARENA_PHP=/opt/cpanel/ea-php83/root/usr/bin/php bash deploy/cpanel-deploy.sh`                                        |
| Styles missing                              | The `production` branch was not pulled: check `git log -1` in `~/repositories/IvinarParkSports`                              |
| Stuck in maintenance (deploy failed midway) | `ssh arena-cpanel 'cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan up'`, then read the deploy output and the log |
| Screens not updating                        | Check polling works: `/…/snapshot?seq=0` should return JSON. Check `REVERB_APP_KEY` is **not** set                           |
| Queued jobs never run                       | Check the cron entries exist and use the `ea-php83` binary                                                                   |
