# Changelog

## 0.3.0 - 2026-12-28

- Admin order grid: column and filter "Agentic Checkout" with the API client that placed the order, also in the CSV and XML export.
- Admin order page: section with the API client and the checkout session id.
- Both read the package's own tables only; no native Magento table is changed or written to.
- README with a setup guide, every setting explained and screenshots of the admin.

## 0.2.0 - 2026-12-06

- Security: `max_total` now defaults to 500 (was 0, no limit); raise or set 0 per store.
- Security (breaking): the request signature is always required; the "Require request signature" setting is removed. Clients that do not sign get 401 `signature_required`. The unused `general/signature_required` row in `core_config_data` can be deleted.
- Security: rate limit and signature replay counters are stored in the database (atomic, shared by all nodes, not reset by a cache flush). New table `falconmedia_agentic_throttle`; run `setup:upgrade`.
- Security: buyer and fulfillment details of completed and canceled sessions are cleared after 30 days.
- Security: placement failures no longer return the internal exception message.
- Cron job that cancels unpaid agent orders after a configurable lifetime (default 120 minutes).
- ACP requests no longer start a frontend session or set session and private content cookies.
- Idempotent replays return the stored response headers; response bodies tolerate invalid UTF-8.
- Pay URL provider failures fall back to the store home page; placement failures return `order_placement_failed` on `$.payment_data.handler_id`.
- Hosted payment handler checks that the payment method is active.
- Fulfillment option amounts are net and match the totals; missing shipping methods and unknown regions return field errors.
- Webhook payloads drop the pay URL once delivered or abandoned.

## 0.1.0

- Agentic Checkout merchant API of the Agentic Commerce Protocol (spec 2026-01-16): create, retrieve, update, complete and cancel checkout sessions.
- Bearer authentication against hashed API keys, optional HMAC request signature, Idempotency-Key handling, API-Version validation and a rate limit.
- Hosted payment handler and a payment handler pool for add-on packages.
- Signed outbound order_create and order_update webhooks with an outbox and retry backoff.
- Optional discovery document at /.well-known/acp.json.
- Admin configuration per store view, CLI commands to create, list and revoke API clients.
- Pay URL provider extension point; the hosted payment handler needs a provider for the configured method.
- HTTPS enforcement, strict RFC 3339 timestamps, single-use signatures, explicit SSRF denylist, per-client open session cap.
- Sessions survive removal of their quote; `buyer` and `fulfillment_details` can be cleared with null.
- Dutch and German translations.
