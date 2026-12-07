# Production configuration reference

This reference documents the production profile implemented by
`config/app.php`, `config/deployment-profile.json`, and the v1.0.1 runtime.
It is the configuration companion to [`RELEASE_RUNBOOK_V1.md`](RELEASE_RUNBOOK_V1.md).
The provider, domain, storage driver, secrets, and owner-approved privacy terms
remain unselected; examples below are placeholders or safe defaults.

## Runtime profile

- PHP 8.1 or newer.
- Required PHP extensions: `json`, `session`, `PDO`, and `mbstring`.
- PHP memory limit: at least 512 MB. The application attempts to apply
  `APP_MEMORY_LIMIT=512M`; the host must allow it, and Doctor preflight must
  verify the effective limit.
- `sodium` is required for encrypted individual-account backup/restore CLI
  operations. It is not a core production extension while account routes are
  closed. `pdo_sqlite` is required only for `DB_DRIVER=sqlite`; `zip` is
  optional for package tooling.
- Set PHP `display_errors=Off`; production exceptions are handled without
  exposing traces. Review errors only in a provider-controlled private log.
- Application timezone defaults to `UTC`. Set a valid IANA identifier only
  when the owner has selected one.
- `APP_ORIGIN` is required only for social authentication and Facebook data
  callbacks. It must be the exact origin (scheme, host, optional port only),
  with no path, query, or fragment. Production requires HTTPS. The application
  does not infer it from an untrusted request host or proxy header.

## Environment inputs

Create `.env` outside the public document root from `.env.example`, or supply
the same values through the provider's private environment facility. Never put
real credentials, encryption keys, recovery codes, tokens, or private backup
locations in tracked files or reports.

| Input | Status and safe example | Validation and effect if missing or invalid | Responsible party |
|---|---|---|---|
| `APP_ENV` | Required production selection; `production` | Defaults to `production`; only `production`, `development`, and `testing` are accepted. Other values prevent startup. Nonproduction enables developer/Doctor and account-preview routes. | Operator |
| `APP_DEBUG` | Required false; `false` | Defaults to `false`; invalid boolean prevents startup and `true` is rejected with `APP_ENV=production`. Keep PHP error display off too. | Operator |
| `APP_TIMEZONE` | Required valid IANA timezone; safe default `UTC` | Defaults to `UTC`; an invalid identifier prevents startup and affects displayed/time-derived values. | Owner selects; operator sets |
| `APP_MEMORY_LIMIT` | Optional override; safe default `512M` | Defaults to `512M`; runtime attempts `ini_set`, which the host may reject. Preflight must verify the actual PHP limit. | Operator/provider |
| `DB_DRIVER` | Required supported production choice: `json` (default) or `sqlite` | Defaults to `json`; unsupported values fail initialization. The code contains a MySQL adapter, but this release profile and its backup tooling do not support MySQL for production. | Owner/operator after provider review |
| `APP_STORAGE_PATH` | Required private writable storage location; example `/private/boardprep/storage` | Code defaults to the package `storage/` directory. For deployment, use a durable private path and ensure required canonical JSON is present. Empty/unwritable paths or overlap with the public root fail checks or startup. | Operator |
| `DB_SQLITE_PATH` | Required only for SQLite; example `/private/boardprep/runtime/boardprep.sqlite` | Defaults to `storage/runtime/boardprep.sqlite`. SQLite initialization requires `pdo_sqlite` and a writable parent directory; Doctor preflight checks the configured path. | Operator |
| `APP_PUBLIC_PATH` | Optional CLI preflight override; example `/home/site/public_html` | Has no application runtime effect. Supply the actual filesystem document root when it differs from the package's `public/` path so preflight can verify isolation. | Operator |
| `BOARDPREP_ACCOUNTS_ENABLED` | Optional nonproduction preview gate; `false` | Defaults to `false`. Production account routes are not registered even if this is set. Do not enable public registration through this flag. | Operator; public account scope requires separate owner/release approval |
| `APP_ORIGIN` | Owner-selected exact HTTPS origin; unset by default | Required for provider callback URLs and Meta data callbacks. Nonproduction loopback may use HTTP; other HTTP origins and origins with paths fail closed. Do not derive it from `Host` or forwarded headers. | Owner selects; operator sets |
| `BOARDPREP_GOOGLE_LOGIN_ENABLED` | `false` | Defaults to `false`. Google sign-in is hidden unless this is `true`, the existing nonproduction account gate is enabled, the OAuth client ID/secret and exact origin are valid, and the Composer dependencies are present. | Owner authorizes test enablement; operator sets |
| `BOARDPREP_GOOGLE_CLIENT_ID` | Empty safe placeholder | Google OAuth Web client ID. Keep in private server configuration; production social login remains closed under the existing account availability policy. | Owner creates; operator sets |
| `BOARDPREP_GOOGLE_CLIENT_SECRET` | Empty safe placeholder | Google OAuth Web client secret. Store only in the provider's private secret facility. Rotate through Cloud Console and the secret facility; never commit or report it. | Owner creates; operator sets |
| `BOARDPREP_FACEBOOK_LOGIN_ENABLED` | `false` | Defaults to `false`. Facebook Login is hidden unless this is `true`, the existing nonproduction account gate is enabled, the App ID/secret and exact origin are valid, and Composer dependencies are present. | Owner authorizes test enablement; operator sets |
| `BOARDPREP_FACEBOOK_APP_ID` | Empty safe placeholder | Meta app ID used for Facebook Login and server-side token validation. It is not an app secret. | Owner creates; operator sets |
| `BOARDPREP_FACEBOOK_APP_SECRET` | Empty safe placeholder | Meta app secret used only by server-side OAuth and signed deletion callbacks. Keep it in private server configuration and rotate in Meta App Dashboard and the secret facility. | Owner creates; operator sets |
| `PRIVACY_OPERATOR_NAME` | Owner-provided; no placeholder value | Missing value leaves deployment-specific privacy terms incomplete; it does not prevent app boot. | Owner |
| `PRIVACY_OPERATOR_CONTACT` | Owner-provided monitored contact; no placeholder value | Missing value leaves Product Readiness incomplete. Do not use an unmonitored address. | Owner |
| `PRIVACY_RETENTION_NOTICE` | Exact approved learner-record retention/deletion wording; no placeholder value | Missing value leaves Product Readiness incomplete. Application deletion does not erase provider logs or independent backups. | Owner/privacy reviewer |
| `PRIVACY_HOSTING_NOTICE` | Exact approved hosting/processor wording; no placeholder value | Missing value leaves Product Readiness incomplete; do not invent region or provider statements. | Owner/privacy reviewer |
| `PRIVACY_TERMS_APPROVED` | `false` until the exact notice is approved | Defaults to `false`. Set `true` only after approval of the deployed text is documented; this flag is not itself legal or owner approval. | Owner/privacy reviewer |
| `BUILD_COMMIT` | Normally supplied by the release manifest; no manual value | Optional release-identity override. Do not hand-enter a commit or let it disagree with the approved package manifest. Verify the deployed identity from the health response and release manifest. | Release operator |

`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` are
present in the example environment for the dormant MySQL adapter. They are not
inputs for the supported JSON/SQLite production profile. Do not configure
MySQL for this release. Any future database-driver decision requires a
separately reviewed profile, backup/restore support, and migration plan.

## Social sign-in setup and owner decisions

The implementation uses the existing learner-account record and the private
`private/learner-accounts/accounts.json` credential store in both JSON and
SQLite application profiles. It records only a provider name, stable provider
subject, and link timestamp. It does not retain provider access/refresh tokens,
Facebook email, or Google email/profile fields. A provider subject is never
matched to an existing account by email. Export includes linked provider IDs;
the encrypted account backup contains the same identity records. Account
deletion removes them with the account credentials.

The exact callback URIs are computed from the owner-selected `APP_ORIGIN`:

```text
${APP_ORIGIN}/account/social/google/callback
${APP_ORIGIN}/account/social/facebook/callback
${APP_ORIGIN}/account/social/facebook/deauthorize
${APP_ORIGIN}/account/social/facebook/data-deletion
```

The first two paths are OAuth callbacks. The last two are Meta server callbacks
and accept signed requests; they remain distinct from the login routes. The
production route inventory intentionally keeps only these two Facebook
deauthorization/data-deletion endpoints available under `/account`. The other
32 account, recovery, linking, and social login routes remain behind the
default-off nonproduction account gate, even when account or provider flags are
set to `true`. The Meta callbacks require the server-side Facebook app ID and
secret plus a valid signed request; their registration does not activate public
accounts or social sign-in. Use the same exact HTTPS origin in the application
environment and each provider dashboard. Do not add a trailing path, broad
wildcard, or extra redirect URI.

Google setup is an owner task in Google Cloud Console: create a Web application
OAuth client; configure its authorized JavaScript origin and the exact callback
above; complete the consent-screen app name, logo, support contact, privacy
policy, and terms links; then store the client ID/secret in private deployment
configuration. The application asks only for `openid email`; it relies on the
signed ID token and verified-email claim, and does not request Google APIs.
Google requires brand verification for production applications that use
Sign in with Google for authentication only. The button uses the approved
standard color Google mark and the “Continue with Google” label; the owner must
complete current consent-screen and branding review before any public use.

Meta setup is an owner task in Meta for Developers: create or select a web app,
add Facebook Login, configure the exact valid redirect URI above, enable strict
redirect matching and HTTPS, and set the versioned Graph API policy to `v27.0`.
Configure both the deauthorization and user data deletion callbacks. The
application requests `public_profile` only, validates the access token via
`debug_token`, and fetches only `/me?fields=id`. It does not request email,
friends, posts, photos, messages, or other profile data. The owner must confirm
the current app mode, app review, data use checkup, business/identity
verification, and external-user requirements in the Meta dashboard; no such
owner-side approval is asserted here.

For development and staging, use synthetic accounts and credentials stored in
a local private environment file or the staging secret facility. Provider
console redirect URIs must exactly match the selected HTTPS staging origin. A
loopback HTTP origin is accepted by application configuration only in a
nonproduction environment; provider consoles may impose stricter rules. Do
not use a public tunnel or temporary host without owner approval. Before a
production change, the owner must separately authorize account availability,
privacy/terms approval, provider review, staging acceptance, recovery support,
and the exact activation change. The existing production account gate and
production route exclusion are unchanged, so environment flags alone cannot
open production account routes.

Provider login and linking can be disabled immediately by setting its flag to
`false`; hidden buttons and the provider callback then fail closed. Keep
callback codes, OAuth state, access tokens, and provider secrets out of logs,
browser storage, screenshots, release artifacts, and reports. OAuth providers
return a short-lived authorization code in the callback query, so configure
the web server, reverse proxy, CDN, WAF, and APM to log the callback path
without its query string and to redact authorization headers and request
bodies. For example, use the normalized request path in access logs rather
than the full request target; do not enable query capture or HTTP debug traces
for these routes. The application does not log callback parameters and marks
callback responses `no-store`, but it cannot change provider or host logging.
Rotate a compromised credential in the provider dashboard, update the secret
facility, and keep the enablement flag off until staging verification passes.
To disconnect in BoardPrep, the authenticated user confirms ownership and the
local provider identity is removed. To revoke the app's grant at Google or
Meta, the user may also need to remove BoardPrep from the provider's account
security/settings page.

New social-only registrations receive one-time recovery codes and can enroll a
password after a fresh provider reauthentication. Encourage at least one saved
recovery code or a second sign-in method. If all recovery methods and provider
access are lost, account recovery requires the owner-controlled identity
verification/support process; no such process or policy is fabricated here.
The Meta deletion/deauthorization callback removes the Facebook identity from
an account with another method, or runs the existing application account
deletion workflow if Facebook is the account's last authentication method.
Provider-side logs and external backups remain subject to their own retention
and deletion requirements. Update the actual approved privacy notice before
public account use.

See the human acceptance addendum in
[`HUMAN_TESTER_READINESS.md`](HUMAN_TESTER_READINESS.md) for bounded real
provider tests. Synthetic signed-token and callback tests do not verify Google
or Meta developer-account configuration or public app approval.

## Storage recommendation and ownership

For a first single-host deployment, JSON is the safest default because it is
the shipped default and needs no database migration. The application uses an
advisory `.storage.lock` for JSON collection mutations and consistent backup
snapshots; use a filesystem whose `flock` semantics work for every PHP worker.
Treat JSON as a single-host/single-instance profile. Do not share it across
hosts unless the provider has verified the lock and durability semantics.

SQLite is supported for mutable attempt, draft, weakness, flashcard,
statistics, question-report, and study-plan state when `pdo_sqlite` is present.
Canonical questions, board/subject metadata, and study content remain JSON in
`APP_STORAGE_PATH`. SQLite setup applies migrations at application
initialization, enables foreign keys, and sets a 5-second busy timeout. Keep
the SQLite file on durable local storage with its parent directory writable;
test the selected provider's locking and backup behavior before increasing
concurrency. Neither option establishes multi-region or horizontal-write
scaling.

Use private directories owned by the PHP service identity, with the narrowest
owner/group permissions that allow runtime writes. Keep source code,
`.env`, canonical storage, mutable state, SQLite, sessions, logs, and backups
outside the actual public document root. Keep source and static assets
read-only to the web worker where feasible; grant writes only to application
storage, SQLite's parent, and the PHP session path. Never use world-writable
permissions. Record measured disk and inode capacity with the provider; the
application does not define a production data-growth estimate.

`APP_STORAGE_PATH` contains private canonical content, runtime metadata, and
JSON-backed mutable collections. If it points outside the package, copy every
canonical file and every `runtime_metadata_seed_files` entry named by
`config/deployment-profile.json` from the same approved release package. This
includes the source registry and board, concept, exam, flashcard, and question
metadata required by deployed flows and health checks. `board-subjects.json`
supplies board scope used by exam selection. Seed
`blueprints.json` from the package for first installation; its later mutable
state is captured in the application-wide snapshot. Restore mutable state only
from the matching recovery set, never from another environment. SQLite mode
still keeps `blueprints.json` and `learner_notes.json` in JSON storage, so its
application-wide snapshot must include them as well as the SQLite database.
Configure and protect both the JSON content path and the separate SQLite file.

## Web server, HTTPS, and request boundaries

- Point the domain document root at the package's `public/` directory. If the
  host fixes the root at `public_html`, keep the complete app in a private
  sibling directory and use only the reviewed front-controller/health shims
  and static assets described in the release runbook.
- Route non-files to `public/index.php`; serve existing static assets from
  `public/`. Disable directory listings. Never expose the repository root,
  `.env`, `storage/`, `config/`, `tools/`, `.git/`, backups, or logs.
- Enforce HTTPS and redirect HTTP before accepting learner sessions. The app
  reads `$_SERVER['HTTPS']`; it does not trust `X-Forwarded-Proto`. A reverse
  proxy must block direct-origin requests, remove client-supplied forwarding
  headers, and map verified TLS state to PHP's `HTTPS` server variable.
- The application configures session cookies as host-only, `HttpOnly`,
  `SameSite=Lax`, and `Secure` when PHP receives HTTPS. It enables strict and
  cookie-only session IDs; cookie lifetime is the browser session and PHP's
  configured garbage-collection lifetime is 12 hours. The provider controls
  `session.save_path`, permissions, isolation, and actual cleanup timing; verify
  these at the live host.
- No BoardPrep-specific request-size or trusted-proxy variable is implemented.
  Set server/PHP request limits appropriate to the supported forms and provider
  capacity, and verify oversized requests fail safely. Do not infer a limit
  from a local PHP server.
- Production must exclude nonproduction developer, Doctor, account-preview,
  and test-fixture routes. The release profile marks account routes
  `NOT_REGISTERED` in production.

## Capabilities and privacy boundary

Anonymous learner use is available without an account. Production registration,
login, password recovery, account export/deletion, and reviewer/admin routes are
not exposed by this release. The existing account preview is limited to
nonproduction and remains default-off. Do not change production behavior by
setting `BOARDPREP_ACCOUNTS_ENABLED` or by deploying `APP_ENV=development`.

Application privacy controls and automated account preview tests do not
approve a privacy notice, select a retention period, establish provider
deletion behavior, or authorize public accounts. Record actual owner-approved
terms and provider evidence through
[`OWNER_PRIVACY_AND_HOSTING_DECISIONS.md`](OWNER_PRIVACY_AND_HOSTING_DECISIONS.md)
before public launch.

## Configuration verification

Run from the exact extracted candidate package in a private staging directory:

```sh
php -v
php -m
php tools/doctor.php --preflight --json
php tools/doctor.php --smoke --json
php tools/product-readiness.php --json
```

Require preflight and smoke to pass. Product Readiness must separately pass for
the intended launch; missing owner terms, human acceptance, current browser
evidence, or hosted evidence is a real incomplete requirement. These commands
do not verify provider HTTPS, proxy trust, session filesystem behavior, or
production backup storage.
