# BoardPrep authoritative completion matrix

**Updated:** Batch 774, 2026-12-06 UTC

**Repository / branch:** `esonhaya/boardprep` / `batch-754-browser-acceptance-infrastructure`

**Authorized and remote SHA:** `5030f8c09c878f536371a2e61eebabac8806a8d6`

**Local application / release-reporting corrections:** `8d53261b6d7ea4c39ed0bbb6676045fff3ed3624`, `b06764984a68c50f34a962d41788625e91a4ebbf`
**Public release:** not authorized.

This replaces the prior Batch 773 status with the exact-SHA evidence from Batch
774. Remote evidence is only for SHA `5030f8c`; the local resolver correction
has not been run in supported Chromium. Local evidence, historical evidence,
human acceptance, owner decisions, and hosted verification are kept distinct.
No workflows were manually dispatched and no fixes were pushed.

## Current evidence

| Workstream | Status and evidence | Responsible party and next action |
|---|---|---|
| Browser Acceptance | **REMOTE PASS** — run [47652009106](https://github.com/esonhaya/boardprep/actions/runs/47652009106), exact SHA `5030f8c09c878f536371a2e61eebabac8806a8d6`: 140 discovered, 131 passed, 0 failed, 9 expected skips, 0 flaky. 89 screenshots, 134 diagnostics, 0 console errors. The no-JavaScript case used the visible stable submit button and an ordinary pointer click, observed `POST /quiz`, a successful response, and navigation to the next question. CSRF/session, deadline, result, 320px target/overflow, B716/B717, and keyboard/focus assertions passed. | Engineering: preserve this exact-SHA baseline; verify the later local app correction on a supported Chromium runner in Batch 775. No local supported Chromium is available in this Termux runtime. |
| Browser evidence registry | The exact successful run above was verified through GitHub Actions API and registered locally using `tools/register-browser-evidence.php`; `BrowserWorkflowEvidenceTest.php` passed. Formal Product Readiness on remote SHA `5030f` had reported stale browser evidence because the run was not yet in the registry. The local registry now records it, but the later application fix makes that evidence stale for the corrected local candidate. | Engineering: register the next exact candidate run through the existing verifier; do not treat this registry update as browser verification of the local fix. Batch 775. |
| Site Explorer and account phase | **SITE OVERALL FAIL / ACCOUNT INFRASTRUCTURE PASS** — run [47652009065](https://github.com/esonhaya/boardprep/actions/runs/47652009065), exact SHA `5030f8c09c878f536371a2e61eebabac8806a8d6`: 100 routes, 10 boards, 290 actions, 50 metadata checks (40 pass, 10 scope cues). All console, page, failed internal request, navigation-cancellation, HTTP, and asset errors are 0. Private sidecar cleanup is reported between and after phases. Account report and secret-exclusion check pass; all 33 account scenarios pass over 119 page navigations, with zero confirmed defects. Site Explorer remains failed because it reports the ten scope cues; no cue was suppressed. | Engineering: supported-Chromium re-run of the local eligibility resolver fix and confirmation of fresh exclusive fixture creation, report emission, scenario coverage, and cleanup. Batch 775. |
| Account lifecycle/security | **TECHNICALLY COMPLETE under exact-SHA automation.** All 33 Site Explorer account scenarios passed, and all 15 Release Gates Security/privacy jobs passed, including registration, login/session rotation, recovery, account isolation, history/drafts, export/deletion, CSRF, and encrypted JSON and SQLite backup/restore fixtures. This is not human account acceptance or production operation evidence. | Owner-designated tester completes applicable MVP cases in a disposable fixture; operator completes production recovery rehearsal. Batches 775–776. |
| Examination lifecycle | **TECHNICALLY COMPLETE under exact-SHA automated coverage.** Ten-board HTTP journey passed. Browser and HTTP evidence cover board/subject selection, quiz configuration, eligibility, timed/untimed sessions, answer persistence/navigation, draft recovery, deadlines, submission, scoring, results/review, and retry. No confirmed lifecycle defect was found. Human acceptance remains pending. | Keep the regression suite on the candidate SHA; human tester records MVP-01 through MVP-10. Batches 776–777. |
| Academic scope | **ACADEMIC REVIEW REQUIRED.** Twenty cues are individually documented in [`batch-773-arch-ree-review-packet.md`](batch-773-arch-ree-review-packet.md): ten historical findings plus ten from current exact-SHA Site Explorer. For 19, the eligibility diagnostic used a blueprint section key where the configured learner-facing subject ID was expected; a local service correction and synthetic ARCH/REE regression now cover this technical cause. Question `1610` also has a persisted `subject_ids` value of `registered-electrical-engineering-foundation`, while taxonomy and effective indexed subject are the canonical REE allied subject. | Qualified ARCH and REE reviewers assess all 20 stems, keys, explanations, classifications, and source relevance. Decide whether `1610`'s legacy stored subject is intentional. No canonical records or proposals were modified. Batches 775–776. |
| Local technical correction | **LOCAL PASS; REMOTE PENDING.** Commit `8d53261b6d7ea4c39ed0bbb6676045fff3ed3624` makes the storage-backed eligibility resolver prefer the configured blueprint `subject_id`, matching the indexed resolver. Synthetic regression verifies both ARCH and REE paths. The local comparison found 20/20 historical/current effective subjects agree with taxonomy after the correction. | Engineering: run the committed correction through supported Site Explorer and browser acceptance on the next authorized candidate. Batch 775. |
| Formal Product Readiness | **REMOTE FAIL** in Release Gates run [47652009104](https://github.com/esonhaya/boardprep/actions/runs/47652009104), exact SHA `5030f8c09c878f536371a2e61eebabac8806a8d6`. `product_feature_complete=false`, `product_launch_ready=false`; 12 features implemented/verified, 2 intentionally deferred, 1 implemented but unverified, 1 partial. The partial feature is **Data transparency and deployment-specific privacy terms** (`BP662-CAP-001`). Four required evidence groups remain incomplete: human MVP-01–12, human/real-device accessibility, owner-approved privacy/operator terms, and live-host HTTPS/runtime/provider verification. The remote product job also lacked the exact current browser run in its registry at execution time. | Owner supplies identity/contact, privacy and retention decisions, tester and provider inputs; engineering reruns readiness on a candidate after the browser fix is verified. Batches 775–777. |
| Full Doctor and Release Gates | **DOCTOR REMOTE PASS; WORKFLOW FAIL.** Release Gates completed 18/19 jobs; the sole failed job was Formal Product Readiness. Full Doctor job passed at exact SHA `5030f8c`; decision `RELEASE_READY_WITH_NONBLOCKING_DEBT`; P0=0, P1=0, P2=1, P3=2. Health: 11 pass, 3 warn, 0 fail, 1 review. Its 753 issue records are 750 warning entities and 3 review entities, not 753 independent critical defects. Production preflight (22 pass, 0 warn, 0 fail), smoke, ten-board HTTP journey, and all 15 security/privacy jobs passed. | Engineering dispositions for P2/P3 are recorded below. Formal Product Readiness and owner/human/host evidence remain open. Rerun on a final candidate in Batch 776. |
| Source traceability | **REVIEW, NOT A RELEASE BLOCKER IN DOCTOR.** Source Traceability reports 0 hard source defects and 0 readiness failures, with 8 review signals: 7 `structural_not_actionable`, 1 `currentness_unknown`. Study traceability reports 8,976 material links, 1,049 exact-section links, 0 broken, 91 exact links pending/approval missing, 958 exact links unreviewed/status unknown, and 0 approved links with explicit approval evidence. | Editorial/academic reviewers use registered sources and existing provenance; do not invent citations or approval. Batch 775 onward. |
| Privacy functionality and terms | **TECHNICAL CONTROLS PASS; OWNER TERMS OPEN.** Security/privacy automation and all account privacy scenarios passed. No operator identity/contact, retention/deletion policy, exact deployed privacy terms, or owner approval is recorded. | Product owner and privacy reviewer supply and approve actual terms and limits in the existing owner worksheet. Batch 775. |
| Production hosting | **HOSTED VERIFICATION REQUIRED.** CI production preflight passed 22 checks and production smoke passed, but no selected live host, HTTPS endpoint, provider runtime, filesystem/session configuration, or production routing was verified. | Owner/operator selects provider, account/region, origin, deployed SHA, verification window, and authorized verifier; then follow the existing hosted runtime runbook. Batches 775–776. |
| Backup and recovery | **SYNTHETIC AUTOMATED ROUND-TRIP PASS; OPERATIONS NOT VERIFIED.** Exact-SHA Release Gates tested encrypted Sodium-enabled JSON and SQLite backup/restore fixtures. No production backup location, access, retention, or isolated restore rehearsal was inspected. | Engineering documents commands and rehearses an encrypted synthetic backup plus isolated restore on the selected runtime; owner/operator approves location, access, frequency, retention, and deletion. Batch 775. |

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

The remote exact-SHA Doctor artifact's generic Source Traceability reason said
hard defects block release even though its evidence reported zero hard defects
and zero source-readiness failures. Local release-reporting commit `b067649`
now describes the observed review-only case as nonblocking. It preserves the
P2 classification, domain status, and release thresholds; verify the updated
wording in the local Full Doctor evidence for the final local SHA.

## External operator inputs and existing instructions

Use [`HUMAN_TESTER_READINESS.md`](../HUMAN_TESTER_READINESS.md),
[`OWNER_PRIVACY_AND_HOSTING_DECISIONS.md`](../OWNER_PRIVACY_AND_HOSTING_DECISIONS.md),
and [`HOSTED_RUNTIME_VERIFICATION_RUNBOOK.md`](../HOSTED_RUNTIME_VERIFICATION_RUNBOOK.md).
The owner/operator must supply, not infer:

1. Operating person/entity, monitored learner contact, privacy reviewer and
   approval date, and independent security reviewer and date.
2. Exact privacy terms; learner-state retention and deletion limits; recovery
   policy; log fields/retention; backup location, access, frequency, retention,
   and deletion; provider deletion limits.
3. Hosting provider/account, region/data location, approved origin, deployed
   SHA, verifier, permitted test window, and authorized hosted access.
4. Redacted host evidence for PHP/runtime modules, HTTPS/certificate/proxy and
   cookies, session isolation, storage/filesystem boundaries, logs, and
   backup/restore. Do not use real learner data or expose secrets.
5. A named tester to complete MVP-01–12 on the specified candidate. MVP-11
   requires a physical Android device; MVP-12 records screen-reader behavior
   only if the tester actually uses one.
6. A dated GO/NO-GO decision after required evidence review. No technical gate
   result constitutes public release approval.

## Remaining batch allocation

| Batch | Required work and acceptance condition |
|---|---|
| 775 | Verify commit `8d53261` and its Site Explorer resolver correction in supported Chromium; confirm exact account fixture handoff, scenario/report emission, and cleanup. Register only API-verified exact-SHA browser evidence. Prepare production configuration and deployment/operator instructions from actual owner/provider inputs; document encrypted backup/recovery and complete isolated synthetic restore rehearsal. Request qualified ARCH/REE dispositions for all 20 cues, preserving all canonical records. |
| 776 | Comprehensive final QA on a named candidate SHA; rerun browser, Site Explorer, Release Gates and Doctor; obtain human MVP-01–12, physical-device accessibility, and authorized hosted HTTPS/runtime verification; resolve reproducible engineering defects; rerun backup/restore and Product Readiness. |
| 777 | Close the project: final cleanup limited to positively identified project artifacts, consolidated handover, recheck all academic/storage/archive baselines, record owner GO/NO-GO and explicit GO/NO-GO status. Keep external blockers accurate. No Batch 778. |
