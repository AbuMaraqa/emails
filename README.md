# Maraqa Mail Platform

One admin site for several companies: companies, domains, employees, mailboxes and email signatures,
next to an existing FastPanel + Roundcube mail server. Design: `docs/superpowers/specs/2026-12-15-maraqa-mail-design.md`.

What works now (phases 1-6):

- Sign-in (Arabic/English, RTL, dark mode, two-factor), users, roles, settings, profile, activity log.
- Companies, each seeing only its own data, with a company switcher in the header.
- Domains with a read-only DNS health check (MX, SPF, DKIM, DMARC), daily and on demand.
- Departments and employees: names in both languages, photo, CSV import/export, bulk actions.
- Employee area `/me`, opened by an invitation.
- Mail accounts as records, linked to a domain and an employee.
- Email signatures: from the company page, pick a look, see it live, publish it; then copy each employee's signature
  (the employee finds it at `/me`) into Roundcube, Outlook or Gmail. Copy from the live site: images load from `APP_URL`.

Not yet: the Roundcube plugin, and any operation on the mail server itself (creating,
suspending or deleting a mailbox, resetting its password). Those buttons are disabled and say why.

## Local setup (Windows, Laragon)

Requirements: PHP 8.4, Composer 2, Node 24, MySQL 8.4.

```bash
composer install
npm install
copy .env.example .env
php artisan key:generate
```

Create the databases (Laragon's MySQL, user `root`, no password):

```sql
CREATE DATABASE maraqa_mail CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE maraqa_mail_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

In `.env`, set the first Super Admin. There is no default password: without `ADMIN_PASSWORD` no account is created.

```
ADMIN_NAME="Super Admin"
ADMIN_EMAIL=you@example.com
ADMIN_PASSWORD=choose-a-strong-password
```

Then:

```bash
php artisan migrate --seed
php artisan serve --port=8760
npm run dev
```

After an update run `php artisan migrate` and `php artisan db:seed` (both only add). The daily DNS check
needs the scheduler: `php artisan schedule:work` locally, a cron entry for `schedule:run` on a server.

Open http://127.0.0.1:8760 and sign in. Ports 8000, 8001, 8010, 8080, 8710, 8730, 8740 and 8750 are used by other projects on this machine.

## Tests

```bash
php artisan test          # PHPUnit on maraqa_mail_testing
npm run typecheck
npm run build
npm run test:js           # Vitest: run it from PowerShell, not Git Bash
```

## Roles

| Role | Default access |
|---|---|
| Super Admin | Everything. Only a Super Admin gives the Super Admin role or edits system roles. |
| Company Admin | Their own companies only: company details, users, departments, employees, domains (view and check), mail accounts (no delete), activity log. |
| IT Admin | Their own companies only: mail accounts (no delete), employees (view), activity log. |
| Employee | No admin access (403). Their own page at `/me` after an invitation. |
