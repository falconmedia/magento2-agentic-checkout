# Changelog

## Unreleased

- Cron job that cancels unpaid agent orders after a configurable lifetime.
- ACP requests no longer start a frontend session or set session and private content cookies.
- Idempotent replays return the stored response headers; response bodies tolerate invalid UTF-8.
- Pay URL provider failures fall back to the store home page; placement failures return the reason on `$.payment_data.handler_id`.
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
