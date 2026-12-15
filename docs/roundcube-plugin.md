# Roundcube plugin: names and signatures

`roundcube-plugin/maraqa_identity_manager` puts each mailbox's name, organization and signature in Roundcube, as the
platform publishes them. Written for Roundcube 1.6.13 (PHP 7.3 to 8.4). How it talks to the platform: `docs/roundcube-api.md`.

## What it does

- It asks the platform after signing in, on the first page when the sign-in was not Roundcube's own form (FastPanel), and
  before composing when the last time is older than 10 minutes. After a failure it waits 10 minutes.
- If the platform is down, slow or answers badly, mail works with the signature it has. The reason is in Roundcube's
  `logs/errors.log`; the employee sees nothing. The longest delay is 4 seconds, once in 10 minutes.
- Only identities whose address is the mailbox itself are changed. One language: the identity the employee has. Two: a
  second identity with the same address, to pick from while composing. A removed language removes only what the plugin added.
- **Signature not locked**: what an employee changes by hand stays until something new is published for them, then it is
  replaced. **Locked**: name, organization and signature are read-only, also for requests that do not come from the form.
- A mailbox the platform no longer manages keeps its last signature, and the employee can edit it.
- Managed users write in HTML unless they chose otherwise in Roundcube's settings. Roundcube does not record who chose
  "never" before the plugin came, because that was its default: they choose it once more. It is kept from then on.

## Install

As root. `RC` is Roundcube's folder.

1. On the platform: `php artisan roundcube:secret`, put `ROUNDCUBE_SECRET` and `ROUNDCUBE_ALLOWED_IPS` in `.env`, then
   `php artisan optimize`.
2. Copy the plugin and write its configuration:

   ```bash
   RC=/usr/share/fastpanel2-roundcube
   cp -a "$RC/config/config.inc.php" /root/roundcube-config.before-maraqa.php
   cp -r roundcube-plugin/maraqa_identity_manager "$RC/plugins/"
   cd "$RC/plugins/maraqa_identity_manager"
   cp config.inc.php.dist config.inc.php
   nano config.inc.php        # the secret, and one mailbox in _only
   php -l config.inc.php
   chown -R www-data:www-data . && chmod 640 config.inc.php
   ```

3. Switch it on: one line at the end of `$RC/config/config.inc.php`, then `php -l` on that file too.

   ```php
   $config['plugins'][] = 'maraqa_identity_manager';
   ```

## Trial on one mailbox

`$config['maraqa_identity_manager_only'] = ['name@example.com'];` in the plugin's `config.inc.php`. Nobody else is
touched. Open that mailbox, write a message to yourself and to Gmail, and read `logs/errors.log`: nothing there should
start with `maraqa_identity_manager`. For everyone: `= [];`. Whoever is signed in gets it on their next page.

## Switch off

Remove the line from `$RC/config/config.inc.php`. It takes effect at once, and the signatures stay as they are.

## Restore the old names and signatures

The first name, organization and signature of each identity are kept in the user's Roundcube preferences. Switch the
plugin off first (or take the mailbox out of `_only`), or the mailbox is skipped:

```bash
php "$RC/plugins/maraqa_identity_manager/bin/restore.php" --user=name@example.com
php "$RC/plugins/maraqa_identity_manager/bin/restore.php" --all
```

It also removes the second identities the plugin added. What an employee wrote over a managed signature is lost.
It needs the plugin's folder, so restore before deleting it.

## After FastPanel updates Roundcube

The package may replace `config/config.inc.php` or `plugins/`. Nothing breaks: the signatures stay, they only stop
being updated. Check both, and repeat steps 2 and 3 if one is missing:

```bash
grep maraqa "$RC/config/config.inc.php"; ls "$RC/plugins/maraqa_identity_manager/config.inc.php"
```

Keep a copy of the plugin's `config.inc.php` in `/root`, readable by root only. When the version of Roundcube is no longer
1.6.x, try one mailbox with `_only` again before everyone.

## Tests

`php vendor/bin/phpunit -c roundcube-plugin/tests/phpunit.xml` from the project's folder. They use neither the platform
nor its database.
