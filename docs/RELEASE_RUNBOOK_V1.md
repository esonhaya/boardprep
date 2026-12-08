# BoardPrep v1 deployment runbook

This is the operator path for the immutable `BoardPrep v1.0.0` content release
and the `BoardPrep v1.0.1` production-hardening patch. It describes the
repository's actual PHP web-app
deployment model; it does not claim that a hosting provider, domain, or TLS
certificate is provisioned.

## Requirements

- PHP 8.1 or newer with `json`, `session`, `PDO`, and `mbstring`.
- A PHP memory limit of at least 512 MB, or provider settings that allow the
  application to set that limit.
- `public/` as the web-server document root and a rewrite/front-controller
  rule sending non-files to `public/index.php`.
- Durable readable/writable private storage. JSON is the default single-
  instance profile; SQLite is supported for mutable state when `pdo_sqlite`
  is available. MySQL is not claimed by this release.
- `APP_ENV=production`, `APP_DEBUG=false`, a valid `APP_TIMEZONE`, and the
  selected `DB_*` settings from `.env.example`.
- HTTPS for any internet-facing deployment that carries sessions or learner
  data. Pass the original HTTPS state to PHP so secure cookies are enabled.

The complete machine-readable profile is
`config/deployment-profile.json`. Keep `.env`, databases, backups, logs, and
mutable state outside the actual public document root. The runtime profile
also requires `mbstring`, which is used by learner-facing pages.

See [`PRODUCTION_CONFIGURATION_REFERENCE.md`](PRODUCTION_CONFIGURATION_REFERENCE.md)
for the supported environment variables, private storage requirements,
capability defaults, and provider-side HTTPS/session boundaries. This runbook
and the configuration reference document the product architecture; they do
not select or configure a live provider.

The retained v1.0.1 package is immutable and does not contain Batch 775's new
configuration reference or the package-builder update. Those files apply to a
future package built from a committed candidate that includes them; they do
not retroactively change the retained archive.

## Hosting selection checklist

Choose a provider only if each minimum is confirmed:

- PHP 8.1+, `json`, `session`, `PDO`, `mbstring`, and a 512 MB memory limit.
- A domain document root set to `public/`, or a private application directory
  plus a `public_html` front-controller shim and copied public assets.
- Apache rewrite support with `.htaccess` overrides, or provider-managed
  equivalent routing to `index.php`.
- A durable directory outside the public root that the PHP worker can read,
  write, and create directories/files in; a writable PHP session path.
- HTTPS with the original HTTPS state passed through to PHP.
- A control panel that can select PHP/extensions, set environment values or
  preserve a private `.env`, upload/extract files, and make protected backups.

Recommended capabilities are `pdo_sqlite`, a per-domain PHP setting/profile,
SSH/SFTP or a controlled PHP CLI task, separate addon-domain roots, off-account
backups, and provider access/error logs. The app works without SSH, but that
removes server-side Doctor preflight, command-line backups/restores, and CLI
smoke checks.

Ask the provider: Can the domain root point to a subdirectory? If not, can PHP
include files from a sibling private directory? Are `mod_rewrite` and required
`.htaccess` overrides enabled? Can PHP 8.1+ load `mbstring` and use at least
512 MB? Can the PHP worker write to private storage and its session directory?
Does HTTPS reach PHP as `HTTPS=on` behind the proxy? Can addon domains have
separate roots and per-site environment/database credentials? What are inode,
storage, CPU, process, and backup limits? Can a private backup be downloaded
without making it web-accessible?

Reject plans that require publishing the package root, placing private state
under `public_html`, enabling production debug, or making private directories
world-writable. Shared hosting gives projects under one account access to the
same account permissions; it is not strong process isolation.

## Configure and preflight

Start from the immutable v1.0.1 package, or another committed package built by
`php tools/release.php`. Copy `.env.example` to a private `.env` beside the
application root, set production values, and keep it outside the public root.
For preflight against a nonstandard `public_html` directory, set optional
`APP_PUBLIC_PATH` to that actual filesystem path. It affects preflight only.
Then run:

```sh
php tools/doctor.php --preflight --json
php tools/doctor.php --smoke --json
```

Preflight returns `PASS`, `WARN`, or `FAIL`. It checks runtime requirements,
the configured storage, release identity, canonical JSON, and that writable
storage, SQLite, and `.env` do not overlap the configured public root. A `FAIL`
must be corrected before serving traffic. Smoke is a fast, non-destructive
application/bootstrap check.

The retained v1.0.1 archive is immutable: its embedded Doctor and profile
predate the Batch 661 `mbstring` and `PUBLIC_DATA_ISOLATION` checks. A `PASS`
from that archive does not verify those two checks. Confirm `mbstring` in the
provider panel and follow the private-path layout below; the Batch 661 source
preflight checks path isolation when run against its own tree. To run the
Batch 661 preflight against an extracted v1.0.1 package without modifying it,
run the Batch 661 Doctor source with `--root`:

```sh
APP_PUBLIC_PATH=/absolute/path/to/public_html \
php /path/to/BoardPrep-batch661/tools/doctor.php \
  --preflight --root=/absolute/path/to/extracted/BoardPrep_v1.0.1_d18db80 --json
```

`--root` is a CLI-only preflight option in the Batch 661 source. Both paths
must exist on the machine where the command runs; a local result still cannot
verify remote hosting settings or permissions.
The heavier maintenance commands remain:

```sh
php tools/doctor.php --health --portfolio --json
php tools/doctor.php --release --json
```

Without SSH, run preflight and smoke locally against the exact extracted
package before upload. This verifies the package on the local PHP runtime,
not the provider's PHP settings, paths, permissions, rewrite configuration,
or session directory. Use Batch 661 Doctor `--root` for the updated extension
and path-isolation checks; the archive's embedded Doctor remains unchanged.
In the hosting panel, select PHP 8.1+, enable the
required extensions, set `APP_ENV=production` and `APP_DEBUG=false`, and
confirm private storage permissions. Do not upload a public diagnostic or
installer script. After upload, use only the safe health and learner HTTP
checks below. A no-SSH deployment cannot claim remote Doctor preflight or CLI
backup/restore verification.

The public `public/health.php` endpoint is intentionally lightweight. It
returns only liveness/readiness and release identity; detailed Doctor output
stays in CLI/developer surfaces.

### Social sign-in enablement and rollback

Google and Facebook are independently disabled by default. Provider setup,
exact callback URIs, app-review requirements, privacy boundaries, secret
rotation, and real-provider acceptance are documented in the
[`PRODUCTION_CONFIGURATION_REFERENCE.md`](PRODUCTION_CONFIGURATION_REFERENCE.md)
social sign-in section. Production account routes remain closed by the current
availability gate; setting provider flags alone does not open them. Do not
enable a flag or change that gate without separate owner authorization and
completed privacy, provider, human, staging, and hosted acceptance.

Before any staging or hosted callback test, configure server, proxy, CDN, WAF,
and APM logging so OAuth callback routes are recorded without query strings;
redact authorization headers and request bodies, and keep HTTP debug tracing
off. The callback query contains a short-lived authorization code and state.
The application does not log those values and sends no-store headers, but host
access-log behavior must be verified by the operator.

The social identity addition is an additive account-record field stored in the
existing private JSON credential file, independent of the JSON/SQLite learner
data driver. New encrypted account backups use credential schema 2 and include
linked identities; restore remains compatible with password-only schema-1
archives. Back up the existing private account file with the authenticated
application-wide procedure before a version change. Rollback must preserve the
account file and use a version that understands schema-2 social identities.
Older versions may not sign in a social-only account; where rollback is
required, first restore a compatible release or use a separately verified
password-enrollment/recovery process. Never strip unknown identity fields or
replace live account storage with an older copy to work around a login issue.

### Isolated installation rehearsal

Run this procedure on a supported PHP host with enough private disk for the
package, extraction, runtime state, and the authoritative release-test storage
plan. Use synthetic data only and paths outside every web document root. Do
not copy an existing `storage/` directory from a learner environment. The
package builder refuses to overwrite outputs and records the source SHA and
package digest in its external evidence file.

From a clean checkout of the exact candidate commit, first verify that the
working tree is clean and the storage planner passes. Then build to fresh,
private paths:

```sh
git status --short
git rev-parse HEAD
composer install --no-interaction --no-progress --prefer-dist
php tools/release.php \
  --output=/private/staging/boardprep-candidate.zip \
  --evidence=/private/staging/boardprep-candidate.evidence.json
sha256sum /private/staging/boardprep-candidate.zip
```

The `git status` output must be empty. The printed source SHA must equal the
approved candidate. The package hash must match `package.sha256` in the
external build-evidence JSON; keep both outside the web root. Extract the
archive into a new, private directory. Do not reuse a live or earlier staging
directory. Confirm the archive contains `public/`, `config/`, `tools/`, the
canonical `storage/` inputs, and the configuration/runbook files, and does not
contain `.env`, `.git/`, learner attempt/draft data, account-preview state,
logs, or backup output.

Create a private production environment from `.env.example`, using synthetic
storage only. For the default JSON profile, the extracted canonical content
may remain in that package's private `storage/`; let the application initialize
empty mutable collections there. For a separate `APP_STORAGE_PATH`, copy every
canonical file and every `runtime_metadata_seed_files` entry named by
`config/deployment-profile.json` from this same package, then use a new private
directory for mutable state. The canonical set includes the source registry
and board, concept, exam, flashcard, and question metadata required by deployed
flows and health checks. `board-subjects.json` is required for board-scoped
exam selection; `blueprints.json` seeds weighted exam configuration and is
subsequently captured as mutable state. Do not point the test at any existing
learner data. For SQLite, set a fresh `DB_SQLITE_PATH` and run the documented
migration/preflight path with `pdo_sqlite` present.

With the variables supplied by the private shell environment (or a private
`.env`), run from the extracted package root:

```sh
php -v
php -m
php tools/doctor.php --preflight --json
php tools/doctor.php --smoke --json
php tools/product-readiness.php --json
php tools/doctor.php --health --portfolio --json
```

Require preflight and smoke to report `PASS`; health must return `PASS` and the
candidate release identity. Product Readiness is recorded separately and may
remain `NO` until owner, human, academic, and hosted evidence exists. Confirm
that `display_errors` is off, `APP_DEBUG=false`, and production account,
developer, reviewer, Doctor, and fixture routes are not registered. Verify
the health response, static CSS/JavaScript assets, `/`, `/exams`, and one
representative board/quiz route using the selected server's local staging
endpoint. With the operator-provided staging URL assigned to `STAGING_URL`,
the following safe read-only HTTP checks should all return success:

```sh
for path in /health.php / /exams /assets/css/style.css /assets/js/app-shell.js; do
  curl --fail --silent --show-error "$STAGING_URL$path" >/dev/null || exit 1
done
for exam in LET CSE CLE NLE PLE CE CPA ME REE ARCH; do
  curl --fail --silent --show-error "$STAGING_URL/exams?exam=$exam" >/dev/null || exit 1
done
```

Confirm that `/developer`, `/api/doctor.php`, `/.env`, `/storage/questions.json`,
`/config/app.php`, and `/tools/doctor.php` do not return private content. Run
the existing `tools/Tests/TenBoardLearnerJourneyHttpTest.php`
against the clean candidate source on a supported test host to cover all ten
board entry points; this simulation uses an isolated synthetic fixture and
does not verify the provider's web server. Remote production preflight/smoke
and ten-board HTTP workflow evidence is still tied to its exact tested SHA.

Record commands, source/package SHA, runtime modules, preflight/smoke output,
route and asset status, and test exit codes in the private staging record.
On failure, keep the environment closed, preserve the redacted diagnostic,
discard only the newly created synthetic staging copy after confirming no
operator needs its evidence, fix the reported runtime/configuration issue, and
repeat on a fresh directory. Never repair a release package in place. Stop the
local server cleanly and verify that the temporary synthetic state is no
longer writable or served. A successful rehearsal is staging evidence only,
not hosted production verification or authorization to open public access.

## Backup

Before first deployment, update, or migration, stop/quiesce writes and record
the current release commit. Back up mutable state only:

```sh
php tools/backup.php --output=/secure/path/boardprep-backup
```

The backup contains a manifest and hashes for JSON mutable collections or a
SQLite snapshot. JSON backup now holds the shared storage lock through file
copy and manifest verification. Application writers using `JsonStorage` wait
for that lock. Quiesce writes anyway when capturing a complete deployment
state: source revision, canonical release content, configuration, SQLite or
JSON state, and provider-managed session/log state are not one transaction.
SQLite uses `VACUUM INTO` for its database snapshot.

This application-wide backup is **not encrypted by BoardPrep**. It covers
mutable attempt, exam-draft, weakness, question-statistics, flashcard,
question-report, learner-note, study-plan, and blueprint state. It excludes
canonical questions/taxonomy/study content, `.env` and secrets, PHP sessions,
logs, private account credentials, and application source. The package is the
source for application code and canonical content. Encrypt the app-wide
backup with an owner-approved provider or external backup mechanism before
storing it away from the host; keep encryption material under separately
approved custody. Do not expose the backup or encryption key in a web path or
tracked file.

For a complete application recovery, preserve private account records as a
separate component: `APP_STORAGE_PATH/private/learner-accounts/accounts.json`.
`tools/backup.php` does not include that file. Keep it out of the release
package and include it only in the same externally authenticated-encrypted
recovery set as the release package and mutable-state snapshot, or in a
separately approved encrypted artifact. Restore it into a fresh
`private/learner-accounts/` directory with owner-only access; the application
recreates lock files. Account password and recovery-code hashes are sensitive
even though they are not plaintext credentials. A complete set also needs
owner-managed runtime configuration and private key material from the approved
secret store; neither belongs in the package or this repository.

An individual learner export is a portability file, not a backup. The Sodium
encrypted account backup covers one private account and its account recovery
state; it is not the application-wide database or a complete deployment
backup. SQLite/JSON integrity manifests provide corruption detection, not
confidentiality. MySQL is not supported by this release's backup tool.

Keep the protected backup outside the application and public document root.
Record its release SHA, storage mode, creation time, manifest verification,
external encryption mechanism, access owner, and destination in the private
operations record. Do not copy genuine learner records to a test host.

Without SSH, use the provider's private account-backup facility or download a
protected copy of `.env`, the private `storage/` state, and the SQLite file if
used. Store an additional encrypted copy outside the hosting account. A
provider account backup is not verified until a restore has been tested in a
separate private staging directory.

Verify or plan a restore without touching live state:

```sh
php tools/restore.php \
  --input=/secure/path/boardprep-backup \
  --destination=/temporary/restore-check \
  --dry-run
```

An actual restore requires an explicit destination and, for a live destination,
`--confirm-live`; stop the application first. Never restore over current data
without a verified backup and an explicit change decision.

### Complete recovery sequence

Use a maintenance window and keep public access closed until an authorized
operator approves reopening. Restore into a private isolated directory first.

1. Identify the incident and preserve relevant provider/application logs under
   the approved privacy and retention rules. Record the last known-good
   release commit and stop or quiesce writes when data consistency is at risk.
2. Select a backup set whose release SHA, storage mode, timestamp, destination,
   and encryption key custody are known. Verify the external encrypted object
   before decrypting it into a private staging location.
3. Run restore verification on an isolated target. This verifies the manifest
   and prints a plan without writing data files:

   ```sh
   php tools/restore.php \
     --input=/path/to/backup \
     --destination=/private/restore-check \
     --dry-run --json
   ```

   Never put decrypted data under the public root.
4. Restore mutable storage into a new private destination. Restore `.env` and
   any private key material only from the separately managed approved secret
   store. Restore the exact application release and canonical assets from the
   release package recorded with the backup. Separately restore
   `private/learner-accounts/accounts.json` from the encrypted recovery set
   into the fresh external storage path; do not expect `tools/backup.php` to
   contain account records.
5. Verify owner/group and narrow permissions for app storage, SQLite parent,
   PHP session path, logs, and backup locations. Confirm the actual document
   root cannot serve any private path.
6. For SQLite, run application preflight/migrations as documented and confirm
   the database opens with foreign keys and its expected schema. For JSON,
   parse the mutable collections and confirm the restore manifest and
   collection shape. Do not merge a partial restore into live state.
7. In isolated staging, run Doctor preflight and smoke, then verify a
   synthetic examination start, answer, submit, result/history, export, and
   deletion path. Do not use production learner values as smoke-test data.
8. Have the designated operator review evidence and approve the recovery.
   Reopen public access only after explicit owner/operator approval.
9. Monitor health, private error logs, storage growth, failed writes, sessions,
   and backup completion after reopening; record any recovery gap or data-loss
   window accurately.

The code does not make a multi-file JSON restore atomic. Restore into a fresh
directory, validate it, then switch the configured storage path during a
maintenance window. For SQLite, restore into a separate database path and
switch only after checks. A complete recovery also needs the matching release
package, owner-approved environment/secrets, canonical source assets, provider
logs/session policy, and working encryption-key access. Current automation
does not establish those provider-side procedures.

### Synthetic encrypted application-wide recovery rehearsal

This is a coordinated recovery set, not a replacement backup subsystem. Run it
only in private temporary directories with synthetic data. It does not access
or overwrite an existing installation. Keep the encryption passphrase outside
the recovery set and record its owner-controlled custody separately.

| Recovery component | Recovery source | Boundary |
|---|---|---|
| Exact source revision, canonical academic data, code, and required public assets | The verified release package and its build evidence | The package is built from committed Git state and excludes `.git`, runtime data, private configuration, and genuine learner records. |
| Board/subject and initial blueprint metadata | `runtime_metadata_seed_files` from the exact release package | Reconstruct these files in a fresh `APP_STORAGE_PATH`; restore the mutable blueprint snapshot over the package seed when present. |
| JSON mutable collections, including examination history and drafts | `tools/backup.php` manifest and copied collection files | The JSON shared lock covers enumeration, hashing, copying, manifest writing, and created-backup verification. Restore into a fresh directory. |
| SQLite mutable collections and JSON-backed runtime stores | `tools/backup.php` using `PRAGMA wal_checkpoint(FULL)` and `VACUUM INTO`, plus locked snapshots of `blueprints.json` and `learner_notes.json` | Quiesce application writes while collecting the coordinated recovery set. Verify the restored database and JSON files separately. MySQL is unsupported. |
| Private synthetic account state | The synthetic `storage/private/learner-accounts/accounts.json` file, copied separately | It is outside the application-wide mutable-state snapshot. Do not include PHP session files, session IDs, or active authorizations. |
| Runtime configuration and secrets | A synthetic runtime configuration in the encrypted test set; actual production settings and secrets are restored separately from the owner-approved secret store | Never place real credentials or private encryption material in a package, repository, public path, or test report. The GnuPG recovery passphrase is held separately. |
| Cryptographic key material | The application-wide archive uses a separately held GnuPG passphrase; the Sodium account-only archive derives its key from its own passphrase | No application-wide private key is included in the mutable-state snapshot. Establish real key custody and recovery access separately with the owner. |
| PHP sessions, logs, caches, and provider configuration | Recreated, invalidated, or restored through the provider's controlled process | They are not part of the BoardPrep mutable-state snapshot. MySQL and provider-managed logs/backups require their own supported procedures. |

For a rehearsal, first build one release package from a clean checkout of the
exact candidate SHA. In a fresh isolated copy, initialize the exact release's
canonical content and runtime metadata seeds, representative synthetic
mutable records, and, if testing accounts, one synthetic learner account. For
JSON, stop writers before creating the snapshot; for SQLite, quiesce writes and
let the snapshot tool checkpoint and copy the database plus JSON-backed
mutable files.
Copy the package, package build-evidence JSON, mutable snapshot, synthetic
runtime configuration, and synthetic account file (when present) into one
owner-only recovery-set directory. Record the package SHA, snapshot manifest
hashes, storage mode, source SHA, and file counts in a non-secret inventory.

Use GnuPG's established AES-256 authenticated-encryption mode. The following
commands use a disposable passphrase file only; never put that file in the
recovery set or a report:

```sh
umask 077
openssl rand -base64 48 > "$KEY_FILE"
chmod 600 "$KEY_FILE"
tar -C "$RECOVERY_SET" -cf "$PLAINTEXT_ARCHIVE" .
gpg --batch --yes --no-symkey-cache --pinentry-mode loopback \
  --passphrase-file "$KEY_FILE" --symmetric --cipher-algo AES256 \
  --force-aead --output "$ENCRYPTED_ARCHIVE" "$PLAINTEXT_ARCHIVE"
sha256sum "$ENCRYPTED_ARCHIVE"
```

Use a wrong synthetic key and a separately truncated or altered encrypted
copy; both decryptions must exit unsuccessfully. Decrypt the intact artifact
with the original synthetic key into a new private directory. Verify its
checksum and authenticated decryption before listing or extracting the archive.
Check that the archive contains only the expected relative paths. Extract into
a fresh directory with `tar --no-same-owner --no-same-permissions`; do not
extract an untrusted archive or follow a path outside that directory.

Reconstruct the exact package and canonical content from the included release
package. Restore mutable JSON or SQLite state with `tools/restore.php` into a
fresh destination and verify the manifest or SQLite integrity result. Add the
separately captured synthetic account file with owner-only permissions. If the
JSON release package and snapshot both contain `blueprints.json`, keep the
verified mutable snapshot copy when adding canonical files. Apply the included
synthetic runtime configuration only to the isolated test; retrieve actual
production secrets and provider settings separately through approved custody.
Check ownership and narrow permissions, start the restored application, and
verify health, static assets, all ten board entry routes, timed and untimed
examination start/submit/result behavior, account sign-in, and expected
production account-route restrictions. Stop the server cleanly. Compare the
source fixture's hashes and record counts before and after. Remove only the
newly created synthetic plaintext, passphrase, and temporary restore trees;
retain a redacted result summary and checksums.

This rehearsal measures one synthetic recovery operation. It does not establish
provider recovery, a production backup schedule, key custody, or the proposed
RPO/RTO. The proposals remain owner decisions.

### Recovery objectives (proposal only)

- **Proposed RPO:** at most 24 hours only if the owner approves and the
  operator later verifies an application-wide encrypted backup interval no
  longer than 24 hours. No such schedule is configured or guaranteed.
- **Proposed RTO:** target eight business hours after incident declaration,
  contingent on provider access, a verified backup, available release package,
  and successful staging validation. This is untested, not a guarantee, and
  requires owner approval and a timed rehearsal before any commitment to
  learners.

## Deploy

Before a public launch, run `php tools/product-readiness.php` in addition to
the technical Doctor release gate. Product readiness remains NO until required
human acceptance, site-specific privacy terms, real-provider checks, browser
acceptance, and board-journey evidence are recorded. A technical release PASS
does not waive those product checks; see [`PRODUCT_READINESS.md`](PRODUCT_READINESS.md).

1. Record the previous known-good commit and back up persistent state.
2. Record the exact approved release SHA, owner GO for the deployment window,
   academic reviewer disposition, Product Readiness result, provider/runtime
   compatibility, measured storage capacity, secret availability, and verified
   backup destination. Keep public learner accounts closed.
3. Prepare the domain or subdomain, point DNS to the provider, enable HTTPS,
   and confirm PHP receives the HTTPS state for secure session cookies.
4. Upload and extract the exact package into a private application directory.
   Keep the retained release zip outside the document root too.
5. Prepare durable writable storage outside the document root. The package's
   `storage/` contains private canonical content as well as the default place
   for mutable JSON. Preserve it and `.env` during updates. If using a separate
   `APP_STORAGE_PATH`, copy the package's canonical `storage/` JSON files into
   that private directory before first use; preflight expects them there.
6. Set production configuration and permissions. Prefer owner-only access; use
   the narrowest owner/group permissions the PHP worker supports. Do not use
   world-writable directories. The PHP process needs write access to the
   configured JSON storage, SQLite parent directory if selected, and its
   session-save path.
7. Run remote preflight/smoke/backup CLI commands when SSH or a controlled PHP
   CLI task exists. Without SSH, do the package preflight locally, confirm
   server PHP/extensions and permissions in the panel, then use the safe HTTP
   checks below. This does not verify server-side CLI results.
8. Start the application behind the HTTPS web server, verify `/health.php`,
   static assets, all ten board entry points, and representative examination
   routes. Confirm account and developer/reviewer routes remain unavailable in
   production.
9. Accept traffic only after route, health, session, and sensitive-file checks
   pass. Use a maintenance window for replacement; no zero-downtime claim is
   made. Obtain final owner authorization before opening public learner access.

### `public/` as document root

This is the preferred mode when the provider lets the domain root target the
package's `public/` directory. Keep the package root, `.env`, `storage/`, tools,
logs, and backups outside that document root. Configure Apache or the provider's
equivalent to serve existing public files and route other requests to
`index.php`. Do not set the document root to the package root.

### Fixed `public_html` document root

Use this mode only when the host permits PHP to include files from a private
sibling directory and permits routing rules. A safe account layout is:

```text
/home/account/boardprep-private/   complete extracted package, .env, storage/
/home/account/public_html/         index.php, health.php, .htaccess, assets/
```

Put only the following under `public_html`: these two small PHP shims, the
Apache routing file, and a copy of `boardprep-private/public/assets/`. Do not
copy the full package or `public/` directory. Do not use symlinks; copy assets
as ordinary files. Set the private path in both shims to match the actual
account layout, and keep PHP error display disabled in the hosting panel.

`public_html/index.php`:

```php
<?php
declare(strict_types=1);
$privateRoot = realpath(__DIR__ . '/../boardprep-private');
if ($privateRoot === false || !is_file($privateRoot . '/public/index.php')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Service unavailable.');
}
require $privateRoot . '/public/index.php';
```

`public_html/health.php` uses the same guard and private-root expression, then
requires `$privateRoot . '/public/health.php'`:

```php
<?php
declare(strict_types=1);
$privateRoot = realpath(__DIR__ . '/../boardprep-private');
if ($privateRoot === false || !is_file($privateRoot . '/public/health.php')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Service unavailable.');
}
require $privateRoot . '/public/health.php';
```

The generic failure response does not print the configured path. The private
app's front controller keeps its own `__DIR__` paths, so it boots from outside
the document root.

The release package includes `public/.htaccess`. Use that file unchanged when
`public/` is the document root. For a fixed `public_html` document root, copy
that same file into `public_html/.htaccess`. It disables directory listings,
serves existing public files directly, routes application paths to `index.php`,
and denies hidden paths while allowing `.well-known/` certificate challenges.
Its rules are:

```apache
Options -Indexes
DirectoryIndex index.php
RewriteEngine On
RewriteCond %{REQUEST_URI} !^/\.well-known(?:/|$) [NC]
RewriteRule (^|/)\. - [F,L]
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]
RewriteRule ^ index.php [QSA,L]
```

If the provider disallows `Options -Indexes`, ask it to disable listing at the
vhost level. If `.htaccess` or rewrite rules are unavailable, require provider
managed equivalent routing; otherwise this layout is unsupported. For Nginx,
the provider must configure the equivalent `try_files` route to `index.php`.
An Apache or Nginx configuration cannot be confirmed by the local PHP server.

Map each domain/subdomain to its own document root. For unrelated PHP projects,
keep each private code/data/config directory separate, use distinct database
credentials and backup sets, use separate writable directories and log files,
and avoid sharing cookie domains. BoardPrep uses PHP's default `PHPSESSID` name
and host-only cookie scope; do not mount it under a shared same-host path with
another app that uses the same cookie name. Shared account ownership still
allows account-level filesystem access; shared PHP users, credentials, session
storage, logs, backups, inode quotas, CPU, and process limits can create
cross-project exposure or contention. Directory separation is not strong
process isolation.

The package is built from `git archive`, so uncommitted files, `.git`, test
fixtures, local sessions, and development caches cannot enter it. The package
manifest identifies `product_version`, `release_tag`, and `build_commit`.

For the first live deployment, use the exact package and non-secret input
contract in `PRODUCTION_HANDOFF_V1.0.1.md`. Do not deploy from a dirty
checkout. The `v1.0.0` tag is immutable; `v1.0.1` is a backward-compatible
operational patch and does not change question content.

## Post-deploy smoke

Against the real URL, verify:

- home/dashboard and board selection load;
- study loads and one attempt starts;
- one answer submits once and a result appears;
- review, progress, history, and continue/resume work;
- `/health.php` returns a safe response;
- `/developer` and `/api/doctor.php` are not publicly exposed in production;
- `/.env`, `/storage/questions.json`, `/config/app.php`, `/tools/doctor.php`,
  and `/RELEASE_MANIFEST.json` are not publicly readable;
- no debug output, stack trace, filesystem path, or secret is visible.

These HTTP checks require a real server/domain/TLS target and are not claimed by
the local production-like audit. A first deployment is accepted only after
the same checklist succeeds against the real URL.

## Rollback

Before release, identify and retain the previous known-good package and commit,
its matching configuration reference, and a verified backup. Confirm that the
previous release can read the current storage schema. Define rollback triggers
with the owner/operator, such as failed health, broken learner journeys,
incorrect release identity, or confirmed data-write errors.

On rollback, suspend writes, switch the application package/configuration to
the previous known-good release, and run its preflight and learner smoke. Keep
current data until schema compatibility is established. Restore storage only
if the current data is corrupt or incompatible; use an isolated validated
restore and an explicit owner/operator decision. A source-code switch alone is
not sufficient after an incompatible migration. Recheck domain routing,
HTTPS/cookies, health, ten-board entry points, and one synthetic examination
journey, then require operator approval before reopening access.

For a no-symlink host, keep the previous private release directory and change
the shim's private-root path during the maintenance window. Preserve the
current `.env` and writable state directory. Confirm the rollback build
identity at `/health.php` and repeat the learner smoke before reopening.

## First-admin setup and limitations

The v1.0.1 production app has no learner login, production admin route, or
first-admin bootstrap flow. Developer authoring and Doctor routes are disabled
in production. No first-admin action applies to this release; do not switch a
public site to `APP_ENV=development` to obtain those tools. If production
content administration is a requirement, this release is not sufficient for
that requirement.

## Troubleshooting

- Blank page or HTTP 500: keep `display_errors=Off`; inspect the provider's
  private PHP error log. Confirm PHP version/extensions, 512 MB memory, and
  private storage/session write permissions.
- Routes return 404: confirm the domain root, `.htaccess` override/rewrite, or
  provider-managed `try_files` rule sends non-files to `index.php`.
- Health returns 503: verify the private root path in the shim, production
  environment values, required canonical JSON in `APP_STORAGE_PATH`, and that
  the configured storage path is outside the actual document root.
- Session does not persist or secure cookies are absent: enable HTTPS and
  ensure the proxy passes `HTTPS=on` to PHP; confirm the PHP session directory
  is writable and the host-only cookie is not shared through a parent domain.
- SQLite fails: confirm `pdo_sqlite`, the private database path, and write
  access to its parent directory. JSON mode does not require SQLite.
- If the provider cannot supply the required PHP profile, private writable
  paths, HTTPS, or route fallback, do not deploy there; choose a compatible
  host or a VPS.

The release supports shared hosting with these conditions; a provider that
cannot meet them requires a different host, typically a VPS. The local
simulations do not verify any real provider, Apache configuration, or account
isolation.

## Updates and maintenance

For each update: backup, fetch/checkout the intended release, install required
dependencies, run migrations only when documented, run preflight, run smoke,
then serve traffic. Retain the prior release reference until the new release
is accepted. Do not claim zero-downtime deployment; this project documents a
safe simple deployment path.

Use event-driven maintenance categories: `BUGFIX`, `CURRENTNESS_UPDATE`,
`OFFICIAL_SCOPE_UPDATE`, `EVIDENCE_BACKED_CONTENT`, `FEATURE`, `MAINTENANCE`,
`PERFORMANCE`, and `SECURITY`. Question expansion is evidence-backed only;
numeric thinness is not a release requirement. Architecture visual questions
remain a post-release feature backlog.

Keep backups outside the public document root; retain the previous release
directory or archive until the new one passes smoke. Simple shared-hosting
replacement during a maintenance window is supported only when the provider
meets the checklist above. A release-directory strategy works without
symlinks; zero-downtime is not claimed.

### Operator checklist (proposed cadence; owner approval required)

- **Daily:** check the safe health endpoint, provider alerts/private error log,
  disk and inode headroom, and whether the owner-approved backup completed and
  its integrity check passed. Do not include learner content in routine logs.
- **Weekly:** verify an encrypted off-host backup's freshness and access
  boundary, review storage growth and failed-write signals, and confirm
  operator access still matches the approved list.
- **Monthly:** review PHP/runtime and dependency security updates, test changes
  in staging, verify the latest release/rollback package inventory, and run an
  isolated restore exercise on synthetic or specifically authorized data.
- **Incident-driven:** suspend writes where needed, preserve only approved
  evidence, follow the recovery sequence, document the verified loss window,
  and obtain owner approval before service is reopened.

These are proposed operator tasks, not an installed scheduler or a configured
backup/retention commitment. The owner and provider must approve cadence,
retention, contacts, and evidence handling.
