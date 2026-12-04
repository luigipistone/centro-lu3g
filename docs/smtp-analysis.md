# SMTP analysis: read-only phase

Routes: GET and POST `/tools/smtp-analysis`. Both require the superadmin role;
the tool is hidden from other roles. POST is limited to six analyses per minute.

The only outbound requests are HTTPS GETs to the fixed Google DNS JSON resolver.
Redirects are disabled. Domain and optional DKIM selector are validated; no user
input becomes a URL, shell argument or SQL identifier. No SMTP/SSH connection,
mailbox database access, mail sending, DKIM generation or server writes exist.
Results are not persisted. No credentials are required or collected.

The report includes NS, MX, A, domain TXT, DMARC, optional DKIM TXT and LU3G SPF.
DNS failures are distinct from missing records. The simulation flags duplicate
SPF and never merges records or alters policies. A missing DMARC gets an unapplied
`v=DMARC1; p=none` proposal. Public TXT presence does not establish valid DKIM.

Limitations: no complete SPF syntax/recursive lookup validation, no DKIM key
matching, no live TLS or delivery test, no existing mailbox/domain inventory.
These are explicitly unverified in the UI, never treated as resources to create.
Unicode domains must be entered as ASCII/punycode.

Future writes require separate authorization and implementation, a restricted
server interface, idempotency, concurrency protection and testing on a dedicated
domain. The existing root DKIM script must not be invoked by this tool.
