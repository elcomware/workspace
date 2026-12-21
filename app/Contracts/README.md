# Core contracts

Modules never import each other. When one module needs another module's data
(Reporting reading Finance totals, Documents reading employee records, the
dashboard reading the sales pipeline), the data passes through a contract here:

1. **Core owns the contract**: an interface in `app/Contracts/<Area>/`, with
   readonly DTOs beside it. DTOs carry plain values (ints, strings, dates,
   arrays of DTOs), never Eloquent models, so no module type leaks out.
2. **Core owns a safe default**: every interface carries
   `#[Bind(Null<Name>::class)]`, an implementation that returns empty data. A
   consumer keeps working when the providing module is disabled or absent.
3. **The owning module implements it** and registers the implementation in its
   service provider: `public array $bindings = [Contract::class => Impl::class];`.
   An explicit binding takes precedence over the `#[Bind]` default.
4. **The consuming module type-hints only the core interface** and lets the
   container resolve it. It never names the provider.

`tests/Arch/ModuleIsolationTest.php` fails when a module gains a new import of
another module. Existing imports are recorded in its baseline and are to be
migrated onto contracts, not added to.
