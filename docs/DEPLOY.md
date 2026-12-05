# Deploying to sports.ivinarpark.academy (cPanel)

The online copy of ARENA runs on shared cPanel hosting. The host only needs
PHP: the dev PC builds everything else and pushes it to GitHub. No GitHub
Actions are involved, so a locked Actions/billing account does not block deploys.

```
dev PC: push main ──► bash deploy/build-production.sh ──► production branch
                                                               │
            cPanel Git Version Control  ◄── Update from Remote ┘
                     │
                     └─ .cpanel.yml ─► deploy/cpanel-deploy.sh
                                         ├─ ~/arena              app + .env (private)
                                         └─ ~/public_html/sports public files + index.php
```

- **`main`**: source code. Never deploy it directly, because it has no `vendor/` and no built assets.
- **`production`**: built on the dev PC by `deploy/build-production.sh`. It holds `vendor/` (without dev packages) and `public/build`. The workflow `.github/workflows/build-production.yml` does the same on GitHub, but only if Actions are available on the account.
- **`~/arena`**: the app itself, outside the web root, so `.env`, logs and uploads can never be downloaded.
- **`~/public_html/sports`**: the subdomain's document root. It holds only the public files and a small `index.php` that starts the app in `~/arena`.

## One-time setup

### 1. PHP version

In **cPanel › MultiPHP Manager**, set `sports.ivinarpark.academy` to **PHP 8.3 or newer**.

In **MultiPHP INI Editor**, check that these extensions are on: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd`, `intl` and `bcmath`.

### 2. Build the production branch

On the dev PC, in Git Bash in the project folder, with `main` committed and pushed:

```bash
bash deploy/build-production.sh
```

It exports the committed code, builds the front end, installs Composer packages without dev dependencies, commits the result to `production` and pushes it. It refuses to run with uncommitted changes, so only committed code is deployed.

### 3. Clone it in cPanel

1. **cPanel › Git Version Control › Create**.
2. Fill in the form:
    - **Clone URL:** `https://github.com/hwalima/IvinarParkSports.git`. The repository is public, so no token is needed. If it is ever made private, use an SSH deploy key (cPanel › SSH Access) and the `git@github.com:` URL.
    - **Repository path:** `repositories/IvinarParkSports`
3. After it clones, open **Manage**, switch **Checked-Out Branch** to `production`, then **Pull or Deploy › Deploy HEAD Commit**.

The first deploy copies the files and then stops with "`.env` does not exist yet". That is expected.

### 4. Create `~/arena/.env`

In **File Manager**, copy `~/arena/.env.example` to `~/arena/.env` and edit it.

Type the database password yourself in File Manager. Never commit it or paste it anywhere else.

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
DB_PASSWORD=          # type it here, on the server only

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
LOG_CHANNEL=daily
LOG_LEVEL=warning

# First Super Admin, created by the seeder. Remove the password once you have signed in.
SEED_ADMIN_NAME="Your name"
SEED_ADMIN_EMAIL=you@example.com
SEED_ADMIN_PASSWORD=  # a strong one-time password
```

Leave `APP_KEY` empty. The deploy script generates it.

Then run **Deploy HEAD Commit** again. This time it generates the key, runs the migrations and builds the caches.

### 5. Seed the base data (once)

The seed creates the roles, the venue, the athletics disciplines, the regions and the first Super Admin. Run it once in **cPanel › Terminal**, or as a one-off **Cron Job**:

```bash
cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan db:seed --force
```

Sign in, change the password, and clear `SEED_ADMIN_PASSWORD` in `.env`.

### 6. Cron for the scheduler and queue

In **cPanel › Cron Jobs**, add an every-minute job:

```bash
cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
cd ~/arena && /opt/cpanel/ea-php83/root/usr/bin/php artisan queue:work --stop-when-empty --max-time=50 >> /dev/null 2>&1
```

Use `ea-php84` in place of `ea-php83` if that is what MultiPHP shows.

## Every release after that

1. Push to `main`. The pre-push hook runs the full checks and tests.
2. Run `bash deploy/build-production.sh`.
3. In cPanel › Git Version Control › Manage › **Pull or Deploy**:
    1. **Update from Remote**
    2. **Deploy HEAD Commit**

The site goes into maintenance mode for a few seconds while the files are swapped and migrations run. `~/arena/BUILD` names the commit that is live.

## If something goes wrong

- **Blank page or 500 error:** read `~/arena/storage/logs/laravel-*.log`.
- **"No PHP 8.3+ CLI found":** add `export ARENA_PHP=/opt/cpanel/ea-php83/root/usr/bin/php &&` in front of the task in `.cpanel.yml`, or ask the host for the PHP path.
- **Styles missing:** the `production` branch was not deployed. Check **Checked-Out Branch**.
- **Stuck in maintenance:** run `cd ~/arena && php artisan up`.
