# Privacy and data-lifecycle owner decision worksheet

This worksheet collects decisions that application tests cannot make. All
entries are intentionally pending; no legal terms, operator identity,
retention period, provider, or public commitment is supplied by this file.
Complete it in a private owner-controlled record, then obtain the required
review before changing public policy or production configuration.

## Decision record

For each item record the decision maker, decision date, approved value or
`PENDING`, evidence reference, and reviewer. Do not include credentials,
learner examples, session identifiers, private keys, or backup passphrases.

| Decision | Owner input required | Evidence / reviewer | Status |
|---|---|---|---|
| Operator identity | Operating person or legal entity responsible for BoardPrep |  | PENDING |
| Learner contact | Monitored support/privacy contact route and who monitors it |  | PENDING |
| Notice approval | Exact privacy notice revision, approver, and approval date |  | PENDING |
| Application retention | Retention decision for attempts, progress, sessions, exports, and deletion requests |  | PENDING |
| Deletion boundary | What the application can delete and what remains in logs, provider backups, or external copies |  | PENDING |
| Hosting provider | Selected provider, account, region/data location, and evidence source |  | PENDING |
| Access/error logs | Fields collected, access controls, and provider-confirmed retention |  | PENDING |
| Third-party services | Analytics, CDN, email, payment, or other processor involvement; record `NONE` only after checking |  | PENDING |
| Backup lifecycle | Backup owner, access, encryption, retention/expiry, and restore operator |  | PENDING |
| Public account features | Whether any account feature may be enabled; requires a separate explicit release decision |  | PENDING |
| Deletion request handling | Verification method, responsible person, and response process the owner can actually meet |  | PENDING |
| Publication decision | Who approved the final site-specific notice and when it may be published |  | PENDING |

## Rules for completing the worksheet

1. Keep this decision record private until the owner chooses to publish
   approved values. Do not commit names or contact details without an explicit
   owner decision that they belong in repository documentation.
2. Attach provider or operator evidence for factual claims about regions,
   logs, backups, HTTPS, and runtime. Label an unsupported statement
   `NOT_VERIFIED`.
3. Have the owner or designated reviewer approve the exact notice text and
   revision. A technical test cannot approve legal wording.
4. Keep application deletion, PHP session cleanup, provider logs, and external
   backup expiry as separate scopes. Do not promise deletion outside the
   controls actually verified.
5. Do not change `config/product-readiness.json` from a pending state until
   the corresponding owner decision and required evidence are recorded.
6. Do not enable production accounts, publish a privacy notice, or authorize a
   release merely because this worksheet is complete. Those are separate
   owner decisions and gates.

See [`OWNER_PRIVACY_AND_HOSTING_DECISIONS.md`](OWNER_PRIVACY_AND_HOSTING_DECISIONS.md)
for the current site-specific decision inventory and
[`HOSTED_RUNTIME_VERIFICATION_RUNBOOK.md`](HOSTED_RUNTIME_VERIFICATION_RUNBOOK.md)
for the operator evidence procedure. Both documents preserve the existing
pending statuses.
