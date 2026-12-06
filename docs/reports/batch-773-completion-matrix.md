# BoardPrep authoritative completion matrix

**Updated:** Batch 775, 2026-12-06 UTC

**Repository / branch:** `esonhaya/boardprep` / `batch-754-browser-acceptance-infrastructure`

**Authorized and remote SHA:** `4112129d3ad94f44ad2cd78885e47093a138fcde`

**Batch 775 local application / documentation changes:** see final report for final local SHA and commit IDs.
**Public release:** not authorized.

This replaces the Batch 774 status with current exact-SHA evidence from Batch
775. Browser Acceptance, Site Explorer, and Release Gates were automatically
triggered once for SHA `4112129`. Later local backup and documentation changes
were not pushed and have no exact-SHA remote browser or Doctor evidence. Local,
remote, historical, human, owner, and hosted evidence remain distinguished.
No workflow was manually dispatched and no additional push was made.

## Current evidence

| Workstream | Status and evidence | Responsible party and next action |
|---|---|---|
| Browser Acceptance | **REMOTE PASS** — run [47670184188](https://github.com/esonhaya/boardprep/actions/runs/47670184188), exact SHA `4112129d3ad94f44ad2cd78885e47093a138fcde`: 140 discovered, 131 passed, 0 failed, 9 expected skips, 0 unexpected skips, 0 flaky. Chromium 153 desktop/mobile, 320–768px; no unexpected console/page/request errors. No-JavaScript submission used bounded user-wheel scrolling, a visible stable submit button, ordinary pointer interaction, observed `POST /quiz` with HTTP 200 and navigation. CSRF/session, deadline, result, 320px controls, responsive overflow, B716/B717, keyboard/focus, and semantics passed. | Engineering: Batch 776 reruns on the final local candidate because the later local backup code change is not covered by this run. No local Chromium/Node runtime is supported in this Termux installation. |
| Browser evidence registry | Run `47670184188` was verified against the GitHub Actions API and registered locally using `tools/register-browser-evidence.php`; registry status `VERIFIED_PASS`, one job. The remote Formal Product Readiness evaluation happened before the browser run completed and therefore reported stale browser evidence; the later registry registration does not rewrite that historical gate result. | Engineering: register the exact Batch 776 candidate through the existing verifier. |
| Site Explorer and account phase | **REMOTE PASS** — run [47670184153](https://github.com/esonhaya/boardprep/actions/runs/47670184153), exact SHA `4112129d3ad94f44ad2cd78885e47093a138fcde`: 100 routes, 10 boards, 290 actions, 50/50 metadata checks passed, 10 forms, 21 transitions, 0 review cues, 0 confirmed defects, and 0 console/page/failed asset/navigation-cancel/HTTP errors. Private fixture handoff and account phase completed; account report was emitted with 33/33 scenarios passing, 119 navigations, no diagnostics, and no confirmed defects. | Engineering: repeat only on the Batch 776 candidate after local backup changes; keep the historical 20 ARCH/REE academic cues in the reviewer queue. |
| Account lifecycle/security | **TECHNICALLY COMPLETE under exact-SHA automation.** All 33 Site Explorer account scenarios passed; all 15 Release Gates Security/privacy jobs passed, including registration, session rotation/invalidation, recovery, account isolation, history/drafts, export/deletion, CSRF, and synthetic Sodium encrypted JSON/SQLite account-backup restore checks. This is not human acceptance or full application disaster-recovery evidence. | Owner-designated tester completes MVP cases; operator approves and rehearses application-wide encrypted recovery. Batches 776–777. |
| Examination lifecycle | **TECHNICALLY COMPLETE under exact-SHA automated coverage.** Ten-board HTTP journey passed. Browser and HTTP evidence cover board/subject selection, quiz configuration, eligibility, timed/untimed sessions, answer persistence/navigation, draft recovery, deadlines, submission, scoring, results/review, and retry. No confirmed lifecycle defect was found. Human acceptance remains pending. | Keep the regression suite on the candidate SHA; human tester records MVP-01 through MVP-10. Batches 776–777. |
| Academic scope | **ACADEMIC REVIEW REQUIRED.** The preserved packet [`batch-773-arch-ree-review-packet.md`](batch-773-arch-ree-review-packet.md) contains 20 cues: ten historical plus ten from the Batch 773 run. Current SHA `4112129` produced 0 technical scope cues after the configured subject-ID correction; all 50 sampled metadata checks passed. Question `1610` was not in this run's 50-question spot check; its persisted `subject_ids=registered-electrical-engineering-foundation` discrepancy remains separately documented. No academic decision follows from this technical result. | Qualified ARCH and REE reviewers assess all 20 cues and decide whether `1610`'s persisted legacy subject is intentional. No canonical records or proposals were modified. Batches 776–777. |
| Subject resolver correction | **REMOTE PASS on authorized SHA.** The correction in commit `8d53261b6d7ea4c39ed0bbb6676045fff3ed3624` is part of SHA `4112129`; Site Explorer covered all ten boards and 50 metadata checks with zero failed checks or alias false-positive cues. Genuine metadata discrepancies remain reportable. | Engineering: verify again after final local changes; qualified reviewers own academic classification and content decisions. Batch 776. |
| JSON backup snapshot correction | **LOCAL PASS; REMOTE PENDING.** Local `BackupService` now retains its shared JSON storage lock through copy and manifest verification. A concurrent synthetic writer regression and isolated production foundation backup/restore test passed. Application-wide backups remain plaintext and mutable-state-only. | Engineering: exact-SHA Browser/Doctor/backup coverage in Batch 776; operator separately configures external encryption/key custody and rehearses provider recovery. |
| Formal Product Readiness | **REMOTE FAIL** in Release Gates run [47670184170](https://github.com/esonhaya/boardprep/actions/runs/47670184170), evaluated on exact SHA `4112129d3ad94f44ad2cd78885e47093a138fcde`. `product_feature_complete=false`, `product_launch_ready=false`; the check saw browser evidence as stale because its job ran before current Browser Acceptance completed, and `privacy_owner_terms_configured=false`. Even after the exact run was registered locally, owner-approved privacy terms, human MVP/accessibility, and hosted provider evidence remain missing. | Owner supplies operator/privacy and tester/provider inputs; Batch 776 reevaluates on its named candidate after current browser evidence is registered. |
| Full Doctor and Release Gates | **DOCTOR REMOTE PASS; WORKFLOW FAIL.** Release Gates run `47670184170` completed all technical jobs successfully; Formal Product Readiness was the sole failed job. Full Doctor exact SHA `4112129` decision `RELEASE_READY_WITH_NONBLOCKING_DEBT`; P0=0, P1=0, P2=1, P3=2. Health: 11 pass, 3 warn, 0 fail, 1 review. Its 753 issue records are 750 warning entities and 3 review entities, not 753 independent critical defects. Production preflight, smoke, ten-board HTTP journey, and all 15 security/privacy jobs passed. The local final SHA changed afterward; its Full Doctor was not run because the local storage planner failed preflight. | Preserve P2/P3 dispositions below. Formal readiness and local final Doctor remain open for Batch 776. |
| Source traceability | **REVIEW, NOT A RELEASE BLOCKER IN DOCTOR.** Current exact-SHA Doctor reports 0 hard source defects and 0 source-readiness failures, with 8 review signals: 7 `structural_not_actionable`, 1 `currentness_unknown`. Study traceability remains separately reported in the exact Doctor artifact; these editorial signals do not establish missing citations or academic approval. | Editorial/academic reviewers use registered sources and existing provenance; do not invent citations or approval. Batches 776–777. |
| Privacy functionality and terms | **TECHNICAL CONTROLS PASS; OWNER TERMS OPEN.** Security/privacy automation and account scenarios passed. Operator identity/contact, exact privacy terms, learner/log/backup retention and deletion rules, and owner approval remain absent. | Owner/privacy reviewer supplies actual values in the existing owner worksheet. Batch 776. |
| Production hosting | **HOSTED VERIFICATION REQUIRED.** Exact-SHA CI production preflight and smoke passed, but no selected domain, HTTPS endpoint, provider runtime, filesystem/session configuration, or production routing was verified. | Owner/operator selects provider, region, origin, storage driver, verifier, and authorized test window; Batch 776 follows hosted runtime runbook only if authorized. |
| Production configuration and installation | **REFERENCE PREPARED; LIVE CONFIG NOT SELECTED.** `PRODUCTION_CONFIGURATION_REFERENCE.md` and the existing deployment runbook now describe supported PHP, private storage, JSON/SQLite recommendation, route restrictions, install checks, and provider boundaries. Local `ProductionFoundationTest` passed with synthetic backup/restore data; exact-SHA CI production preflight/smoke and ten-board HTTP journey passed. No provider installation or live deployment occurred. | Operator supplies actual values and verifies package on staging/provider. No live values may be inferred. Batch 776. |
| Backup and recovery | **INTEGRITY AND ACCOUNT-LEVEL SYNTHETIC CRYPTO VERIFIED; COMPLETE DR OPEN.** Exact-SHA Release Gates passed synthetic Sodium encrypted individual-account JSON/SQLite backup and restore/security checks. Local app-wide JSON snapshot fix and synthetic manifest/restore contracts passed, but local ext-sodium is unavailable. BoardPrep app-wide backup is plaintext and mutable-state-only; source/content, `.env`/keys, sessions/logs, and provider storage need separate approved recovery. No production backup or full restore rehearsal exists. | Engineering verifies the final local code on a supported host; owner approves off-host encryption/key custody, schedule, retention, and access. Batch 776. |
| Storage/Full Doctor | **LOCAL STORAGE PREFLIGHT REVIEW.** Local `disk_free_space` was 2,228,240,384 bytes vs the authoritative 2,370,644,702-byte Doctor requirement (deficit 142,404,318). No confidently disposable BoardPrep artifact large enough to recover this was identified; no deletion occurred. Full Doctor and release package suite were not started locally. | Owner/operator recovers internal capacity or uses a supported host with sufficient space; then run authoritative Full Doctor before project closure. Batch 776. |

## MVP acceptance status

All twelve human acceptance cases remain `HUMAN_STATUS=NOT_RUN` in
[`HUMAN_TESTER_READINESS.md`](../HUMAN_TESTER_READINESS.md). The automated
results below do not replace human comprehension, physical-device use, or
screen-reader observation. Requirement status is `HUMAN_ACCEPTANCE_REQUIRED`
for each case.

| Requirement | Requirement status | Exact-SHA automation / evidence | Human acceptance still required |
|---|---|---|---|
| MVP-01 — entry, board/subject selection | `HUMAN_ACCEPTANCE_REQUIRED` | Browser Acceptance and ten-board HTTP journey pass. | Tester confirms next steps, board links, subject discovery, and Configure practice path. |
| MVP-02 — practice configuration and start | `HUMAN_ACCEPTANCE_REQUIRED` | Browser suite passes rendered quiz setup and question flows. | Tester confirms selected mode/count and visible question, choices, and progress. |
| MVP-03 — answer, feedback, next question | `HUMAN_ACCEPTANCE_REQUIRED` | Browser suite and account/exam coverage pass selection, feedback, keyboard focus, and navigation assertions. | Tester observes a single answer transition and understandable feedback. |
| MVP-04 — finish, score, explanation, review | `HUMAN_ACCEPTANCE_REQUIRED` | Browser and HTTP journey pass submission, scoring, result, and review assertions. | Tester checks result denominator and usable review without recording learner score. |
| MVP-05 — result history and learner pages | `HUMAN_ACCEPTANCE_REQUIRED` | Browser and account journeys cover persistence, history, progress, study, flashcards, and privacy routes. | Tester confirms a single synthetic attempt remains consistent across pages. |
| MVP-06 — timed/untimed exam simulation | `HUMAN_ACCEPTANCE_REQUIRED` | Browser assertions cover deadlines, answer review, submission, and result correctness. | Tester checks timer clarity, refresh behavior, skip/review controls, and one result. |
| MVP-07 — retry and retained prior result | `HUMAN_ACCEPTANCE_REQUIRED` | Browser and ten-board HTTP journey cover repeated attempts and persistence. | Tester confirms second attempt remains distinct and the first result unchanged. |
| MVP-08 — refresh and navigation recovery | `HUMAN_ACCEPTANCE_REQUIRED` | Browser/exam lifecycle automation passes session recovery and stale-action protection. | Tester observes refresh and Back/Forward recovery without a duplicate attempt. |
| MVP-09 — stale result/action safety | `HUMAN_ACCEPTANCE_REQUIRED` | Browser and HTTP validation assertions pass stale-action and safe-recovery cases. | Tester confirms clear rejection and recovery path. |
| MVP-10 — empty/invalid content recovery | `HUMAN_ACCEPTANCE_REQUIRED` | Browser and HTTP edge-case assertions pass. | Tester confirms valid return path and no blank or fabricated quiz. |
| MVP-11 — physical mobile accessibility | `HUMAN_ACCEPTANCE_REQUIRED` | Remote Chromium passes 320px touch-target and responsive overflow checks, including B716/B717. | Tester uses an actual Android phone; records device, viewport, touch usability, long question/answer layout, and overflow. |
| MVP-12 — keyboard and screen reader | `HUMAN_ACCEPTANCE_REQUIRED` | Remote Chromium keyboard/focus and semantic assertions pass. | Tester records Tab/Shift+Tab/Enter/Space, focus and announcements; records TalkBack name/version only if actually used. |

## Doctor P2/P3 dispositions

| Finding | Impact and evidence | Disposition / owner action |
|---|---|---|
| P2 `SOURCE_TRACEABILITY` / entity `SOURCE_TRACEABILITY` | Semantic-fit/scope uncertainty remains in editorial review; hard source defects=0 and readiness failures=0. Doctor marks it `EDITORIAL_OR_REVIEW`, `release_blocking=false`, `POST_RELEASE`. | Keep conservative review queue. No provenance or source approvals are fabricated. Editorial/academic owner reviews only where decision changes learner-facing claims. |
| P3 `CONTENT` / `evidence-exhausted-and-thin-leaves` | Thinness signals guide portfolio planning; not a runtime or release blocker. | No automatic correction. Consider later evidence-backed content expansion only with qualified review. |
| P3 `FEATURE` / `architecture-visual-backlog` | Future visual question capability is nonblocking and has no confirmed product failure in the current journeys. | Defer; do not add speculative visual features in the final batches. |

Exact-SHA Doctor run `47670184170` includes release-reporting commit `b067649`.
Its reason records that the eight currentness/structural signals remain
editorial review and are nonblocking, with zero hard source defects and zero
source-readiness failures. The P2 classification, domain status, and release
thresholds remain unchanged.

## External operator inputs and existing instructions

Use [`HUMAN_TESTER_READINESS.md`](../HUMAN_TESTER_READINESS.md),
[`OWNER_PRIVACY_AND_HOSTING_DECISIONS.md`](../OWNER_PRIVACY_AND_HOSTING_DECISIONS.md),
and [`HOSTED_RUNTIME_VERIFICATION_RUNBOOK.md`](../HOSTED_RUNTIME_VERIFICATION_RUNBOOK.md).
The owner/operator must supply, not infer:

1. Operating person/entity, monitored learner contact, privacy reviewer and
   approval date, and independent security reviewer and date.
2. Exact privacy terms; learner-state retention and deletion limits; recovery
   policy; log fields/retention; backup location, access, frequency, retention,
   encryption mechanism/key custodian and deletion; proposed RPO/RTO approval;
   provider deletion limits.
3. Hosting provider/account, region/data location, approved origin, deployed
   SHA, supported runtime, storage driver, verifier, permitted test window,
   and authorized hosted access.
4. Redacted host evidence for PHP/runtime modules, HTTPS/certificate/proxy and
   cookies, session isolation, storage/filesystem boundaries, logs, and
   backup/restore. Do not use real learner data or expose secrets.
5. A named tester to complete MVP-01–12 on the specified candidate. MVP-11
   requires a physical Android device; MVP-12 records screen-reader behavior
   only if the tester actually uses one.
6. Qualified ARCH and REE reviewers to resolve the 20-cue packet and separately
   record whether question 1610's stored subject is intentional.
7. A named final release authority and dated GO/NO-GO after evidence review.
   No technical gate result constitutes public release approval.

## Remaining batch allocation

| Batch | Required work and acceptance condition |
|---|---|
| 775 | **Completed:** verified exact SHA `4112129`; Browser Acceptance 131/131 and Site Explorer 100 routes/10 boards/50 metadata/33 account scenarios passed; prepared production configuration, owner packet, deployment/recovery instructions; fixed the local JSON snapshot lock race and removed real-storage copying from the production foundation test. Local Full Doctor was blocked by the storage preflight deficit. No academic edits, additional pushes, deployments, or public release. |
| 776 | Run exact-SHA Browser Acceptance, Site Explorer, Doctor/Release Gates, and backup contracts on the final local candidate after retrieving enough supported storage. Verify the JSON snapshot fix in remote Chromium/CI. Obtain human MVP-01–12, physical Android/touch and TalkBack/screen-reader evidence, authorized hosted HTTPS/runtime/preflight/smoke, and actual application-wide encrypted off-host restore rehearsal where approved. Resolve only confirmed engineering defects; keep owner/privacy/academic decisions separate. |
| 777 | Final repository/project cleanup limited to positively identified disposable project artifacts; consolidate operational handover and evidence inventory; verify 15 academic hashes, 116 storage snapshots, 2 stashes/worktrees, and 26 SD archive pairs; record final technical and public-release GO/NO-GO with owner authority. Unresolved external inputs stay explicit. No Batch 778. |
