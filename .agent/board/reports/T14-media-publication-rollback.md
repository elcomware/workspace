# T14 · Public media rollback recovery and source integrity

TrashFolder and MoveMediaItems retain immediate physical public withdrawal so a committed privacy-sensitive move never leaves the prior URLs accessible. In an enclosing rollback, restoration is limited to exact authoritative private bytes and the same surviving, currently eligible tenant/library/item/version publication row. Private original or rendition size and SHA must match before removal or replication; the restored data is checked. No additional public or private recovery copies are created. Current publish checks each original/rendition against recorded size and SHA before any write for that preset; corrupted sources cannot replace legitimate public data.

## Evidence

Fault-injection tests cover failed actions after unlink, enclosing rollback after successful nested action, committed private move remaining private, mismatched private source that blocks unsafe moves, corrupt equal-size rendition rejected before public write, and verified retry. Combined isolated Media suite 45 passed, 1 existing skip, 656 assertions; scoped Pint passed. The earlier legacy Doctor correction was included in the local combined suite, not this change.

## Bounds

Process death before a rollback callback or storage outage during restoration still requires detection and reconciliation through Media Doctor. This is not cross-store crash atomicity or external object-store verification. No production data, real media or dependency/CI changes.

## Independent review correction

Rollback protection now verifies both the private source and actual public copy against the authoritative asset size and normalized SHA-256 before unlinking. Equal-size corruption on both disks cannot pass simply because the files match each other. The exact reopened stream and written recovery bytes are verified again. New regressions cover private-only corruption and identical wrong data on both disks; move is rejected and metadata stays intact. Full isolated Media suite: 46 passed, one existing skip, 661 assertions; scoped Pint passed.
\nStatic analysis follow-up: probe for file or directory at the write boundary, refusing overwrite of either. Scoped PHPStan/Pint passed; six focused rollback tests, 80 assertions.\n
