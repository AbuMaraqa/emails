# Phase 6 — Signatures Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An admin picks a ready layout for a company, adjusts it with a live preview and publishes it; every mail account then has a finished signature (employee photo, name, title, phones, company logo) that the admin or the employee copies into Roundcube, Outlook or Gmail.

**Architecture:** A `Signature` module (`signature_`). A template is a built-in table-based layout plus settings; a published version is immutable. A renderer turns version + account into HTML, stored per account and language in `signature_signatures`, which the Roundcube plugin of phase 7 will read. Images come from one public, session-free route with addresses that never change.

**Tech Stack:** as before; `symfony/html-sanitizer` is NOT added (no free HTML editing in this phase, see Decisions).

**Spec:** `docs/superpowers/specs/2026-12-15-maraqa-mail-design.md` sections 5.5, 6, 8, 10 (phase 6).

## Decisions

- **Photo and logo:** the employee's photo stands beside their details and the company logo below them; each can be switched off per template (owner, 2026-12-15: "keep going" on that proposal).
- **No free HTML editing yet.** Layout + settings only, so nobody can publish broken or unsafe HTML. The spec's Super Admin HTML editor waits for a real need.
- **Image addresses are stable.** Mails already sent keep loading the address they were sent with, so it must survive a new photo or logo. Each employee and company gets a random `signature_token`; the address always serves the current image. Removing the photo serves a 1×1 transparent PNG, not a broken image.
- **Round photos are drawn into the PNG** (transparent corners): Outlook ignores `border-radius`.

## Global Constraints

- Phase 1 and phases 2–5 plan constraints apply, plus `CLAUDE.md` "State". Forms use the validation system (`AppForm`, `docs/superpowers/plans/2026-12-15-form-validation.md`).
- Branch `phase-6-signatures` from `main` after `form-validation` is merged.
- Never run `migrate:fresh`/`--env=testing` on the dev database.
- E-mail HTML: nested `<table role="presentation">`, inline CSS only, explicit `width`/`height` on images, `alt` text, absolute HTTPS addresses, fonts `'IBM Plex Sans Arabic',Tahoma,Arial,sans-serif`, no script, no `<style>`, no background images, no flex/grid/position, no WebP or SVG. At most 600 px wide, under 10 KB (Gmail clips long mails).
- Arabic signatures are `dir="rtl"`; e-mail addresses, phones and URLs inside them are `dir="ltr"`.

## Review Focus

1. An employee with no photo, no title, no department or one phone: the row or cell disappears, no empty gap, stray separator or broken image.
2. A name or company containing `<script>`, quotes or `&`: shown as text everywhere, the preview included.
3. Company A's admin assigns or previews B's template, employee or account: 404 or a validation error.
4. Publishing while an employee is being edited: the stored signature ends up from the latest of both.
5. A photo address guessed or enumerated: random tokens only, 404 otherwise, no session cookie, no difference between "no such employee" and "wrong token".

---

### Task 1: Module, tables, stable image addresses

**Files:** `Modules/Signature/` skeleton (`table_prefix` `signature_`); migrations `create_templates_table`, `create_template_versions_table`, `add_current_version_id_to_templates_table`, `create_signatures_table` (spec 5.5; versions hold `settings` json only, `html_ar`/`html_en` are dropped since HTML is rendered per account); `add_signature_token_to_employees_table` and `..._companies_table` (Signature module; string 40, unique, nullable, filled on first use); `add_signature_template_id_to_{companies,departments,employees,domains}_table`; `add_signature_locales_to_accounts_table` (`signature_locales` json, `default_signature_locale` string 5 default `ar`); entities `Template`, `TemplateVersion`, `Signature`; enum `TemplateStatus` (`DRAFT = 0`, `PUBLISHED = 1`, `ARCHIVED = 2`); `Modules/Signature/Http/Controllers/SignatureImageController.php`; permission seeder.

**Interfaces:**
- `GET /media/signature/{kind}/{token}.png`, `kind` in `photo|logo`, outside the `web` group (no session, no cookies), `Cache-Control: public, max-age=3600`, `X-Content-Type-Options: nosniff`, throttled 600/min per address. `photo` = 176×176 PNG, round or square by `?shape=round|square` (default round), cached on the private disk; `logo` = the stored PNG.
- `Employee::signaturePhotoUrl(string $shape): ?string`, `Company::signatureLogoUrl(): ?string` (null when there is no image).
- The old public `signature` conversion of `employee-photos.show` becomes signed like the others.
- Permissions: `Signature Template View List|Create|Update|Delete|View|Publish`, `Signature View List`; Company Admin: all; IT Admin: `Signature View List`.
- `signature_templates.company_id` null = shared by every company, Super Admin writes, everyone may use. `BelongsToCompany` does not fit a nullable owner: `Template` has its own scope (own companies' rows + shared rows) and its own isolation tests.

**Tests** `SignatureImageTest`: `test_photo_address_survives_a_new_photo`, `test_no_session_cookie_is_sent`, `test_unknown_token_is_404`, `test_removed_photo_is_a_transparent_pixel`, `test_old_signature_conversion_needs_a_signature`; `TemplateScopeTest`: `test_company_sees_own_and_shared_templates_only`, `test_only_super_admin_writes_shared_templates`.

Commit `feat(signature): module, tables and stable image addresses`.

### Task 2: Layouts and renderer

**Files:** `Modules/Signature/Support/{SignatureData,SignatureSettings}.php`, `Modules/Signature/Services/SignatureRenderer.php`, Blade layouts `Modules/Signature/resources/views/layouts/{photo-side,logo-side,compact}.blade.php` (our own files; never template content from the database).

**Interfaces:**
- `SignatureSettings::fromArray(array $settings, Company $company)`: `primary_color`, `secondary_color` (default: the company's), `text_color`, `show` map (`photo`, `logo`, `job_title`, `department`, `work_phone`, `extension`, `mobile_phone`, `whatsapp`, `email`, `website`, `address`, `social`), `photo_shape` (`round|square`), `name_size` (`small|normal|large`), `slogan` and `disclaimer` per locale (text, max 200 / 600), `secondary_name` bool (the name in the other language under the main one).
- `SignatureRenderer::render(string $layout, SignatureSettings $settings, SignatureData $data, string $locale): string`.
- `SignatureData::fromAccount(Account $account)` and `::sample(Company $company)` (for a company without employees, plainly marked as an example in the UI).
- `photo-side`: photo, coloured rule, details; logo and slogan under a thin line. `logo-side`: the owner's Mazaya design (`D:\projects\shadi\email-signature\mazaya-signature.html`) with the logo at the side. `compact`: text only, two lines.
- Only `https`, `mailto`, `tel`, `wa.me` links. A missing translation falls back to the other language.

**Tests** `SignatureRendererTest`: `test_photo_layout_shows_every_enabled_field`, `test_missing_fields_leave_no_empty_rows` (data provider over each field), `test_values_are_escaped`, `test_only_safe_links`, `test_arabic_is_rtl_with_ltr_values`, `test_output_uses_only_mail_safe_markup` (no style/script/class/flex, every img has width, height, alt and an https address), `test_output_stays_under_10_kb`.

Commit `feat(signature): layouts and renderer`.

### Task 3: Templates, versions, publishing, assignment

**Files:** `TemplateController` (`index, add, store, edit, update, duplicate, publish, rollback, archive, destroy, preview`), requests, policy; `Modules/Signature/Jobs/RenderSignatures.php`; listeners on saved/deleted employee, department, company, domain, account, photo and logo.

**Interfaces:**
- Saving changes the draft only. `Template::publish(User $by): TemplateVersion` freezes the draft as the next version. `rollback(TemplateVersion $v, User $by)` publishes a copy as a new version. Both audited.
- `Account::signatureTemplate(): ?Template` = employee → department → domain → company → none; only published, non-archived templates count.
- `RenderSignatures` (after commit, unique per account, works with `sync`) upserts `signature_signatures` with sha256 `hash`, or removes the row when no template applies. `signatures:render {--company=}` renders all.
- Assigning accepts own-company or shared templates only. A template in use cannot be deleted, only archived.

**Tests** `TemplatePagesTest`, `SignaturePublishingTest`: `test_draft_changes_do_not_reach_signatures`, `test_publish_renders_every_account_of_the_company`, `test_rollback_publishes_a_copy`, `test_most_specific_template_wins` (data provider), `test_employee_change_rerenders`, `test_both_languages_give_two_signatures`, `test_foreign_template_cannot_be_assigned_or_previewed`, `test_template_in_use_cannot_be_deleted`. `IsolationMatrixTest` gains `template`.

Commit `feat(signature): templates, versions and publishing`.

### Task 4: Designer

**Files:** `Pages/Template/{Index,Add,Edit}.vue`, `parts/{LayoutPicker,SettingsPanel,SignaturePreview,VersionsPanel}.vue`; sidebar (`Signatures`, sorts 50–52).

- Add: pick a company (or shared) and one of three layouts shown with the company's own logo and colours. "Create signature" from the company page opens it ready-filled: publishing without changing anything already gives a good signature.
- Edit: settings beside a live preview (server-rendered, debounced 300 ms, in a sandboxed `<iframe srcdoc sandbox="">`), for a chosen employee or the example, Arabic/English, computer/phone width, on white and on dark.
- "Save draft" and "Publish" with a confirmation saying how many accounts change. Versions list with restore. Assign to company, departments, domains, employees.

Vitest for settings ↔ form and the preview's debounce. Screenshots looked at, in both languages and dark mode.

Commit `feat(signature): designer with live preview`.

### Task 5: Getting the signature

**Files:** `Pages/Signature/Index.vue` (accounts with their signature), a signature card on the account and employee pages and on `/me`.

- Buttons: **Copy signature** (`ClipboardItem` with `text/html` and `text/plain`, with a selection fallback), **Copy code**, **Download**. Short Arabic steps for Roundcube, Outlook and Gmail next to them.
- A plain reason when there is none ("no published template for this company", with the link to make one for those allowed).
- Account form: signature language Arabic, English or both, and the default.
- The employee sees only their own (`/me`, no ids).

**Tests** `SignaturePagesTest`: `test_admin_sees_signatures_of_own_company_only`, `test_employee_sees_only_own_signatures`, `test_account_without_template_says_why`, `test_both_languages_are_listed`.

Commit `feat(signature): copy, download and the employee's own signature`.

### Task 6: Close

Docs (`CLAUDE.md`, `README.md`), full verification as in earlier plans, whole-branch review with the Review Focus above, then the deploy steps for the owner.
