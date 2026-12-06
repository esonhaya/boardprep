# Batch 773 ARCH/REE source-first review packet

**Evidence source:** automatic Site Explorer run [47586330619](https://github.com/esonhaya/boardprep/actions/runs/47586330619), tested SHA `bc939b41de90af9b59babf6e03552bd9fd767633`, run attempt 1, seed 691, full mode. Sanitized report artifact: `boardprep-site-explorer-bc939b41de90af9b59babf6e03552bd9fd767633-47586330619` (artifact ID `15960682993`). It contains 100 visited routes, 10 boards, 50 question metadata checks and 290 actions. Ten metadata checks produced `QUESTION_SCOPE_MISMATCH` cues: five ARCH, five REE.

This packet preserves the explorer's identifiers and metadata for human review. It does not reproduce question text, answers or explanations and does not make an academic correctness decision. No canonical academic record or review proposal was changed in Batch 773.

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

## Review record to complete in Batch 774

| Question IDs | Technical disposition and evidence | Academic reviewer / date | Academic disposition and evidence |
|---|---|---|---|
| 3669, 1761, 3693, 1750, 3662 | `PENDING` | `PENDING` | `PENDING` |
| 8653, 8327, 8667, 8675, 8641 | `PENDING` | `PENDING` | `PENDING` |

Do not convert an unreviewed cue to PASS by changing the report status. Preserve
the original artifact and record a new exact-commit result after any approved
technical correction.
