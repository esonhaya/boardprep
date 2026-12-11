# BoardPrep privacy and operating terms — owner review draft

**Status: DRAFT — NOT APPROVED FOR PUBLICATION.** This is a deployment
preparation draft, not legal advice or a published notice. The owner has not
provided an operator identity, contact route, approved retention periods,
hosting provider, log or backup terms, or privacy approval. Keep those fields
as placeholders until the responsible operator and a qualified Philippine
privacy/legal reviewer approve the exact deployment text. Do not copy the
placeholders into production environment variables.

## 1. Draft learner privacy notice

### Operator and contact

BoardPrep for this deployment is operated by **{{OPERATOR_LEGAL_NAME}}**.
Privacy and learner-data requests may be sent to **{{MONITORED_PRIVACY_CONTACT}}**.
The contact is monitored by **{{RESPONSIBLE_ROLE}}**. The operator must replace
all three placeholders and verify that the contact works before publication.

### What the current application stores

BoardPrep's public learner flow does not require an account. It assigns a
random learner identity to a PHP browser session and can store completed quiz
attempts (including question identifiers, selected answers, score, and review
context), derived weakness/progress information, flashcard review state,
private learner notes, question-issue reports, and a study calendar. The
application stores mutable data in private JSON storage by default; SQLite is
also supported for configured mutable state. Shared question-use counters and
question-bank content are not attributed to an individual learner.

The PHP session cookie is `HttpOnly` and `SameSite=Lax`, has a browser-session
lifetime, and receives the `Secure` flag only when PHP sees HTTPS through
`$_SERVER['HTTPS']`. The PHP session handler's server path and log handling are
controlled by the deployment. The current code sets PHP's session garbage
collection lifetime to 12 hours; this is not a retention period for saved quiz,
note, progress, or report records. Clearing cookies or changing devices can
make a guest's prior records inaccessible without deleting them.

Account registration, password accounts, and social sign-in are disabled by
default and their learner routes are restricted to nonproduction environments.
If the owner separately approves and enables an account deployment, the notice
must be revised to describe account usernames, password hashes, preferences,
recovery-code hashes, linked provider names and subject identifiers, timestamps,
account-owned learning records, and the account deletion tombstone. Passwords,
recovery secrets, OAuth authorization codes, and provider tokens are not
included in the account export. Do not describe this optional preview as a
publicly available account service.

### Why information is used

The application uses learner records to deliver practice, preserve quiz and
study progress, produce the learner's export, honor the current-session clear
control, and support question-issue reports. The deployment operator must
select and document the applicable lawful basis or bases for each purpose and
confirm whether additional purposes are used: **{{APPROVED_PURPOSES_AND_LAWFUL_BASIS}}**.
Do not assert that consent is the only lawful basis without a deployment and
legal review.

### Export, correction, deletion, and access requests

For a guest session, **Data and privacy** offers a JSON download for the
current browser session and a CSRF-protected action that clears the app-owned
records in that session. It does not identify records made inaccessible by a
lost cookie. It does not clear PHP/server logs, provider logs, backups, or
copies outside BoardPrep. Signed-in account export and staged account deletion
are available only in the nonproduction account preview when it is explicitly
enabled. Account deletion removes the application-owned learner collections
and credential/profile values after verification; the code retains a minimal
non-login tombstone and does not erase provider logs or external backups.

For access, correction, objection, erasure/blocking, portability, or other
privacy requests, contact **{{MONITORED_PRIVACY_CONTACT}}**. The operator will
verify the requester and record the request without collecting unnecessary
identity documents. The response process and legally applicable deadlines
must be approved by the operator and reviewer: **{{REQUEST_HANDLING_AND_RESPONSE_TIMES}}**.

### Cookies, hosting logs, and other services

The standard learner flow uses the PHP session cookie described above. The
current learner assets contain no analytics tag or remote font/CDN script.
The application writes exception class, message, source file, and line number
through PHP `error_log`; where those logs are stored, who can access them, and
how long they are retained depend on the chosen host and its configuration.
The operator must replace this sentence if the deployed host, CDN, analytics,
monitoring, email, or another processor adds collection or external requests.

Google and Facebook sign-in are optional and disabled by default. If enabled,
the browser is redirected to the configured identity provider and the server
exchanges the authorization response with that provider. Google configuration
requests the `openid` and `email` scopes; Facebook requests `public_profile`.
Provider-specific terms, privacy notices, data location, and account controls
also apply. The operator must publish exact enabled providers and callback
origins: **{{ENABLED_PROVIDERS_AND_ORIGINS_OR_NONE}}**.

The deployment host may process connection and security logs. Complete these
deployment facts before publication: provider/legal name, region and data
locations, log fields (including whether IP address and user agent are kept),
log purpose and retention, subprocessors, backup location/access/encryption,
backup retention, and deletion limitations:
**{{HOSTING_LOGS_PROCESSORS_BACKUPS_AND_RETENTION}}**.

### Retention and security

The current application does not configure an automatic age-based deletion
schedule for guest learner records. The operator must approve a retention
schedule based on purpose and applicable requirements before launch. Do not
promise a deletion date until the application, hosting logs, and all backup
copies have verified schedules. The operator must state its access controls,
backup protection, incident contact, and request process here:
**{{APPROVED_SECURITY_AND_RETENTION_SUMMARY}}**.

### Educational disclaimer

BoardPrep provides practice and learning materials for study. Practice quizzes
and exam simulations are not the official licensure examination, do not
represent an official examination score, and do not guarantee passing or
licensure. Content may be incomplete, mistaken, or out of date; learners
should consult current official sources and qualified instructors for
high-stakes, clinical, engineering, legal, and regulatory decisions. The
operator must verify any statement about affiliation, endorsements, or exam
provider relationships before publication: **{{AFFILIATION_DISCLOSURE_OR_NONE}}**.

## 2. Draft Terms of Use

**These terms are a draft and do not bind a learner until the operator and
qualified reviewer approve and publish them.** The final text must identify
the operator, contact, effective date, governing legal terms, complaint
process, and any enforceable limitations. Do not publish this section while
placeholders remain.

1. **Purpose and eligibility.** Use BoardPrep for personal study and practice.
   The operator must set age, guardian, and permitted-use rules for the actual
   deployment: **{{ELIGIBILITY_AND_PERMITTED_USE}}**.
2. **Educational limits.** Practice results are learning feedback, not an
   official examination result, guarantee of passing, professional advice, or
   a substitute for current official requirements and qualified instruction.
3. **Accounts.** Public accounts are currently disabled by default. If the
   operator authorizes an account service, the final terms must state its
   enabled authentication methods, account security duties, export and staged
   deletion behavior, and recovery limits. Do not promise cross-device guest
   synchronization or automatic erasure that is not implemented.
4. **Acceptable use.** The operator must approve rules for lawful use,
   protecting credentials, reporting suspected security issues, and not
   interfering with the service: **{{APPROVED_ACCEPTABLE_USE_RULES}}**.
5. **Content and references.** The operator must verify ownership, licenses,
   attribution, and permitted redistribution for question content and source
   materials: **{{CONTENT_RIGHTS_AND_ATTRIBUTION}}**.
6. **Availability and changes.** The operator must state actual support and
   maintenance expectations. No uptime commitment is made by this draft:
   **{{SUPPORT_AND_CHANGE_NOTICE}}**.
7. **Complaints and legal terms.** Obtain qualified review for applicable
   Philippine privacy, consumer, intellectual-property, and other terms before
   publication: **{{LEGAL_REVIEWED_COMPLAINT_AND_GOVERNING_TERMS}}**.

## 3. Retention and deletion schedule — owner decision table

No age-based retention period is inferred here. The owner must set an exact
duration or event-triggered rule, reason, deletion method, and verifier for
each store before production launch.

| Record class | Actual location/behavior | Owner-approved period or trigger | Deletion/verification evidence |
|---|---|---|---|
| Guest quiz attempts, progress, flashcards, notes, issue reports, study calendar | `APP_STORAGE_PATH` JSON or configured SQLite; current-session clear deletes records owned by that session | `{{GUEST_RECORD_RETENTION}}` | `{{GUEST_PURGE_PROCEDURE_AND_TEST}}` |
| PHP session state | Host-configured PHP `session.save_path`; code sets `gc_maxlifetime=43200`, subject to handler/host GC behavior | `{{SESSION_RETENTION_AND_HOST_GC}}` | `{{SESSION_PATH_AND_GC_EVIDENCE}}` |
| Optional account profile and account-owned records | Private account store and learner collections; feature disabled by default; deletion leaves a minimal tombstone | `{{ACCOUNT_RECORD_AND_TOMBSTONE_RETENTION}}` | `{{ACCOUNT_DELETION_AND_TOMBSTONE_VERIFICATION}}` |
| Application/PHP/web-server logs | `error_log` and host-managed access/error logs | `{{APPLICATION_AND_PROVIDER_LOG_RETENTION}}` | `{{REDACTED_PROVIDER_LOG_POLICY}}` |
| Application and provider backups | No application-wide public backup schedule is configured by this release; host/operator controlled | `{{BACKUP_RETENTION_AND_EXPIRATION}}` | `{{ENCRYPTION_KEY_CUSTODY_AND_RESTORE_TEST}}` |
| Academic question audit/evidence and reviewer decisions | Separate application quality/review records; not learner progress; access restricted to authorized review workflow | `{{ACADEMIC_REVIEW_RECORD_RETENTION}}` | `{{AUTHORIZED_REVIEW_ACCESS_AND_RETENTION_RECORD}}` |

## 4. Data-subject request procedure — owner draft

1. Publish **{{MONITORED_PRIVACY_CONTACT}}** and assign a responsible role.
2. Acknowledge and log only request metadata needed to act; never ask a
   requester to send a password, session cookie, recovery code, or unredacted
   learner export over an insecure channel.
3. Verify identity proportionately using an existing authenticated session or
   a reviewer-approved alternative. Record the minimum verification detail.
4. Determine whether the request concerns a current guest session, account
   preview, provider, host log, or backup. The app's guest control cannot find
   records after the session identifier is lost.
5. Fulfill, explain the scope/limitations, or give a legally reviewed reason
   for a limitation. Record completion and any retained tombstone/backup
   exception. Use **{{APPROVED_RESPONSE_TIMES_AND_ESCALATION}}**.
6. Keep the request register and identity evidence under the approved retention
   schedule; do not put request data in a public issue or CI artifact.

## 5. Security incident response — owner draft

Owner decision fields: incident lead **{{INCIDENT_LEAD}}**, backup contact
**{{BACKUP_INCIDENT_CONTACT}}**, secure channel **{{SECURE_CHANNEL}}**,
provider escalation **{{HOST_PROVIDER_ESCALATION}}**, and authority to approve
notifications **{{NOTIFICATION_AUTHORITY}}**.

On discovery: preserve relevant logs and evidence; restrict access and contain
the incident without destroying evidence; record the time, systems, data types,
and affected people as facts are established; engage the host and qualified
privacy/legal reviewer; assess whether notification is legally required; and
record decisions, actions, and follow-up. Do not publish unverified details or
delay a legally required notice while waiting for a complete investigation.
The National Privacy Commission's breach guidance describes a 72-hour
notification period when the applicable notification conditions are met; the
operator and reviewer must determine applicability and submit notices through
the current NPC process. This draft does not decide that a particular event is
reportable.

## 6. Philippine privacy review references

The owner and qualified reviewer should check current primary NPC materials
before approving the final notice, lawful basis, retention schedule, request
process, and incident response:

- [Republic Act No. 10173, Data Privacy Act of 2012 — National Privacy Commission](https://privacy.gov.ph/data-privacy-act/)
- [Implementing Rules and Regulations of the Data Privacy Act — National Privacy Commission](https://privacy.gov.ph/implementing-rules-regulations-data-privacy-act-2012/)
- [Right to erasure or blocking — National Privacy Commission](https://privacy.gov.ph/right-to-erasure-or-blocking/)
- [Exercising breach reporting procedures — National Privacy Commission](https://privacy.gov.ph/exercising-breach-reporting-procedures/)

The Act and IRR require purpose limitation, proportionality, security, and
retention only as long as necessary under the applicable conditions. The NPC
materials describe request and breach procedures; they do not supply BoardPrep
with an operator identity, a deployment retention period, or legal approval.

## 7. Application inventory inspected for this draft

- Guest notice/export/delete: `DataHandlingController` and
  `AnonymousLearnerDataService`.
- Account inventory/export/deletion: `AccountDataInventoryService`,
  `AccountDeletionService`, and `AccountRepository`.
- Cookie and HTTPS behavior: `SessionConfiguration`; production PHP sees
  `$_SERVER['HTTPS']`, and the application does not trust arbitrary
  `X-Forwarded-Proto` input.
- Error logging: `ExceptionHandler` writes exception class/message/file/line to
  PHP `error_log`; host log destinations and retention were not available for
  inspection.
- Social authentication: `SocialAuthConfiguration` and `SocialOAuthClient`;
  providers are optional, default off, and require a valid HTTPS origin and
  credentials before use in production.
- No production account feature, analytics tag, live host, provider log
  inventory, or application-wide backup configuration was inferred from local
  code as approved deployment behavior.
