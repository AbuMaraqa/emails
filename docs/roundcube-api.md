# Roundcube identity endpoint

What the Roundcube plugin asks the platform, and what it may rely on. The worked example below is checked by
`tests/Feature/Signature/RoundcubeIdentityTest.php`: change one only with the other.

## Request

```
POST https://id.maraqatech.com/api/v1/roundcube/identity
Content-Type: application/json
X-Maraqa-Timestamp: <Unix time in seconds, 10 digits>
X-Maraqa-Nonce: <32 characters 0-9 a-f, new for every request: bin2hex(random_bytes(16))>
X-Maraqa-Signature: <64 characters 0-9 a-f>

{"mailbox":"name@example.com"}
```

`mailbox` is the signed-in Roundcube user's, never anything the browser sent. Capital letters and spaces around it do
not matter. There is no session and no cookie. The query string is not signed, so it is not read: do not add one.

## Signature

Five lines joined with one line feed (`\n`), with none at the end:

```
METHOD        POST
PATH          /api/v1/roundcube/identity   (no host, no query string, no slash at the end)
TIMESTAMP     the same text as the header
NONCE         the same text as the header
BODY HASH     hex SHA-256 of the exact bytes sent as the body
```

```php
$body = json_encode(['mailbox' => $mailbox]);          // send these bytes, do not encode again
$signed = implode("\n", ['POST', '/api/v1/roundcube/identity', $timestamp, $nonce, hash('sha256', $body)]);
$signature = hash_hmac('sha256', $signed, $secret);     // $secret is used as text, not decoded from hex
```

### Worked example

Secret (for this example only, never use it):

```
0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef
```

Body:

```
{"mailbox":"name@example.com"}
```

What is signed:

```
POST
/api/v1/roundcube/identity
1800000000
00112233445566778899aabbccddeeff
f07d4cc16b0793df1f30ef285d0ee159a5de998149e8256ffe55ceb08dd5c971
```

Headers:

```
X-Maraqa-Timestamp: 1800000000
X-Maraqa-Nonce: 00112233445566778899aabbccddeeff
X-Maraqa-Signature: 35a2b9c0f34d405b287ef46563a9fff2bc1072f056de16184c5ddde660b22a47
```

## Answers

Always JSON. `200` for a mailbox the platform manages:

```json
{
    "managed": true,
    "identities": [
        {
            "locale": "ar",
            "name": "شادي مرقة",
            "email": "name@example.com",
            "organization": "مزايا",
            "html": "<table ...>...</table>",
            "hash": "<64 characters>",
            "is_default": true
        }
    ],
    "locked": false
}
```

- One identity for each language of the mailbox (`ar`, `en`), the default first. Exactly one has `is_default: true`.
- `name`: the employee's full name in that language, or in the other one when it is missing. A shared mailbox, or one
  without an employee: the company's name.
- `hash`: SHA-256 of `html`, and of nothing else. `name`, `organization`, `is_default` and `locked` can change while it
  stays the same: compare them too.
- `locked: true`: the employee may not change the signature in Roundcube.

`200` for any other mailbox, the same whether it is unknown, suspended, deleted or has no signature:

```json
{"managed": false}
```

Leave the identities as they are. It does not mean that the signature should be removed.

## Refusals

Anything but `200` means: keep what Roundcube has, write it to the log, show the user nothing.

| Status | Body | When |
|---|---|---|
| 401 | `{"message":"Unauthorized"}` | A header is missing or malformed, the clock is more than 60 seconds off, the signature is wrong, or the nonce was used in the last 5 minutes. Which one is in the platform's activity log only. |
| 403 | `{"message":"Forbidden"}` | The caller's address is not in `ROUNDCUBE_ALLOWED_IPS`. |
| 404 | `{"message":"Not Found"}` | `ROUNDCUBE_SECRET` is empty: the endpoint is off. |
| 422 | `{"message":"...","errors":{"mailbox":["..."]}}` | Signed, but the body has no `mailbox`, or it is not text or is longer than 255 characters. |
| 429 | `{"message":"Too Many Requests"}` | More than 300 requests a minute from one address, or 20 for one mailbox. `Retry-After` says for how many seconds. |
| 500, 503 | `{"message":"..."}` | The platform failed or is being updated. |

A request is never repeated as it is: a new try needs a new timestamp, nonce and signature.

## Setting it up

`php artisan roundcube:secret` prints a new secret and the line for each side:

- The platform's `.env`: `ROUNDCUBE_SECRET`, and `ROUNDCUBE_ALLOWED_IPS` (addresses or CIDR ranges with commas between
  them; empty allows nobody), then `php artisan optimize`. Behind nginx `TRUSTED_PROXIES` must be set, or every visitor
  seems to come from `127.0.0.1`.
- The plugin's `config.inc.php`: `$config['maraqa_identity_manager_secret']`.
