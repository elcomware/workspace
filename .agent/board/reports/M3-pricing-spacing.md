# M3 · Remove repeated masthead spacing from the service planner

## Scope

The public route screenshot review exposed an unnecessary blank strip between the pricing page heading and catalogue. A homepage-specific selector that adds fixed-masthead clearance also matched the service planner, which already has its own heading.

Scope the homepage clearance to its existing data-view=home marker. Keep the correct homepage/reordered-section behavior; do not globally remove useful spacing or change the offer selection workflow.

## Browser evidence

Actual Chromium with seeded isolated catalogue, production assets, hydrated EN/FR:

| Viewport | Before (both languages) | After (both languages) |
| -------- | ----------------------: | ---------------------: |
| 1440     |                  132 px |                  32 px |
| 390      |                  112 px |                  22 px |

The test failed in all four baseline combinations and passed in all four after the scoped change. Durable browser regression scripts/agent/pricing-spacing.mjs. This is a spacing correction, not a general visual approval or a claim that all offer journeys are complete. Exact CI required.
