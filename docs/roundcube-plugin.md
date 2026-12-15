# Roundcube plugin: names and signatures

`roundcube-plugin/maraqa_identity_manager` puts each mailbox's name, organization and signature in Roundcube, as the
platform publishes them. `roundcube-plugin/install.sh` installs it and takes it out. Written for Roundcube 1.6 (checked
on 1.6.13). How the two sides talk: `docs/roundcube-api.md`.

## Install, one line for each step

As root on the server. `P` is the platform's folder; type that line again in every new terminal.

```bash
P=/var/www/id_maraqatec_usr/data/www/id.maraqatech.com/emails
```

1. A new secret. Copy it: step 2 and step 4 ask for it.

   ```bash
   cd $P && runuser -u id_maraqatec_usr -- /opt/php84/bin/php artisan roundcube:secret
   ```

2. Put two lines in the platform's `.env` (save with Ctrl+O and Enter, leave with Ctrl+X):

   ```bash
   nano $P/.env
   ```

   ```
   ROUNDCUBE_SECRET=the secret
   ROUNDCUBE_ALLOWED_IPS=127.0.0.1,46.225.132.151
   ```

3. Let the platform read them, and draw the signatures again:

   ```bash
   cd $P && runuser -u id_maraqatec_usr -- /opt/php84/bin/php artisan optimize && runuser -u id_maraqatec_usr -- /opt/php84/bin/php artisan signatures:render
   ```

4. Try it on one mailbox whose signature is published. It asks for the secret, which does not show while you paste it:

   ```bash
   bash $P/roundcube-plugin/install.sh trial name@example.com
   ```

   Sign in to that mailbox, write a message to yourself and to a Gmail address, and look at both.

5. One more mailbox, or everyone:

   ```bash
   bash $P/roundcube-plugin/install.sh add other@example.com
   bash $P/roundcube-plugin/install.sh all
   ```

Each command ends with `=== تم ===` or with `=== لم يتم ===` and the reason. It checks everything before it changes
anything: Roundcube's version, the PHP that really serves it, and that the platform answers for that mailbox. If the
webmail's sign-in page does not answer as before after the change, everything goes back by itself.

## Other commands

| Command | What it does |
|---|---|
| `install.sh status` | Is it on, for whom, does the platform answer, the last failure. Changes nothing. |
| `install.sh off` | The plugin is out, in one step. The signatures stay as they are. |
| `install.sh restore name@example.com` | The name and signature from before the plugin. On a trial it also takes the mailbox off the list. |
| `install.sh off`, then `install.sh restore --all` | The same for everyone. |

Restore also removes the second identities the plugin added. What an employee wrote over a managed signature is lost. When
the old signature is not known any more, it says so and leaves the mailbox as it is.

## After FastPanel updates Roundcube

Mail works either way. If `install.sh status` says the plugin is off or its folder is missing, run the last `trial`, `add`
or `all` again: it puts back what is missing. The list and the secret are remembered in `/root/maraqa-roundcube-backup`.

## What it does in the mailbox

- It asks the platform after signing in, on the first page when the sign-in was not Roundcube's own form (FastPanel), and
  before composing when the last time is older than 10 minutes. After a failure it waits 10 minutes.
- If the platform is down, slow or answers badly, mail works with the signature it has. The reason is in Roundcube's
  `logs/errors.log`; the employee sees nothing. The longest delay is 4 seconds, once in 10 minutes.
- Only identities whose address is the mailbox itself are changed. One language: the identity the employee has. Two: a
  second identity with the same address, to pick from while composing. A removed language removes only what the plugin added.
- **Signature not locked**: what an employee changes by hand stays until something new is published for them, then it is
  replaced.
- **Locked**: the name, address, organization and signature of that identity are read-only, no other identity can be
  given the mailbox's address, and the default identity is put back. Identities for other addresses stay free.
- A mailbox the platform no longer manages keeps its last signature, and the employee can edit it.
- Whoever has a signature from the platform writes in HTML unless they chose otherwise in Roundcube's settings, as long as
  that signature is there in HTML. Roundcube does not record who chose "never" before the plugin came, because that was
  its default: they choose it once more, and it is kept from then on.

## What is where

- The code: Roundcube's `plugins/maraqa_identity_manager`, owned by root. Its `config.inc.php` holds the secret, readable
  by root and the web server's group only. An empty list of mailboxes is nobody; everyone is `['*']`.
- Switched on by a marked block at the end of Roundcube's `config/config.inc.php`.
- Before each change, in `/root/maraqa-roundcube-backup/<date>` (root only): that file, the plugin's folder, and
  Roundcube's `users` and `identities` tables. Older ones are never overwritten; delete them by hand.
- The first name and signature of each identity: in the user's Roundcube preferences.

## Tests

`php vendor/bin/phpunit -c roundcube-plugin/tests/phpunit.xml` from the project's folder. They use neither the platform
nor its database.
