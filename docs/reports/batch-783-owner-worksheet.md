# BoardPrep Batch 783 — owner decisions and acceptance worksheet

This worksheet collects only tasks that require a real person, owner decision,
qualified reviewer, or selected host/provider. Automated results are recorded
below so the owner does not need to repeat them. Do not paste credentials,
learner exports, cookies, recovery codes, or provider secrets into this file or
chat. The linked draft is not published or legally approved.

## Owner actions at a glance

| Owner action | Work already completed autonomously | What remains |
|---|---|---|
| Approve deployment identity, privacy notice, terms, retention, deletion, logs, backups, and incident handling | Drafted actual-behavior notice and operating terms; inventoried current data, cookies, session, exports, deletion, logging, and optional providers | Replace placeholders, decide purpose/legal basis and retention, supply monitored contact/provider facts, obtain qualified Philippine privacy/legal review, and record dated approval |
| Complete MVP human acceptance | Existing exact-candidate browser suite automates the listed user journeys; results below | A tester must complete the twelve real-person/device observations and record them in `docs/HUMAN_TESTER_READINESS.md`; automation never sets human status |
| Observe physical Android and assistive technology behavior | Browser automation/device emulation exercises responsive rendering, focus, labels, semantics, and reduced-motion preferences | Use a physical supported Android phone and keyboard/screen reader as available; record device/browser/viewport, observed focus/announcements, and any failures |
| Verify actual hosting and HTTPS | Shared-hosting layouts, production route restrictions, JSON/SQLite setup, and deployment preflight are exercised in CI fixtures | Supply the selected domain and provider account/access through a secure channel; verify the provider's PHP/extensions, paths, permissions, TLS/proxy, session cookies, logs, backups, and routes |
| Enable optional Google/Facebook authentication, if desired | Safe disabled defaults, missing-credential behavior, callbacks, state/token validation, and account-linking protections are covered by implementation and synthetic tests | Decide whether either provider is needed; configure secrets in the host's secret store and complete provider-console verification; never send secrets here |
| Approve academic decisions | Existing 343 evidence records, 341 investigated questions, duplicate review, and a deduplicated ID queue are preserved | Qualified reviewers must decide source applicability, corrections, duplicates, current law/clinical applicability, and taxonomy proposals; no automated finding or source read is a human approval |
| Issue final public launch GO/NO-GO | Technical CI and package checks are complete for the recorded candidate | Authorized release owner records the final dated decision after external items are actually verified |

## A. Human MVP-01–MVP-12

The canonical action and pass/fail details remain in
[`HUMAN_TESTER_READINESS.md`](../HUMAN_TESTER_READINESS.md). The Batch 782
Browser Acceptance run on `4e3022aa7e778f514c36fc05236c830af8aa9221`
reported 133 passed, 0 failed, and 9 expected skips. A later Batch 783
accessibility run is recorded in the final report. Automated status is not a
human observation.

| Case | Automated preparation/result | Human status | Required observation |
|---|---|---|---|
| MVP-01 | Automated navigation and exam setup; PASS in recorded browser run | NOT_RUN | Understandable entry and board/subject path |
| MVP-02 | Setup labels, mode controls, and active practice; PASS | NOT_RUN | Question, choices, and progress are clear |
| MVP-03 | Selection, feedback, next item, focus; PASS | NOT_RUN | Feedback and navigation are understandable |
| MVP-04 | Result, denominator, explanations, review; PASS | NOT_RUN | Result is usable and matches the attempt |
| MVP-05 | History/progress/study/materials/flashcards/privacy routes; PASS | NOT_RUN | One attempt is consistent across pages |
| MVP-06 | Timed/untimed exam simulation and review lifecycle; PASS | NOT_RUN | Timer, unanswered items, and nonofficial status are clear |
| MVP-07 | Second attempt and prior-result persistence; PASS | NOT_RUN | Attempts remain distinct |
| MVP-08 | Refresh/resume/stale-action protections; PASS | NOT_RUN | Safe recovery without duplicate results |
| MVP-09 | Stale action and unavailable-content recovery; PASS | NOT_RUN | Clear safe recovery path |
| MVP-10 | Empty, invalid, and no-match states; PASS | NOT_RUN | Recovery is clear and no false content appears |
| MVP-11 | Automated responsive checks; PASS for tested emulated viewports | NOT_RUN | Physical Android touch, clipping, scroll, and orientation |
| MVP-12 | Automated keyboard/labels/status checks; PASS for tested browser states | NOT_RUN | Human focus order and screen-reader announcements |

- Tester alias: `{{TESTER_ALIAS}}`
- Physical device/browser/OS: `{{DEVICE_BROWSER_OS}}`
- Tested candidate SHA: `{{FINAL_CANDIDATE_SHA}}`
- Date UTC and sanitized evidence reference: `{{DATE_AND_EVIDENCE_REFERENCE}}`

Do not mark a case `HUMAN_PASS` from Playwright, HTTP fixtures, screenshots,
or a test report.

## B. Accessibility and responsive observations

Automated scope is summarized in
[`batch-783-final-report.txt`](batch-783-final-report.txt) and retained under
`batch-783-evidence/`. The remote suite checks rendered names/roles/labels,
keyboard focus, contrast rules through axe-core, status semantics, reflow,
clipping, target size, reduced motion, and 200% text scaling. No in-app modal
dialog is present on the inspected routes; the guest data-clear flow uses a
required checkbox and a submit action. Axe incomplete checks are reported for
manual evaluation. Automated checks do not establish WCAG conformance.

| Manual observation | Result to record |
|---|---|
| Physical Android model, OS, Chrome version, portrait/landscape sizes | `{{DEVICE_AND_VIEWPORTS}}` |
| Touch usability and any clipped controls on learner, QAC, and Workbench pages | `{{TOUCH_AND_LAYOUT_OBSERVATIONS}}` |
| Keyboard-only sequence, focus visibility/order, form errors, and status feedback | `{{KEYBOARD_OBSERVATIONS}}` |
| TalkBack or other assistive technology actually used, version, names, headings, live announcements, and traps | `{{ASSISTIVE_TECHNOLOGY_OBSERVATIONS_OR_NOT_USED}}` |
| Remaining failures and sanitized evidence links | `{{ACCESSIBILITY_FINDINGS}}` |

## C. Privacy and operations approval

Review [`batch-783-privacy-operations-draft.md`](batch-783-privacy-operations-draft.md)
against the selected deployment. Do not publish it while any placeholder
remains.

| Decision/evidence | Owner value or approved reference |
|---|---|
| Operating person/entity and monitored privacy contact | `{{OPERATOR_AND_CONTACT}}` |
| Purposes and lawful basis for each record class | `{{PURPOSES_AND_LAWFUL_BASIS}}` |
| Guest-record, account-tombstone, session, log, backup, and academic-review retention | `{{APPROVED_RETENTION_SCHEDULE}}` |
| Host/provider, region, data locations, processors, and cross-border handling | `{{HOST_AND_PROCESSORS}}` |
| Access/error log fields, access roles, and retention | `{{LOG_INVENTORY}}` |
| Backup scope, encryption, destination, key custodian, expiration, and restore test | `{{BACKUP_APPROVAL_AND_EVIDENCE}}` |
| Data-subject request contact, proportionate identity check, responder, and escalation | `{{REQUEST_PROCESS}}` |
| Incident lead, secure channel, provider escalation, notification authority | `{{INCIDENT_RESPONSE_APPROVAL}}` |
| Educational disclaimer and any affiliation/endorsement statement | `{{EDUCATIONAL_AND_AFFILIATION_APPROVAL}}` |
| Qualified Philippine privacy/legal reviewer and dated decision | `{{REVIEWER_AND_DATE}}` |
| Privacy/terms publication approval | `{{APPROVED_OR_REJECTED_WITH_DATE}}` |

The current code does not automatically purge guest records by age. The guest
clear action is scoped to the current anonymous session; it does not erase
server logs or external backups. Account routes are off by default and
nonproduction only; account deletion retains a minimal tombstone. Record these
limits in the approved notice.

## D. Hosting and HTTPS deployment worksheet

The current release runbook and configuration reference describe supported
layouts. CI simulates application/public-root and fixed-`public_html` layouts;
that is not an actual Apache, LiteSpeed, cPanel, DirectAdmin, or public HTTPS
deployment. Do not share host credentials in this worksheet.

| Required host fact or live check | Owner/provider value/evidence |
|---|---|
| Domain, hosting account, provider/legal name, region, and deployment contact | `{{DOMAIN_PROVIDER_REGION}}` |
| Secure access channel for a one-time deployment and verification | `{{SECURE_ACCESS_HANDOFF}}` |
| PHP version/extensions: PHP 8.1+, json, session, PDO, mbstring; pdo_sqlite only if chosen | `{{PHP_RUNTIME_EVIDENCE}}` |
| Memory limit and durable private application/runtime/session paths | `{{MEMORY_AND_PRIVATE_PATHS}}` |
| Document-root layout: `public/` or private app plus `public_html` shim/assets | `{{DOCUMENT_ROOT_LAYOUT}}` |
| Storage driver: JSON default or supported SQLite; no MySQL claim | `{{STORAGE_DRIVER_AND_DURABILITY}}` |
| Writable-directory modes and web-worker ownership | `{{PERMISSIONS_EVIDENCE}}` |
| `.env`, storage, sessions, logs, databases, and backups inaccessible from HTTP | `{{PRIVATE_FILE_EXPOSURE_CHECK}}` |
| Apache rewrite or provider-managed front-controller equivalent | `{{REWRITE_EVIDENCE}}` |
| Host validation, HTTPS redirect/certificate/renewal, and canonical origin | `{{HTTPS_AND_HOST_EVIDENCE}}` |
| Reverse-proxy trust boundary and PHP HTTPS state; reject spoofed client headers | `{{PROXY_BOUNDARY_EVIDENCE}}` |
| Live session cookie `Secure`, `HttpOnly`, `SameSite=Lax`; session isolation | `{{COOKIE_AND_SESSION_EVIDENCE}}` |
| Production home/health HTTP 200 and developer routes restricted | `{{LIVE_ROUTE_EVIDENCE}}` |
| JSON and SQLite initialization/restore, backup, rollback | `{{LIVE_STORAGE_AND_ROLLBACK_EVIDENCE}}` |
| Final reviewer, date, and go/no-go | `{{HOST_VERIFIER_AND_DECISION}}` |

The application reads transport security from PHP's `$_SERVER['HTTPS']` and
does not trust arbitrary `X-Forwarded-Proto`. If TLS terminates at a reverse
proxy, block direct-origin bypass, strip client-supplied forwarded headers,
and configure the trusted proxy to set the PHP HTTPS value. Verify the actual
cookie at the deployed host.

## E. Optional Google and Facebook authentication

These providers are optional. Account registration and Google/Facebook flags
default off; missing credentials or invalid production origin disable the
provider. Synthetic tests exercise the failure paths and account-linking
protections, but do not verify a live provider console or production account
service.

| Decision | Owner action |
|---|---|
| Enable Google login? | `{{YES_OR_NO}}`; if yes, configure the Google client ID/secret in the host's secret manager and verify its authorized origin. |
| Enable Facebook login? | `{{YES_OR_NO}}`; if yes, configure the Meta app ID/secret in the host's secret manager and verify login, deauthorization, and data-deletion callbacks. |
| Production `APP_ORIGIN` | `https://{{CANONICAL_DOMAIN}}` |
| Exact callback URLs | `https://{{CANONICAL_DOMAIN}}/account/social/google/callback` and `https://{{CANONICAL_DOMAIN}}/account/social/facebook/callback` |
| Provider privacy notice, terms, branding, and review/verification | `{{PROVIDER_APPROVAL_EVIDENCE}}` |
| Final decision and date | `{{PROVIDER_DECISION}}` |

Do not enable either integration until public account readiness, provider
configuration, privacy disclosure, independent review, and live HTTPS have
been approved. Secrets belong in the provider/host secret store, never this
file.

## F. Academic review and final release authority

Use [`batch-783-academic-work-queue.csv`](batch-783-academic-work-queue.csv)
with the existing Question Audit Center and Academic Review Workbench. The
queue is prioritization evidence, not approval. Preserve all 278 pending
proposals and the existing 343 evidence records. Assign a qualified reviewer
for the relevant board/subject and cite a source edition, date, section, and
applicability before deciding. Keep canonical changes at zero until an
authorized human approves them through the established workflow.

- Qualified reviewers and dates: `{{REVIEWERS}}`
- Final technical/public release authority: `{{RELEASE_AUTHORITY}}`
- Dated decision: `{{GO_NO_GO_AND_DATE}}`
