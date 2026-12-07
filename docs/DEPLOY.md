# Deploying to sports.ivinarpark.academy (cPanel)

The online copy of ARENA runs on shared cPanel hosting. The host only needs
PHP: the dev PC builds everything else, pushes it to GitHub, and then runs the
deploy on the server over SSH. No GitHub Actions and no cPanel Terminal are
involved (both are unavailable on this account).

```
dev PC: push main ──► bash deploy/build-production.sh ──► production branch (GitHub)
                                                                   │
dev PC: ssh arena-cpanel ──► git pull in ~/repositories/IvinarParkSports
                                  │
                                  └─ bash deploy/cpanel-deploy.sh
                                       ├─ ~/arena              app + .env (private)
                                       └─ ~/public_html/sports public files + index.php
```

- **`main`**: source code. Never deploy it directly, because it has no `vendor/` and no built assets.
- **`production`**: built on the dev PC by `deploy/build-production.sh`. It holds `vendor/` (without dev packages) and `public/build`. The workflow `.github/workflows/build-production.yml` does the same on GitHub, but only if Actions are available on the account.
- **`~/arena`**: the app itself, in the home folder next to `public_html` (not inside it), so `.env`, logs and uploads can never be downloaded.
- **`~/public_html/sports`**: the subdomain's document root. It holds only the public files and a small `index.php` that starts the app in `~/arena`.

## Releasing (every time)

From Git Bash in the project folder on the dev PC:

```bash
git push origin main                 # the pre-push hook runs lint, types, PHPStan and tests
bash deploy/build-production.sh      # builds and pushes the production branch
ssh arena-cpanel 'cd ~/repositories/IvinarParkSports && git pull -q && bash deploy/cpanel-deploy.sh'
```

The deploy puts the site in maintenance mode for a few seconds, swaps the files, runs the migrations and rebuilds the caches. `~/arena/BUILD` names the commit that is live.

`build-production.sh` refuses to run with uncommitted changes, so only committed code is deployed.

## Live updates on this host

Scoreboards, the Broadcast console and the public `/live` pages update
instantly through Reverb (websockets) on the **meet-day venue server**. Shared
hosting cannot keep a websocket server running, so the online copy **polls**
instead: screens every 2–5 s, the public pages every 3–15 s. Each poll sends a
short "unchanged" answer when nothing moved, so this is cheap.

- In `~/arena/.env` leave Reverb off: `BROADCAST_CONNECTION=log` and no
  `REVERB_APP_KEY`. Pages only open a socket when a key is set.
- `build-production.sh` blanks `VITE_REVERB_*` while building, so a local
  Reverb in the dev PC's `.env` never ends up in the online build.
- The console shows **Instant updates (Reverb)** when sockets are on and
  **Screens refresh every few seconds** when they are off.

## Server facts

|          |                                                                                                                                                                                                          |
| -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| SSH      | Host, port and user are in the hosting provider's email (kept out of this public repo). Key login only (see below).                                                                                      |
| PHP      | The subdomain runs the server default, `ea-php83`. `ea-php84` on this host has **no `pdo_mysql`**, so do not switch the site or the CLI to 8.4. The deploy script picks a PHP 8.3+ that has `pdo_mysql`. |
| Tools    | No `rsync`: the deploy script copies with `cp`. Git is available.                                                                                                                                        |
| Database | MySQL database and user `ivinarp1_sports` on `localhost`.                                                                                                                                                |

## SSH access from a new PC

The account uses key login. On the new PC, in Git Bash:

```bash
ssh-keygen -t ed25519 -N "" -C "arena-deploy" -f ~/.ssh/arena_cpanel
cat ~/.ssh/arena_cpanel.pub
```

1. In **cPanel › SSH Access › Manage SSH Keys › Import Key**, paste the public key (the `ssh-ed25519 …` line). Leave the private key box empty.
2. Under **Public Keys**, click **Manage › Authorize** for it.
3. Add this to `~/.ssh/config`:

    ```
    Host arena-cpanel
        HostName <server IP from the host>
        Port <SSH port from the host>
        User <cPanel username>
        IdentityFile ~/.ssh/arena_cpanel
        IdentitiesOnly yes
        PasswordAuthentication no
    ```

4. Test it: `ssh arena-cpanel 'echo ok'`.

The private key never leaves the PC. Revoke a lost PC's key in the same cPanel screen.

## Changing `.env`

`~/arena/.env` holds the production settings and secrets. Edit it in **File Manager** (home folder › `arena` › `.env` › Edit › **Save Changes**). Type secrets there only; never commit them or paste them anywhere else.

Settings are cached, so after any change run:

```bash
ssh arena-cpanel 'cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan optimize'
```

## First-time setup (already done on 2026-12-05)

Kept for rebuilding the server from scratch.

1. **Clone:** `git clone --branch production https://github.com/hwalima/IvinarParkSports.git ~/repositories/IvinarParkSports` over SSH (or cPanel › Git Version Control, which on this host queues very slowly). The repository is public, so no token is needed.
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
    LOG_CHANNEL=daily
    LOG_LEVEL=warning

    # First Super Admin, created by the seeder. Clear the password after first sign-in.
    SEED_ADMIN_NAME="Your name"
    SEED_ADMIN_EMAIL=you@example.com
    SEED_ADMIN_PASSWORD=
    ```

    Leave `APP_KEY` empty: the deploy script generates it.

4. **Deploy again:** it generates the key, runs the migrations and builds the caches.
5. **Seed once** (roles, venue, athletics disciplines, regions, first Super Admin):

    ```bash
    cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan config:clear && /opt/cpanel/ea-php83/root/usr/bin/php artisan db:seed --force && /opt/cpanel/ea-php83/root/usr/bin/php artisan optimize
    ```

    Sign in, change the password, clear `SEED_ADMIN_PASSWORD` in `.env`, then run `artisan optimize`.

6. **Cron** (cPanel › Cron Jobs, every minute) for the scheduler and queue:

    ```bash
    cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
    cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan queue:work --stop-when-empty --max-time=50 >> /dev/null 2>&1
    ```

## If something goes wrong

- **Blank page or 500 error:** `ssh arena-cpanel 'tail -50 ~/arena/storage/logs/laravel-$(date +%F).log'`.
- **"Access denied for user":** `DB_PASSWORD` in `~/arena/.env` is empty or wrong, or the config cache is stale (run `artisan optimize`).
- **"No PHP 8.3+ CLI with pdo_mysql found":** run the deploy as `ARENA_PHP=/opt/cpanel/ea-php83/root/usr/bin/php bash deploy/cpanel-deploy.sh`.
- **Styles missing:** the `production` branch was not pulled. Check `git log -1` in `~/repositories/IvinarParkSports`.
- **Stuck in maintenance:** `ssh arena-cpanel 'cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan up'`.
