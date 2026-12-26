# L9m — Registration confirmation mail

- Real free registration, independent approval/rejection and successful named-learner paid claims queue localized learner status mail only on the first persisted state transition. No mail to a distinct paying buyer for a learner's claim; allocation review produces no confirmation.
- Reuses the existing mail queue and after-commit policy, encrypted job payload, retry policy and current verified identity. Stale status, disabled setting, changed or unverified email and mismatched user suppress delivery. No reason, payment amount, score, token or personal course detail goes in the message; link opens the authenticated registration page.
- Configuration defaults OFF (`WORKSPACE_LEARNING_REGISTRATION_NOTIFICATIONS`). Enable only with reviewed sender, working SMTP, and mail worker in the intended environment. At-least-once mail delivery is not an exactly-once external guarantee. No real recipient or live transport used during this work.
- Tests exercise actual state transitions with a mail notification fake, recipient and state checks, French translation and real registration URL, repeat/reject and opt-out. Paid-path PostgreSQL and full-suite validation recorded after execution.

## Verification

- Red: new transition test initially failed (zero of one expected notification). After implementation: 5 offering tests / 108 assertions passed.
- Full SQLite: 1,030 passed, 23,782 assertions, 140 PostgreSQL-only skipped, zero failed.
- Isolated PostgreSQL: 65 passed, 3,622 assertions, zero missing foreign-key indexes, including delayed named participant, expired claim and replay. PHPStan zero errors; cross-module references 0; design-token gate clean. No real SMTP/provider call.
