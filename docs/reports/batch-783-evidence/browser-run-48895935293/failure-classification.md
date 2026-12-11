# Browser Acceptance failure classification — run 48895935293

Candidate SHA: `b5712d6964dd49750ce18d9bdf9d82876302d74d`

## Result

The exact-SHA Browser Acceptance run completed the full axe-core 4.10.3 and responsive sweep. The main Playwright suite reported 133 passed, 1 failed, 9 expected skips, 0 unexpected skips, and 0 flaky tests. Its one failed assertion is the accessibility/responsive aggregate; the suite collected all 18 route states at all seven viewport sizes (126 route/viewport audits) plus one 200% text-scale observation. This is an application failure, not an incomplete sweep.

The 84 axe violation records aggregate as follows:

- 56 serious `color-contrast` records: the emerald `#13a673` button/brand surface with white foreground (3.12:1), muted preview text `#71819c` against white/pastel surfaces (3.43–3.94:1), dark navy text on a blue Question Audit Center button (2.39:1), warning text `#b86b12` on `#fff5e6` (3.77:1), and a positive preview badge (4.37:1). Required normal-text contrast is 4.5:1.
- 14 moderate `landmark-unique` records: repeated generic `Sources` labels on study materials and an unnamed developer sidebar/complementary landmark on Question Audit Center detail.
- 7 critical `select-name` records: the bulk-action `select[name="action"]` had no accessible name.
- 6 moderate `heading-order` records: quiz-history cards used `h3` directly below the page `h1`.
- 1 minor `empty-heading` record: the readiness overview heading rendered empty when both board and variant labels were blank.

Responsive failures were also reproducible application defects:

- 13 subject links in Question Audit Center extended outside the 320px viewport while the page scroll width remained 320px.
- Question Audit Center detail rendered a 690px document at viewport widths 320, 360, 390, and 412px. The detail contains a long unbroken content fingerprint; the implementation did not permit it to wrap.
- Review proposal detail rendered a 358px document at 320px; long technical text/code was not consistently allowed to wrap.
- Three adjacent link targets were shorter than 24px: “Open all 7 notes” and “Psychology 2e” at 320px, “Data and privacy” at 320px, and “Practice Creative process” at 768px.

Keyboard focus passed in all audited route states, and the emulated reduced-motion sweep found no running animations. The test recorded 130 axe incomplete/manual-review items; these remain human review prompts, not automatic failures or human acceptance. Human acceptance remains `NOT_PERFORMED`.

## Classification

| Category | Classification |
| --- | --- |
| Application defect | All axe violations and responsive geometry/touch-target failures above. Product templates and styles are being corrected. |
| Test defect | None in this run. The prior 48889158672 and 48892794039 failures were separately classified test deadlocks/setup-state assumptions and corrected before this complete sweep. |
| Fixture defect | None observed. The authenticated reviewer and learner fixture completed the route sweep. |
| Environment limitation | None for this run. Remote Chromium completed all required audits. The suite intentionally disabled screenshots/traces for its authenticated reviewer check; no image or trace artifacts are present in the downloaded ZIP. |
| Unresolved issue | None in the run classification. Manual-incomplete axe prompts remain explicitly pending human review. |

## Evidence retained

- Workflow run: https://github.com/esonhaya/boardprep/actions/runs/48895935293
- Job ID: `150374323253`
- Job log: `workflow-job.log`, SHA-256 `480b7a62fd9162c6d0db9a7f6d707426d6eb0dd4d5d678c1cb890b9c258bc6aa`
- Downloaded artifact: `artifact.zip`, SHA-256 `83389ff5483a3ef604b362f8230fe53b35f4d8e672c05aee0d4fea62a20b475f` (matches GitHub's advertised digest)
- Full axe/responsive attachment: `artifact-extracted/accessibility-responsive-sweep-full.json`
- Playwright failure report: `artifact-extracted/playwright-report/data/7841607d55697fa561cb15d1e92f275cbd8a29a1.md`
- Media inspection: no screenshots, videos, or trace files were uploaded; authenticated capture was disabled in the test configuration.
