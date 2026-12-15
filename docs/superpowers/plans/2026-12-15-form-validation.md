# Form validation system — design and plan

**Why (owner, 2026-12-15):** "validation at the head of the page, a complete validation system". An admin who
saves a long form must see at once what is wrong and where, in Arabic, and preferably before saving.

## Design

- **One source of truth: the server's FormRequests.** Live checks use Laravel Precognition through Inertia 3's
  own `useForm` support (`withPrecognition`, `validate`, `touch`). No rule is written a second time in
  TypeScript. The final submit is always validated on the server.
- **Summary at the top of every form** (`Components/form/ErrorSummary.vue`): a danger card with the count and one
  line per error: field label and message. Clicking a line scrolls to the field and focuses it (opening a closed tab or
  section first). It appears after a failed save, takes focus (`role="alert"`, `tabindex="-1"`), and its lines
  disappear as fields are fixed. Errors with no field on the page (`company`, `companies.0`, nested keys)
  are listed too: nothing fails silently.
- **Under every field:** the message appears when the user leaves the field, goes away when the value is right, with a
  quiet mark while checking. Untouched fields never show an error before a save. `aria-invalid` and
  `aria-describedby` tie the message to the control.
- **One wrapper** (`Components/form/AppForm.vue`) owns summary, submit, focus on the first error, and the warning when
  leaving with unsaved changes. Pages keep their own fields.
- **Files are checked on save only** (no repeated uploads); their size and type are also checked in the browser when chosen,
  with limits sent by the server.
- **Dialogs** use the same summary and fields. **Sign-in, forgotten password and two-step code** get the summary and
  field messages but **no live check**: a live check there would answer "does this account exist?" and dodge the
  sign-in limit. Password fields are never checked live as `current_password`.

## Safety rules

- A precognitive request never writes: no controller body, no import, no mail, no audit row. Tested per route.
- `authorize()` and the 404/403 rules answer exactly as on a real save: live checks reveal nothing about
  another company's records (unique messages stay neutral outside the user's reach).
- Live checks have their own limit (120 a minute per user), separate from saving, debounced 400 ms.

## Tasks

1. Foundation: middleware + limiter, `AppForm`, `ErrorSummary`, `Field` accessibility, `lib/useAppForm.ts`, Vitest specs.
2. Convert every form (companies, users, roles, settings, profile, departments, employees, `/me`, domains, accounts, import,
   invite, reject, password reset, sign-in family).
3. Tests: `PrecognitionTest` (every store/update admin route and `me.update` answers a precognitive request, writes nothing,
   keeps 403/404), `FormsUseAppFormTest` (architecture: no page form outside `AppForm` except the listed ones).
