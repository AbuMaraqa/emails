# Maraqa Mail Platform — notes for Claude

One admin site for the owner's companies (Mazaya, ovaletestore, maraqatech, ...): companies, domains,
employees, mailboxes and email signatures, with a Roundcube plugin that pulls each employee's identity.
It runs as its own site on the FastPanel server, next to Roundcube. User-facing replies are in Arabic.

- Design: `docs/superpowers/specs/2026-12-15-maraqa-mail-design.md`
- Plans: `docs/superpowers/plans/`

## Stack

Laravel 13, PHP 8.4, MySQL 8.4, nwidart modules 13, Fortify, Inertia 3 + Vue 3 + TypeScript, Tailwind,
spatie permission / activitylog 5 / medialibrary / settings / query-builder, astrotomic translatable.
The admin frontend (shell, components, design tokens) comes from `D:\projects\brand4all` (read only).

## The owner's structure comes first

Copy the owner's own files in `D:\projects\core` at commit `bf8a0e3` (see `~/.claude/CLAUDE.md`):
`Modules/Items` migrations, entities, enums, permission seeders, routes. Never invent a pattern.

- Layering: controllers work with the models directly; logic on the models. Services only for real
  processes (FastPanel adapter, DNS checks, signature rendering, image processing, Roundcube sync,
  sidebar). No repositories, no `Contracts/`.
- Every module: `config/config.php` with `table_prefix`; tables `<prefix><plural>` (e.g. `company_companies`).
- Migrations: `php artisan module:make-migration`, one table per file, translations right after the parent,
  prefix inline via `config('<module>.table_prefix')`, no guards, no data.
- Admin pages: `Modules/<M>/Http/Controllers/Admin/<Entity>Controller.php`, Vue
  `Modules/<M>/resources/js/Pages/<Entity>/{Index,Add,Edit}.vue`, routes `auth,verified` → `{locale}` →
  `admin` + `staff`, names `<plural>.index/add/store/edit/update/destroy`, `->can(...)` on every route.
- Texts: English keys, Arabic in `Modules/<M>/Lang/ar.json`, following `node_modules/ux-araby`.

## Multi-company

One database. Tables owned by a company carry `company_id`; isolation is enforced by a global scope,
scoped `exists` rules and policies. Never rely on hiding things in the UI.

## Safety

- Never store, log or return a mailbox password. Never run shell commands from the app.
- Never write FastPanel, Roundcube, Exim or Dovecot files or databases.
- Never invent FastPanel API endpoints; unsupported operations return `unsupported`.

## State

Phase 1 done (plan `docs/superpowers/plans/2026-12-15-phase-1-core.md`): Core module with sign-in,
users, roles, profile + 2FA, settings, activity log. Phases 2-5 done (plan
`docs/superpowers/plans/2026-12-15-phases-2-5-directory-and-mail.md`): `Company` (companies, company
switcher), `Employee` (departments, employees, CSV, `/me`, invitations), `Mail` (domains, read-only DNS
checks, mail account records, `MailServerProviderInterface` bound to `ManualProvider`: every server action
answers `unsupported`). Phase 6 (plan `docs/superpowers/plans/2026-12-15-phase-6-signatures.md`): `Signature`:
templates, designer, stored signatures, copying. Next: phase 7, the Roundcube plugin.

- Security rules already enforced by tests: only a Super Admin gives/edits Super Admin; the last active
  Super Admin cannot be deleted, demoted or deactivated; a non-Super Admin grants only permissions they
  hold; admin password resets end the account's sessions and are audited without values.
- Also enforced: one role per user, matched by its exact stored name and given only by someone holding
  every permission in it; staff = any role but Employee; an inactive account is signed out on its next
  admin request (`active` middleware) and deactivating or any password reset calls `User::endSessions()`;
  role, settings and 2FA changes are audited (no secrets); `AdminSeeder` only creates a missing admin.
- Isolation: company-owned entities use `BelongsToCompany` (nothing visible with nobody signed in; jobs and
  console use `forCompany()` / `withoutCompanyScope()`), `exists` rules go through `CurrentCompany::exists()`,
  another company's record is 404. `tests/Feature/IsolationMatrixTest.php` walks every admin route that takes a
  company-owned record: add a new entity's parameter to it.
- Reach: `activeCompanyIds()` is what a user may open (suspended companies are out), `companyIds()` every membership; an account that also belongs outside the actor's reach is a Super Admin's to change (`UserPolicy::manageAccount`).
- Whatever writes into "the current company" (add, import, bulk) sends the page's `company_id` (`lib/openedCompany.ts`) and calls `CurrentCompany::confirm()` / `requireConfirmed()`: another tab may have switched.
- New soft-deleted, company-owned entities: `AdminFilter::deleted()` + a `*.restore` route (`withTrashed`, the Delete permission), and an entry in `ActivityLogRows::SUBJECTS`.
- Employee profile requests: an employee edits only `Employee::SELF_EDITABLE` at `/me`; the company setting decides
  whether it waits as a `ProfileRequest` (one pending per employee, approve/reject on the model) or applies at once.
- Signatures: the designer publishes what its preview shows (`templates.publish` takes the whole form); every page shows them through `AccountSignatures::of()` + `SignatureCard.vue`.
- Roundcube pulls from `POST /api/v1/roundcube/identity` (contract and worked example: `docs/roundcube-api.md`, checked by `RoundcubeIdentityTest`); its only sign-in is `VerifyRoundcubeSignature`, and every refusal there is written, never thrown.
- Signature HTML is shown only in `SignatureFrame.vue` (empty `sandbox`) and copied only by `lib/copyHtml.ts`.
- Never run `migrate:fresh` or `--env=testing` on the dev database (there is no `.env.testing`): `php artisan
  migrate`, then `php artisan db:seed` (additive) for new permissions.
- Forms: `const form = useAppForm('post', route(...), {...})` + `<AppForm :form="form" @submit="form.submit()">`, every control with `name="its.key"` (no `:error`); what else the server needs goes in `form.transform` in setup. `FormsUseAppFormTest` enforces it.
- Live checks are Precognition on the route's own FormRequest (`live` middleware on `admin` and `me`): an `after()` hook adds an error only where `isChecking('field')` (`ChecksLiveFields`); sign-in, passwords and codes use plain `useForm`.
- File fields: rules in a constant, sent as `UploadLimits::from(...)`, given to `<ImageUpload :limits>`. Add a new `*.store/update` route to `PrecognitionTest::forms()`.
- Page names are module-first: `Core/Users/Index` → `Modules/Core/resources/js/Pages/Users/Index.vue`.

## Local

- Databases `maraqa_mail` and `maraqa_mail_testing` on Laragon MySQL (root, no password).
- `php artisan serve --port=8760` and `npm run dev`. Other projects hold 8000/8001/8010/8080/8710/8730/8740/8750.
- First setup: `php artisan migrate --seed`; the Super Admin comes from `ADMIN_*` in `.env` (no default password).
- Tests: `php artisan test` (PHPUnit, `Tests\DatabaseTestCase` on `maraqa_mail_testing`).
  Vitest: `npm run test:js` from PowerShell, not Git Bash.
