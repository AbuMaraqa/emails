# Phases 2–5 — Companies, domains, employees and mail accounts Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An admin can add companies, their domains (with read-only DNS health), departments and employees, record every mail account and link it to its employee, while each company sees only its own data; employees get their own area at `/me`.

**Architecture:** Three new nwidart modules — `Company` (`company_`), `Employee` (`employee_`), `Mail` (`mail_`) — on top of phase 1's `Core`. Isolation: one database, `company_id` on owned tables, a `BelongsToCompany` global scope driven by a session "current company", scoped validation and policies. No server is touched: mail accounts are records; the mail-server provider is `ManualProvider`, which answers `unsupported` to every operation.

**Tech Stack:** as phase 1 (Laravel 13, MySQL, nwidart, Inertia + Vue 3 + TS, spatie permission/activitylog/medialibrary/query-builder, astrotomic translatable). No new Composer packages; CSV via PHP's `fputcsv`/`fgetcsv`.

**Spec:** `docs/superpowers/specs/2026-12-15-maraqa-mail-design.md` — sections 5.2, 5.3, 5.4 (domains, dns checks, accounts, sync logs, server connections), 6 (roles, current company, employee area, isolation), 7.1 (provider contract), 7.3 (DNS), 10 phases 2–5.

## Global Constraints

- Everything in phase 1's plan Global Constraints still applies (`docs/superpowers/plans/2026-12-15-phase-1-core.md`), plus `D:\projects\maraqa-mail\CLAUDE.md` (its "State" rules are enforced by tests and must stay green).
- Branch `phases-2-5` created from `phase-1-core` (phase 1 is not merged yet).
- Owner entity shape (copy `D:\projects\core` @ `bf8a0e3` `Modules/Items/Entities/Category.php`): `extends Model implements TranslatableContract, HasMedia`; traits `HasFactory, InteractsWithMedia, Translatable, SoftDeletes, LogsActivity`; constructor `parent::__construct($attributes); $this->setTable(config('<module>.table_prefix') . '<table>');` (translation models too); `$fillable`; `$casts` with enum casts; `$translatedAttributes`; `$useTranslationFallback = true`; `createdBy()`; `getActivitylogOptions()` verbatim with `dontLogEmptyChanges()`. Translations are filled explicitly per locale (`translateOrNew($locale)->fill(...)`), never from `request()` inside a model hook.
- Owner migration shape (copy `Modules/Items/database/migrations/2025_07_13_061624_create_categories_table.php` and `..._061645_create_category_translations_table.php`): made with `php artisan module:make-migration`, one table per file, translation table right after its parent, prefix inline, order `id()` · blank · columns · `created_by` FK users · blank · `softDeletes()` · `timestamps()` · composite indexes; translation table: `{parent}_id` cascade, `locale` string 5 index, fields, timestamps, `unique([fk, locale])`; status columns `integer` with enum default.
- Enums int-backed, UPPER_CASE, `getLabel()` with `__()`, `getColor()`, `options()` (like `Modules\Core\Enums\UserStatus`).
- Every module: `config/config.php` with `table_prefix`, `PermissionSeeder` in core's shape (each permission given to `Super Admin`; defaults for `Company Admin` / `IT Admin` applied only when that role has none of the module's permissions yet), `<Module>DatabaseSeeder`, `SidebarServiceProvider` (sections: `Directory` 10–29, `Mail` 30–49), `Lang/ar.json`, enabled in `modules_statuses.json`.
- Isolation is never UI-only: every tenant table gets a test that a Company Admin of company A receives **404** on company B's rows (index excludes them, show/edit/update/delete 404, and B's id is rejected by every `exists` rule that points at that table).
- Mailbox passwords: no column, no field, no log, anywhere.
- Arabic texts for every `__()`/`t()` key; replies and copy in plain Arabic (ux-araby).

## Review Focus

1. A Company Admin switches the "current company" in the session (forged request) to a company they do not belong to: expect refusal (403) and the session unchanged. (Task 2)
2. A Super Admin in "All companies" mode tries to create a department/domain/employee/account: expect a clear error asking to pick a company, never a row with `company_id = null`. (Tasks 2, 6, 7, 8, 11)
3. An employee of company A is given department of company B, or an account on a domain of company B: expect a validation error. (Tasks 8, 11)
4. CSV import with a malicious formula cell (`=HYPERLINK(...)`) or a 10 000-row file: export neutralises formulas (prefix `'`), import refuses more than 2 000 rows with a message. (Task 9)
5. An employee signs in and opens `/me` of another employee by guessing ids, or opens any `/admin` URL: no id in `/me` URLs; `/admin` is 403. (Task 10)

---

### Task 1: Company module and the companies table

**Files:**
- Create: `Modules/Company/` (nwidart skeleton like `Modules/Core`: `module.json`, `composer.json`, `config/config.php` = `['name' => 'Company', 'table_prefix' => 'company_']`, `Providers/{CompanyServiceProvider,EventServiceProvider,RouteServiceProvider,SidebarServiceProvider}.php`, `Lang/ar.json`, `routes/web.php`)
- Create migrations: `create_companies_table` (`slug` unique, `website` nullable, `primary_color` string 7 default `#1B2A5E`, `secondary_color` string 7 default `#A88433`, `phone` nullable, `profile_approval_required` bool default true, `status` int default 1, `created_by`), `create_company_translations_table` (`name`, `legal_name` nullable, `address` nullable, `description` text nullable), `create_company_user_table` (`company_id` cascade, `user_id` cascade, timestamps, unique pair)
- Create: `Modules/Company/Entities/{Company,CompanyTranslation}.php`, `Modules/Company/Enums/CompanyStatus.php` (`ACTIVE = 1`, `INACTIVE = 0`, `ARCHIVED = 2`)
- Create: `Modules/Company/database/seeders/{CompanyDatabaseSeeder,PermissionSeeder}.php`
- Modify: `Modules/Core/Entities/User.php` (add `companies(): BelongsToMany`), `modules_statuses.json`
- Test: `tests/Feature/Company/CompanyModelTest.php`

**Interfaces:**
- Produces: `Company` with `translatedAttributes = ['name', 'legal_name', 'address', 'description']`, media collections `logo` and `favicon` (single file, png/jpeg/webp/svg excluded), `users(): BelongsToMany`, `isActive(): bool`; `User::companies()`; `User::companyIds(): array<int>` (cached per request).
- Produces permissions: `Company View List|Create|Update|Delete|View` (module `Company Management`), `Company Manage Admins`. Defaults: Company Admin gets `Company View List`, `Company View`, `Company Update`.

- [ ] **Step 1: Write the failing test** `CompanyModelTest`: `test_company_has_translated_name_per_locale` (save ar + en names, read back under each locale), `test_company_users_relation`, `test_user_company_ids`, `test_permissions_are_seeded_and_given_to_super_admin`.
- [ ] **Step 2:** `php artisan test --filter=CompanyModelTest` → FAIL (class missing).
- [ ] **Step 3:** Implement the module, migrations, entities, enum, seeders.
- [ ] **Step 4:** `php artisan migrate:fresh --seed && php artisan test --filter=CompanyModelTest` → PASS; full `php artisan test` → PASS.
- [ ] **Step 5:** Commit `feat(company): company module and companies table`.

### Task 2: Current company and tenant isolation

**Files:**
- Create: `Modules/Core/Traits/BelongsToCompany.php`, `Modules/Core/Support/CurrentCompany.php`, `app/Http/Middleware/SetCurrentCompany.php` (alias `company`, added to the admin group after `staff`), `Modules/Company/Http/Controllers/Admin/CurrentCompanyController.php` (route `current-company.update`, PUT `/{locale}/admin/current-company`)
- Create: `resources/js/Components/layout/CompanySwitcher.vue` (in `AppHeader`, hidden when the user has one company)
- Modify: `app/Http/Middleware/HandleInertiaRequests.php` (shared `companies`: list of `{id, name}` the user may use; `currentCompany`: `{id, name} | null`)
- Test: `tests/Feature/Company/CurrentCompanyTest.php`

**Interfaces:**
- Produces: `CurrentCompany` (singleton): `id(): ?int`, `company(): ?Company`, `set(?int $id): void` (session key `current_company_id`), `allowedIds(User $user): array<int>|null` (null = Super Admin, all), `require(): int` (throws `ValidationException` on key `company` with `"Choose a company first."` when null).
- Produces: `BelongsToCompany` trait: global scope — Super Admin with current = null → no filter; current set → `where company_id = current`; non-Super Admin → `where company_id in allowedIds` AND (if current set) `= current`. `creating` hook fills `company_id` from `CurrentCompany::require()` when empty. `scopeForCompany(Builder, int)` and `withoutCompanyScope()` for jobs/console (explicit only). `company(): BelongsTo`.
- Produces: rule helper `CurrentCompany::exists(string $table, string $column = 'id'): Exists` — an `exists` rule constrained to the current company (or the user's allowed companies when none is current).
- Middleware `SetCurrentCompany`: a non-Super Admin with exactly one company always has it as current; with several, the session value must be one of them, else the first is used; a Super Admin may have null ("All companies").
- `Company` itself is scoped for non-Super Admins to `allowedIds` (a scope on the model, not the trait).

- [ ] **Step 1: Write the failing tests** (`CurrentCompanyTest`): `test_single_company_admin_has_it_as_current`, `test_switching_to_an_allowed_company`, `test_switching_to_a_foreign_company_is_forbidden` (403, session unchanged), `test_super_admin_may_choose_all_companies`, `test_company_admin_lists_only_their_companies` (companies index later reads this; here assert `Company::query()->pluck('id')` as that user), `test_shared_props_carry_companies_and_current`.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run → PASS; full suite PASS.
- [ ] **Step 5:** Commit `feat(core): current company and tenant scope`.

### Task 3: Companies admin

**Files:**
- Create: `Modules/Company/Http/Controllers/Admin/CompanyController.php` (`index, add, store, edit, update, destroy` + `status` PUT for activate/deactivate/archive), `Modules/Company/Http/Requests/Admin/CompanyRequest.php`, `Modules/Company/Policies/CompanyPolicy.php`
- Create: `Modules/Company/resources/js/Pages/Company/{Index,Add,Edit,CompanyFields}.vue` (name/legal name/address/description per locale ar+en, website, phone, colors via `ColorInput`, logo + favicon via `ImageUpload`, profile approval toggle, status)
- Modify: `Modules/Company/routes/web.php` (`companies.*`), sidebar (`Directory`, sort 10)
- Test: `tests/Feature/Company/CompanyPagesTest.php`

**Interfaces:**
- Consumes: `CurrentCompany`, `ImageService`.
- Produces: only Super Admin creates/deletes companies; Company Admin edits own (policy `update`: company id in `allowedIds`); delete = soft delete, refused while the company has domains (message `"This company still has domains."`, checked once Task 5 exists — write the check against the relation and add the test in Task 5).
- Logo/favicon: png/jpeg/webp, max 2 MB, `dimensions:max_width=4000,max_height=4000`, stored through `ImageService` (logo ≤ 600 px wide, favicon 64×64).

- [ ] **Step 1: Failing tests:** `test_super_admin_creates_company_with_both_languages_and_logo` (`UploadedFile::fake()->image`), `test_company_admin_sees_and_edits_only_own_company` (index count 1; edit of other → 404), `test_company_admin_cannot_create_or_delete_companies` (403), `test_archiving_and_reactivating`, `test_colors_must_be_hex`.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement. **Step 4:** Run → PASS; full suite. **Step 5:** Commit `feat(company): companies admin`.

### Task 4: Users belong to companies

**Files:**
- Modify: `Modules/Core/Http/Controllers/Admin/UserController.php`, `Modules/Core/Http/Requests/Admin/UserRequest.php`, `Modules/Core/resources/js/Pages/Users/{UserFields,Add,Edit,Index}.vue` (multi-select `companies`, column + filter `company`)
- Test: `tests/Feature/Core/UserCompaniesTest.php`

**Interfaces:**
- `UserRequest`: `companies` array of ids, each must be in the actor's `allowedIds` (Super Admin: any); required (min 1) for every role except `Super Admin` (Super Admin gets none, sees all).
- Users list for a non-Super Admin: users who share at least one company with them; Super Admins are listed only to Super Admins. Edit/update/delete of a user outside that set → 404.
- A Company Admin can neither add nor remove a company they do not belong to on another user (their foreign companies on that user are kept untouched on save).

- [ ] **Step 1: Failing tests:** `test_super_admin_assigns_companies`, `test_company_admin_only_assigns_own_companies` (foreign id → error on `companies.0`), `test_company_admin_lists_only_users_of_their_companies`, `test_user_of_other_company_is_404_for_company_admin`, `test_foreign_assignments_are_kept_when_company_admin_saves`, `test_non_super_admin_role_requires_a_company`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS + full suite. **Step 5:** Commit `feat(core): users belong to companies`.

### Task 5: Mail module and domains

**Files:**
- Create: `Modules/Mail/` skeleton (`table_prefix` `mail_`), migrations `create_server_connections_table` (spec 5.4: `name`, `provider` int, `base_url` nullable, `credentials` text nullable, `status` int, `last_checked_at`, `last_error`, `created_by`, soft deletes), `create_domains_table` (spec 5.4 columns; `name` unique; `dkim_selector` nullable; `status` int default PENDING), entities `ServerConnection` (`credentials` cast `encrypted:array`, `$hidden`), `Domain` (uses `BelongsToCompany`), enums `MailProvider` (`MANUAL = 0`, `FASTPANEL = 1`), `ConnectionStatus` (`UNKNOWN = 0`, `OK = 1`, `FAILING = 2`), `DomainStatus` (`PENDING = 0`, `VERIFIED = 1`, `PROBLEM = 2`, `INACTIVE = 3`)
- Create: `Modules/Mail/Http/Controllers/Admin/DomainController.php`, `Modules/Mail/Http/Requests/Admin/DomainRequest.php`, `Modules/Mail/Policies/DomainPolicy.php`, `Modules/Mail/resources/js/Pages/Domain/{Index,Add,Edit,DomainFields}.vue`, permission seeder, sidebar (`Mail`, sort 30)
- Modify: `Modules/Company/Entities/Company.php` (`domains(): HasMany`), `CompanyController::destroy` (refuse with domains)
- Test: `tests/Feature/Mail/DomainPagesTest.php`

**Interfaces:**
- Permissions: `Domain View List|Create|Update|Delete|View`, `Domain Check DNS`; Company Admin defaults: `Domain View List`, `Domain View`, `Domain Check DNS`. Only Super Admin creates/moves/deletes domains (`Domain Create|Update|Delete` not given to Company Admin).
- `DomainRequest`: `name` lower-cased, trimmed, valid hostname (`/^(?!-)([a-z0-9-]{1,63}\.)+[a-z]{2,63}$/`), unique among non-deleted; `company_id` required, exists in companies; moving to another company refused while it has accounts (Task 11 adds that test).
- No `ServerConnection` pages in this plan (it stays empty; phase 8 adds them).

- [ ] **Step 1: Failing tests:** `test_super_admin_adds_domain_to_company` (`' MazayaCo.PS '` stored as `mazayaco.ps`), `test_domain_name_must_be_a_hostname` (`http://x`, `x`, `-a.com` rejected), `test_company_admin_sees_only_own_domains_and_cannot_add`, `test_domain_of_other_company_is_404`, `test_company_with_domains_cannot_be_deleted`, `test_server_connection_credentials_are_encrypted_and_hidden` (raw DB value ≠ plaintext; `toArray()` lacks `credentials`).
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS + full suite. **Step 5:** Commit `feat(mail): domains`.

### Task 6: DNS health checks (read-only)

**Files:**
- Create: migration `create_dns_checks_table` (spec 5.4), entity `DnsCheck`, `Modules/Mail/Interfaces/DnsResolverInterface.php` (`records(string $host, int $type): array`), `Modules/Mail/Support/PhpDnsResolver.php` (wraps `dns_get_record`, returns `[]` on failure), `Modules/Mail/Services/DnsCheckService.php`, `Modules/Mail/Console/CheckDomainsDnsCommand.php` (`mail:check-dns`, scheduled daily 03:00), prune of checks older than 90 days (`Prunable` on `DnsCheck`)
- Modify: `DomainController` (`check` POST → runs the service now, `->can('Domain Check DNS')`, throttle `6,1`), domain Edit/Index pages (health badges, last result per record, "Check now")
- Test: `tests/Feature/Mail/DnsCheckTest.php` (binds a fake resolver), `tests/Unit/Mail/DnsCheckServiceTest.php`

**Interfaces:**
- `DnsCheckService::check(Domain $domain): DnsCheck` — MX: at least one MX record; SPF: exactly one TXT starting `v=spf1`; DMARC: TXT at `_dmarc.<domain>` starting `v=DMARC1`; DKIM: if `dkim_selector` set, TXT at `<selector>._domainkey.<domain>` containing `p=` with non-empty key, else `dkim_ok = false` with message `"No DKIM selector set."`; `connect_ok = null` (port checks come with server connections in phase 8). Stores `result` json (records found + Arabic-ready message keys), sets domain `status` VERIFIED when MX+SPF+DMARC ok, else PROBLEM, and `last_checked_at`.
- The service never writes DNS and never connects to any host.

- [ ] **Step 1: Failing tests:** unit — `test_all_records_present_is_verified`, `test_two_spf_records_fail`, `test_missing_dmarc_is_problem`, `test_dkim_without_selector`, `test_resolver_failure_is_problem_not_exception`; feature — `test_check_now_button_runs_check_for_own_domain`, `test_check_now_on_foreign_domain_is_404`, `test_command_checks_every_active_domain`, `test_old_checks_are_pruned`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS + full suite. **Step 5:** Commit `feat(mail): read-only dns health checks`.

### Task 7: Employee module and departments

**Files:**
- Create: `Modules/Employee/` skeleton (`employee_`), migrations `create_departments_table` (spec 5.3), `create_department_translations_table` (`name`), entities `Department`, `DepartmentTranslation` (`BelongsToCompany`), enum `DepartmentStatus` (`ACTIVE = 1`, `INACTIVE = 0`), controller/request/policy/pages `Department/{Index,Add,Edit,DepartmentFields}.vue`, permission seeder, sidebar (`Directory`, sort 12)
- Test: `tests/Feature/Employee/DepartmentPagesTest.php`

**Interfaces:**
- Permissions `Department View List|Create|Update|Delete|View`; Company Admin gets all five by default.
- Delete refused while employees are in it (`"This department still has employees."`, test added in Task 8).

- [ ] **Step 1: Failing tests:** `test_company_admin_creates_department_in_current_company`, `test_super_admin_in_all_companies_must_choose_a_company` (error on `company`), `test_department_of_other_company_is_404`, `test_names_in_both_languages`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS + full suite. **Step 5:** Commit `feat(employee): departments`.

### Task 8: Employees

**Files:**
- Create: migrations `create_employees_table` (spec 5.3), `create_employee_translations_table` (`first_name`, `last_name`, `job_title` nullable, `work_location` nullable), `create_social_links_table` (spec 5.3); entities `Employee` (`BelongsToCompany`, media `photo` single, conversions `avatar` 96×96, `signature` 176×176, `thumb` 48×48), `EmployeeTranslation`, `SocialLink`; enums `EmployeeStatus` (`ACTIVE = 1`, `INACTIVE = 0`, `LEFT = 2`), `SocialPlatform` (`LINKEDIN = 1`, `X = 2`, `FACEBOOK = 3`, `INSTAGRAM = 4`, `WHATSAPP = 5`, `OTHER = 9`)
- Create: controller/request/policy, pages `Employee/{Index,Add,Edit,EmployeeFields}.vue` (photo upload with crop-free square preview; names and titles in ar + en; phones; department select; social links repeater), permission seeder, sidebar (`Directory`, sort 14)
- Test: `tests/Feature/Employee/EmployeePagesTest.php`

**Interfaces:**
- Permissions `Employee View List|Create|Update|Delete|View`; Company Admin all by default; IT Admin `Employee View List`, `Employee View`.
- `EmployeeRequest`: `department_id` via `CurrentCompany::exists(...)`; `employee_number` unique per company; phones `regex:/^[0-9+\-\s()]{6,20}$/`; social `url` must be `https://`; photo png/jpeg/webp ≤ 5 MB, `dimensions:min_width=200,min_height=200,max_width=6000,max_height=6000`.
- `Employee::fullName(?string $locale = null): string`.

- [ ] **Step 1: Failing tests:** `test_company_admin_creates_employee_with_photo_and_links`, `test_department_of_other_company_is_rejected`, `test_employee_of_other_company_is_404`, `test_employee_number_unique_per_company_only`, `test_photo_conversions_exist`, `test_department_with_employees_cannot_be_deleted`, `test_non_https_social_link_rejected`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS + full suite. **Step 5:** Commit `feat(employee): employees`.

### Task 9: Employees CSV import/export and bulk actions

**Files:**
- Create: `Modules/Employee/Services/EmployeeCsvService.php` (`export(Builder $query): StreamedResponse`, `import(UploadedFile $file, int $companyId): ImportResult`), `Modules/Employee/Support/ImportResult.php` (`created`, `updated`, `errors: list<array{line:int,message:string}>`), routes `employees.export` (GET), `employees.import` (POST), `employees.bulk` (POST: `action` in `activate|deactivate|delete`, `ids` array via `CurrentCompany::exists`)
- Modify: `Employee/Index.vue` (export button, import dialog with a downloadable template, row selection + bulk menu)
- Test: `tests/Feature/Employee/EmployeeCsvTest.php`

**Interfaces:**
- Columns (header row, UTF-8 with BOM): `employee_number,first_name_ar,last_name_ar,first_name_en,last_name_en,job_title_ar,job_title_en,department_ar,work_phone,mobile_phone,extension,status`. Import upserts by `employee_number` within the current company; unknown department name → error on that line; max 2 000 data rows, max 2 MB.
- Export neutralises cells starting with `= + - @` or tab/CR by prefixing `'`.

- [ ] **Step 1: Failing tests:** `test_export_contains_only_current_company`, `test_export_neutralises_formulas`, `test_import_creates_and_updates_by_number`, `test_import_reports_line_errors_without_partial_garbage` (valid lines saved, invalid listed), `test_import_refuses_more_than_2000_rows`, `test_bulk_deactivate_ignores_foreign_ids` (validation error).
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS + full suite. **Step 5:** Commit `feat(employee): csv import/export and bulk actions`.

### Task 10: Employee area and invitations

**Files:**
- Create: `Modules/Employee/Http/Controllers/Me/{ProfileController,InvitationController}.php` — `InvitationController` lives in Admin (`employees.invite` POST); `Me` routes `/{locale}/me` group `auth, verified, active, employee`; middleware `app/Http/Middleware/EnsureEmployee.php` (alias `employee`: user must be linked to an employee, else 403)
- Create: `Modules/Employee/resources/js/Pages/Me/Index.vue` (photo, names, title, department, company, phones, links; "My mail accounts" section filled in Task 11), layout `resources/js/Layouts/EmployeeLayout.vue` (simple header: name, language, dark mode, sign out)
- Modify: `app/Http/Responses/{LoginResponse,TwoFactorLoginResponse}.php` (a user who is not staff but is linked to an employee → `me.index`); `employees.user_id` already exists from Task 8's migration
- Test: `tests/Feature/Employee/EmployeeAreaTest.php`

**Interfaces:**
- `Employee::invite(): User` — creates (or reuses by e-mail) a `User` with role `Employee`, status active, random unusable password, links `employees.user_id`, and sends Laravel's password-reset notification (the e-mail address comes from the employee's first PERSONAL mail account once Task 11 exists; until then from an `email` input on the invite dialog, validated `email`). Audited (`invited`).
- `/me` reads only `auth()->user()->employee`; no ids in URLs.

- [ ] **Step 1: Failing tests:** `test_inviting_creates_employee_user_and_sends_link`, `test_employee_lands_on_me_after_login`, `test_me_shows_only_own_profile`, `test_employee_still_gets_403_on_admin`, `test_staff_without_employee_record_gets_403_on_me`, `test_inviting_employee_of_other_company_is_404`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS + full suite. **Step 5:** Commit `feat(employee): employee area and invitations`.

### Task 11: Mail accounts (records) and the provider contract

**Files:**
- Create: migrations `create_accounts_table` (spec 5.4; no password column), `create_sync_logs_table` (spec 5.4); entities `Account` (`BelongsToCompany`; `saving` hook copies `company_id` from the domain and refuses a mismatch), `SyncLog`; enums `AccountType` (`PERSONAL = 1`, `SHARED = 2`, `ALIAS = 3`), `AccountStatus` (`ACTIVE = 1`, `SUSPENDED = 2`, `PENDING = 0`, `DELETED_ON_SERVER = 9`), `SyncDirection`, `SyncStatus` (spec 5.4)
- Create: `Modules/Mail/Interfaces/MailServerProviderInterface.php` (spec 7.1 methods), `Modules/Mail/Support/ProviderResult.php` (`static success(array $data = [])`, `static failed(string $message)`, `static unsupported(string $operation)`; `isSuccess()`, `isUnsupported()`), `Modules/Mail/Services/Providers/ManualProvider.php` (every method returns `unsupported`), bound to the interface in `MailServiceProvider` (always `ManualProvider` in this plan)
- Create: controller/request/policy, pages `Account/{Index,Add,Edit,AccountFields}.vue` (local part + domain select → shows full address; employee select; type; status; quota MB; "Server actions" card listing Create on server / Suspend / Reset password / Delete on server as disabled buttons with the reason "Not supported by this server yet"), permission seeder, sidebar (`Mail`, sort 32)
- Modify: `Me/Index.vue` + controller (list own accounts), `Employee/Edit.vue` (accounts of this employee), invitation default e-mail (first PERSONAL account), `DomainRequest` (refuse moving a domain with accounts)
- Test: `tests/Feature/Mail/AccountPagesTest.php`, `tests/Unit/Mail/ManualProviderTest.php`

**Interfaces:**
- Permissions `Mail Account View List|Create|Update|Delete|View`, `Mail Account Suspend`, `Mail Account Reset Password`, `Mail Account Delete On Server`; Company Admin and IT Admin get View List/Create/Update/View by default (no Delete, no server ops).
- `AccountRequest`: `local_part` lower-cased, `regex:/^[a-z0-9]([a-z0-9._-]{0,62}[a-z0-9])?$/`; `domain_id` via `CurrentCompany::exists('mail_domains')`; full address unique; `employee_id` nullable via `CurrentCompany::exists('employee_employees')`; `quota_mb` nullable int 1–1 048 576; no `password` key accepted (`prohibited`).
- Deleting an account here = soft delete of the record only (message makes clear the mailbox on the server is untouched); every server action returns the `unsupported` result as a flash error and writes a `SyncLog` row with status `UNSUPPORTED`.

- [ ] **Step 1: Failing tests:** `test_company_admin_records_account_for_own_domain_and_employee`, `test_domain_of_other_company_rejected`, `test_employee_of_other_company_rejected`, `test_account_of_other_company_is_404`, `test_address_is_unique_and_lower_case`, `test_password_field_is_prohibited`, `test_server_action_reports_unsupported_and_logs`, `test_domain_with_accounts_cannot_move_company`, `test_employee_sees_own_accounts_on_me`; unit `test_manual_provider_answers_unsupported_for_every_method`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS + full suite. **Step 5:** Commit `feat(mail): mail accounts and provider contract`.

### Task 12: Close

**Files:**
- Modify: `CLAUDE.md` (State: phases 2–5 done, isolation rules, module list), `README.md` (what an admin can do now, in short)

- [ ] **Step 1:** `php artisan migrate:fresh --seed`; `php artisan test` → 0 failures; `npm run typecheck` → 0 errors; `npm run build` → ok; `npm run test:js` (PowerShell) → pass.
- [ ] **Step 2:** Add a cross-module isolation test `tests/Feature/IsolationMatrixTest.php`: for every route named `*.edit|*.update|*.destroy` of `companies, departments, employees, domains, accounts`, a Company Admin of A hitting B's record gets 404 (data-provider over route names).
- [ ] **Step 3:** Commit `docs: phases 2-5 notes` (and the matrix test).

### Task 13: Employee profile requests (spec 5.3 and 6; missed when this plan was first written)

**Files:**
- Create: migration `create_profile_requests_table` (`employee_profile_requests`, spec 5.3: `company_id` cascade, `employee_id` cascade, `changes` json, `status` int default PENDING, `reviewed_by` nullable → users null-on-delete, `reviewed_at`, `review_note` text nullable, timestamps, index (`company_id`, `status`)), entity `ProfileRequest` (`BelongsToCompany`, private single-file media `photo`), enum `ProfileRequestStatus` (`PENDING = 0`, `APPROVED = 1`, `REJECTED = 2`)
- Create: `Me/ProfileController::update` (PUT `/{locale}/me`, name `me.update`), `Http/Requests/Me/ProfileRequest.php`, edit form on `Me/Index.vue` with the state of the last request
- Create: `Http/Controllers/Admin/ProfileRequestController.php` (`index`, `approve`, `reject`), pages `ProfileRequest/Index.vue` (old → new values side by side, photo preview), sidebar (`Directory`, sort 16)
- Test: `tests/Feature/Employee/ProfileRequestTest.php`; `IsolationMatrixTest` gains the `profileRequest` parameter

**Interfaces:**
- Self-editable fields, and no others: `photo`, `work_phone`, `mobile_phone`, `extension`, social links. Same rules as `EmployeeRequest`. Any other key is ignored, never stored.
- `profile_approval_required = true` → one PENDING request per employee (a new submission replaces the pending one); the employee record does not change until approval. `false` → applied at once.
- `ProfileRequest::approve(User $reviewer)` / `reject(User $reviewer, ?string $note)`: in a transaction with a row lock; only a PENDING request can be reviewed. Audited.
- Permission `Employee Profile Request Review` (Company Admin default; given even when the role already has other Employee permissions, because it is its own group).

- [ ] **Step 1: Failing tests:** `test_request_waits_for_approval`, `test_approval_applies_fields_links_and_photo`, `test_rejection_changes_nothing_and_shows_the_note`, `test_applies_at_once_when_approval_is_off`, `test_job_title_name_and_company_cannot_be_changed_by_the_employee`, `test_second_submission_replaces_the_pending_one`, `test_reviewed_request_cannot_be_reviewed_again`, `test_request_of_other_company_is_404`, `test_user_without_permission_gets_403`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS + full suite. **Step 5:** Commit `feat(employee): profile requests`.
