# Public SSR process and diagnostics

The existing Vite SSR bundle binds to loopback, matching the Laravel gateway. The production gateway additionally allows rendering only anonymous, normal public marketing routes. Signed-in pages, login/portal/workspace routes and layout previews use the normal client render path instead; disabled SSR stays disabled.

Start the immutable built SSR entry through the production SSR supervisor, not through the raw Node entry. The supervisor runs only the fixed built SSR bundle, with a minimal environment and no application credentials, drains raw stdout/stderr, and emits only fixed lifecycle signals and a count of suppressed diagnostic chunks. It forwards stop signals and reports a failed child exit to the supervisor. A process-start line is not a readiness signal: use the local loopback health endpoint and normal public-page rendering. Do not route that endpoint at the internet-facing edge.

The PHP production operations log remains a separate fixed-schema error channel. No raw SSR process logs, stack traces, request URL, props or authentication context should be exported into operational monitoring. The approved host must still validate actual loopback-only binding, private process namespace, memory, readiness, restart and log availability through isolated staging. The existing staging discard/SSR-off gate remains unchanged until that separate staged configuration is qualified.

No live SSR service has been enabled or deployed.
