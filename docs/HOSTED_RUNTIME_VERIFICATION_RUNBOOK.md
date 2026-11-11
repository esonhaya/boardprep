# Hosted runtime verification runbook

This runbook is for an owner or authorized operator checking a named BoardPrep
hosting account. It is a procedure and evidence template, not evidence that a
host was tested. No production host was accessed while preparing it. Do not
run live checks until the owner identifies the exact domain, provider account,
deployment commit, and permitted test window.

## Safety boundary

- Use read-only checks first. Never print `.env`, secret values, cookie values,
  session IDs, authorization headers, learner records, or backup contents.
- Do not add `phpinfo()` or diagnostic routes to the public site. Use the
  provider control panel or an authenticated local console instead.
- Use a disposable test session and synthetic records for interactive checks.
  Do not create, alter, or delete a real learner's data.
- Do not test deletion or restore on the live data store. Use an isolated
  staging fixture and a separately authorized backup/restore exercise.
- Do not disable TLS verification, relax file permissions, alter secrets, or
  change production configuration to make a check pass.
- A failed or unavailable check stays `NOT_VERIFIED`; do not infer it from a
  local Doctor run or another host.

## Required identity record

Before checking, record in a private owner-controlled evidence store:

```text
SITE_ORIGIN=
PROVIDER_AND_ACCOUNT_REFERENCE=
REGION_IF_PROVIDER_CONFIRMS=
DEPLOYED_COMMIT_SHA=
VERIFIER=
START_UTC=
PERMITTED_TEST_WINDOW=
CHANGE_OR_INCIDENT_REFERENCE_OPTIONAL=
```

Use a hostname only after the owner confirms it. Redact account identifiers
from any report that is shared outside the owner/operator group.

## Verification sequence

### 1. Deployment identity and release decision

Obtain the deployed SHA from the hosting deployment record or a trusted
operator-provided deployment manifest. Compare it with the intended reviewed
commit. Record the source of the value and capture a redacted deployment
record reference. Do not treat a branch name or “latest” label as a commit
identity.

### 2. HTTPS and redirect behavior

From an operator workstation, use the approved hostname without credentials:

```sh
curl --fail --silent --show-error --head --location --max-redirs 5 \
  "https://<owner-confirmed-host>/"
```

Also request the HTTP origin and verify that it redirects to the same
owner-confirmed HTTPS host. Do not use `--insecure`. Record status codes, final
scheme/host, and date, but strip query strings and all response cookies from
shared logs. Check certificate validity and renewal status using the selected
provider's documented panel or approved TLS inspection procedure.

### 3. Runtime and required extensions

Use the provider's runtime panel or an owner-authorized shell, not a public
diagnostic route:

```sh
php -v
php -m
```

Record only the PHP version and whether required modules are present (`json`,
`session`, the selected storage driver's PDO module, and `sodium` when encrypted
account backup/restore is enabled). Do not copy environment variables or
configuration file contents into the evidence report. Run the repository's
production configuration preflight against a nonproduction fixture whenever
that is the supported way to validate settings.

### 4. Session cookie and isolation

In a private browser window, start a fresh synthetic session and inspect only
the cookie **name and flags**. Confirm `Secure` on HTTPS, `HttpOnly`, and
`SameSite=Lax`. Never copy or screenshot a cookie value. Use a second clean
browser context to confirm its anonymous progress/result state is isolated
from the first. Do not use account recovery, data export, or deletion on a real
learner profile.

### 5. Filesystem and storage boundaries

Use the hosting panel or private console to confirm:

- The document root excludes `.env`, repository internals, application
  storage, PHP session files, logs, and backup archives.
- The web worker can write only the documented session/storage locations.
- Storage and backup directories are not directly web-readable.
- The selected JSON/SQLite/MySQL configuration matches the tested deployment
  and has documented backup and disk-monitoring behavior.

Record redacted path classes, owner/group and permission modes only when the
provider exposes them safely. Do not publish private filesystem paths.
Never run recursive permission changes as part of verification.

### 6. Route and failure behavior

Using the disposable session, verify the owner-approved public entry, board
selection, quiz setup, privacy page, and safe not-found route. Confirm that
production account routes remain disabled unless a separate owner release
decision enables them. Check that an unauthenticated protected request returns
the expected sign-in/denial behavior and does not disclose private records.
Use only routes and methods already present in the reviewed application; do
not invent endpoints or submit destructive actions against live storage.

### 7. Provider operations and data lifecycle

Ask the provider/operator to substantiate region, access/error log fields and
retention, external backup behavior, restore access, deletion scope, and any
third-party processor. Keep owner-approved policy text separate from technical
observations. A passing application deletion test cannot establish deletion
from provider logs or backups.

For encrypted backup acceptance, use an isolated synthetic account and
Sodium-enabled runtime, verify archive authentication and restore into a new
isolated destination, and record only the source SHA, test status, and
redacted artifact hash. Never attach an archive, passphrase, decrypted payload,
or real account export to a public report.

## Evidence status record

One record per deployment; each field is independently `PASS`, `FAIL`,
`NOT_VERIFIED`, or `BLOCKED`. A `PASS` must identify a redacted evidence
reference, verifier, and UTC date.

| Gate | Evidence to retain | Status | Redacted evidence reference / verifier / UTC |
|---|---|---|---|
| Deployed commit identity | Hosting deployment record agrees with intended SHA | NOT_VERIFIED | |
| HTTPS redirect and certificate | Final scheme/host, status, validity/renewal evidence | NOT_VERIFIED | |
| PHP runtime/extensions | Provider-confirmed version and required modules | NOT_VERIFIED | |
| Cookie flags | Cookie name and flags only; no value | NOT_VERIFIED | |
| Session isolation | Two fresh contexts remain separate | NOT_VERIFIED | |
| Storage permissions | Document root, write paths, private sessions/backups | NOT_VERIFIED | |
| Route behavior | Approved safe paths, denial, and not-found behavior | NOT_VERIFIED | |
| Provider logs/backups/deletion | Provider evidence and owner policy decision | NOT_VERIFIED | |
| Encrypted backup restore | Isolated Sodium-enabled synthetic round-trip and integrity result | NOT_VERIFIED | |

```text
OVERALL_HOSTED_STATUS=NOT_VERIFIED
PRODUCTION_CONFIGURATION_CHANGED=NO
REAL_LEARNER_DATA_USED=NO
PUBLIC_RELEASE_AUTHORIZED=NO
```

An unavailable provider panel, undocumented requirement, or missing owner
decision is a recorded blocker. It is not permission to guess, change live
settings, or claim readiness.
