# Maraqa Mail Platform — tables and modules design

Date: 2026-12-15. Status: draft for the owner's approval. Scope of this document: the data model,
the module structure, tenant isolation and the integration contracts. Server discovery
(FastPanel / Roundcube versions) is still pending; the parts that depend on it are marked **[after discovery]**.

## 1. Intent

One admin site for the owner's companies (Mazaya `mazayaco.ps`, `ovaletestore.com`, `maraqatech.com`, more later),
in the spirit of the Google Workspace admin console. The platform is the single source of truth for each
employee's mail identity: name, job title, photo, company branding and email signature. Roundcube picks the
identity and signature up automatically when the employee logs in. Mailbox operations go through FastPanel
only where FastPanel officially supports them.

Success: an admin edits a signature template once, publishes it, and every employee of that company sees the
new signature the next time they open Roundcube, with nothing configured by the employee.

### Goals
- Companies, domains, departments, employees, mailboxes, signature templates, with tenant isolation.
- Bilingual identities (Arabic + English), because signatures are written in both (see the Mazaya signature in
  `D:\projects\shadi\email-signature\mazaya-signature.html`, which becomes the first built-in layout).
- Roundcube plugin `maraqa_identity_manager` that pulls the identity and signature for the logged-in mailbox.
- Read-only DNS health per domain (MX, SPF, DKIM, DMARC).

### Non-goals
- Replacing FastPanel, Roundcube, Exim or Dovecot; migrating mailboxes; touching mail configuration.
- Storing mailbox passwords in any form.
- Changing DNS records.
- Reading mail content.

### Anti-goals (a failure even if it "works")
- Any outage or delay of existing mail delivery.
- One company seeing another company's data through any route (page, API, file URL, validation message).
- A FastPanel operation reported as done when it was not.
- Code that ignores the owner's conventions (`core` @ `bf8a0e3`).

## 2. Constraints

- Hosting: a separate site on the FastPanel server itself, next to Roundcube (owner's decision).
- Stack (owner's decision): Laravel 13, PHP 8.4, MySQL (the server's), nwidart modules, Inertia + Vue 3 +
  TypeScript, Tailwind, spatie permission / medialibrary / activitylog / query-builder, astrotomic translatable.
  Package versions follow `D:\projects\brand4all\composer.json` (already on Laravel 13).
- Code shape: the owner's `core` conventions (`~/.claude/CLAUDE.md`). Admin layering as in crownsystem:
  controllers work with the models directly, logic on the models, services only for real processes
  (FastPanel adapter, DNS checker, signature renderer, image processing, Roundcube identity sync). No repositories.
- The platform never runs shell commands and never writes FastPanel, Roundcube, Exim or Dovecot files or tables.
- Its own MySQL database and user, with no grants on Roundcube's or FastPanel's databases.
- The site is public over HTTPS on its own subdomain (my call; the name is only `APP_URL`, chosen at deploy), because admins log
  in from anywhere and recipients' mail clients must load signature images (logo, public photo conversion) from it.
  The Roundcube identity endpoint answers only requests from `127.0.0.1` with a valid signature.

## 3. Approaches considered

| Approach | Trade-off | Decision |
|---|---|---|
| A. Laravel site on the FastPanel server + thin Roundcube plugin | Full admin UI and roles; plugin stays tiny and survives Roundcube updates; local network call | **Chosen** |
| B. Laravel site on a separate server + plugin over HTTPS | Mail server isolated from admin bugs; needs remote FastPanel access and a public signed API | Rejected by the owner (one server) |
| C. Everything inside Roundcube as a plugin | No Laravel; Roundcube has no roles, tenants or admin tables; hard to maintain | Rejected |

Tenancy inside approach A:

| Option | Trade-off | Decision |
|---|---|---|
| One database, `company_id` on owned tables, enforced by a global scope + policies | Super Admin and the Roundcube API see across companies with one query; few companies | **Chosen** (my call) |
| stancl/tenancy, one database per company (as in `core`) | Strong isolation, but cross-company views, the Roundcube lookup by email and FastPanel sync all need to cross databases | Rejected |

## 4. Modules

Every module: nwidart, `config/config.php` = `['name' => '...', 'table_prefix' => '...']`, the folders from
`core`'s Items (`Entities/`, `Enums/`, `Http/Controllers/Admin/`, `Http/Controllers/Api/V1/`, `Http/Requests/`,
`Transformers/V1/`, `Providers/` with module/Event/Route/Sidebar, `Lang/ar.json`, `database/{migrations,seeders}`,
`routes/{web,api}.php`), Vue pages in `resources/js/Pages/<Entity>/{Index,Add,Edit}.vue`.

| Module | Prefix | Owns |
|---|---|---|
| Core | (none) | users, roles/permissions, settings, activity log (audit), dashboard, admin shell, `ImageService`, sidebar |
| Company | `company_` | companies, company translations, company ↔ user access |
| Employee | `employee_` | departments, employees, their translations, social links |
| Mail | `mail_` | domains, DNS checks, mail accounts, mail server connections, sync logs, the `MailServerProviderInterface` + FastPanel adapter |
| Signature | `signature_` | templates, template versions, rendered signatures, the renderer, the Roundcube API |

Core's admin shell (layout, design tokens, components, `AdminFilter`, sidebar, language and dark mode) is taken
from brand4all, without its store parts. Its user/role pages are rewritten in the model-direct style.

The plugin `maraqa_identity_manager` lives in the same repo under `roundcube-plugin/maraqa_identity_manager/`
and is copied to Roundcube's `plugins/` folder on deploy.

## 5. Tables

Conventions for every table below: one table per migration file (`module:make-migration`, real timestamps),
translation table in its own file right after its parent, prefix inline via `config('<module>.table_prefix')`,
order `id()` · columns · `created_by` → users · `softDeletes()` · `timestamps()` · composite indexes.
Status columns are `integer` with an enum default. "Tenant" says how the row's company is known.

### 5.1 Core
- `users` (Laravel) + `add_company_id_to_users_table`? **No**: a user may reach several companies, see
  `company_company_user`. Users get `locale` and `status` like brand4all's users.
- spatie `roles`, `permissions` (+ `module_name` column as in core), `activity_log` (this is the audit log:
  model changes via `LogsActivity`, plus explicit `activity()` entries for security events such as password
  resets, mailbox suspension, publishing, failed signed requests).
- `jobs`, `failed_jobs`, `cache`, `sessions` in the database (no Redis on the server is assumed).

### 5.2 Company module
**`company_companies`** — the tenant itself.
`slug` unique · `website` · `primary_color` string 7 · `secondary_color` string 7 · `phone` ·
`profile_approval_required` bool default true · `status` int
(`CompanyStatus`: ACTIVE 1, INACTIVE 0, ARCHIVED 2) · `created_by` · soft deletes.
Media: `logo`, `favicon` (medialibrary). The default signature template is added by the Signature module (5.5).

**`company_company_translations`** — `company_id` cascade · `locale` · `name` · `legal_name` nullable ·
`address` nullable · `description` text nullable · unique (`company_id`, `locale`).

**`company_company_user`** — which companies a user may manage.
`company_id` cascade · `user_id` cascade · timestamps · unique (`company_id`, `user_id`).
Super Admin needs no rows (sees all). Company Admin / IT Admin see only their rows.

### 5.3 Employee module
**`employee_departments`** — tenant: `company_id`.
`company_id` cascade · `status` int · `sort_order` · `created_by` · soft deletes · index (`company_id`, `status`).

**`employee_department_translations`** — `department_id` · `locale` · `name` · unique (`department_id`, `locale`).

**`employee_employees`** — tenant: `company_id`.
`company_id` cascade · `department_id` nullable null-on-delete · `user_id` nullable (a login, when the employee
gets one) · `employee_number` nullable · `work_phone` · `mobile_phone` · `extension` · `website` · `status` int
(`EmployeeStatus`: ACTIVE 1, INACTIVE 0, LEFT 2) · `created_by` · soft deletes ·
unique (`company_id`, `employee_number`) · index (`company_id`, `status`).
Media: `photo` (single file; conversions `avatar` 96×96, `signature` 176×176, `thumb`).
The department must belong to the same company (checked in the FormRequest and in a `saving` hook).

**`employee_employee_translations`** — `employee_id` · `locale` · `first_name` · `last_name` · `job_title` nullable ·
`work_location` nullable · unique (`employee_id`, `locale`). Full name is an accessor (`first_name last_name`).

**`employee_profile_requests`** — employee self-service edits waiting for review. Tenant: `company_id`.
`company_id` cascade · `employee_id` cascade · `changes` json (only the self-editable fields: translations'
`job_title`/`work_location` are NOT self-editable; `mobile_phone`, `work_phone`, `extension`, social links and the
photo are) · `status` int (`ProfileRequestStatus`: PENDING, APPROVED, REJECTED) · `reviewed_by` nullable → users ·
`reviewed_at` · `review_note` text nullable · timestamps · index (`company_id`, `status`).
Media: `photo` (the proposed photo; moved to the employee on approval).
Whether review is needed is per company: `profile_approval_required` bool on `company_companies` (default true).
When false, the change applies at once and only the audit log keeps the history.

**`employee_social_links`** — `employee_id` cascade · `platform` int (`SocialPlatform`: LINKEDIN, X, FACEBOOK,
INSTAGRAM, WHATSAPP, OTHER) · `url` · `sort_order` · timestamps. Company-level links use the same table later if needed;
not in v1.

### 5.4 Mail module
**`mail_server_connections`** — global (Super Admin only). One row per mail server (today: one FastPanel).
`name` · `provider` int (`MailProvider`: FASTPANEL 1, MANUAL 0) · `base_url` · `credentials` text, cast
`encrypted:array`, hidden, never sent to the browser · `status` int (`ConnectionStatus`: UNKNOWN, OK, FAILING) ·
`last_checked_at` · `last_error` text nullable · `created_by` · soft deletes.
`MANUAL` means "no API": the platform records mailboxes but performs no server operations.

**`mail_domains`** — tenant: `company_id`.
`company_id` cascade · `server_connection_id` nullable · `name` unique (lower-case) · `dkim_selector` nullable ·
`status` int (`DomainStatus`: PENDING, VERIFIED, PROBLEM, INACTIVE) · `verified_at` · `last_checked_at` ·
`created_by` · soft deletes · index (`company_id`, `status`).
Moving a domain to another company is refused while it has mail accounts.

**`mail_dns_checks`** — tenant: through `domain_id`. History of read-only checks.
`domain_id` cascade · `mx_ok` bool · `spf_ok` bool · `dkim_ok` bool · `dmarc_ok` bool · `connect_ok` bool nullable ·
`result` json (raw records found and the messages shown to the admin) · `checked_at` · timestamps ·
index (`domain_id`, `checked_at`). Kept 90 days (scheduled prune).

**`mail_accounts`** — tenant: `company_id` (copied from the domain, enforced in a `saving` hook so every list
filters on one indexed column).
`company_id` · `domain_id` cascade · `employee_id` nullable null-on-delete · `local_part` · `email` unique
(lower-case, `local_part@domain`) · `type` int (`AccountType`: PERSONAL, SHARED, ALIAS) · `status` int
(`AccountStatus`: ACTIVE, SUSPENDED, PENDING, DELETED_ON_SERVER) · `quota_mb` nullable · `used_mb` nullable ·
`external_id` nullable (the id on FastPanel) · `last_synced_at` · `created_by` · soft deletes ·
unique (`domain_id`, `local_part`) · index (`company_id`, `status`) · index (`employee_id`).
An employee has many accounts (`shadi@`, `sales@`). A SHARED account still has one responsible employee or none.
No password column, ever.

**`mail_sync_logs`** — tenant: `company_id` nullable (null for server-wide runs).
`company_id` nullable · `server_connection_id` nullable · `account_id` nullable · `direction` int
(`SyncDirection`: FASTPANEL_PULL, FASTPANEL_PUSH, ROUNDCUBE_PULL) · `operation` string (e.g. `suspendMailbox`) ·
`status` int (`SyncStatus`: SUCCESS, FAILED, UNSUPPORTED, SKIPPED) · `message` text nullable · `context` json nullable
(never contains secrets: the adapter strips them) · `attempts` · `created_by` nullable · timestamps ·
index (`company_id`, `created_at`) · index (`status`, `created_at`).

### 5.5 Signature module
**`signature_templates`** — tenant: `company_id`, nullable = global template (Super Admin only).
`company_id` nullable cascade · `name` · `layout` string (built-in layout key, e.g. `mazaya-side-logo`) ·
`status` int (`TemplateStatus`: DRAFT, PUBLISHED, ARCHIVED) · `is_locked` bool (employees cannot edit the
signature in Roundcube) · `current_version_id` nullable (added after the versions table, same module) ·
`created_by` · soft deletes · index (`company_id`, `status`).

**`signature_template_versions`** — immutable once published.
`template_id` cascade · `version` int · `settings` json (colors, fonts, which fields show, disclaimer text per
locale, direction) · `html_ar` longText · `html_en` longText (generated from `layout` + `settings`, with
placeholders) · `published_at` nullable · `published_by` nullable → users · timestamps · unique (`template_id`, `version`).
Rollback = publish a copy of an older version as a new version (history is never rewritten).

**`signature_signatures`** — the rendered signature per mail account and language (the cache Roundcube reads).
`account_id` cascade · `template_version_id` · `locale` string 5 · `html` longText · `hash` string 64
(sha256 of html; Roundcube compares it) · `rendered_at` · `roundcube_synced_at` nullable · timestamps ·
unique (`account_id`, `locale`).
Rebuilt by a queued job when the employee, company, account or published version changes.

**Languages** (owner: "everything available"): each account has `signature_locales` (`ar`, `en` or both) and
`default_signature_locale`. With both, Roundcube gets two identities for the same address ("الاسم — عربي",
"Name — English"), the default one marked as such, so the employee picks the signature while composing.
Any template, in either language, may use fields of both languages (`{{ employee.name_ar }}`,
`{{ employee.name_en }}`, `{{ company.name_en }}`, ...): the Mazaya signature already mixes them.

**Assignment columns** (add-column migrations in the Signature module, the `add_branch_id_to_users_table` way):
`add_signature_template_id_to_company_companies_table`, `..._to_employee_departments_table`,
`..._to_employee_employees_table`, `..._to_mail_domains_table` (each nullable, null-on-delete) and
`add_signature_locales_to_mail_accounts_table` (`signature_locales` json, default `["ar"]`;
`default_signature_locale` string 5, default `ar`).
Which template applies to an account: employee → department → domain → company → none.

### 5.6 Ownership summary

| Table | Tenant key | Who can write |
|---|---|---|
| company_companies | itself | Super Admin; Company Admin edits own |
| company_company_user | company_id | Super Admin, Company Admin (own company, roles below their own) |
| employee_departments, employee_employees, employee_social_links | company_id | Company Admin |
| mail_domains, mail_dns_checks | company_id | Super Admin adds/moves domains; Company Admin runs checks |
| mail_accounts | company_id | Company Admin, IT Admin (assigned company) |
| mail_server_connections | global | Super Admin only |
| mail_sync_logs | company_id nullable | system only |
| signature_* | company_id nullable | Company Admin (own), Super Admin (global) |

Tables listed in the original brief and folded in: `audit_logs` → spatie `activity_log`;
`social_links` → `employee_social_links`; `user_company_assignments` → `company_company_user`;
`signatures` → `signature_signatures`.

## 6. Roles, permissions, tenant isolation

Roles (spatie, seeded): `Super Admin`, `Company Admin`, `IT Admin`, `Employee`.
Permissions per entity in core's style: `Company|Department|Employee|Domain|Mail Account|Signature Template
View List / Create / Update / Delete / View / Info`, plus specific ones: `Mail Account Suspend`,
`Mail Account Reset Password`, `Mail Account Delete On Server`, `Signature Template Publish`,
`Mail Server Connection Manage`, `Domain Check DNS`. Each module's `PermissionSeeder` as in core.

Roles are global (spatie teams off); `company_company_user` says which companies a user reaches. One user has
one role across all their companies (my call: no case of "admin here, IT there" is known; spatie teams can be
turned on later if one appears).

**Current company** (my call): the header has a company switcher stored in the session, like the Workspace
console. Lists and forms work inside the current company; new records go into it; `exists` rules use it.
A user with one company never sees the switcher. Super Admin may also choose "All companies" for lists,
but must pick a company before creating anything.

**Employee area** (owner: yes). A user with the `Employee` role is linked to exactly one employee
(`employee_employees.user_id`) and sees only `/{locale}/me`: their profile, their mail accounts, their signatures
(preview, copy HTML, copy rendered, download), a "Open webmail" link, and a form for the self-editable fields
(photo, phones, extension, social links) that creates an `employee_profile_requests` row or applies at once,
per the company setting. Admins review requests in the Employee module (`Employee Profile Request Review`).
Employee routes never take an employee id from the URL: everything is read from `auth()->user()->employee`.

How an employee signs in (my call): (1) **from Roundcube**: the plugin adds a "My profile" link that opens the
platform with a one-time signed token (60 s, single use) for the logged-in mailbox, which signs in the linked
user; (2) **invitation**: an admin sends an invitation to the employee's mailbox and the employee sets a
platform password (Laravel's password-reset flow). No login with the mailbox password: it would create a new
password-guessing door to every mailbox.

Isolation, at four levels:
1. **Query**: a `BelongsToCompany` trait in Core adds a global scope `company_id IN (user's companies)` unless the
   user is Super Admin or the code runs in a job/console/Roundcube-API context that sets the company explicitly.
   Route model binding goes through the scope, so another company's id is a 404.
2. **Validation**: every `exists` rule on a tenant table is scoped to the current company.
3. **Policy**: each entity has a policy; controllers call `$this->authorize()`; routes carry `->can(...)`.
4. **Files**: medialibrary on a private disk; employee photos are served through a signed route, except the
   `signature` conversion, which must be public for recipients (random path, no listing).

A test per tenant table proves Company A's admin gets 404 on Company B's rows (index, show, edit, update,
delete, and as an `exists` target).

## 7. Integration contracts

### 7.1 Mail server provider
`Modules\Mail\Interfaces\MailServerProviderInterface`: `testConnection`, `listDomains`, `listMailboxes`,
`getMailbox`, `createMailbox`, `updateMailbox`, `suspendMailbox`, `activateMailbox`,
`resetMailboxPassword(string $email, #[\SensitiveParameter] string $password)`, `deleteMailbox`, `getMailboxQuota`.
Each returns a `ProviderResult` (`success | failed | unsupported`, message, data). Adapters:
`ManualProvider` (everything `unsupported`), `FastPanelProvider` **[after discovery]**: built only on endpoints
confirmed on the installed version; anything unconfirmed returns `unsupported`.
Calls run in queued jobs with retries and a rate limit; each call writes a `mail_sync_logs` row.
Sync only adds or updates rows and flags `DELETED_ON_SERVER`; it never deletes anything anywhere.
Delete on server requires typing the address to confirm, the specific permission, and writes an audit entry.

Password reset flow (my call): the admin either types a password or presses "generate" (strong random); the
password is sent to the provider in the same request cycle's queued job payload only (encrypted job payload),
shown once on screen to the admin, never stored, logged, emailed or put in the activity log.
With `ManualProvider` the button is shown disabled with the reason ("not supported by this server").

API per entity (my call): v1 has no Sanctum `Api/V1` for admin entities, since nothing consumes it; the only
API is the Roundcube identity endpoint. Entity APIs follow core's `@OA` pattern if a consumer appears.

### 7.2 Roundcube plugin ↔ platform
- Plugin hook on login (exact hook names **[after discovery]**, against the installed Roundcube version) reads the
  username from Roundcube's authenticated session — never from the browser.
- It calls `POST http://127.0.0.1/<site>/api/v1/roundcube/identity` server-to-server with headers
  `X-Maraqa-Timestamp`, `X-Maraqa-Nonce`, `X-Maraqa-Signature` = HMAC-SHA256(secret, method + path + timestamp + nonce + body).
  The platform rejects timestamps older than 60 s, reused nonces (cache, 5 min), and bad signatures (audited),
  rate-limited per source.
- Response: for that one account only, a list of identities (one per language in `signature_locales`), each with
  display name, email, organization, signature `html`, `hash`, `is_default`, `is_locked`.
- A second signed endpoint issues the one-time "My profile" sign-in token for the same mailbox (section 6).
- The plugin updates the matching identity through Roundcube's own user/identity API (no SQL), only when `hash`
  changed; when `is_locked`, it makes the signature field read-only in the identity form. Identities the
  employee added for other addresses are left alone.
- The shared secret lives in the platform's `.env` and the plugin's `config.inc.php`, both outside git.

### 7.3 DNS checks
PHP `dns_get_record` only (MX, TXT for SPF, `_dmarc.<domain>`, `<selector>._domainkey.<domain>`), daily by the
scheduler and on demand. The optional port check connects only to the host of the domain's own
`mail_server_connections` row, ports 25/465/587/993 — never to an address typed by a user (SSRF).

### 7.4 Profile photos — what is and is not possible
- A. Platform photo: fully managed here.
- B. Roundcube: possible only through the plugin (e.g. showing the employee's photo for internal senders);
  method **[after discovery]**.
- C. External recipients: no SMTP standard carries a personal photo. Options documented for the owner:
  BIMI (company logo only, needs DMARC enforcement and usually a paid certificate), Gravatar (per address,
  managed by the person), the photo inside the signature (works everywhere images are shown).
  The UI will say this plainly; it will not promise Gmail-style sender photos.

## 8. Signature rendering
- A template is a built-in table-based layout + settings, so admins cannot produce broken email HTML.
  Super Admin may also edit the HTML directly; that HTML goes through `symfony/html-sanitizer`
  (tables, inline styles, images, links only).
- Placeholders (`{{ employee.full_name }}`, `{{ company.logo_url }}`, ...) are replaced by our renderer with
  escaped values. Blade is never run on template content.
- Images are absolute HTTPS URLs; no scripts, no external CSS, no web fonts required (font stack with Tahoma/Arial).
- Preview: desktop and mobile widths, copy HTML, copy rendered, download `.html`.

## 9. Testing
Pest/PHPUnit with `RefreshDatabase` on a MySQL test database. Mandatory: tenant isolation per table, permission
per route, Roundcube API (valid / expired / replayed / wrong signature / unknown mailbox / other company),
renderer escaping, provider `unsupported` paths, no password in logs, responses or activity log.

## 10. Build order (phases)
1. Project setup + Core (auth, roles, admin shell, activity log, settings).
2. Company module + tenant isolation tests.
3. Mail domains + DNS checks.
4. Employee module (departments, employees, photos, CSV import/export, invitations, employee area,
   profile requests).
5. Mail accounts (records only, `ManualProvider`).
6. Signature templates, versions, renderer, designer, preview — the first usable release.
7. Roundcube plugin, on a test mailbox first. **[after discovery]**
8. FastPanel adapter. **[after discovery]**
9. Dashboard, sync monitoring, documentation.

## 11. Left to the builder
Vue component breakdown, exact enum labels and colors, CSV column format, chart choice on the dashboard,
image conversion sizes (within the limits above), queue worker setup on the server (cron-driven
`queue:work --stop-when-empty` if no supervisor is available).
