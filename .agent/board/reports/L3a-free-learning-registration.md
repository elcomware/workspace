## What I did

Implemented the first real registration and independent course-access workflow. Staff create a free self-paced or cohort offering from an exact reviewed curriculum release and approved locale, set capacity and dates, explicitly open registration, approve individual verified users, and suspend/resume/revoke their course grant without creating a staff membership or changing projects/purchases.

- Learning-owned offering, registration, grant and append-only grant event tables with tenant composite constraints and indexes.
- Bounded staff offering catalogue and registration workbench; real open/close, approval, rejection and lifecycle dialogs, registration link and capacity meter.
- One existing client account and ClientShell for verified registration. Neutral LearningRegistrationPortal contract; no second authentication or staff shell. Browser review caught a duplicate workspace shell; fixed the page routing and verified one portal search header and zero staff search headers.
- Request is not access: only explicit staff approval creates a grant. Repeated requests and approvals are idempotent. Course grant validity is checked at request time, not based on a cleanup job. Closed registration leaves previously granted course access independent.
- Final-seat test runs two actual concurrent PostgreSQL workers; capacity is serialized and only one grant issued.

## Checks

| Check                 | Command                                                                                                                                | Real final output line                                                                                              |
| --------------------- | -------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Full Pest             | `vendor/bin/pest --parallel --processes=4`                                                                                             | `{"tool":"pest","result":"passed","tests":1137,"passed":1013,"assertions":22400,"duration_ms":96262,"skipped":124}` |
| Learning PostgreSQL   | `vendor/bin/pest Modules/Learning/tests`                                                                                               | 16 passed, 182 assertions                                                                                           |
| Concurrent final seat | `php scripts/agent/learning-seat-concurrency.php`                                                                                      | `{"approved":1,"grants":1,"capacity":1}` (worker 2 approved, worker 1 capacity denied)                              |
| TypeScript            | `npx tsc --noEmit`                                                                                                                     | Exit 0                                                                                                              |
| PHPStan               | `vendor/bin/phpstan analyse --memory-limit=2G`                                                                                         | `{"tool":"phpstan","result":"passed","errors":0}`                                                                   |
| Pint                  | `vendor/bin/pint --test`                                                                                                               | `{"tool":"pint","result":"passed"}`                                                                                 |
| Frontend              | `npx vp check`                                                                                                                         | 1424 formatted, 582 lint clean                                                                                      |
| Module isolation      | `php scripts/agent/xmod.php`                                                                                                           | 0 refs                                                                                                              |
| Tokens                | `python3 scripts/agent/tokenize.py Modules/Learning/resources/css/learning.css Modules/Portal/resources/css/learning-registration.css` | TOTAL {} dry run                                                                                                    |
| Fresh seed            | Guarded PostgreSQL scratch `migrate:fresh --seed`                                                                                      | Exit 0                                                                                                              |
| Media                 | Scratch `php artisan media:doctor`                                                                                                     | Media storage is healthy.                                                                                           |
| Index audit           | Scratch `php artisan db:index-audit`                                                                                                   | Missing foreign-key indexes: 0                                                                                      |
| Owner database        | Not run                                                                                                                                | No owner database modified                                                                                          |

Client and SSR production builds succeeded; EN/FR catalogue 6576 keys each. Actual PostgreSQL concurrency guard verifies scratch database/schema and localhost connection. The first repeat guard correctly stopped when PostgreSQL represented localhost as 127.0.0.1/32; fixed host extraction and reran successfully, without any destructive action.

## Screenshots

Private owner evidence `storage/agent-review/learning-L3a/`: seven actual browser screenshots in English desktop and French mobile dark. Staff created and opened offering, verified learner registered through existing client account, staff approved, suspended and resumed access. Browser checked learner pending then approved, zero page errors/overflow, one portal shell and no staff shell. Synthetic release and two users only. L4 adds the actual course dashboard and player; this is registration, not completed learning.

## Self-review against the guide

Shared compact panels, chiseled controls, date selectors, confirm dialogs with reasons and bilingual labels. Fixed nested client/staff shell and changed generic French registration noun to “Inscription.” The account registration request does not imply course completion. Pure paid registration, waitlist automation, cohort session attendance and instructor workflows remain deliberately separate. No duplicate accounts or dead learner playback links.

## Data

Additive offering/registration/grant/lifecycle tables; explicit free registration only, no payment or externally dispatched email. Verified learner is a user, not a staff membership. Synthetic SQLite and PostgreSQL scratch only.

## Speed

Offering and registration pages bounded at 12 and 20 rows. Seat count indexed by organization, offering and state. Composite grant FK enforces offering/release and exact registration user; request-time expiry with indexed user/state lookup. No private page cache or external calls. No queues added.

## Questions and gaps

Paid offering linkage, purchaser/participant claim, capacity holds and waitlist policy require the next slices; no live payment/registration email. Learner-only access list, course path, progress and authorized pinned private file delivery in L4. Assessment and credential evidence remain L5/L6. Native PNG upload is verified; video playback, seeking and timed captions are not yet validated and production video remains off.
