# C9d2 — One buyer purchase register

## Scope

Native training and digital products now share the existing client-portal
order register with one consistent pagination and the same exact private
payment route. The register is not a second client account or an
unscoped invoice query.

## Implementation

- Sales selects at most 25 of the current buyer's accepted order IDs
  (plus one pagination witness), using the existing organization/account/
  commerce-buyer index. Portal and Learning resolve at most those IDs in
  their own buyer-consent tables. Sales revalidates the immutable canonical
  order, line, buyer account and exact consent/pin in bounded batches.
- Interleave real orders in accepted order-ID order and retain the same
  independent current identity proof. No participant is granted access to
  the payer's purchase list. Direct authorized reference resolution now
  works for both native training and digital orders irrespective of the
  current list page.
- The existing client shell continues to show the buyer's authorized project
  links inside purchases and payment status. Training is named as a course,
  never falsely described as a digital download.

## Verification

The focused PostgreSQL HTTP test failed because the training order was
missing. After implementation, the mixed real synthetic course and digital
order register passed 132 assertions. Twenty-four additional actual digital
orders tested pagination across 26 purchases: 25 on the first page, the
training order on the second. Query-count growth from 2 to 25 orders was
bounded to at most two queries. Another verified participant saw zero of
the buyer's orders; both payment routes resolved through their exact
identity proof. The final indexed buyer association query avoids scanning
unrelated accounts. PHPStan, TypeScript and SSR build passed.

Fresh PostgreSQL rerun after rebuilding only the exhausted disposable test cluster: 53 passed, 2,608 assertions; zero missing foreign-key indexes. Non-PostgreSQL digital metadata display remains compatible with the original bounded intent lookup; no actual payment authority is enabled there. Targeted SQLite regression 43 assertions pass.

Final full SQLite rerun: 1,028 passed, 23,481 assertions, 137 skipped (including PostgreSQL-only tests); original digital read regression fixed and full PHPStan passed.

## Remaining

Course access/participant recovery link and authoritative printable payment
receipt, identity epoch verification, and the dedicated visual proof.
No live payment or deployment.
