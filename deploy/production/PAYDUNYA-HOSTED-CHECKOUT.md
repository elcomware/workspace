# Hosted checkout provider preparation (C6a)

This is a disabled-by-default server transport, not a payment launch. There are no checkout, return or notification routes in C6a and no account has been created or used. The public website, order records, Finance and fulfilment remain unchanged. Do not enable it until the subsequent order/capture integration and owner-approved merchant checks are complete.

## Configuration names

Set values using the server's existing protected environment/secret mechanism, never source control, tickets, browser props, error logs or shared messages. Names only:

| Purpose | Environment variables |
| --- | --- |
| Select provider for new attempts | `WORKSPACE_CHECKOUT_PROVIDER` |
| Kill switch and new-attempt mode | `WORKSPACE_PAYDUNYA_ENABLED`, `WORKSPACE_PAYDUNYA_MODE` |
| Confirmed account currency and public merchant name | `WORKSPACE_PAYDUNYA_CURRENCY`, `WORKSPACE_PAYDUNYA_STORE_NAME` |
| Deployment HTTPS origin | `APP_URL` |
| Application return, cancellation and notification paths | `WORKSPACE_PAYDUNYA_RETURN_URL`, `WORKSPACE_PAYDUNYA_CANCEL_URL`, `WORKSPACE_PAYDUNYA_CALLBACK_URL` |
| Sandbox account identity | `WORKSPACE_PAYDUNYA_SANDBOX_MERCHANT_ID` |
| Sandbox credential references | `WORKSPACE_PAYDUNYA_SANDBOX_MASTER_KEY`, `WORKSPACE_PAYDUNYA_SANDBOX_PRIVATE_KEY`, `WORKSPACE_PAYDUNYA_SANDBOX_TOKEN` |
| Live account identity | `WORKSPACE_PAYDUNYA_LIVE_MERCHANT_ID` |
| Live credential references | `WORKSPACE_PAYDUNYA_LIVE_MASTER_KEY`, `WORKSPACE_PAYDUNYA_LIVE_PRIVATE_KEY`, `WORKSPACE_PAYDUNYA_LIVE_TOKEN` |

The neutral provider selection is unset by default; the PayDunya kill switch is off. The selected merchant mode accepts only sandbox or live. Merchant IDs are stable opaque operator-assigned identifiers for actual corresponding merchant accounts (not passwords); do not recycle IDs for another account. Credentials must be independently validated against that merchant during onboarding, and configuration cache/processes reloaded through the normal deployment procedure. Duplicate or misbound credential sets are not independent merchant accounts. Do not enable live mode without the explicit launch approval. This adapter supports only whole XOF and rejects any other currency. The URLs must share the exact HTTPS origin of `APP_URL`, with an explicit path and no query, fragment or user information. Do not set them to routes that have not yet been implemented.

## Provider-neutral lifecycle for C6b

- Resolve `App\Contracts\Commerce\HostedCheckoutResolver::selected()` for each new attempt. Capture its immutable `context()` before claiming the order/attempt in a committed transaction. A null context is unavailable; the caller must offer only available payment methods. `create(CheckoutRequest, CheckoutContext)` rejects a changed provider/merchant/mode before sending. The request contains only server-owned order reference, exact whole XOF amount and currency, never payment instrument data. Provider session creation is **not** payment receipt. Persist the opaque `CheckoutIdentity` (provider, merchant, mode, external reference) from the session and protect its hosted URL as an opaque link.
- New-provider selection does not reinterpret historical attempts. Resolve `forProvider(identity.provider)` and independently confirm using immutable stored identity and accepted order snapshot. Historical same-provider modes use their own configured credential sets, never current selection's keys. A changed merchant ID, disabled adapter or missing credentials fails closed. This slice supports only one configured merchant per mode. Before replacing an account, reconcile its existing attempts; any future multi-account support needs a credential registry keyed by immutable merchant identity.
- It is not safe to retry a create POST after a lost or malformed response. The official API documentation does not establish a durable create idempotency key or lookup by our order reference. Preserve an indeterminate attempt for review; do not automatically create another session or switch merchant. A confirmed read by an already persisted external reference is separate. Queue all eventual outside-service calls, do not hold a database transaction during a network call.
- The official IPN is form-encoded `data` containing a SHA-512 hash of the master key. This is a static provider credential-derived value, not a signature over the message. The adapter checks it using constant-time comparison and checks mode and token shape; even matching data is only a trigger to find an already stored identity. The later endpoint must bound request size, rate-limit and deduplicate, suppress raw bodies/hash/token from logs, and schedule the authoritative confirm read. Never create or mutate an order solely from a return, status, amount or notification payload; compare settled evidence transactionally and idempotently. Do not render or log provider raw data, customer details, receipt URL, or failure text.
- Authoritative confirm checks the configured merchant credentials/mode, invoice token, echoed opaque order reference, amount and currency pin and known status. The documented confirm example has no independent provider currency field: it returns invoice amount and our custom data. Confirm the merchant account actually settles XOF before activation; if an explicit currency is present it must match XOF. Echoed metadata alone does not establish merchant currency. If a real sandbox payload differs from the documented schema, do not relax the verification silently; document, validate and adapt against authoritative provider evidence before launch.
- Provider `completed` denotes a confirmed provider payment. It is not proof of net bank payout, tax treatment, invoice/receipt issuance, refund, chargeback or fulfilment entitlement. Later Finance/capture/entitlement work owns those transactional rules. Pending, cancelled, failed and unverified responses do not grant access. No provider-specific classes or fields belong in order, Finance or fulfilment logic.

## Activation prerequisites still outstanding

The owner must activate the provider Business account, independently confirm country/currency support, supported mobile payment/card channels and any activation conditions, fees, payout schedule, refund/dispute requirements, limits and merchant settlement details. Only after C6b and launch approval: run controlled sandbox tests of creation, return, cancellation, asynchronous IPN, delayed verification, failure, amount/identity mismatches, duplicated notification and callback redaction; review integration and approved merchant-specific configuration before any live request. Do not infer success or payout from an illustrative test fixture.

Official documentation: [PayDunya HTTP/JSON](https://developers.paydunya.com/doc/EN/http_json), [PHP client documentation](https://developers.paydunya.com/doc/EN/php). The adapter uses the documented hosted redirection API via Laravel HTTP; no external SDK or payment/card collection. The source examples were retrieved through the official indexed documentation. No provider endpoints were called during implementation or tests.
