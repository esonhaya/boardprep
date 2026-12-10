# Batch 781 audit performance root cause

Measured from retained Batch 779 and Batch 780 telemetry.

## Wall-time reconciliation

| Run | HTTP requests | Reported/client wall | Sum server request metric | Sum curl time | Between-request overhead |
|---|---:|---:|---:|---:|---:|
| Batch 779, 9,399 records | 142 | 1,413 s | 1,202.567 s | 1,213.767 s | 170.074 s observed between responses; 199.233 s wall minus curl |
| Batch 780, 9,400 records | 96 | 3,160 s | 957.806 s | 960.663 s | 2,163.814 s observed between responses; 2,199.337 s wall minus curl |

Batch 780 server execution was 244.761 seconds (20.36%) lower than Batch 779, despite the 123.6% client-wall increase. The apparent regression is client orchestration/scheduling: the Batch 780 shell runner contains no intentional sleep, but timestamps show a median 13.755 seconds and maximum 117.368 seconds between HTTP responses (89 positive gaps). The Batch 779 median gap was 1.167 seconds and maximum 2.208 seconds. The current browser runner uses a 30 ms yield between requests.

The 600-second full-audit target is still unmet by raw server execution and needs optimization. This distinction is retained so request work and external pacing are reported separately.

## Confirmed server-side work

- The JSON audit collections total 124,533,042 bytes and are decoded into PHP arrays on every independent HTTP request.
- Each bounded pass previously loaded all 9,123 canonical questions to hydrate at most 150 queue rows.
- For every processed question, stale-finding reconciliation scanned the complete findings map, producing a repeated question-by-findings walk.
- The duplicate index retained token sets for every record even though they can be reconstructed from normalized stems.
- Each checkpoint serializes full records, findings, and run-item collections. The request profile now separates queue reads, question hydration, rule work, finding reconciliation, duplicate indexing, persistence, JSON reads/decodes/encodes, file writes, lock wait, cache invalidation, and SQLite transaction work.

## Implemented bounded changes

- Added a private, signature-checked JSON byte-offset index for question IDs. `findManyById` reads only requested rows when an index exists and returns `null` for a safe full-scan fallback when it does not. New JSON question writes refresh the sidecar index.
- Added SQLite `IN` lookup support and storage-router forwarding while retaining JSON and full-scan compatibility.
- Built the private index for the existing local runtime without changing `questions.json`.
- Indexed existing findings by audit record once per batch, then reconciled only the current record's findings.
- Removed the per-record token-set materialization from duplicate candidate indexes.
- Added request and storage performance telemetry; diagnostic summary profiling is opt-in via the local Audit Center `?profile=1` query.

## Focused evidence

- Direct full question load: 9,123 rows, 31,789,539 bytes read, 789.14 ms, 124,067,840-byte PHP peak.
- Indexed 150-ID question read: 150 rows, 0 full-collection bytes read, 34.53 ms, 8,388,608-byte PHP peak.
- `StorageReadCacheTest`, `QuestionAuditCenterTest`, `QuestionAuditAccessHttpTest`, and `QuestionAuditDuplicateIdTest`: PASS. The duplicate-ID fixture now implements `where()` consistently with its overridden `all()` result; the prior fixture had one stored row but advertised two only through `all()`, making its detail-query assertion invalid.
- PHP lint and `git diff --check`: PASS.

A final authoritative full-bank audit is still required after the implementation changes. It will provide actual total runtime, server/client overhead, peak memory, collection serialization, and stage timings.
