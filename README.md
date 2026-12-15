# Maraqa Mail Platform

One admin site for several companies: companies, domains, employees, mailboxes and email signatures,
next to an existing FastPanel + Roundcube mail server. Design: `docs/superpowers/specs/2026-12-15-maraqa-mail-design.md`.

Phase 1 (this state) has sign-in (Arabic/English, RTL, dark mode, two-factor), users, roles and
permissions, settings, profile and the activity log. Companies, domains, employees, mailboxes and
signatures come in the next phases.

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
php artisan migrate:fresh --seed
php artisan serve --port=8760
npm run dev
```

Open http://127.0.0.1:8760 and sign in. Ports 8000, 8001, 8010, 8080, 8710, 8730, 8740 and 8750 are used by other projects on this machine.

## Tests

```bash
php artisan test          # PHPUnit on maraqa_mail_testing
npm run typecheck
npm run build
npm run test:js           # Vitest: run it from PowerShell, not Git Bash
```

## Roles

| Role | In phase 1 |
|---|---|
| Super Admin | Everything. Only a Super Admin gives the Super Admin role or edits system roles. |
| Company Admin | Users (not Super Admins), activity log. Limited to their companies from phase 2. |
| IT Admin | Activity log. Mailbox operations come with the Mail module. |
| Employee | No admin access (403). The employee area `/me` comes in phase 4. |
