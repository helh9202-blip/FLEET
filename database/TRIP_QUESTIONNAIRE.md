# Question-based Trip Performance evaluation

The Trip Evaluation modal now uses six English question cards with visible, question-specific radio answers. Maximum category scores use the existing Admin/Manager settings (defaults 25/25/20/15/10/5). Answer levels are normalized to 100/75/50/25/0 and the server derives the earned percentage; the browser cannot override an answer with a posted numeric score. The same answer definitions render the UI and validate saves. Answer IDs, text and questionnaire version are retained with the existing JSON scores; no schema change is needed.

The modal follows the approved preview: Trip Evidence with upload area and file preview, linked records and per-file verification, a two-column question grid (one column on phones), explanations and evidence selection per question, remarks, score summary and review controls. Save Draft retains answers in this browser tab's session storage; it does not submit an evaluation or update driver metrics. Uploading or reviewing evidence preserves that draft. Finalized historical scores remain exact. Editable historical manual ratings can be retained explicitly, without rounding them to a questionnaire answer.

## Evidence

Up to five active PDF/JPG/PNG uploads per trip, 5 MB each. Multiple files may be selected together; each has its own description, supported criteria and POD marker. Each requires separate Dispatcher verification. An upload may cover several criteria, and a criterion may use several verified files and linked system records. Trip locking serializes count checks; the whole batch is transactional and new files are removed if any member fails. Existing role/ownership, CSRF, MIME/signature/image-size validation, private storage, SHA-256 checks and audited removal protections remain. Removed files are retained privately for audit. The existing authorized evidence endpoint now supports inline previews as well as attachment downloads; both recheck access and content hash.

Current local PHP upload and POST limits are 40 MB, sufficient for a five-file batch. Hosts with lower limits must allow a 25 MB aggregate plus multipart overhead.

## Accuracy

- Overall score is unavailable when an applicable weighted answer lacks verified evidence or an explanation; blank answers are not zeros and evidence is not automatically verified.
- On-time answers must agree with recorded delivery timing when available. Reviewed supporting documents are required when timing is unavailable or for delay attribution. Minor delay is up to 15 minutes, moderate is over 15 through 60, major is over 60. A documented external delay cannot reduce the driver's on-time score. Unclear responsibility remains unscored.
- Fuel answers require documented target and actual consumed liters and must match the displayed percentage band. A purchase receipt alone is insufficient. Distance and verified fuel/consumption support remain required. Targets and actual amounts are retained with the saved answer; checking their source documents remains the Dispatcher's responsibility.
- The pre-existing no-fuel exclusion rule remains explicit: only when no fuel consumption source exists may Fuel Efficiency be excluded; applicable percentages are normalized to 100 and the basis retained. Other missing criteria cannot be excluded.
- Completion requires both verified delivery and POD. Safety/conduct are assessed from supporting records. Answers are an evidence-backed human assessment, not automatic fact extraction from an uploaded image.
- Existing Dispatcher submission, Manager/Admin review/finalization, stale-revision protection, disputes and finalized-only analytics are preserved. No sample scores or production records are changed by verification tests.

## Validation

Temporary-table tests cover exact weighted totals (87.50%), changed maximums, unsupported/unknown answers, score tampering, fuel boundaries, timing conflicts, external delays, historical ratings, persistence and finalization. Real multipart HTTP tests cover independent file metadata, five-file limits, unauthorized/invalid files, atomic failure and orphan cleanup. Existing scoring, records/modal roles, no-fuel approval, KPI trends, audit rendering and simultaneous final approval checks are retained. Live desktop/mobile review verifies the radio grid, disabled pending evidence and provisional score behavior. Automated browser file selection needs the browser extension's file URL access; the actual HTTP upload tests do not depend on that extension setting.
