# L04c · Reviewed media in release packaging

## Scope

The existing release builder excludes the reference docs tree. The extracted builder now verifies and copies only the three fixed, manifest-identified originals needed by launch intake into the non-web review directory. The five other originals remain in their existing runtime paths. The private intake recognizes these three copies only for its fixed corresponding roles and still verifies byte count, hash and MIME.

## Verification

- Isolated SQLite media tests: 2 tests / 43 assertions, including release-shaped fixture with reference tree absent, generated three-file staging and actual command dry run verifying all eight originals without creating media records.
- Scoped Pint, shell syntax and PHP syntax passed.
- Hosted source CI [51397619204](https://github.com/elcomware/workspace/actions/runs/51397619204) successful at `85554bdfc2c43301fa791d9e8d2eaf770972559a`.

## Remaining

The full exact ARM release archive and both import dry runs must be verified on the extracted artifact with synthetic data before any actual host intake. Owner approval and media placement/rights review are independent. No deployment, workflow or lockfile change.
