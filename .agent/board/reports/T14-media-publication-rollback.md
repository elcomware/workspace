# T14 · Public media rollback recovery and source integrity

TrashFolder and MoveMediaItems retain immediate physical public withdrawal so a committed privacy-sensitive move never leaves the prior URLs accessible. In an enclosing rollback, restoration is limited to exact authoritative private bytes and the same surviving, currently eligible tenant/library/item/version publication row. Private original or rendition size and SHA must match before removal or replication; the restored data is checked. No additional public or private recovery copies are created. Current publish checks each original/rendition against recorded size and SHA before any write for that preset; corrupted sources cannot replace legitimate public data.

## Evidence

Fault-injection tests cover failed actions after unlink, enclosing rollback after successful nested action, committed private move remaining private, mismatched private source that blocks unsafe moves, corrupt equal-size rendition rejected before public write, and verified retry. Combined isolated Media suite 45 passed, 1 existing skip, 656 assertions; scoped Pint passed. The earlier legacy Doctor correction was included in the local combined suite, not this change.

## Bounds

Process death before a rollback callback or storage outage during restoration still requires detection and reconciliation through Media Doctor. This is not cross-store crash atomicity or external object-store verification. No production data, real media or dependency/CI changes.
