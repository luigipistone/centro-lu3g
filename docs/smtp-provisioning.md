# SMTP create-only provisioning

## Scope

Superadmin only. The existing read-only analysis and its SSH identity remain separate.
Creation uses a dedicated SSH key in `storage/app/private/smtp-provision`, the pinned
host key, and the `centro_smtp_creator` forced-command account on the SMTP server.
No creation is performed during installation or analysis.

The operator requests a fresh plan, sees which resources exist, types the exact
domain and accepts the listed actions. The encrypted confirmation expires after
five minutes and is bound to the operator, domain, mailbox, plan fingerprint and
unique operation ID. A changed inventory rejects the confirmation.

## Operations

- POST `/tools/smtp-provision/plan`: read-only inventory and confirmation token.
- POST `/tools/smtp-provision`: confirmed creation of missing resources only.
- GET `/tools/smtp-provision?page=1`: operator's paginated history, twenty per page.
- GET `/tools/smtp-provision/{id}`: refresh the operator's operation receipt.
- POST `/tools/smtp-provision/{id}/password`: reveal only the newly created
  mailbox password, only to the requesting superadmin. No existing passwords.
- GET `/tools/smtp-provision/{id}/tests`: latest ten test attempts for that operation.
- POST `/tools/smtp-provision/{id}/tests`: explicitly confirmed single test email.
  Requires `recipient`, UUID `attemptId`, boolean `confirmed=true`. Only the owning
  superadmin can use credentials from a completed mailbox creation. Fresh read-only
  inventory must confirm active domain/mailbox and present DKIM. Removed resources
  are not restored. Fixed host pro-smtp.lu3g.com, implicit TLS port 465 with normal
  certificate verification. Fixed message content; no attachments or credentials.

Test attempts are reserved in the database before SMTP and are never automatically
retried, including after a timeout. Reusing an attempt ID returns its result, never
resends. `accepted` means SMTP accepted the message, not delivered or SPF/DKIM/DMARC
PASS. `unknown`/`sending` require checking recipient and logs before a new attempt.
No passwords or authentication debug traces are stored in the test log. Rate limit:
three requests per minute per authenticated user. Tests use a mocked sender; changing
the UI does not itself send real email.

## Interface and DNS checks

The tool has Configuration, DNS and Test tabs, separate copy fields, an explicit
password reveal, and collapsible paginated history. Changing selection/tab hides
the password. Creation plans expose their expiration time and return `plan_expired`
when expired; refreshing the plan requires another explicit confirmation.

DNS queries remain read-only against Google DNS. The checklist distinguishes absent,
unavailable, conflicting and present records. For owned completed operations it
compares the DKIM TXT tag set against the generated public record for that selector.
SPF suggestions preserve existing mechanisms and only insert the LU3G include into
simple records with a final restrictive all. Multiple SPF, redirect, qualified or
unrecognized mechanisms require manual review. Include presence is not a full SPF
evaluation or recursive DNS lookup-budget validation. DMARC presence/basic tag checks
are not an alignment test. Absent records may be cached; only received message
headers establish SPF, DKIM and DMARC PASS. Never update MX or publish records
automatically. Retained operation history does not prove resources still exist.

All responses use `Cache-Control: no-store`. Passwords are generated server-side,
stored encrypted with the application's key before SSH, sent only over SSH stdin,
and excluded from operation receipts. Protect and back up APP_KEY and the database.

## SMTP server behavior

The root helper accepts only plan/create/result JSON, no user-controlled command.
It uses a global lock and durable root-only receipts. Repeating an operation ID
returns its receipt without executing again. Existing inactive resources, conflicting
aliases, ambiguous DKIM, orphan key directories and symlink maps fail closed.

PostfixAdmin runs as www-data, never root. The adapter uses only new-mode handlers,
with process-local hooks, default aliases, welcome email and IMAP setup disabled.
Its mailbox handler creates the necessary self-alias. Existing resources are not
updated, reactivated, deleted, or given replacement passwords.

DKIM uses a fresh 2048-bit key in an exclusively created directory. It preserves
existing map bytes, adds the new mapping, validates OpenDKIM and reloads (never
restarts) the service. Original maps are retained root-only for manual review.
The public TXT is returned for manual DNS publication. No existing key is rotated.
The original `/root/SCRIPT/add_dkim.sh` is not executed.

## Partial failures

This is not a transaction spanning MySQL, files and OpenDKIM. If an operation
fails after a partial creation, it is marked `needs_review`; no automatic deletion,
rollback or replay is attempted. A network interruption is `unknown` until receipt
retrieval succeeds. Do not equate an unknown receipt with no side effects.
If the process died between mailbox creation and receipt update, its encrypted
password remains in the operation record for controlled technical recovery.

All clients of this helper share a lock. Independent manual/PostfixAdmin operations
do not share that lock: database uniqueness, repeated checks and map comparisons
reduce conflicts, but administrators should not concurrently edit DKIM maps during
provisioning. Configuration generated by Ansible must retain newly added mappings.

## Installation and verification

Bundle `setup-smtp-provision.sh`, `centro-smtp-create`, `centro-smtp-provision.py`,
`smtp-create-account.php`, and the dedicated public key `centro-smtp-creator.pub`.
Verify its SHA256 after copying it to a root-owned temporary directory, then run
the installer as root on the SMTP host. It checks PHP syntax on the installed PHP
7.2 runtime and Python syntax, installs a restricted sudoers entry and forced key
limited to source IP 5.9.54.220. It does not query or change mail data or reload services.

Automated verification: Laravel permission/token/idempotency/secret tests; Python
mocked inventory, conflicts, map preservation and reload tests; browser fixture at
1440px and 390px. No real test domain/mailbox is created automatically. After setup,
first check an existing account in plan mode, then use an explicitly chosen new
domain/mailbox for the first supervised creation. Real SMTP authentication and
delivery/signature validation remain separate checks.
