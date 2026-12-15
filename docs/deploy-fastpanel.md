# Deploying on the FastPanel server

The platform is its own site, `https://id.maraqatech.com`, next to Roundcube. It touches no mail file,
mail database or FastPanel setting. Site user: `id_maraqatec_usr`; its home is
`/var/www/id_maraqatec_usr/data`, the project `~/www/id.maraqatech.com/emails`.

The server has two PHP versions and `composer` starts with the old one (8.3): set `P=/opt/php84/bin/php` first and
run everything through it, as below.

## Once, in FastPanel

1. A database and a database user for this site only.
2. The site's settings: PHP 8.4 (FastCGI / PHP-FPM), working subdirectory `emails/public`.
3. HTTPS certificate, with the redirect from HTTP.

## First install

As the site user, with a read-only deploy key added to the GitHub repository:

```bash
P=/opt/php84/bin/php
git clone git@github.com:AbuMaraqa/emails.git ~/www/id.maraqatech.com/emails && cd ~/www/id.maraqatech.com/emails
cp .env.production.example .env && chmod 600 .env
nano .env                                   # database, ADMIN_EMAIL, ADMIN_PASSWORD
$P /usr/bin/composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build
$P artisan key:generate --force
$P artisan migrate --force
$P artisan db:seed --force
$P artisan storage:link
$P artisan optimize
$P artisan server:check
```

Scheduler (daily DNS check), in `crontab -e`:

```
* * * * * cd ~/www/id.maraqatech.com/emails && /opt/php84/bin/php artisan schedule:run >> /dev/null 2>&1
```

After the first sign-in: change the password, turn on two-step sign-in, and empty `ADMIN_PASSWORD` in `.env`
(`php artisan optimize` after any change to `.env`).

## Update

```bash
P=/opt/php84/bin/php
cd ~/www/id.maraqatech.com/emails
mkdir -p ~/backups
mysqldump --single-transaction --no-tablespaces -u DB_USER -p DB_NAME | gzip > ~/backups/$(date +%F-%H%M).sql.gz
$P artisan down
git pull --ff-only
$P /usr/bin/composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build
$P artisan migrate --force && $P artisan db:seed --force
$P artisan optimize
$P artisan server:check
$P artisan up
```

Never run `migrate:fresh`, and never delete `storage/` or `.env`: photos and settings live there.
Keep the original `APP_KEY` in a safe place: stored credentials cannot be read without it.

## Check

```bash
curl -sI https://id.maraqatech.com/ar/admin | grep -iE "^HTTP|^location"   # 302 to https://.../login
curl -sI https://id.maraqatech.com/.env | head -1                          # 403 or 404, never 200
```
