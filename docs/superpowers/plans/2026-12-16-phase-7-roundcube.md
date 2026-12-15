# Phase 7 — Roundcube plugin: design and plan

**Goal:** an employee opens Roundcube and their name and signature are already there and stay up to date, with nothing to
copy. Spec: `docs/superpowers/specs/2026-12-15-maraqa-mail-design.md` section 7.2, 5.5.

## Decisions

- The plugin pulls; the platform never connects to Roundcube and never touches its files or database.
- **Nothing here may break mail.** If the platform is down, slow or answers badly, Roundcube works as before with the signature it has:
  2 s connect / 4 s total timeout, every error caught and written to Roundcube's log, no message to the user.
- The plugin calls `https://id.maraqatech.com` over HTTPS with certificate checks. From the same machine that arrives from the server's
  own address, so the platform allows `ROUNDCUBE_ALLOWED_IPS` (127.0.0.1 and the server's address), on top of the signature.
- The mailbox comes from Roundcube's signed-in session only, never from the browser.
- Who is changed: only the identity whose e-mail is the mailbox itself. Other identities are the employee's own.
- Before the first change the plugin keeps the old signature in the user's Roundcube preferences, so it can be put back.

## Task 1 — the platform's endpoint (no server knowledge needed)

`POST /api/v1/roundcube/identity`, `Modules/Signature` `routes/api.php`, no session, body `{"mailbox": "name@domain"}`.
Headers: `X-Maraqa-Timestamp`, `X-Maraqa-Nonce` (32 hex), `X-Maraqa-Signature` = hex HMAC-SHA256(secret,
`METHOD\nPATH\nTIMESTAMP\nNONCE\nSHA256(body)`).

- Middleware `VerifyRoundcubeSignature`: secret empty → 404 (feature off); address not allowed → 403; timestamp off by more than 60 s,
  bad or missing header, wrong signature (`hash_equals`) → 401 with one neutral message; nonce seen before (cache, 5 min,
  `Cache::add`) → 401. The nonce is stored only after the signature is right. Refusals are audited at most once a minute per reason.
- Throttle 300 a minute per address and 20 a minute per mailbox.
- Answer 200: `{"managed": true, "identities": [{"locale","name","email","organization","html","hash","is_default"}], "locked": bool}`.
  Unknown, suspended or unsigned mailbox: 200 `{"managed": false}`, the same for all reasons. No ids, no other account's data.
- Records `roundcube_synced_at` and one `SyncLog` (`ROUNDCUBE_PULL`) when the hash delivered changed, not on every call.
- `name` = the employee's full name in that language; a shared mailbox: the company's name.
- `config/services.php`-style config: `ROUNDCUBE_SECRET`, `ROUNDCUBE_ALLOWED_IPS`; both in `.env.production.example`;
  `php artisan roundcube:secret` prints a new 64-hex secret and the two lines to paste (it writes no file).
- Shown in the app: on the signatures list, "وصل إلى بريده" with the date, or "لم يصل بعد".

Tests `RoundcubeIdentityTest`: valid request; each refusal (expired, future, replayed, tampered body, tampered path, wrong secret, missing
header, foreign address); feature off; unknown = suspended = unsigned answers are identical; both languages; shared mailbox; no session cookie;
secret never in logs, audit or responses; hash change recorded once.

## Task 2 — the plugin (after the server's Roundcube version is known)

`roundcube-plugin/maraqa_identity_manager/` (`maraqa_identity_manager.php`, `config.inc.php.dist`, `composer.json`, `localization/`), PHP
compatible with the version that runs Roundcube. Hooks checked against that version's source: after login and before composing
(at most every 10 minutes, in the session). Updates through `rcube_user` identity methods only. Two languages → two identities for the same
address. `locked` → the signature field read-only with a note. Tested inside a real local Roundcube of the same version.

## Task 3 — install

Steps for the owner: plugin copied, enabled for one test mailbox first (`maraqa_identity_manager_only` list), then for all. One line to switch off.
