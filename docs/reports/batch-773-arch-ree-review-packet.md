# Batch 773 ARCH/REE source-first review packet

**Evidence source:** automatic Site Explorer run [47586330619](https://github.com/esonhaya/boardprep/actions/runs/47586330619), tested SHA `bc939b41de90af9b59babf6e03552bd9fd767633`, run attempt 1, seed 691, full mode. Sanitized report artifact: `boardprep-site-explorer-bc939b41de90af9b59babf6e03552bd9fd767633-47586330619` (artifact ID `15960682993`). It contains 100 visited routes, 10 boards, 50 question metadata checks and 290 actions. Ten metadata checks produced `QUESTION_SCOPE_MISMATCH` cues: five ARCH, five REE.

**Batch 774 exact-SHA evidence:** automatic Site Explorer run [47652009065](https://github.com/esonhaya/boardprep/actions/runs/47652009065), tested SHA `5030f8c09c878f536371a2e61eebabac8806a8d6`, attempt 1, seed 691, full mode; artifact ID `15987784919`. It visited 100 routes across all 10 boards, ran 290 actions and 50 question metadata checks (40 passed, 10 flagged). The ten current cues are listed below. Browser, page, failed-internal-request, navigation-cancellation and HTTP-error counts were all zero. The paired account report in the same artifact passed all 33 scenarios, completed 119 page navigations, contained zero confirmed defects, and passed its secret-exclusion check. Private sidecar cleanup was reported after both sequential phases. The Site Explorer workflow still concluded FAIL because of the ten scope cues.

This packet preserves the explorer's identifiers, board/subject metadata, material IDs, and registered source references for human review. It does not reproduce question text, answers or explanations and does not make an academic correctness decision. No canonical academic record or review proposal was changed in Batches 773–774.

## What the finding means

Each cue was produced after a requested practice subject was sent through the
eligibility-filtered selector. The report says `selection_path` was
`practice_subject_request > eligibility-filtered selector` and
`fallback_path=none`. In each case, the requested subject identifier and the
question's `effective_eligible_subject` identifier differ. This is a technical
scope/normalization signal. It can reflect a legitimate subject alias or a
technical mapping defect; the report does not establish that the question's
content, key, explanation or classification is academically wrong.

Keep two decisions separate:

1. **Technical eligibility:** inspect the canonical board/subject alias and
   eligibility rules. Confirm that the question was eligible for the user's
   requested board and subject; document any normalization mapping. Do not
   silence the cue by changing the question or its classification without
   evidence.
2. **Academic correctness:** a qualified human reviewer inspects the actual
   item and its key/explanation against the cited authoritative and
   instructional sources. Record a disposition separately. This packet does
   not include item text or determine the answer.

## Findings

| Question ID | Board | Requested subject | Effective eligible subject | Domain / topic | Material IDs and source IDs shown by the report |
|---|---|---|---|---|---|
| `3669` | ARCH | `architecture-utilities-and-construction` | `utilities-and-construction` | `architecture-utilities-construction` / `architecture-systems-coordination` | `architecture-3-3-foundation`: `prc-architecture-exam-program-2025`, `mit-4-401-environmental-buildings`, `mit-4-461-building-technology`, `mit-4-463-structural-systems`, `wbdg-building-enclosure`, `pd1096-national-building-code`, `bp344-2024-irr`, `ra9514-fire-code-irr`; `architecture-building-systems-and-construction`: `prc-architecture-syllabi`, `pd1096-national-building-code`, `bp344-2024-irr`, `ra9514-fire-code-irr` |
| `1761` | ARCH | `architecture-utilities-and-construction` | `utilities-and-construction` | `architecture-utilities-construction` / `architecture-systems-coordination` | `architecture-3-1-foundation`: `prc-architecture-exam-program-2024`; `architecture-building-systems-and-construction`: `prc-architecture-syllabi`, `pd1096-national-building-code`, `bp344-2024-irr`, `ra9514-fire-code-irr` |
| `3693` | ARCH | `architecture-utilities-and-construction` | `utilities-and-construction` | `architecture-utilities-construction` / `architecture-systems-coordination` | `architecture-3-3-foundation`: `prc-architecture-exam-program-2025`, `mit-4-401-environmental-buildings`, `mit-4-461-building-technology`, `mit-4-463-structural-systems`, `wbdg-building-enclosure`, `pd1096-national-building-code`, `bp344-2024-irr`, `ra9514-fire-code-irr`; `architecture-building-systems-and-construction`: `prc-architecture-syllabi`, `pd1096-national-building-code`, `bp344-2024-irr`, `ra9514-fire-code-irr` |
| `1750` | ARCH | `architecture-utilities-and-construction` | `utilities-and-construction` | `architecture-utilities-construction` / `architecture-systems-coordination` | `architecture-3-3-foundation`: `prc-architecture-exam-program-2024`, `openstax-prealgebra-geometry-rectangles-9-4`, `mit-4-461-building-technology`; `architecture-building-systems-and-construction`: `prc-architecture-syllabi`, `pd1096-national-building-code`, `bp344-2024-irr`, `ra9514-fire-code-irr` |
| `3662` | ARCH | `architecture-utilities-and-construction` | `utilities-and-construction` | `architecture-utilities-construction` / `architecture-systems-coordination` | `architecture-3-1-foundation`: `prc-architecture-exam-program-2025`, `mit-4-401-environmental-buildings`, `mit-4-461-building-technology`, `mit-4-463-structural-systems`, `wbdg-building-enclosure`, `pd1096-national-building-code`, `bp344-2024-irr`, `ra9514-fire-code-irr`; `architecture-building-systems-and-construction`: `prc-architecture-syllabi`, `pd1096-national-building-code`, `bp344-2024-irr`, `ra9514-fire-code-irr` |
| `8653` | REE | `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `engineering-sciences-and-allied-subjects` | `engineering-sciences-and-allied-subjects` / `ree-allied-safety` | `ree-material-safety`: `prc-ree-exam-program-september-2026`, `prc-electrical-engineering-board-page`, `ra-11058-occupational-safety`, `dole-bwc-workplace-electrical-safety`, `prc-ree-enhanced-tos-resolution-40-2024`, `prc-ree-enhanced-tos-annex-a-2024` |
| `8327` | REE | `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `engineering-sciences-and-allied-subjects` | `engineering-sciences-and-allied-subjects` / `ree-allied-safety` | `b637-ree-study-allied-contracts-specifications`: `prc-ree-exam-program-september-2026`, `prc-electrical-engineering-board-page`, `supreme-court-ra-7920-electrical-engineering-law`, `prc-ree-enhanced-tos-resolution-40-2024`, `prc-ree-enhanced-tos-annex-a-2024`, `prc-ree-ethics-resolution-65-2024` |
| `8667` | REE | `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `engineering-sciences-and-allied-subjects` | `engineering-sciences-and-allied-subjects` / `ree-allied-safety` | `b637-ree-study-allied-law-code-ethics`: `prc-ree-exam-program-september-2026`, `prc-electrical-engineering-board-page`, `supreme-court-ra-7920-electrical-engineering-law`, `prc-ree-ethics-resolution-65-2024`, `prc-ree-enhanced-tos-resolution-40-2024`, `prc-ree-enhanced-tos-annex-a-2024` |
| `8675` | REE | `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `engineering-sciences-and-allied-subjects` | `engineering-sciences-and-allied-subjects` / `ree-allied-safety` | `b637-ree-study-allied-programming`: `prc-ree-exam-program-september-2026`, `prc-electrical-engineering-board-page`, `mit-ocw-6-100l-programming`, `prc-ree-enhanced-tos-resolution-40-2024`, `prc-ree-enhanced-tos-annex-a-2024` |
| `8641` | REE | `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `engineering-sciences-and-allied-subjects` | `engineering-sciences-and-allied-subjects` / `ree-allied-electronics` | `ree-material-electronics`: `prc-ree-exam-program-september-2026`, `prc-electrical-engineering-board-page`, `mit-ocw-6-002-circuits-electronics`, `openstax-university-physics-volume-2`, `prc-ree-enhanced-tos-resolution-40-2024`, `prc-ree-enhanced-tos-annex-a-2024` |

## Source register

The source IDs and URLs below are copied from the Site Explorer's metadata.
They identify the references attached to each material in that report; their
presence is not a finding that every source supports every individual item.

| Source ID | Source reference URL |
|---|---|
| `prc-architecture-exam-program-2025` | <https://www.prc.gov.ph/sites/default/files/REVISED%20RA%20ARCHITECTS%2001-2025%20cebu.pdf> |
| `prc-architecture-exam-program-2024` | <https://www.prc.gov.ph/sites/default/files/052024%20revised%20exam%20program%20june%20%28archi%29.pdf> |
| `prc-architecture-exam-program-june-2026` | <https://www.prc.gov.ph/sites/default/files/Program%20for%20June%202026%20LEA%28Architect%29_rev.pdf> |
| `prc-architecture-syllabi` | <https://prc.gov.ph/sites/default/files/Board%20of%20Architecture%20-%20Syllabi_0.pdf> |
| `mit-4-401-environmental-buildings` | <https://ocw.mit.edu/courses/4-401-environmental-technologies-in-buildings-fall-2018/> |
| `mit-4-461-building-technology` | <https://ocw.mit.edu/courses/4-461-building-technology-i-materials-and-construction-fall-2004/pages/syllabus/> |
| `mit-4-463-structural-systems` | <https://ocw.mit.edu/courses/4-463-building-technology-iii-building-structural-systems-fall-2004/pages/syllabus/> |
| `wbdg-building-enclosure` | <https://www.wbdg.org/resources/building-enclosure-design-principles-and-strategies> |
| `pd1096-national-building-code` | <https://www.dpwh.gov.ph/DPWH/files/NBCDO%20MC/15-NBCDO%20MC/NBCDO%20MC_01_s2015.pdf> |
| `bp344-2024-irr` | <https://ncda.gov.ph/revised-2024-rules-and-regulations-implementing-batas-pambansa-344/> |
| `ra9514-fire-code-irr` | <https://bfp.gov.ph/wp-content/uploads/2019/10/RA9514-RIRR-rev-2019.pdf> |
| `openstax-prealgebra-geometry-rectangles-9-4` | <https://openstax.org/books/prealgebra-2e/pages/9-4-use-properties-of-rectangles-triangles-and-trapezoids> |
| `prc-ree-exam-program-september-2026` | <https://www.prc.gov.ph/sites/default/files/Program%20September%202026%20Electrical%20Engineers.pdf> |
| `prc-electrical-engineering-board-page` | <https://prc.gov.ph/Pages/PRBv4/ElectricalEngineering.htm> |
| `ra-11058-occupational-safety` | <https://lawphil.net/statutes/repacts/ra2018/ra_11058_2018.html> |
| `dole-bwc-workplace-electrical-safety` | <https://bwc.dole.gov.ph/3475-2/> |
| `prc-ree-enhanced-tos-resolution-40-2024` | <https://www.prc.gov.ph/sites/default/files/2024-40-for-publication%20electrical%20engineer_0.pdf> |
| `prc-ree-enhanced-tos-annex-a-2024` | <https://www.prc.gov.ph/sites/default/files/2024-40%20Annex%20A.pdf> |
| `supreme-court-ra-7920-electrical-engineering-law` | <https://elibrary.judiciary.gov.ph/thebookshelf/showdocs/2/3041> |
| `prc-ree-ethics-resolution-65-2024` | <https://www.prc.gov.ph/sites/default/files/2024-65%20published%20EE.pdf> |
| `mit-ocw-6-100l-programming` | <https://www.ocw.mit.edu/courses/6-100l-introduction-to-cs-and-programming-using-python-fall-2022/pages/syllabus/> |
| `mit-ocw-6-002-circuits-electronics` | <https://ocw.mit.edu/courses/6-002-circuits-and-electronics-spring-2007/> |
| `openstax-university-physics-volume-2` | <https://openstax.org/details/books/university-physics-volume-2> |

## Technical dispositions and academic review record

| Question IDs | Technical disposition and evidence | Academic reviewer / date | Academic disposition and evidence |
|---|---|---|---|
| 3669, 1761, 3693, 1750, 3662 | `DIAGNOSTIC_ALIAS_FALSE_POSITIVE`; storage-backed resolver correction is in local commit `8d53261`; synthetic ARCH/REE regression passes. Supported Chromium verification pending Batch 775. | `PENDING` | `ACADEMIC_REVIEW_REQUIRED`; reviewer must assess content and cited sources. |
| 8653, 8327, 8667, 8675, 8641 | `DIAGNOSTIC_ALIAS_FALSE_POSITIVE`; storage-backed resolver correction is in local commit `8d53261`; synthetic ARCH/REE regression passes. Supported Chromium verification pending Batch 775. | `PENDING` | `ACADEMIC_REVIEW_REQUIRED`; reviewer must assess content and cited sources. |

Do not convert an unreviewed cue to PASS by changing the report status. Preserve
both original artifacts and record a new exact-commit result after supported
browser verification. Technical classification does not decide whether an
item's stem, key, explanation, or source is academically correct.

## Batch 774 technical disposition of the ten historical findings

Read-only inspection compared each question's taxonomy, stored eligibility
mapping, board blueprint, and both `QuestionEligibilityService::forExam()`
paths. All ten historical questions are eligible on their requested board;
their canonical taxonomy subject, stored board subject, and indexed effective
subject agree:

- ARCH `3669`, `1761`, `3693`, `1750`, and `3662`: `architecture` board;
  canonical/effective subject `architecture-utilities-and-construction`;
  domain `architecture-utilities-construction`. The blueprint section key is
  `utilities-and-construction`, while its configured `subject_id` is the
  canonical subject above.
- REE `8653`, `8327`, `8667`, `8675`, and `8641`:
  `registered-electrical-engineering` board; canonical/effective subject
  `registered-electrical-engineering-engineering-sciences-and-allied-subjects`;
  domain and blueprint section key
  `engineering-sciences-and-allied-subjects`. The blueprint's configured
  `subject_id` is the canonical subject above.

**Technical disposition for all ten:** the earlier diagnostic endpoint called
`QuestionEligibilityService::forExam()` without a request-scoped index. Its
storage-backed resolver returned the blueprint `section.id`; the indexed
selector returned the configured `section.subject_id`. The diagnostic then
compared the legacy section key with the canonical requested subject and
reported a false `QUESTION_SCOPE_MISMATCH`. This is a confirmed diagnostic
resolver defect, not evidence that the quiz selector crossed a subject
boundary. Batch 774 locally changed the storage-backed resolver to prefer the
configured `subject_id`, with `section.id` as the fallback for older
blueprints. The new synthetic regression checks both ARCH and REE through
indexed and storage-backed paths. It passed locally. The correction still
needs supported-Chromium verification in Batch 775; the exact-SHA remote
Site Explorer run above predates that local correction.

**Academic disposition for all ten:** `ACADEMIC_REVIEW_REQUIRED`. The scope
cues do not establish whether an item's stem, key, explanation, or cited
source is academically correct. A qualified ARCH/REE reviewer must inspect
each item against its listed source references and record an independent
decision. No canonical question, answer, explanation, classification,
eligibility record, or proposal was changed.

## Batch 774 current exact-SHA cue dispositions

The current-SHA report flags a second set of ten IDs. They show the same
storage-backed diagnostic defect: the runtime indexed eligibility resolves to
the requested canonical subject, but the diagnostic reports the legacy
blueprint section key. For each row, the material IDs and source IDs below are
the applicable references copied from the sanitized current-SHA report; the
source register above supplies their URLs.

| Question ID | Board / requested and canonical subject | Effective indexed eligibility | Materials and source IDs in current report | Technical disposition | Academic disposition |
|---|---|---|---|---|---|
| `8955` | ARCH / `architecture-utilities-and-construction` | `architecture-utilities-and-construction` | `architecture-3-2-foundation` (`bp344-2024-irr`, `mit-4-401-environmental-buildings`, `pd1096-national-building-code`, `prc-architecture-exam-program-2024`, `prc-architecture-exam-program-2025`, `prc-architecture-exam-program-june-2026`, `prc-architecture-syllabi`, `ra9514-fire-code-irr`); `architecture-building-systems-and-construction` (PRC syllabi, NBC, BP 344, Fire Code) | Diagnostic-only alias mismatch; local resolver correction covers it. | `ACADEMIC_REVIEW_REQUIRED` |
| `1766` | ARCH / `architecture-utilities-and-construction` | `architecture-utilities-and-construction` | `architecture-3-3-foundation` (`prc-architecture-exam-program-2024`); `architecture-building-systems-and-construction` (PRC syllabi, NBC, BP 344, Fire Code) | Diagnostic-only alias mismatch; local resolver correction covers it. | `ACADEMIC_REVIEW_REQUIRED` |
| `3667` | ARCH / `architecture-utilities-and-construction` | `architecture-utilities-and-construction` | `architecture-3-1-foundation` (PRC Architecture 2025, MIT 4.401/4.461/4.463, WBDG enclosure, NBC, BP 344, Fire Code); `architecture-building-systems-and-construction` (PRC syllabi, NBC, BP 344, Fire Code) | Diagnostic-only alias mismatch; local resolver correction covers it. | `ACADEMIC_REVIEW_REQUIRED` |
| `3722` | ARCH / `architecture-utilities-and-construction` | `architecture-utilities-and-construction` | `architecture-3-1-foundation` (PRC Architecture 2025, MIT 4.401/4.461/4.463, WBDG enclosure, NBC, BP 344, Fire Code); `architecture-building-systems-and-construction` (PRC syllabi, NBC, BP 344, Fire Code) | Diagnostic-only alias mismatch; local resolver correction covers it. | `ACADEMIC_REVIEW_REQUIRED` |
| `1772` | ARCH / `architecture-utilities-and-construction` | `architecture-utilities-and-construction` | `architecture-3-3-foundation` (`prc-architecture-exam-program-2024`); `architecture-building-systems-and-construction` (PRC syllabi, NBC, BP 344, Fire Code) | Diagnostic-only alias mismatch; local resolver correction covers it. | `ACADEMIC_REVIEW_REQUIRED` |
| `8608` | REE / `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `ree-material-mechanics` (PRC September 2026 program, EE Board page, enhanced TOS Resolution 40/2024 and Annex A) | Diagnostic-only alias mismatch; local resolver correction covers it. | `ACADEMIC_REVIEW_REQUIRED` |
| `3288` | REE / `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `ree-material-electronics` (EE Board page, MIT OCW 6.002, OpenStax University Physics 2) | Diagnostic-only alias mismatch; local resolver correction covers it. | `ACADEMIC_REVIEW_REQUIRED` |
| `8743` | REE / `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `ree-material-thermal` (PRC September 2026 program, EE Board page, enhanced TOS Resolution 40/2024 and Annex A) | Diagnostic-only alias mismatch; local resolver correction covers it. | `ACADEMIC_REVIEW_REQUIRED` |
| `1610` | REE / `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `ree-material-thermal` (EE Board page) | Diagnostic alias mismatch is locally corrected. Separate stored-metadata discrepancy: the eligibility record says `registered-electrical-engineering-foundation`, while question taxonomy, blueprint-configured subject, and effective indexed eligibility say the canonical REE allied subject above. The current resolver maps through the blueprint; runtime selection agrees with taxonomy. No stored mapping is changed without review. | `ACADEMIC_REVIEW_REQUIRED`; reviewer must decide whether the stored eligibility label is an intentional legacy alias or an incorrect classification. |
| `3266` | REE / `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `registered-electrical-engineering-engineering-sciences-and-allied-subjects` | `ree-material-electronics` (EE Board page, MIT OCW 6.002, OpenStax University Physics 2) | Diagnostic-only alias mismatch; local resolver correction covers it. | `ACADEMIC_REVIEW_REQUIRED` |

The local comparison confirms 20/20 indexed effective subjects match their
question taxonomy. After the local fix, 20/20 storage-backed resolutions also
match; question `1610` retains the separate persisted-subject exception noted
above. This local service comparison does not substitute for running Site
Explorer in supported Chromium. Keep the exact-SHA current run's ten findings
and artifact unchanged; verify the correction on the next authorized browser
candidate.
