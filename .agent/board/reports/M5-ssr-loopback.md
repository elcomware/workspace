# M5 · Bind the production SSR gateway to loopback

## Scope

The PHP Inertia SSR gateway already targets 127.0.0.1:13714. The generated Node production server defaulted to 0.0.0.0, unnecessarily exposing an internal render endpoint to other network interfaces. Set the supported Inertia Vite SSR host option to 127.0.0.1. No public URL, provider connection, workflow, dependency or environment file change.

## Verification

- Actual production bundle before change: Linux TCP listener 00000000:3592 (wildcard on port 13714). The loopback-only assertion failed.
- Rebuilt production SSR bundle after change: listener 0100007F:3592 only; health endpoint returned 200 and status OK.
- Durable Linux regression scripts/agent/ssr-loopback-check.py starts its own built bundle only when the port is free, verifies listener and health, then terminates only that process.
- Actual EN/FR public privacy, work and careers regression passed SSR and hydrated JavaScript after the bind change, including missing-job navigation.
- Exact CI still required; the observed loopback check does not certify network segmentation, log redaction, load, TLS or actual native/container deployment.

## Remaining

The SSR error formatter can include page URLs in logs. Protected sanitized observability remains a staging gate, and the container deployment must give PHP an approved way to reach SSR without exposing render endpoints (e.g. shared network namespace). Do not enable staging SSR solely because this listener test passes.
