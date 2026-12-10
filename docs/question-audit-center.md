# Question Audit Center

The Question Audit Center is a local developer interface at `/question-audit`. It reads the authoritative question inventory and writes only to separate audit collections. Audit execution never rewrites `questions.json`. Automated outcomes remain separate from human academic verification.

## Safe local access

Production keeps all developer routes disabled. To open the center on a local Termux installation, stop the normal site if it is running, then start a loopback-only development server with the same private runtime storage:

```sh
boardprep stop
mkdir -p "$HOME/.local/share/boardprep/runtime/audit-sessions"
cd "$HOME/.local/share/boardprep/current"
APP_ENV=development APP_DEBUG=false APP_TIMEZONE=Asia/Manila APP_MEMORY_LIMIT=512M DB_DRIVER=json \
APP_STORAGE_PATH="$HOME/.local/share/boardprep/runtime" \
APP_PUBLIC_PATH="$HOME/.local/share/boardprep/current/public" \
APP_SESSION_PATH="$HOME/.local/share/boardprep/runtime/audit-sessions" \
php -S 127.0.0.1:8080 -t public public/router.php
```

Open `http://127.0.0.1:8080/question-audit`. The controller also rejects non-loopback requests. Stop the development server with Ctrl+C, then use `boardprep start` to return to the normal local learner site. Do not expose this development server through a tunnel or public reverse proxy.

The developer route is absent in `APP_ENV=production`; the controller repeats the environment and loopback checks as a defense in depth. All state-changing requests require the application CSRF token. Finding dismissal, resolution, reopening, assignment and academic verification require the existing scoped reviewer authorization. Correction proposals enter the existing academic review and import gates.

## Audit data and updates

The audit stores run checkpoints, question fingerprints, records, findings and reviewer history in private runtime collections (`question-audit-runs`, `question-audit-run-items`, `question-audit-records`, `question-audit-findings`, and `question-audit-review-state`). JSON mode stores these as private application JSON collections; SQLite mode stores them in dedicated audit tables. The collections are separate from canonical question content.

The first audit run initializes the collections. Normal resumable runs preserve checkpoints and stable finding IDs. Rule version `1.1.4` processes at most 150 records in a website request and performs duplicate checks in a separate bounded pass. Repository summaries and paginated results use private derived caches keyed to their source collection signatures; those caches are disposable and never replace source collections. Before replacing an installation, back up the full private runtime directory. During an application update, preserve that runtime directory unchanged; do not copy it into the public release package. JSON and SQLite database migrations retain the named audit collections, and changing storage drivers requires the application's normal supported data migration rather than manually copying individual audit files.

Question inspection includes safe, escaped supporting content blocks (including data tables and local figures) so calculations can be checked against information supplied with the question. Historical board-local subject identifiers are resolved through explicit board-scoped aliases before study-content coverage is evaluated. Generic unverified academic and source status remains attached to the question as a review obligation; it does not create a new defect finding for every audit run.

Use the Audit Center's paginated explorer and CSV/JSON export for review handoffs. The exports contain question audit evidence and fingerprints, not credentials or learner records. A passing automated check is not academic approval; source and factual conclusions still require qualified review.

## Rule and status definitions

Audit rule version `1.1.4` publishes its active rule registry through `QuestionAuditService::ruleRegistry()`. Each finding keeps its rule code, evidence, reason, severity basis, and classification. Deterministic structure and supported calculation checks can report confirmed defects; duplicate-choice and answer-key matching preserve mathematical operators, radicals, and punctuation while normalizing only safe formatting; wording and similarity checks remain heuristic; source claims remain unverified until a reviewer checks the cited source; blueprint and academic correctness remain qualified-review work. The numerical checker recomputes only explicitly structured formula families and leaves unsupported models unresolved.

Question-level verification statuses and finding-level classifications are counted separately. Dashboard cards link into either the filtered findings explorer or a paginated question inventory list, so a no-finding question remains distinguishable from a verified question. Proposal revisions are audited as the current version of one stable proposal record; revisions are counted separately and do not inflate canonical question counts.

The Audit Center reconciles the question inventory to processed records and exposes totals by examination board and board/subject pair. Canonical question hashes remain unchanged by an audit run. A changed proposal revision or rule version invalidates only the corresponding audit result and requires rechecking. An interrupted checkpoint created under an older rule version stays incomplete and is archived with a reason; it cannot be resumed under the new rules. Starting a new run keeps the older run identity in history and marks results for rechecking.
