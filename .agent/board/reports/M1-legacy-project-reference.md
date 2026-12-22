# M1 · Apply automatic project numbering on the legacy delivery route

## Scope

The ordinary delivery-desk creation route and signed contract intake already use the shared allocator. The older authenticated POST route still required a manually supplied code and passed it into the application action, bypassing the configured reference pattern. The normal creation path should never accept an arbitrary project number.

## Change and evidence

- Browser/API creation path now omits the code from the action input; the existing transactional allocator uses the stored client short code. Old extra form values are ignored.
- A regression test failed before the fix: the route stored FORGED-99 rather than LOM-01.
- After the fix the same route allocates LOM-01 despite forged input, LOM-02 without submitted code, and a legitimate direct historical/import action still preserves OLD-99. The test also verifies the count.
- Complete delivery reference and workflow test files: six tests, 93 assertions, all passed. Existing unauthorized route coverage remains.
- No historical project references, numbering schemes, financial posting or media ownership behavior changed. Full exact PR CI remains required.

## Remaining

Adoption audit found a separate internal document-number gap (do not overwrite public or correspondence references), explicit supplier semantics, dedicated credit-note, expense and supplier-bill workflows, fixed-asset production write path, and per-entity financial/payroll configuration. These require their own approved domain boundaries. This PR is not full T02 acceptance.
