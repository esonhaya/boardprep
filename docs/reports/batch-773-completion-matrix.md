# BoardPrep authoritative completion matrix

**Updated:** Batch 776, 2026-12-07 UTC

**Repository / branch:** `esonhaya/boardprep` / `batch-754-browser-acceptance-infrastructure`

**Authorized remote test SHA:** `440047af86f5dad07af33a00fb54069b469b8eeb`

**Batch 776 final local documentation/evidence candidate:** record the final SHA and commit in the Batch 776 report. Application source is unchanged from the authorized remote SHA.
**Public release:** not authorized.

This supersedes Batch 775 with Batch 776 evidence. One non-force push advanced
the authorized branch from `4112129d3ad94f44ad2cd78885e47093a138fcde` to
`440047af86f5dad07af33a00fb54069b469b8eeb`; Browser Acceptance, Site Explorer,
and Release Gates each ran automatically once for that exact SHA. Browser
evidence was registered after its run completed. The formal Product Readiness
job had already finished, so its historical stale-evidence failure remains
unchanged. The final local candidate adds only handover documentation and the
verified evidence record; no further push, manual dispatch, deployment, or
provider change was made. Remote evidence therefore applies to its exact
authorized SHA, which is an ancestor of the local documentation candidate.

## Current evidence

| Workstream | Status and evidence | Responsible party and next action |
|---|---|---|
| Browser Acceptance | **PASS on authorized remote SHA; ancestor evidence for final local docs SHA.** Run [47730763424](https://github.com/esonhaya/boardprep/actions/runs/47730763424), exact SHA `440047af86f5dad07af33a00fb54069b469b8eeb`: 140 discovered, 131 passed, 0 failed, 9 expected skips, 0 unexpected skips, 0 flaky. Chromium 153 desktop/mobile; 89 screenshots, 134 diagnostics, 0 console errors. The no-JavaScript flow retained a visible, stable submit button, used ordinary pointer interaction, observed `POST /quiz` with response below 400, and reached the expected next-question/result state. CSRF/session, deadlines, scoring/review/retry, 320px touch targets, responsive overflow including B716/B717, keyboard/focus, and semantics passed. | Exact run identity and evidence registration are in `docs/release-evidence/browser-workflows.json`; local candidate has documentation/evidence changes only. Human cases remain open. |
| Browser evidence registry and sequencing | The supported registrar verified run `47730763424` against GitHub Actions and added its exact SHA/result to `docs/release-evidence/browser-workflows.json` (`VERIFIED_PASS`, one successful job). Release Gates Product Readiness run [47730763480](https://github.com/esonhaya/boardprep/actions/runs/47730763480) ended at `01:42:45Z`; Browser Acceptance completed at `01:52:49Z` and registration followed at `01:58:42Z`. Push-triggered workflows run concurrently without a Browser-to-Readiness dependency. Registration does not change the historical result. | Batch 777 may rerun exact-candidate remote readiness only with separately authorized remote execution; all human/owner/host gates still apply. |
| Site Explorer and account phase | **PASS on authorized remote SHA; ancestor evidence for final local docs SHA.** Run [47730763512](https://github.com/esonhaya/boardprep/actions/runs/47730763512): 100 routes, 10 boards, 290 actions, 50 metadata checks, 10 forms, 21 transitions, 0 review cues, 0 confirmed defects, and 0 console/page/asset/navigation-cancel/HTTP errors. Private fixture cleanup before the account phase and after the run passed. The fresh exclusive account fixture report passed all 33 scenarios and 119 navigations, with no diagnostics; artifact secret exclusion passed. | Evidence artifact ID `16022115258`. Subject resolver correction verified. Keep all 20 academic cues and question `1610` review separate. |
| Account lifecycle/security | **TECHNICALLY VERIFIED by exact remote automation.** All 33 Site Explorer account scenarios passed. All 15 Release Gates security/privacy jobs passed, including session rotation/invalidation, recovery, account isolation, history/drafts, export/deletion, CSRF, JSON/SQLite parity, and Sodium-encrypted individual-account backup/restore. This is not human acceptance or application-wide disaster-recovery evidence. Public production account routes remain closed/default-off. | No public account activation. Any account launch requires owner approval and a separately authorized nonproduction/human review. |
| Examination lifecycle | **TECHNICALLY VERIFIED by exact remote automation.** The Browser run and Release Gates ten-board HTTP journey cover board/subject selection, quiz setup, timed/untimed sessions, navigation, answer persistence, draft recovery, deadline enforcement, submission, scoring, results/review, and retries. No new confirmed technical defect. The genuine no-JavaScript pointer path also passed. | Human tester records MVP-01 through MVP-10 on the named candidate. |
| Academic scope and subject resolver | **ACADEMIC REVIEW REQUIRED.** Site Explorer run `47730763512` passed all 50 sampled metadata checks across ten boards with zero sampled scope findings; the configured subject-ID resolver correction is preserved and verified. Question `1610` was not sampled. Its stored `subject_ids=registered-electrical-engineering-foundation` discrepancy remains unresolved. The preserved [20-cue review packet](batch-773-arch-ree-review-packet.md) remains actionable; no academic approval or canonical change was made. | Qualified ARCH/REE reviewers disposition all 20 cues and separately decide whether `1610`'s stored subject is an intentional legacy value. |
| JSON backup snapshot correction | **PASS on authorized source and exact remote workflow.** `BackupService` holds its shared JSON lock through enumeration, hashing, copy, manifest writing, and post-copy verification. The exact remote Release Gates backup/path-safety contracts passed; local Full Doctor at SHA `440047af86f5dad07af33a00fb54069b469b8eeb` also passed `BackupManifestPathSafetyTest`, synthetic concurrency, restore, and path-safety coverage. This is mutable-state integrity, not encryption or provider backup evidence. | Runbook now documents external authenticated encryption and coordinated application-wide recovery. Actual provider schedule/key custody remains an owner decision. |
| Encrypted application-wide recovery | The Batch 776 final report records the synthetic coordinated recovery outcome: exact release package and build evidence, JSON/SQLite mutable snapshots, synthetic private account state and runtime configuration, encrypted with GnuPG AES-256 AEAD. It is separate from Sodium individual-account archives and is not provider evidence. | Owner approves actual destination, cadence, retention, encryption key custody, and restore access. No genuine data or live destination is used. |
| Formal Product Readiness | **REMOTE WORKFLOW FAIL** in Release Gates run [47730763480](https://github.com/esonhaya/boardprep/actions/runs/47730763480), exact remote SHA `440047af86f5dad07af33a00fb54069b469b8eeb`. `product_feature_complete=false`, `product_launch_ready=false`; the historical job saw Browser evidence as stale because it completed before the browser run and later registration. Owner-approved privacy terms, human MVP/accessibility, and hosted evidence are also absent. The local current-candidate result and remaining mandatory items are recorded separately in the Batch 776 final report. | Keep formal readiness fail-closed. Owner, human tester, qualified reviewers, and host provide actual evidence; no historical result is rewritten. |
| Full Doctor and Release Gates | **REMOTE TECHNICAL PASS; FORMAL READINESS FAIL.** Run `47730763480` completed technical jobs successfully; the Formal Product Readiness job was the failing job. Remote Doctor tested exact SHA `440047a`: `RELEASE_READY_WITH_NONBLOCKING_DEBT`, Gate PASS, P0=0, P1=0, P2=1, P3=2. Health: 11 pass, 3 warn, 0 fail, 1 review; 753 findings include 750 warning and 3 review entities, not 753 critical defects. Production preflight/smoke, ten-board HTTP journey, all 15 security/privacy jobs, JSON/SQLite parity, and Release Packaging domain passed. Final local Full Doctor, package, and Product Readiness outcomes are recorded with the final local SHA in the Batch 776 report. | Preserve the nonblocking P2/P3 dispositions below. The report distinguishes exact remote SHA from final local candidate. |
| Source traceability | **REVIEW, NOT A RELEASE BLOCKER IN DOCTOR.** Current exact-SHA Doctor reports 0 hard source defects and 0 source-readiness failures, with 8 review signals: 7 `structural_not_actionable`, 1 `currentness_unknown`. Study traceability remains separately reported in the exact Doctor artifact; these editorial signals do not establish missing citations or academic approval. | Editorial/academic reviewers use registered sources and existing provenance; do not invent citations or approval. Batches 776–777. |
| Privacy functionality and terms | **TECHNICAL CONTROLS PASS; OWNER TERMS OPEN.** Security/privacy automation and account scenarios passed. Operator identity/contact, exact privacy terms, learner/log/backup retention and deletion rules, and owner approval remain absent. | Owner/privacy reviewer supplies actual values in the existing owner worksheet. Batch 776. |
| Production hosting | **HOSTED VERIFICATION REQUIRED.** Exact-SHA CI and isolated package rehearsal do not verify a selected domain, HTTPS endpoint, provider runtime, filesystem/session configuration, or production routing. | Owner/operator selects provider, region, origin, storage driver, verifier, and authorized window; run the hosted verification guide only when authorized. |
| Production configuration and installation | `PRODUCTION_CONFIGURATION_REFERENCE.md` and `RELEASE_RUNBOOK_V1.md` document PHP, private storage, JSON/SQLite, route restrictions, install checks, backup, recovery, and rollback. The exact isolated package rehearsal outcome is in the Batch 776 final report. No provider install or actual deployment is authorized. | Operator supplies actual values for provider testing; never infer them from local evidence. |
| Storage and Full Doctor preflight | The authoritative `ReleaseReadinessService` flow-test planner/evaluator passed. Initial availability was `6,190,960,640` bytes; the local Full Doctor measured `6,185,459,712` bytes available against `2,370,644,702` required. Its lowest observed free space was `5,956,050,944` bytes; threshold and cleanup checks passed. No existing reports or protected files were deleted. | Keep temporary files private and remove only verified synthetic fixtures after rehearsal. Final post-cleanup planner value is in the Batch 776 report. |

## Batch 776 closure classification

The final local SHA is recorded after the handover commit. Remote workflow
results are exact for `440047af86f5dad07af33a00fb54069b469b8eeb`, an ancestor of
that documentation/evidence-only candidate. Local tests and recovery rehearsal
are identified separately in the Batch 776 report.

| Classification | Exact requirement and evidence | Impact | Responsible party and next action | Blocks public release? |
|---|---|---|---|---|
| `VERIFIED_CURRENT_SHA` | Full Doctor, final release-package contract, package contents/checksum, installation and rollback checks on the final committed local candidate. | Technical candidate verification only. | Engineering records exact output and candidate SHA; owner reviews the evidence. | No by itself; external gates below remain. |
| `VERIFIED_LOCAL_ONLY` | Synthetic JSON/SQLite application-wide recovery, authenticated GPG archive, wrong-key/corruption rejection, fresh restore, account/exam smoke, source immutability, and cleanup. | Does not prove production provider recovery, backup cadence, real key custody, or RPO/RTO. | Operator/owner approves destination, schedule, retention, access, and key custody; arrange provider rehearsal later. | Yes until actual operational arrangements and hosted verification are approved. |
| `VERIFIED_ANCESTOR_SHA` | Browser Acceptance, Site Explorer/account phase, and Release Gates technical jobs tested exact remote SHA `440047a`; final local candidate changes only docs/evidence. Run URLs are above. | Browser/site evidence is valid for the tested source revision; historical Release Gates Product Readiness remains failed. | If exact-current-SHA remote evidence is required for closure, obtain authorization for a supported run on that candidate; do not change historical results. | Formal launch remains blocked by other open gates. |
| `HUMAN_ACCEPTANCE_REQUIRED` | MVP-01–12 remain `NOT_RUN`. The tester guide now separates desktop, physical Android/touch, keyboard-only, human screen-reader, and privacy/account checks from automated evidence. | Human usability, physical-device, and comprehension results are unverified. | Owner names a tester; tester records actual device, candidate SHA, UTC dates, outcomes, and sanitized evidence. | Yes. |
| `ACADEMIC_REVIEW_REQUIRED` | Twenty historical/current ARCH/REE cues remain in the preserved reviewer packet. Question `1610`'s stored subject discrepancy was not covered by the latest 50-question sample. Doctor preserves 0 hard source defects, 0 source-readiness failures, and 8 editorial signals. | Academic correctness and `1610`'s legacy classification are unresolved. | Owner names qualified ARCH/REE reviewers; reviewers record dispositions without changing canonical data absent evidence. | Yes pending qualified review and release-authority disposition. |
| `OWNER_DECISION_REQUIRED` | Operator identity/contact; approved notice, retention/deletion, logs, backup location/retention/key custody; provider/region/domain/storage choices; academic/security reviewers; tester; final release authority; proposed 24h RPO/8-business-hour RTO approval. | Formal Product Readiness remains `NO`; no policy, service promise, or authority can be inferred. | Owner supplies actual approved values and dated decisions in the existing worksheet. | Yes. |
| `HOSTED_VERIFICATION_REQUIRED` | Live domain/HTTPS/certificate/proxy/cookie flags, provider PHP/extensions, storage/session permissions and isolation, logs/backups, routes, and provider deletion behavior. No real host was accessed. | Local/CI results cannot prove hosted operation or provider promises. | Authorized operator runs `HOSTED_RUNTIME_VERIFICATION_RUNBOOK.md` against the owner-selected host and records redacted evidence. | Yes. |
| `INTENTIONALLY_DEFERRED` | Public account registration/management remains disabled by default; speculative visual-feature backlog remains the existing P3 post-release item. | Account preview is limited to authorized nonproduction testing; no expansion is needed for closure. | Keep public account routes closed. Reopen scope only through an owner-approved release decision. | No for anonymous core release; yes for any public account activation. |
| `CONFIRMED_TECHNICAL_BLOCKER` | No confirmed P0/P1 or release-blocking technical defect was identified by current remote/local Doctor results. | None identified; preserve P2/P3 dispositions below. | Batch 777 records any newly reproduced failure; do not start new implementation scope without evidence. | No current confirmed blocker. |
| `BLOCKED_ENVIRONMENT` | No required technical verification remains environment-blocked after use of supported CI Chromium and local GnuPG. Local PHP lacks Sodium and local Chromium; exact-SHA CI supplied browser and Sodium account-backup evidence. | Physical Android and human screen-reader checks remain human requirements, not claimed as automated passes. | None for technical closure; retain the human and hosted actions above. | Not a separate blocker beyond those requirements. |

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

Exact-SHA Release Gates run `47730763480` and local Full Doctor at authorized
SHA `440047a` retain release-reporting commit `b067649`. The Doctor reports
eight editorial signals, zero hard source defects, and zero source-readiness
failures. The P2 classification, two P3 dispositions, domain status, and
release thresholds remain unchanged.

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
| 775 | **Completed:** verified exact SHA `4112129`; Browser Acceptance 131/131 and Site Explorer 100 routes/10 boards/50 metadata/33 account scenarios passed; prepared production configuration, owner packet, and deployment/recovery instructions; fixed the JSON backup lock race and removed real-storage copying from the production foundation test. Local Doctor was blocked by the storage preflight deficit. No academic edits, extra pushes, deployments, or public release. |
| 776 | **Completed:** exact authorized SHA `440047a` passed Browser Acceptance (131/131 executable), Site Explorer (100 routes, 10 boards, 50 metadata checks, 33 account scenarios), remote technical Release Gates, local Full Doctor and (after the handover commit) final-candidate package/recovery/installation contracts. Registered browser evidence, updated this matrix and the existing recovery/human guides, and retained formal Product Readiness `NO`. No academic edits, additional pushes, deployments, or public release. See `batch-776-final-report.txt` for final local SHA and any precise exceptions. |
| 777 | **Closure only:** verify this final candidate's handover evidence and repository integrity; obtain or explicitly leave open the named human MVP-01–12, qualified ARCH/REE review including question `1610`, owner/privacy/security decisions, and hosted verification; record dated technical and public-release GO/NO-GO by the authorized release owner. No feature work or open-ended engineering phase. No Batch 778. |
