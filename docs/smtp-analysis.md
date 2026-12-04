# SMTP analysis: read-only phase

The analysis endpoints remain read-only. Optional confirmed creation now has a
separate access identity and endpoints; see [SMTP provisioning](smtp-provisioning.md).

Routes: GET and POST `/tools/smtp-analysis`. Both require the superadmin role;
the tool is hidden from other roles. POST is limited to six analyses per minute.

Public DNS requests are HTTPS GETs to the fixed Google DNS JSON resolver.
Redirects are disabled. Domain and optional DKIM selector are validated; no user
input becomes a URL, shell argument or SQL identifier. No SMTP connection,
mail sending, DKIM generation or mail server configuration writes exist.
Results are not persisted. No credentials are required or collected.

The report includes NS, MX, A, domain TXT, DMARC, optional DKIM TXT and LU3G SPF.
DNS failures are distinct from missing records. The simulation flags duplicate
SPF and never merges records or alters policies. A missing DMARC gets an unapplied
`v=DMARC1; p=none` proposal. Public TXT presence does not establish valid DKIM.

Limitations: no complete SPF syntax/recursive lookup validation, no DKIM key
matching, no live TLS or delivery test. Missing/unavailable server inventory is
explicitly unverified in the UI, never treated as resources to create.
Unicode domains must be entered as ASCII/punycode.

Future writes require separate authorization and implementation, a restricted
server interface, idempotency, concurrency protection and testing on a dedicated
domain. The existing root DKIM script must not be invoked by this tool.

## Restricted SSH inventory

The Centro host keeps a dedicated private key and pinned known_hosts in
storage/app/private/smtp-audit (700 directory, 600 private key). No audit key
from an operator workstation is copied. The fixed SSH destination is
centro_smtp_reader@185.169.24.199; StrictHostKeyChecking is mandatory.

On the SMTP server setup-smtp-readonly.sh installs a separate system user,
root-owned authorized_keys restricted to source 5.9.54.220, forced command,
no forwarding/PTY, and sudo permission for exactly one no-argument wrapper.
The wrapper has a 15-second timeout and accepts bounded JSON on stdin only.
Installation does not run queries, restart services, alter Postfix/OpenDKIM,
create mailboxes, or change database users/grants. Do not execute it until root
has reviewed and approved the bundle. Installer source must be copied to a
root-owned directory and its bundle hash verified before execution.

The helper statically parses literal database settings without executing PHP
configuration. It uses existing credentials only inside the privileged helper,
with START TRANSACTION READ ONLY and fixed prepared SELECTs of active status
from domain/mailbox; rollback always ends the transaction. It never SELECTs
password/hash columns. This is a constrained API, not a separately granted
read-only database account. Dynamic configuration fails closed.

DKIM inspection reads exact domain associations from KeyTable/SigningTable,
rejects duplicates/unexpected paths, and stats the private file without opening
it. Presence is not proof of a valid key or successful signing. Selector discovery
feeds the public DNS lookup. No credentials, hashes or private key data return
to Centro. Errors are generic. Removing the dedicated authorized_keys or sudoers
entry disables this connection without touching mail services.
