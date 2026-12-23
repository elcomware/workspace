# L06 · Public form intake

Contact and careers submissions use application validation, separate named rate limits and a short and sustained request budget. The budget is per visitor and form across both languages. This uses the normal Laravel request address and rate limiter; correctness on the approved host depends on the separate ingress review and persistent shared cache. No third-party request, email or CAPTCHA provider is enabled by this change.

Contact submission already uses stable request identifiers and detects changes to an accepted payload. Careers intake already retains a single application for the same vacancy and email. Neither a successful application nor an enquiry automatically authorises a customer account.

Before launch, review real visitor traffic and legitimate shared-network usage on private staging. Confirm normal successful EN/FR submissions, validation feedback, retry handling and rate-limit feedback in the browser. A human-verification service, if needed, is a separate configuration and privacy decision; do not imply it is active. No deployment, DNS, mail or provider credentials are part of this source change.
