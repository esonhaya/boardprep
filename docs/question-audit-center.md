# Question Audit Center

The Question Audit Center is a local developer interface at `/question-audit`. It reads the authoritative question inventory and writes only to separate audit collections. Audit execution never rewrites `questions.json`. Automated outcomes remain separate from human academic verification.

## Safe local access

Production keeps all developer routes disabled. To open the center on a local Termux installation, stop the normal site if it is running, then start a loopback-only development server with the same private runtime storage:

```sh
boardprep stop
mkdir -p "$HOME/.local/share/boardprep/runtime/audit-sessions"
APP_ENV=development APP_DEBUG=false DB_DRIVER=json \
APP_STORAGE_PATH="$HOME/.local/share/boardprep/runtime" \
APP_SESSION_PATH="$HOME/.local/share/boardprep/runtime/audit-sessions" \
php -S 127.0.0.1:8080 -t public public/index.php
```

Open `http://127.0.0.1:8080/question-audit`. The controller also rejects non-loopback requests. Stop the development server with Ctrl+C, then use `boardprep start` to return to the normal local learner site. Do not expose this development server through a tunnel or public reverse proxy.

The developer route is absent in `APP_ENV=production`; the controller repeats the environment and loopback checks as a defense in depth. All state-changing requests require the application CSRF token. Finding dismissal, resolution, reopening, assignment and academic verification require the existing scoped reviewer authorization. Correction proposals enter the existing academic review and import gates.

## Audit data and updates

The audit stores run checkpoints, question fingerprints, records, findings and reviewer history in private runtime collections (`question-audit-runs`, `question-audit-run-items`, `question-audit-records`, `question-audit-findings`, and `question-audit-review-state`). JSON mode stores these as private application JSON collections; SQLite mode stores them in dedicated audit tables. The collections are separate from canonical question content.

The first audit run initializes the collections. Normal resumable runs preserve checkpoints and stable finding IDs. Before replacing an installation, back up the full private runtime directory. During an application update, preserve that runtime directory unchanged; do not copy it into the public release package. JSON and SQLite database migrations retain the named audit collections, and changing storage drivers requires the application's normal supported data migration rather than manually copying individual audit files.

Use the Audit Center's paginated explorer and CSV/JSON export for review handoffs. The exports contain question audit evidence and fingerprints, not credentials or learner records. A passing automated check is not academic approval; source and factual conclusions still require qualified review.
