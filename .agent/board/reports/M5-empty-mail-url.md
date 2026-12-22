# M5 · Empty optional SMTP URL

## Scope

An explicitly empty optional MAIL_URL must not override individual SMTP configuration.

## Implementation

Normalize an empty MAIL_URL to null at config load; preserve nonempty URLs. No destination changes.

## Verification

- Real local native staging rehearsal using the #179 exact release archive caught Laravel's `Unsupported mail transport []` when the optional URL was explicitly empty.
- Focused regression reproduces the exception before the fix; after the fix it constructs an actual Symfony SMTP transport without network access, verifies null URL and preserves a nonempty URL. ProductionPreflightTest: 3 tests, 31 assertions; Pint passed.
- Control run with MAIL_URL _unset_ on the original #179 archive: actual private SMTP sink accepted a synthetic message, TLS PostgreSQL and TLS Redis worked, a harmless queue job ran/drained, cache round trip passed, HTTPS login 302 and authenticated dashboard 200. Registration refused, wrong Host 421, hidden file 403 and arbitrary PHP 404. No real external mail sent.
- Native nginx and PHP-FPM configuration tests passed. Sandbox refused Unix socket binding, so the actual local request rehearsal used loopback-only TCP FastCGI. This is not verification of the target host, service identities or systemd.
- Exact candidate hosted checks and independent review required.

## Remaining

Repeat archived release rehearsal with this exact fix. Real container installation, actual native systemd/Unix socket, private deployment environment, restore/rollback and remaining M5/M6 gates are not certified by this slice.
